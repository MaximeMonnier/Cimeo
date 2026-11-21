<?php

namespace App\Domaines\Identite\Ecriture;

use App\Domaines\Identite\Regles\FormesJuridiques;
use App\Domaines\Identite\Regles\IdentiteSirene;
use App\Domaines\Identite\Regles\ValeurDiffusee;
use App\Models\SireneEntreprise;
use App\Models\SireneSiege;
use App\Models\SireneUniteStage;
use App\Services\NafService;
use App\Support\TrancheEffectif;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Seule écriture du stock des entreprises actives et de ses tables de transit (ADR-013) : sièges
 * et unités gardées chargés en transit, table jumelle remplie d'une seule insertion côté serveur,
 * puis échangée avec `sirene_entreprises`. Rien ne touche le stock avant l'échange.
 */
final class StockEntreprisesActives
{
    public const COLONNES_ETABLISSEMENT = [
        'siren', 'siret', 'etablissementSiege', 'complementAdresseEtablissement', 'numeroVoieEtablissement',
        'indiceRepetitionEtablissement', 'typeVoieEtablissement', 'libelleVoieEtablissement',
        'codePostalEtablissement', 'libelleCommuneEtablissement', 'codeCommuneEtablissement',
        'enseigne1Etablissement', 'caractereEmployeurEtablissement',
    ];

    public const COLONNES_UNITE_LEGALE = [
        'siren', 'etatAdministratifUniteLegale', 'statutDiffusionUniteLegale', 'categorieJuridiqueUniteLegale',
        'denominationUniteLegale', 'prenomUsuelUniteLegale', 'nomUsageUniteLegale', 'nomUniteLegale',
        'sigleUniteLegale', 'activitePrincipaleUniteLegale', 'nomenclatureActivitePrincipaleUniteLegale',
        'dateCreationUniteLegale', 'trancheEffectifsUniteLegale', 'anneeEffectifsUniteLegale',
        'categorieEntreprise', 'caractereEmployeurUniteLegale', 'economieSocialeSolidaireUniteLegale',
        'societeMissionUniteLegale', 'nicSiegeUniteLegale', 'dateDernierTraitementUniteLegale',
    ];

    private const LOT = 1000;

    /** Premier caractère des catégories juridiques gardées : entrepreneurs, sociétés, sociétés civiles. */
    private const CATEGORIES_GARDEES = ['1', '5', '6'];

    private const DIFFUSIONS_GARDEES = ['O', 'P'];

    private const NOMENCLATURE_FAMILLES = 'NAFRev2';

    /** Colonnes de la table jumelle, dans l'ordre du `SELECT` de `remplirJumelle()`. */
    private const COLONNES_STOCK = [
        'siren', 'raison_sociale', 'sigle', 'categorie_juridique', 'forme_juridique', 'code_naf', 'code_naf_25',
        'famille', 'date_creation', 'tranche_effectif', 'effectif_approx', 'annee_effectif', 'categorie_entreprise',
        'economie_sociale', 'societe_mission', 'nic_siege', 'date_derniere_maj',
        'siret', 'adresse', 'code_postal', 'ville', 'code_commune', 'departement', 'enseigne',
        'est_employeur', 'imported_at',
    ];

    /** @var array<string, string> famille par code NAF : quelques centaines de codes pour des millions de lignes */
    private array $familles = [];

    /** @var array<string, string|null> libellé par catégorie juridique, mémorisé comme les familles */
    private array $formes = [];

    public function __construct(private readonly NafService $naf) {}

    /** Vide la table jumelle et les tables de transit. */
    public function vider(): void
    {
        SireneEntreprise::chargement()->truncate();
        SireneSiege::query()->truncate();
        SireneUniteStage::query()->truncate();
    }

    /**
     * @param  iterable<array<string, string>>  $lignes  lignes de `StockEtablissement`
     * @return int sièges écrits
     */
    public function chargerSieges(iterable $lignes, CarbonInterface $le): int
    {
        return $this->parLots($lignes, fn (array $ligne): ?array => $this->siege($ligne, $le), function (array $lot): void {
            SireneSiege::query()->upsert($lot, ['siren']);
        });
    }

