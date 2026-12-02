<?php

namespace App\Domaines\Procedures\Regles;

/**
 * Ce qu'une annonce du BODACC dit, avant toute écriture (ADR-012).
 */
final class LectureAnnonce
{
    private const CHAMPS_DU_CONTENU = ['typeavis_lib', 'familleavis_lib', 'jugement', 'listepersonnes'];

    private const LONGUEUR_TEXT_OCTETS = 65535;

    private const CLES_GARDEES_AU_REGISTRE = [
        'id',
        'numeroannonce',
        'modificationsgenerales',
        'commercant',
        'denomination',
        'nomprenom',
        'acte',
        'listepersonnes',
        'listeprecedentproprietaire',
        'typeavis',
        'typeavis_lib',
        'familleavis_lib',
        'registre',
        'listeetablissements',
        'activiteprincipaleetablissement',
    ];

    private const PRIX_PLAFOND = 500_000_000;

    /**
     * @param  array<string, mixed>  $champs
     * @return string|null les neuf premiers caractères de la première valeur du registre, espaces retirés ; null : personne non inscrite
     */
    public static function siren(array $champs): ?string
    {
        $registre = $champs['registre'] ?? null;

        if (! is_string($registre)) {
            return null;
        }

        $premiereValeur = explode(',', $registre)[0];
        $chiffres = (string) preg_replace('/\s+/', '', $premiereValeur);

        return $chiffres === '' ? null : substr($chiffres, 0, 9);
    }

    /**
     * @param  array<string, mixed>  $champs
     * @return array<string, mixed> colonnes de `bodacc_announcements`, hors `siren`, `company_id` et `category`
     */
    public static function procedure(array $champs): array
    {
        $type = self::texte($champs, 'typeavis') ?? 'Inconnu';
        $parution = self::texte($champs, 'dateparution');
        $contenu = self::contenu($champs);
        $jugement = self::objet($champs, 'jugement');

        return [
            'external_id' => md5($type.($parution ?? 'N/A').$contenu),
            'title' => self::coupe($type, 1000),
            'content' => self::enOctets($contenu),
            'date' => $parution,
            'announcement_type' => self::coupe($type, 255),
            'journal' => self::coupe(self::texte($champs, 'parution'), 255),
            'is_collective_procedure' => true,
            'annonce_id' => self::coupe(self::texte($champs, 'id'), 20),
            'numero_annonce' => self::coupe(self::texte($champs, 'numeroannonce'), 20),
            'famille_avis' => self::coupe(self::texte($champs, 'familleavis'), 20),
            'tribunal' => self::coupe(self::texte($champs, 'tribunal'), 255),
            'nature_jugement' => self::coupe(self::texte($jugement, 'nature'), 255),
            'date_jugement' => self::dateIso(self::texte($jugement, 'date')),
            'complement_jugement' => self::enOctets(self::texte($jugement, 'complementJugement')),
        ];
    }

    /**
     * @param  array<string, mixed>  $champs
     * @return array<string, mixed> colonnes BODACC de `bodacc_scan` ; `siren` et `raison_sociale` peuvent être nuls
     */
    public static function registre(array $champs): array
    {
        $famille = self::texte($champs, 'familleavis');
        $parution = self::texte($champs, 'dateparution');
        $annee = substr((string) $parution, 0, 4);

        return [
            'siren' => self::siren($champs),
            'type_annonce' => $famille === 'vente' ? 'cession_fonds' : $famille,
            'annonce_id' => self::coupe(self::texte($champs, 'id'), 20),
            'numero_annonce' => self::coupe(self::texte($champs, 'numeroannonce'), 50),
            'sous_type' => self::coupe(self::texte($champs, 'typeavis'), 100),
            'date_publication' => $parution,
            'tribunal' => self::coupe(self::texte($champs, 'tribunal'), 150),
            'raison_sociale' => self::nom($champs),
            'adresse_siege' => self::coupe(self::adresse($champs), 500),
            'code_postal' => self::codePostal($champs),
            'scan_year' => (int) $annee,
            'source' => "bodacc_{$annee}",
            'bodacc_raw' => ['fields' => array_intersect_key($champs, array_flip(self::CLES_GARDEES_AU_REGISTRE))],
        ] + ($famille === 'vente' ? self::vente($champs) : []);
    }

