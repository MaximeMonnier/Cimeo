<?php

namespace App\Domaines\Procedures\Regles;

use Carbon\CarbonImmutable;
use Dom\Element;
use Dom\HTMLDocument;
use Dom\Text;
use Illuminate\Support\Str;
use UnexpectedValueException;

/**
 * Offre de reprise lue dans une fiche d'Actify (décision 2 de `database/audit/etude-sources-cessions.md`).
 * Ne garde rien de l'étude chargée du dossier ni de ses contacts (nom, téléphone, courriel : données
 * personnelles), ni la rue : seuls le code postal et la commune situent l'entreprise.
 */
final readonly class OffreReprise
{
    private const NON_RENSEIGNE = 'non renseigne';

    public function __construct(
        public string $adresse,
        public string $titre,
        public ?string $reference,
        public ?string $statut,
        public ?CarbonImmutable $publieeLe,
        public ?CarbonImmutable $offresAvantLe,
        public ?string $chiffreAffaires,
        public ?string $effectif,
        public ?string $codePostal,
        public ?string $commune,
    ) {}

    /**
     * @param  string  $adresse  adresse de la fiche, sa clé
     *
     * @throws UnexpectedValueException fiche sans titre : la page n'est pas une fiche lisible
     */
    public static function lire(string $adresse, string $html): self
    {
        $page = HTMLDocument::createFromString($html, LIBXML_NOERROR);
        $titre = self::texte($page->querySelector('.header-single-annonce h1'));

        if ($titre === null) {
            throw new UnexpectedValueException("Fiche Actify sans titre : {$adresse}");
        }

        [$commune, $codePostal] = self::lieu($page->querySelector('.annonce-adresse .adresse p'));

        return new self(
            adresse: $adresse,
            titre: $titre,
            reference: self::texte($page->querySelector('.header-single-annonce h3 small')),
            statut: self::texte($page->querySelector('.status-annonce button')),
            publieeLe: self::date(self::texteQuiCite($page, '.header-single-annonce span', 'Date de publication')),
            offresAvantLe: self::date(self::texteQuiCite($page, '.date-expire span', 'Date limite')),
            chiffreAffaires: self::tranche($page, 'chiffre'),
            effectif: self::tranche($page, 'salaries'),
            codePostal: $codePostal,
            commune: $commune,
        );
    }

    private static function texteQuiCite(HTMLDocument $page, string $selecteur, string $libelle): ?string
    {
        foreach ($page->querySelectorAll($selecteur) as $element) {
            $texte = self::texte($element);

            if ($texte !== null && str_contains($texte, $libelle)) {
                return $texte;
            }
        }

        return null;
    }

    /**
     * Valeur d'une case de l'entreprise (« Chiffre d'affaires », « Nombre de salariés ») ; « Non
     * renseigné » est vide.
     */
    private static function tranche(HTMLDocument $page, string $libelle): ?string
    {
        foreach ($page->querySelectorAll('.top-entreprise .item') as $case) {
            if (str_contains(self::ascii(self::texte($case->querySelector('h3'))), $libelle)) {
                $valeur = self::texte($case->querySelector('h5'));

                return self::ascii($valeur) === self::NON_RENSEIGNE ? null : $valeur;
            }
        }

        return null;
    }

    /**
     * La dernière ligne de l'adresse porte « COMMUNE , 59700 » ; les précédentes, la rue, non gardée.
     *
     * @return array{0: ?string, 1: ?string} commune, code postal
     */
    private static function lieu(?Element $adresse): array
    {
        $lignes = [];

        foreach ($adresse?->childNodes ?? [] as $noeud) {
            $ligne = $noeud instanceof Text ? self::espaces($noeud->textContent) : '';

            if ($ligne !== '') {
                $lignes[] = $ligne;
            }
        }

        if ($lignes === [] || preg_match('/^(.*?)\s*,\s*(\d{5})$/u', end($lignes), $lieu) !== 1) {
            return [null, null];
        }

        return [$lieu[1] === '' ? null : $lieu[1], $lieu[2]];
    }

    private static function date(?string $texte): ?CarbonImmutable
    {
        if ($texte === null || preg_match('#(\d{2}/\d{2}/\d{4})#', $texte, $date) !== 1) {
            return null;
        }

        $lue = CarbonImmutable::createFromFormat('!d/m/Y', $date[1], 'UTC');

        // Un 31/02 déborderait sur mars : une date qui ne se relit pas à l'identique est illisible.
        return $lue !== null && $lue->format('d/m/Y') === $date[1] ? $lue : null;
    }

    private static function texte(?Element $element): ?string
    {
        $texte = $element === null ? '' : self::espaces($element->textContent);

        return $texte === '' ? null : $texte;
    }

    private static function espaces(string $texte): string
    {
        return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $texte));
    }

    private static function ascii(?string $texte): string
    {
        return Str::lower(Str::ascii((string) $texte));
    }
}
