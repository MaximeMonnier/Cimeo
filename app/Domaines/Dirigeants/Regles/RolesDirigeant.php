<?php

namespace App\Domaines\Dirigeants\Regles;

use Illuminate\Support\Str;

/**
 * Fonctions d'un dirigeant : la table de l'ADR-015, recopiée code par code de la feuille
 * `roleEntreprise` du dictionnaire de données de l'INPI, dans l'ordre du fichier. Un code absent
 * de la table reste en code, avec le libellé « Fonction non reconnue » et le type `board`.
 */
final class RolesDirigeant
{
    public const TYPE_DIRECTION = 'executive';

    public const TYPE_CONSEIL = 'board';

    public const LIBELLE_INCONNU = 'Fonction non reconnue';

    /** Code que prend un entrepreneur individuel, fiche sans pouvoir (ADR-015, § Dirigeants). */
    public const ENTREPRENEUR = '101';

    /**
     * @var array<string, array{string, string}> libellé et type, par code
     */
    private const FONCTIONS = [
        '11' => ['Membre', 'board'],
        '13' => ['Contrôleur de gestion', 'officer'],
        '14' => ['Contrôleur des comptes', 'officer'],
        '23' => ['Autre associé majoritaire', 'board'],
        '28' => ['Gérant et associé indéfiniment et solidairement responsable', 'executive'],
        '29' => ['Gérant et associé indéfiniment responsable', 'executive'],
        '30' => ['Gérant', 'executive'],
        '40' => ['Liquidateur', 'legal'],
        '41' => ['Associé unique (qui participe à l’activité EURL)', 'board'],
        '51' => ['Président du conseil d’administration', 'executive'],
        '52' => ['Président du directoire', 'executive'],
        '53' => ['Directeur Général', 'executive'],
        '55' => ['Dirigeant à l’étranger d’une personne morale étrangère', 'executive'],
        '56' => ['Dirigeant en France d’une personne morale étrangère', 'executive'],
        '60' => ['Président du conseil d’administration et directeur général', 'executive'],
        '61' => ['Président du conseil de surveillance', 'board'],
        '63' => ['Membre du directoire', 'executive'],
        '64' => ['Membre du conseil de surveillance', 'board'],
        '65' => ['Administrateur', 'board'],
        '66' => ['Personne ayant le pouvoir d’engager à titre habituel la société', 'executive'],
        '67' => ['Personne ayant le pouvoir d’engager l\'établissement', 'executive'],
        '69' => ['Directeur général unique de SA à directoire', 'executive'],
        '70' => ['Directeur général délégué', 'executive'],
        '71' => ['Commissaire aux comptes titulaire', 'officer'],
        '72' => ['Commissaire aux comptes suppléant', 'officer'],
        '73' => ['Président de SAS', 'executive'],
        '74' => ['Associé indéfiniment et solidairement responsable', 'board'],
        '75' => ['Associé indéfiniment responsable', 'board'],
        '76' => ['Représentant social d’une entreprise personne étrangère sans établissement en France', 'executive'],
        '77' => ['Représentant fiscal d’une entreprise étrangère sans établissement en France', 'officer'],
        '82' => ['Indivisaire', 'board'],
        '86' => ['Exploitant pour le compte de l’indivision', 'executive'],
        '90' => ['Personne physique, exploitant en commun', 'executive'],
        '97' => ['Mandataire ad hoc', 'legal'],
        '98' => ['Administrateur provisoire', 'legal'],
        '99' => ['Autre', 'board'],
        '94' => ['Membre non salarié participant aux travaux', 'board'],
        '95' => ['Associé qui participe à la gestion', 'board'],
        '96' => ['Associé non salarié', 'board'],
        '100' => ['Repreneur', 'board'],
        '101' => ['Entrepreneur', 'executive'],
        '103' => ['Suppléant', 'board'],
        '104' => ['Personne chargée du contrôle', 'officer'],
        '105' => ['Personne décisionnaire désignée', 'executive'],
        '106' => ['Comptable', 'officer'],
        '107' => ['Héritier indivisaire', 'board'],
        '108' => ['Loueur', 'board'],
        '109' => ['Mandataire fiscal', 'officer'],
        '110' => ['Vice-Président', 'board'],
        '111' => ['Vice-Président du Directoire', 'executive'],
        '120' => ['Vice-Président du Conseil d\'Orientation et de Surveillance', 'board'],
        '121' => ['Président du Conseil d\'Orientation et de Surveillance', 'board'],
        '122' => ['Membre du Conseil d\'Orientation et de Surveillance', 'board'],
        '130' => ['Associé unique qui récupère le patrimoine', 'board'],
        '131' => ['Associé commandité', 'board'],
        '132' => ['Associé commanditaire', 'board'],
        '135' => ['Administrateurs représentant les salariés', 'board'],
        '140' => ['Président de l\'EPIC', 'executive'],
        '150' => ['Avocat', 'officer'],
        '231' => ['Gouverneur', 'executive'],
        '232' => ['Premier sous-gouverneur', 'executive'],
        '233' => ['Deuxième sous-gouverneur', 'executive'],
        '234' => ['Conseiller général', 'board'],
        '200' => ['Fiduciaire', 'officer'],
        '201' => ['Dirigeant', 'executive'],
        '202' => ['Représentant de l\'assujetti unique', 'officer'],
        '203' => ['Membre bénéficiant d\'un mandat général d\'administration', 'executive'],
        '204' => ['Personne capable d\'engager l\'entité', 'executive'],
        '205' => ['Président', 'executive'],
        '206' => ['Directeur', 'executive'],
        '209' => ['Secrétaire général', 'board'],
        '210' => ['Membre du conseil syndical', 'board'],
        '211' => ['Président du conseil syndical', 'board'],
        '207' => ['Trésorier', 'board'],
        '208' => ['Secrétaire', 'board'],
        '212' => ['Personne désignée par les statuts', 'executive'],
        '213' => ['Vice-Président du conseil de surveillance', 'board'],
        '215' => ['Personne ayant le pouvoir de représenter l’entité', 'executive'],
        '216' => ['Trésorier adjoint', 'board'],
        '217' => ['Secrétaire adjoint', 'board'],
        '218' => ['Membre de l’organe collégial de contrôle', 'officer'],
        '219' => ['Président de l’organe collégial de contrôle', 'officer'],
        '214' => ['Personne ayant le pouvoir d’engager à titre habituel l’entité', 'executive'],
        '220' => ['Auditeur de durabilité', 'officer'],
    ];