    /**
     * Le complément porte le numéro du dossier au greffe : « N° RG : 25/00014 », « RG 25/00972 »,
     * « RG n° 658/18 », « RG N° 658/18 », « R.G. 25/00014 », « RG : n° 25/1 », en toute casse.
     */
    public static function numeroRg(?string $complement): ?string
    {
        return $complement !== null && preg_match('/\bR\.?G\b\.?\s*:?\s*(?:n\s*[°o]\.?\s*)?:?\s*(\d+\/\d+)/iu', $complement, $trouve) === 1 ? $trouve[1] : null;
    }

    /**
     * @param  array<string, mixed>  $champs
     */
    private static function nom(array $champs): ?string
    {
        $personne = self::premierePersonne($champs);
        $nomEtPrenom = (self::texte($personne, 'nom') ?? self::texte($personne, 'nomUsage') ?? '').' '.(self::texte($personne, 'prenom') ?? '');

        foreach ([self::texte($personne, 'denomination'), $nomEtPrenom, self::texte($champs, 'commercant')] as $nom) {
            if ($nom !== null && trim($nom) !== '') {
                return self::coupe(trim($nom), 255);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $champs
     */
    private static function adresse(array $champs): ?string
    {
        $morceaux = array_filter(array_map(
            fn (string $cle): ?string => self::texte($champs, $cle),
            ['numerovoie', 'typevoie', 'nomvoie', 'cp', 'ville'],
        ));

        return $morceaux !== [] ? implode(' ', $morceaux) : self::texte($champs, 'adresseSiegeSocial');
    }

    /**
     * @param  array<string, mixed>  $champs
     */
    private static function codePostal(array $champs): ?string
    {
        $cp = self::texte($champs, 'cp');

        if (! empty($cp)) {
            return substr((string) preg_replace('/\D/', '', $cp), 0, 5) ?: null;
        }

        $adresse = self::texte($champs, 'adresseSiegeSocial') ?? self::texte($champs, 'ville') ?? '';

        return preg_match('/\b(\d{5})\b/', $adresse, $trouve) === 1 ? $trouve[1] : null;
    }

    /**
     * @param  array<string, mixed>  $champs
     * @return array{prix_cession: int|null, siren_acheteur: string|null, nom_acheteur: string|null, categorie_vente: string|null}
     */
    private static function vente(array $champs): array
    {
        $acheteur = self::premierePersonne($champs);
        $sirenAcheteur = self::sirenAcheteur($acheteur);
        $categorie = self::objet($champs, 'acte')['vente']['categorieVente'] ?? null;

        return [
            'prix_cession' => self::prixCession($champs),
            'siren_acheteur' => $sirenAcheteur,
            'nom_acheteur' => $sirenAcheteur === null ? null : self::nomAcheteur($acheteur),
            'categorie_vente' => is_string($categorie) && $categorie !== '' ? self::coupe($categorie, 150) : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $champs
     */
    private static function prixCession(array $champs): ?int
    {
        $etablissement = self::objet($champs, 'listeetablissements')['etablissement'] ?? null;

        if (! is_array($etablissement)) {
            return null;
        }

        $origines = isset($etablissement['origineFonds']) ? [$etablissement['origineFonds']] : array_column($etablissement, 'origineFonds');

        foreach ($origines as $origine) {
            if (is_string($origine) && preg_match('/([\d][\d\s]*(?:[,\.]\d+)?)\s*(?:euro|EUR|€)/i', $origine, $trouve) === 1) {
                $prix = (int) round((float) str_replace(',', '.', (string) preg_replace('/\s/', '', $trouve[1])));

                if ($prix > 0 && $prix < self::PRIX_PLAFOND) {
                    return $prix;
                }
            }
        }

        return null;
    }

    /**
     * Le SIREN immatriculé de la première personne d'une liste de l'annonce (`listepersonnes`,
     * `listeprecedentproprietaire`).
     *
     * @param  array<string, mixed>  $champs
     */
    public static function sirenDeLaPremierePersonne(array $champs, string $liste): ?string
    {
        return self::sirenAcheteur(self::premierePersonne($champs, $liste));
    }

    /**
     * @return string|null neuf chiffres, espaces retirés ; null pour toute autre valeur
     */
    public static function sirenDeNeufChiffres(mixed $valeur): ?string
    {
        $siren = is_string($valeur) ? (string) preg_replace('/\s+/', '', $valeur) : '';

        return preg_match('/^\d{9}$/', $siren) === 1 ? $siren : null;
    }

    /**
     * @param  array<string, mixed>  $acheteur
     */
    private static function sirenAcheteur(array $acheteur): ?string
    {
        return self::sirenDeNeufChiffres($acheteur['numeroImmatriculation']['numeroIdentification'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $acheteur
     */
    private static function nomAcheteur(array $acheteur): ?string
    {
        $nom = self::texte($acheteur, 'denomination')
            ?? trim((self::texte($acheteur, 'prenom') ?? '').' '.(self::texte($acheteur, 'nom') ?? ''));

        return $nom === '' ? null : self::coupe($nom, 255);
    }

    /**
     * @param  array<string, mixed>  $champs
     * @return array<string, mixed> la première personne de la liste ; vide : aucune
     */
    private static function premierePersonne(array $champs, string $liste = 'listepersonnes'): array
    {
        $personne = self::objet($champs, $liste)['personne'] ?? null;
        $premiere = is_array($personne) ? ($personne[0] ?? $personne) : null;

        return is_array($premiere) ? $premiere : [];
    }

    /**
     * @param  array<string, mixed>  $champs
     */
    private static function contenu(array $champs): ?string
    {
        $morceaux = [];

        foreach (self::CHAMPS_DU_CONTENU as $champ) {
            if (isset($champs[$champ])) {
                $morceaux[] = $champs[$champ];
            }
        }

        return $morceaux === [] ? null : implode(' | ', $morceaux);
    }

    /**
     * @param  array<string, mixed>  $champs
     * @return array<string, mixed> le champ, chaîne JSON dans le JSON ou déjà décodé ; vide s'il manque ou ne se décode pas
     */
    private static function objet(array $champs, string $cle): array
    {
        $valeur = $champs[$cle] ?? null;
        $objet = is_string($valeur) ? json_decode($valeur, true) : $valeur;

        return is_array($objet) ? $objet : [];
    }

    /**
     * @param  array<string, mixed>  $champs
     */
    private static function texte(array $champs, string $cle): ?string
    {
        $valeur = $champs[$cle] ?? null;

        return is_string($valeur) || is_int($valeur) ? (string) $valeur : null;
    }

    private static function coupe(?string $texte, int $longueur): ?string
    {
        return $texte === null ? null : mb_substr($texte, 0, $longueur);
    }

    private static function enOctets(?string $texte): ?string
    {
        return $texte === null ? null : mb_strcut($texte, 0, self::LONGUEUR_TEXT_OCTETS, 'UTF-8');
    }

    /**
     * Le BODACC écrit parfois la date en toutes lettres (« 1er juin 2016 ») : elle reste vide.
     */
    private static function dateIso(?string $date): ?string
    {
        return $date !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 && checkdate(
            (int) substr($date, 5, 2),
            (int) substr($date, 8, 2),
            (int) substr($date, 0, 4),
        ) ? $date : null;
    }
}
