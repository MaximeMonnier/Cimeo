<?php

namespace App\Domaines\MisesEnVente\Regles;

use App\Domaines\Identite\Regles\Departement;
use Carbon\CarbonImmutable;

/**
 * Une offre de Transentreprise lue dans son flux (ADR-017). L'offre est anonyme : aucun SIREN ne
 * s'en déduit, ni du secteur ni d'un nom (R69). Le motif se lit dans le texte de l'offre seule (R70).
 * Le département vient de l'adresse de l'offre (`/offres/fiche/<id>/<titre>/<région>/<département>/…`),
 * sous les clés des cartes (R73) ; une offre classée par région seule n'en a pas.
 */
final class AnnonceTransentreprise
{
    /**
     * Motif de cession, par expression cherchée en mots entiers dans le texte de l'offre, dans cet
     * ordre : « départ » ne se lit pas dans « département ».
     */
    private const MOTIFS = [
        'retraite' => 'retraite',
        'd[ée]part' => 'départ',
        'nouveau projet' => 'nouveau projet',
        'mutation' => 'mutation',
        'raisons? famili\p{L}*' => 'raisons familiales',
        'raisons? de sant[ée]' => 'raisons de santé',
        'succession' => 'succession',
    ];

    private const TITRE_MAX = 500;

    private const SECTEUR_MAX = 200;

    private const COMMUNE_MAX = 100;

    /**
     * Les colonnes de `listings` que le relevé écrit ; null pour une entrée sans lien ni titre.
     *
     * @param  array{id: string, lien: string|null, titre: string|null, resume: string|null, publie_le: CarbonImmutable|null}  $entree
     * @return array{external_id: string, url: string, titre: string, secteur_raw: string|null, commune: string|null, departement: string|null, region: string|null, ca_min: int|null, ca_max: int|null, prix_demande: int|null, motif_cession: string|null, date_publication: string}|null
     */
    public static function deLEntree(array $entree, CarbonImmutable $collecteLe): ?array
    {
        if ($entree['lien'] === null || $entree['titre'] === null) {
            return null;
        }

        $texte = $entree['resume'] ?? '';
        $secteur = trim(explode(' - ', $entree['titre'], 2)[0]);
        $chiffreAffaires = self::chiffreAffaires($texte);

        return [
            'external_id' => self::identifiant($entree['lien']),
            'url' => $entree['lien'],
            'titre' => mb_substr($entree['titre'], 0, self::TITRE_MAX),
            'secteur_raw' => $secteur === '' ? null : mb_substr($secteur, 0, self::SECTEUR_MAX),
            'commune' => self::commune($texte),
            'departement' => self::departement($entree['lien']),
            'region' => self::region($entree['lien']),
            'ca_min' => $chiffreAffaires,
            'ca_max' => $chiffreAffaires,
            'prix_demande' => self::prix($texte),
            'motif_cession' => self::motif($texte),
            'date_publication' => ($entree['publie_le'] ?? $collecteLe)->toDateString(),
        ];
    }

    /**
     * Le département d'une offre, lu dans son adresse ; null si l'offre n'est classée que par région.
     */
    public static function departement(string $adresse): ?string
    {
        $segment = self::segments($adresse)[5] ?? null;

        return $segment === null ? null : Departement::duTexte($segment);
    }

    /**
     * L'identifiant de l'offre (`PAC264802A`), sinon l'empreinte de son adresse.
     */
    private static function identifiant(string $adresse): string
    {
        return preg_match('#/fiche/([A-Z0-9]+)(?:/|$)#', $adresse, $trouve) === 1 ? $trouve[1] : md5($adresse);
    }

    private static function region(string $adresse): ?string
    {
        $segment = self::segments($adresse)[4] ?? null;

        return $segment === null ? null : ucwords(str_replace('-', ' ', $segment));
    }

    /**
     * @return list<string> `offres`, `fiche`, l'identifiant, le titre, la région, le département, …
     */
    private static function segments(string $adresse): array
    {
        return array_values(array_filter(explode('/', (string) parse_url($adresse, PHP_URL_PATH)), fn (string $segment): bool => $segment !== ''));
    }

    /**
     * « basée à Lyon », « située à Saint-Étienne », « commune : Tournus ».
     */
    private static function commune(string $texte): ?string
    {
        // Mots à majuscule, liés par des espaces ou des tirets ; un article ou une préposition se
        // garde entre deux tirets (`Saint-Étienne-les-Orgues`, `Villeneuve-sur-Lot`) ; une élision
        // garde le mot qui la suit (`L'Isle-Adam`).
        $mot = '\p{Lu}\p{Ll}*(?:[\'’]\p{Lu}?\p{Ll}*)*';
        $nom = "({$mot}(?:(?:\\s+|-(?:(?:les|le|la|lès|de|du|des|sur|sous|en|aux|et)-)*){$mot})*)";

        foreach (["/(?i:bas[eé]e?|situ[eé]e?|localis[eé]e?)\\s+[àa]\\s+{$nom}/u", "/(?i:commune|ville)\\s*:\\s*{$nom}/u"] as $motif) {
            if (preg_match($motif, $texte, $trouve) === 1) {
                return mb_substr($trouve[1], 0, self::COMMUNE_MAX);
            }
        }

        return null;
    }

    /**
     * « CA : 260 000 € », « CA 2024 : 260 k€ », « chiffre d'affaires de 350 000 € ».
     */
    private static function chiffreAffaires(string $texte): ?int
    {
        foreach (['/\bCA\s*(?:\d{4})?\s*:?\s*(\d[\d\s]*)\s*([kK]?)\s*€/u', '/chiffre\s+d.affaires\s+(?:de\s+)?(\d[\d\s]*)\s*([kK]?)\s*€/iu'] as $motif) {
            if (preg_match($motif, $texte, $trouve) === 1) {
                return self::montant($trouve[1], $trouve[2] !== '' ? 1000 : 1);
            }
        }

        return null;
    }

    /**
     * « prix de cession : 90 000 € », « titres à 90 000 € », « cession à 90 000 € ».
     */
    private static function prix(string $texte): ?int
    {
        foreach (['/prix\s+(?:de\s+cession\s*)?:?\s*(\d[\d\s]*)\s*€/iu', '/titres?\s+[àa]\s+(\d[\d\s]*)\s*€/iu', '/cession\s+[àa]\s+(\d[\d\s]*)\s*€/iu'] as $motif) {
            if (preg_match($motif, $texte, $trouve) === 1) {
                return self::montant($trouve[1], 1);
            }
        }

        return null;
    }

    private static function montant(string $chiffres, int $multiple): ?int
    {
        $valeur = (int) preg_replace('/\s/u', '', $chiffres) * $multiple;

        return $valeur > 0 ? $valeur : null;
    }

    private static function motif(string $texte): ?string
    {
        foreach (self::MOTIFS as $expression => $motif) {
            if (preg_match('/(?<!\p{L})'.$expression.'(?!\p{L})/iu', $texte) === 1) {
                return $motif;
            }
        }

        return null;
    }
}