    /**
     * @param  iterable<array<string, string>>  $lignes  lignes de `StockUniteLegale`
     * @return int unités gardées écrites
     */
    public function chargerUnites(iterable $lignes, CarbonInterface $le): int
    {
        return $this->parLots($lignes, fn (array $ligne): ?array => $this->unite($ligne, $le), function (array $lot): void {
            SireneUniteStage::query()->upsert($lot, ['siren']);
        });
    }

    /**
     * Une seule insertion côté serveur : chaque unité gardée, jointe à gauche à son siège.
     *
     * @param  string  $mois  date du fichier, `AAAA-MM-01`
     */
    public function remplirJumelle(string $mois): void
    {
        $selection = SireneUniteStage::query()
            ->from('sirene_unites_stage as u')
            ->leftJoin('sirene_sieges as s', 's.siren', '=', 'u.siren')
            ->select([
                'u.siren', 'u.raison_sociale', 'u.sigle', 'u.categorie_juridique', 'u.forme_juridique', 'u.code_naf',
                'u.code_naf_25', 'u.famille', 'u.date_creation', 'u.tranche_effectif', 'u.effectif_approx',
                'u.annee_effectif', 'u.categorie_entreprise', 'u.economie_sociale', 'u.societe_mission',
                'u.nic_siege', 'u.date_derniere_maj',
                's.siret', 's.adresse', 's.code_postal', 's.ville', 's.code_commune', 's.departement', 's.enseigne',
            ])
            // Expressions calculées du `SELECT` d'une insertion côté serveur : Eloquent n'a pas d'autre forme.
            ->selectRaw('CASE WHEN u.est_employeur = TRUE OR s.employeur = TRUE THEN TRUE ELSE FALSE END')
            ->selectRaw('?', [$mois.' 00:00:00'])
            ->toBase();

        SireneEntreprise::chargement()->insertUsing(self::COLONNES_STOCK, $selection);
    }

    /**
     * Trois renommages : la jumelle devient le stock, l'ancien stock devient la jumelle, vidée
     * ensuite avec les tables de transit. Une jumelle vide est refusée : le stock reste.
     *
     * @throws RuntimeException jumelle vide
     */
    public function echanger(): void
    {
        if (! SireneEntreprise::chargement()->exists()) {
            throw new RuntimeException('Table jumelle vide : échange refusé, stock précédent gardé');
        }

        Schema::rename(self::stock(), self::ancien());
        Schema::rename(SireneEntreprise::TABLE_CHARGEMENT, self::stock());
        Schema::rename(self::ancien(), SireneEntreprise::TABLE_CHARGEMENT);

        $this->vider();
    }

    /**
     * Finit un échange coupé entre deux renommages : la jumelle, remplie en entier avant le
     * premier, devient le stock s'il manque, et l'ancien stock redevient la jumelle.
     */
    public function reprendreEchange(): void
    {
        if (! Schema::hasTable(self::ancien())) {
            return;
        }

        if (! Schema::hasTable(self::stock())) {
            Schema::rename(SireneEntreprise::TABLE_CHARGEMENT, self::stock());
        }

        Schema::rename(self::ancien(), SireneEntreprise::TABLE_CHARGEMENT);
    }

    private static function stock(): string
    {
        return (new SireneEntreprise)->getTable();
    }

    private static function ancien(): string
    {
        return self::stock().'_ancien';
    }

    /**
     * @param  iterable<array<string, string>>  $lignes
     * @param  callable(array<string, string>): (array<string, mixed>|null)  $colonnes
     * @param  callable(list<array<string, mixed>>): void  $ecrire
     */
    private function parLots(iterable $lignes, callable $colonnes, callable $ecrire): int
    {
        $lot = [];
        $ecrites = 0;

        foreach ($lignes as $ligne) {
            $valeurs = $colonnes($ligne);

            if ($valeurs === null) {
                continue;
            }

            $lot[] = $valeurs;

            if (count($lot) === self::LOT) {
                $ecrire($lot);
                $ecrites += count($lot);
                $lot = [];
            }
        }

        if ($lot !== []) {
            $ecrire($lot);
            $ecrites += count($lot);
        }

        return $ecrites;
    }

