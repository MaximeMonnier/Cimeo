<?php

namespace App\Domaines\Commun\AppelsExternes\Actify;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Porte;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use SimpleXMLElement;
use Throwable;

/**
 * Lit Actify par la porte (ADR-011) : les fiches d'entreprise listées par les plans de site, avec
 * leur date de dernière modification, puis la page d'une fiche. Aucun PDF n'est lu : `robots.txt`
 * les interdit.
 */
final class LireActify
{
    private const SERVICE = 'actify';

    private const INDEX = '/sitemap_index.xml';

    /** Plans de site des fiches d'entreprise, seuls lus : les autres listent les pages du site. */
    private const PLAN_DES_FICHES = '#^https://actify\.fr/entreprises-sitemap\d*\.xml$#';

    private const TYPES_XML = ['text/xml', 'application/xml'];

    private function __construct(
        private readonly Porte $porte,
        private readonly ActifyConnecteur $connecteur,
    ) {}

    /**
     * @return array<string, CarbonImmutable> date de dernière modification, par adresse de fiche
     *
     * @throws EchecAppelExterne
     * @throws LectureActifyIncomplete
     */
    public static function fiches(Porte $porte): array
    {
        return (new self($porte, new ActifyConnecteur))->lireLesPlans();
    }

    /**
     * @return string|null le HTML de la fiche ; null : fiche retirée depuis le plan de site
     *
     * @throws EchecAppelExterne
     */
    public static function fiche(Porte $porte, string $adresse): ?string
    {
        return (new self($porte, new ActifyConnecteur))->lire(self::chemin($adresse), ['text/html']);
    }

    /**
     * @return array<string, CarbonImmutable>
     *
     * @throws EchecAppelExterne
     * @throws LectureActifyIncomplete
     */
    private function lireLesPlans(): array
    {
        $plans = array_values(array_filter(
            array_keys($this->entrees(self::INDEX, 'sitemap')),
            fn (string $adresse): bool => preg_match(self::PLAN_DES_FICHES, $adresse) === 1,
        ));

        if ($plans === []) {
            throw new LectureActifyIncomplete('aucun plan de site des fiches dans '.self::INDEX);
        }

        $fiches = [];

        foreach ($plans as $plan) {
            $fiches += array_filter(
                $this->entrees(self::chemin($plan), 'url'),
                fn (string $adresse): bool => str_starts_with($adresse, ActifyConnecteur::BASE.'/'),
                ARRAY_FILTER_USE_KEY,
            );
        }

        return $fiches;
    }

    /**
     * @return array<string, CarbonImmutable> `lastmod` par `loc`
     *
     * @throws EchecAppelExterne
     * @throws LectureActifyIncomplete
     */
    private function entrees(string $chemin, string $element): array
    {
        $xml = $this->lire($chemin, self::TYPES_XML);
        $document = $xml === null ? false : simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        if ($document === false) {
            throw new LectureActifyIncomplete("plan de site absent ou illisible : {$chemin}");
        }

        $entrees = [];

        foreach ($document->{$element} as $entree) {
            $adresse = trim((string) $entree->loc);
            $modifiee = trim((string) $entree->lastmod);

            try {
                // Une date vide se lirait « maintenant » : la fiche serait relue à chaque passage.
                $entrees[$adresse] = $modifiee === '' ? throw new InvalidArgumentException('vide') : CarbonImmutable::parse($modifiee)->utc();
            } catch (Throwable $erreur) {
                throw new LectureActifyIncomplete("date de modification illisible pour {$adresse} dans {$chemin}", 0, $erreur);
            }
        }

        return $entrees;
    }

    /**
     * @param  non-empty-list<string>  $types
     *
     * @throws EchecAppelExterne
     */
    private function lire(string $chemin, array $types): ?string
    {
        return $this->porte->lireTexte(self::SERVICE, $this->connecteur, new LirePageActify($chemin), $types);
    }

    private static function chemin(string $adresse): string
    {
        return (string) parse_url($adresse, PHP_URL_PATH);
    }
}
