<?php

namespace App\Domaines\Dirigeants\Regles;

use App\Support\AgeDirigeant;

/**
 * Un mandat lu dans une source (fiche du RNE, Recherche d'entreprises), prêt à s'écrire : fonction
 * résolue par la table de l'ADR-015, date de naissance au mois, vide si l'âge est implausible.
 */
final readonly class Mandat
{
    public const PERSONNE_PHYSIQUE = 'pp';

    public const PERSONNE_MORALE = 'pm';

    /**
     * @param  string  $nom  prénoms puis nom, ou dénomination d'une personne morale
     * @param  string|null  $codeRole  vide : mandat sans code, reconnu par `role`
     * @param  string|null  $dateEffet  `AAAA-MM-JJ`
     * @param  string|null  $naissance  `AAAA-MM-01`
     */
    public function __construct(
        public string $nom,
        public string $personneCle,
        public string $type,
        public ?string $codeRole,
        public string $role,
        public string $typeRole,
        public ?string $dateEffet,
        public ?string $naissance,
    ) {}

    /**
     * Mandat d'une fiche du RNE : la fonction vient du code.
     *
     * @param  list<string>  $prenoms
     */
    public static function rne(
        string $nom,
        array $prenoms,
        string $type,
        ?string $codeRole,
        ?string $dateEffet,
        ?string $dateDeNaissance,
    ): self {
        $naissance = self::naissancePlausible($dateDeNaissance);
        $codeRole = $codeRole === '' ? null : $codeRole;

        return new self(
            nom: self::nomComplet($nom, $prenoms),
            personneCle: PersonneCle::depuis($nom, $prenoms, $naissance),
            type: $type,
            codeRole: $codeRole,
            role: RolesDirigeant::libelle((string) $codeRole),
            typeRole: RolesDirigeant::type((string) $codeRole),
            dateEffet: self::jour($dateEffet),
            naissance: $naissance,
        );
    }

    /**
     * Mandat de la Recherche d'entreprises : le code est celui dont le libellé égale la qualité ;
     * sans égal, le code est vide, `role` est la qualité et le type `board` (ADR-015, § Complément).
     *
     * @param  list<string>  $prenoms
     */
    public static function complement(
        string $nom,
        array $prenoms,
        string $qualite,
        ?string $dateDeNaissance,
        string $type = self::PERSONNE_PHYSIQUE,
    ): self {
        $naissance = self::naissancePlausible($dateDeNaissance);
        $code = RolesDirigeant::codeDuLibelle($qualite);

        return new self(
            nom: self::nomComplet($nom, $prenoms),
            personneCle: PersonneCle::depuis($nom, $prenoms, $naissance),
            type: $type,
            codeRole: $code,
            role: $code === null ? $qualite : RolesDirigeant::libelle($code),
            typeRole: $code === null ? RolesDirigeant::TYPE_CONSEIL : RolesDirigeant::type($code),
            dateEffet: null,
            naissance: $naissance,
        );
    }

    /**
     * Ce qui reconnaît un mandat d'une lecture à l'autre : la personne, avec le code de la
     * fonction ou, sans code, son libellé (ADR-015).
     */
    public function cle(): string
    {
        return self::cleDe($this->personneCle, $this->codeRole, $this->role);
    }

    /**
     * La clé d'un mandat déjà écrit, de la même forme que celle d'un mandat lu.
     */
    public static function cleDe(?string $personneCle, ?string $codeRole, ?string $role): string
    {
        return $personneCle.'#'.($codeRole ?? 'libelle:'.$role);
    }

    /**
     * @param  list<string>  $prenoms
     */
    private static function nomComplet(string $nom, array $prenoms): string
    {
        return trim(implode(' ', [...$prenoms, $nom]));
    }

    /**
     * @return string|null `AAAA-MM-01` ; null si la date est illisible ou donne un âge implausible
     */
    private static function naissancePlausible(?string $date): ?string
    {
        if ($date === null || preg_match('/^(\d{4})-(0[1-9]|1[0-2])/', $date, $lu) !== 1) {
            return null;
        }

        return AgeDirigeant::fromBirthDate("{$lu[1]}-{$lu[2]}") === null ? null : "{$lu[1]}-{$lu[2]}-01";
    }

    private static function jour(?string $date): ?string
    {
        if ($date === null || preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $date, $lu) !== 1 || ! checkdate((int) $lu[2], (int) $lu[3], (int) $lu[1])) {
            return null;
        }

        return "{$lu[1]}-{$lu[2]}-{$lu[3]}";
    }
}