    /**
     * @param  array<string, string>  $ligne
     * @return array<string, mixed>|null null : établissement qui n'est pas un siège
     */
    private function siege(array $ligne, CarbonInterface $le): ?array
    {
        $siren = ValeurDiffusee::lire($ligne['siren']);

        if ($ligne['etablissementSiege'] !== 'true' || $siren === null) {
            return null;
        }

        $identite = IdentiteSirene::colonnes($ligne, $le);

        return [
            'siren' => $siren,
            'siret' => self::texte(ValeurDiffusee::lire($ligne['siret']), 14),
            'adresse' => self::texte($identite['address'], 200),
            'code_postal' => self::texte($identite['postal_code'], 10),
            'ville' => self::texte($identite['city'], 120),
            'code_commune' => self::texte($identite['code_commune'], 5),
            'departement' => $identite['departement'],
            'enseigne' => self::texte(ValeurDiffusee::lire($ligne['enseigne1Etablissement']), 150),
            'employeur' => $ligne['caractereEmployeurEtablissement'] === 'O',
        ];
    }

    /**
     * @param  array<string, string>  $ligne
     * @return array<string, mixed>|null null : unité écartée du stock
     */
    private function unite(array $ligne, CarbonInterface $le): ?array
    {
        $siren = ValeurDiffusee::lire($ligne['siren']);
        $categorie = ValeurDiffusee::lire($ligne['categorieJuridiqueUniteLegale']);

        if ($siren === null
            || $ligne['etatAdministratifUniteLegale'] !== 'A'
            || ! in_array($ligne['statutDiffusionUniteLegale'], self::DIFFUSIONS_GARDEES, true)
            || ! in_array(substr((string) $categorie, 0, 1), self::CATEGORIES_GARDEES, true)) {
            return null;
        }

        $identite = IdentiteSirene::colonnes($ligne, $le);
        $tranche = ValeurDiffusee::lire($ligne['trancheEffectifsUniteLegale']);
        $effectif = TrancheEffectif::approxHeadcount($tranche);
        $annee = ValeurDiffusee::lire($ligne['anneeEffectifsUniteLegale']);

        return [
            'siren' => $siren,
            'raison_sociale' => self::texte($identite['name'], 200),
            'sigle' => self::texte(ValeurDiffusee::lire($ligne['sigleUniteLegale']), 60),
            'categorie_juridique' => self::texte($categorie, 4),
            'forme_juridique' => self::texte($this->forme((string) $categorie), 120),
            'code_naf' => self::texte($identite['naf_code'], 8),
            'code_naf_25' => self::texte($this->naf->toCanonical(ValeurDiffusee::lire($ligne['activitePrincipaleNAF25UniteLegale'] ?? null)), 8),
            'famille' => $this->famille($identite['naf_code'], $identite['naf_nomenclature']),
            'date_creation' => $identite['creation_date'],
            'tranche_effectif' => self::texte($tranche, 2),
            'effectif_approx' => $effectif,
            'annee_effectif' => $annee !== null && preg_match('/^\d{4}$/', $annee) === 1 ? (int) $annee : null,
            'categorie_entreprise' => self::texte($identite['category'], 3),
            // Une tranche salariée (`01` à `53`) a seule un effectif approché non nul.
            'est_employeur' => $ligne['caractereEmployeurUniteLegale'] === 'O' || $effectif > 0,
            'economie_sociale' => $ligne['economieSocialeSolidaireUniteLegale'] === 'O',
            'societe_mission' => $ligne['societeMissionUniteLegale'] === 'O',
            'nic_siege' => self::texte(ValeurDiffusee::lire($ligne['nicSiegeUniteLegale']), 5),
            // `2024-03-22T14:26:51.000` : le jour seul.
            'date_derniere_maj' => IdentiteSirene::date(substr($ligne['dateDernierTraitementUniteLegale'], 0, 10)),
        ];
    }

    private function forme(string $categorie): ?string
    {
        if (! array_key_exists($categorie, $this->formes)) {
            $this->formes[$categorie] = FormesJuridiques::libelle($categorie);
        }

        return $this->formes[$categorie];
    }

    private function famille(?string $naf, ?string $nomenclature): ?string
    {
        if ($naf === null || $nomenclature !== self::NOMENCLATURE_FAMILLES) {
            return null;
        }

        return $this->familles[$naf] ??= $this->naf->familleSlug($naf);
    }

    private static function texte(?string $valeur, int $longueur): ?string
    {
        return $valeur === null ? null : mb_substr($valeur, 0, $longueur);
    }
}