    /** @var array<string, string>|null code, par libellé normalisé : construit à la première recherche */
    private static ?array $codesParLibelle = null;

    public static function estConnu(string $code): bool
    {
        return isset(self::FONCTIONS[$code]);
    }

    public static function libelle(string $code): string
    {
        return self::FONCTIONS[$code][0] ?? self::LIBELLE_INCONNU;
    }

    /**
     * La fonction à afficher sous le nom d'un dirigeant, ou null quand elle n'apprendrait rien :
     * `company_officers.role` porte un libellé, sauf sur un mandat de l'ancien code, qui y laissait
     * le code du RNE. Un code de la table rend son libellé ; un code inconnu est masqué, un « 999 »
     * nu sous un nom n'informant pas.
     */
    public static function affichee(?string $role): ?string
    {
        $role = trim((string) $role);

        if ($role === '') {
            return null;
        }

        if (! ctype_digit($role)) {
            return $role;
        }

        return self::estConnu($role) ? self::libelle($role) : null;
    }

    public static function type(string $code): string
    {
        return self::FONCTIONS[$code][1] ?? self::TYPE_CONSEIL;
    }

    /**
     * Le code dont le libellé égale `$qualite`, sans casse, accents ni différence entre les
     * apostrophes droite et typographique ; null sans égal. Le premier de la table l'emporte si
     * deux libellés se confondent.
     */
    public static function codeDuLibelle(string $qualite): ?string
    {
        if (self::$codesParLibelle === null) {
            self::$codesParLibelle = [];

            foreach (self::FONCTIONS as $code => [$libelle]) {
                self::$codesParLibelle[self::normaliser($libelle)] ??= $code;
            }
        }

        return self::$codesParLibelle[self::normaliser($qualite)] ?? null;
    }

    private static function normaliser(string $texte): string
    {
        $droit = str_replace(['’', '‘', '`', '´'], '\'', $texte);

        return trim((string) preg_replace('/\s+/u', ' ', Str::lower(Str::ascii($droit))));
    }
}
