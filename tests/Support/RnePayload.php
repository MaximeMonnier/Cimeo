<?php

namespace Tests\Support;

/**
 * Fiche d'une entreprise au RNE, à la forme de l'API v4 (`GET /companies/{siren}`) et du stock des
 * formalités : le contenu sous `formality.content`, les pouvoirs sous
 * `personneMorale.composition.pouvoirs`. Valeurs inventées.
 */
final class RnePayload
{
    public const SIREN = '552100554';

    /**
     * @param  list<array<string, mixed>>  $pouvoirs
     * @param  array<string, mixed>  $description  `montantCapital` et `deviseCapital`
     * @param  array<string, mixed>  $formality  champs de `formality` hors `content`
     * @return array<string, mixed>
     */
    public static function fiche(array $pouvoirs = [], array $description = [], array $formality = []): array
    {
        return [
            'siren' => self::SIREN,
            'formality' => $formality + [
                'siren' => self::SIREN,
                'diffusionCommerciale' => true,
                'content' => [
                    'personneMorale' => [
                        'identite' => ['description' => $description + ['montantCapital' => 10000, 'deviseCapital' => 'EUR']],
                        'composition' => ['pouvoirs' => $pouvoirs],
                    ],
                ],
            ],
        ];
    }

    /**
     * @param  list<string>  $prenoms
     * @param  array<string, mixed>  $champs  champs du pouvoir (`dateEffet`, `dateDebut`…)
     * @return array<string, mixed>
     */
    public static function pouvoir(string $nom, array $prenoms, string $code, ?string $naissance = '1965-04', array $champs = []): array
    {
        return $champs + [
            'roleEntreprise' => $code,
            'individu' => ['descriptionPersonne' => [
                'nom' => $nom,
                'prenoms' => $prenoms,
                'dateDeNaissance' => $naissance,
            ]],
        ];
    }

    /**
     * @param  array<string, mixed>  $champs
     * @return array<string, mixed>
     */
    public static function pouvoirSociete(string $denomination, string $code, array $champs = []): array
    {
        return $champs + [
            'roleEntreprise' => $code,
            'entreprise' => ['siren' => '732829320', 'denomination' => $denomination],
        ];
    }

    /**
     * Fiche d'un entrepreneur individuel : `personnePhysique`, sans pouvoir.
     *
     * @param  list<string>  $prenoms
     * @return array<string, mixed>
     */
    public static function entrepreneur(string $nom, array $prenoms, ?string $naissance = '1960-11'): array
    {
        return [
            'siren' => self::SIREN,
            'formality' => [
                'siren' => self::SIREN,
                'content' => ['personnePhysique' => ['identite' => ['entrepreneur' => ['descriptionPersonne' => [
                    'nom' => $nom,
                    'prenoms' => $prenoms,
                    'dateDeNaissance' => $naissance,
                ]]]]],
            ],
        ];
    }
}
