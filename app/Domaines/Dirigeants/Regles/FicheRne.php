<?php

namespace App\Domaines\Dirigeants\Regles;

/**
 * Ce que dit la fiche d'une entreprise au RNE : ses mandats, son capital et l'opposition à la
 * prospection (ADR-015). La même forme vient de l'API v4 et du stock des formalités (#535).
 */
final readonly class FicheRne
{
    /**
     * @param  list<Mandat>  $mandats  tels que la fiche les liste, doublons compris
     * @param  int  $pouvoirsIgnores  pouvoirs sans nom de personne ni dénomination
     * @param  bool  $oppositionLue  la fiche porte `diffusionCommerciale` : sinon l'absence d'opposition n'est qu'une valeur par défaut
     */
    public function __construct(
        public array $mandats,
        public ?int $capital,
        public ?string $devise,
        public bool $opposition,
        public int $pouvoirsIgnores,
        public bool $oppositionLue,
    ) {}

    /**
     * @param  array<array-key, mixed>  $fiche  la réponse entière : le nœud lu est `formality.content`
     *
     * @throws FicheMalFormee
     */
    public static function depuis(array $fiche): self
    {
        $contenu = data_get($fiche, 'formality.content');

        if (! is_array($contenu) || $contenu === []) {
            throw new FicheMalFormee;
        }

        [$mandats, $ignores] = self::mandats($contenu);
        $capital = self::capital(data_get($contenu, 'personneMorale.identite.description.montantCapital'));
        $devise = data_get($contenu, 'personneMorale.identite.description.deviseCapital');

        return new self(
            mandats: $mandats,
            capital: $capital,
            devise: $capital !== null && is_string($devise) && $devise !== '' ? $devise : null,
            opposition: self::opposition($fiche),
            pouvoirsIgnores: $ignores,
            oppositionLue: self::diffusion($fiche) !== null,
        );
    }

    /**
     * @param  array<array-key, mixed>  $contenu
     * @return array{list<Mandat>, int} les mandats, et le nombre de pouvoirs ignorés
     */
    private static function mandats(array $contenu): array
    {
        $mandats = [];
        $ignores = 0;
        $pouvoirs = data_get($contenu, 'personneMorale.composition.pouvoirs');

        foreach (is_array($pouvoirs) ? $pouvoirs : [] as $pouvoir) {
            $mandat = is_array($pouvoir) ? self::mandatDuPouvoir($pouvoir) : null;

            if ($mandat === null) {
                $ignores++;
            } else {
                $mandats[] = $mandat;
            }
        }

        $entrepreneur = data_get($contenu, 'personnePhysique.identite.entrepreneur.descriptionPersonne');

        if (is_array($entrepreneur)) {
            $nom = self::texte($entrepreneur['nom'] ?? null);

            if ($nom !== null) {
                $mandats[] = Mandat::rne(
                    $nom,
                    self::prenoms($entrepreneur['prenoms'] ?? null),
                    Mandat::PERSONNE_PHYSIQUE,
                    RolesDirigeant::ENTREPRENEUR,
                    null,
                    self::texte($entrepreneur['dateDeNaissance'] ?? null),
                );
            }
        }

        return [$mandats, $ignores];
    }

    /**
     * @param  array<array-key, mixed>  $pouvoir
     */
    private static function mandatDuPouvoir(array $pouvoir): ?Mandat
    {
        $code = self::texte($pouvoir['roleEntreprise'] ?? null);
        $dateEffet = self::texte($pouvoir['dateEffet'] ?? null) ?? self::texte($pouvoir['dateDebut'] ?? null);
        $personne = data_get($pouvoir, 'individu.descriptionPersonne');

        if (is_array($personne)) {
            $nom = self::texte($personne['nom'] ?? null);

            return $nom === null ? null : Mandat::rne(
                $nom,
                self::prenoms($personne['prenoms'] ?? null),
                Mandat::PERSONNE_PHYSIQUE,
                $code,
                $dateEffet,
                self::texte($personne['dateDeNaissance'] ?? null),
            );
        }

        $denomination = self::texte(data_get($pouvoir, 'entreprise.denomination'));

        return $denomination === null ? null : Mandat::rne($denomination, [], Mandat::PERSONNE_MORALE, $code, $dateEffet, null);
    }

    /**
     * @return list<string>
     */
    private static function prenoms(mixed $prenoms): array
    {
        $liste = is_array($prenoms) ? $prenoms : [$prenoms];

        return array_values(array_filter(array_map(self::texte(...), $liste), fn (?string $prenom): bool => $prenom !== null));
    }

    private static function texte(mixed $valeur): ?string
    {
        if (is_int($valeur)) {
            $valeur = (string) $valeur;
        }

        return is_string($valeur) && trim($valeur) !== '' ? trim($valeur) : null;
    }

    /**
     * Un capital à 0 s'écrit vide (ADR-015).
     */
    private static function capital(mixed $montant): ?int
    {
        if (! is_int($montant) && ! is_float($montant) && ! (is_string($montant) && is_numeric($montant))) {
            return null;
        }

        $entier = (int) round((float) $montant);

        return $entier > 0 ? $entier : null;
    }

    /**
     * @param  array<array-key, mixed>  $fiche
     */
    private static function diffusion(array $fiche): mixed
    {
        return data_get($fiche, 'formality.diffusionCommerciale') ?? data_get($fiche, 'formality.content.diffusionCommerciale');
    }

    /**
     * Vrai quand `diffusionCommerciale` vaut `false` : sur la fiche (`formality`), sinon dans son contenu.
     *
     * @param  array<array-key, mixed>  $fiche
     */
    private static function opposition(array $fiche): bool
    {
        $diffusion = self::diffusion($fiche);

        return $diffusion === false || $diffusion === 'false';
    }
}
