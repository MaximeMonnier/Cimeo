<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Colonnes `famille` matérialisées : libellé d'affichage → slug stable.
 *
 * Ces colonnes stockaient le libellé exact (« Commerce alimentaire »), qui circulait aussi en SQL,
 * dans les URLs et dans les recherches enregistrées : renommer une famille cassait tout, en silence.
 *
 * ⚠️ Ce n'est PAS un reclassement — seulement une traduction. Il n'y a que 19 valeurs distinctes,
 *    d'où 19 UPDATE bornés plutôt qu'une reconstruction de table : `sirene_entreprises` fait 4,3 M
 *    de lignes et six index, la reconstruire coûterait des minutes pour une colonne sur trente.
 *
 * ⚠️ Le couple libellé/slug est FIGÉ ici, pas lu depuis `config/naf.php` : une migration doit
 *    rejouer à l'identique dans dix ans, même si les libellés ont changé entre-temps.
 */
return new class extends Migration
{
    /** Libellé historique → slug. Figé volontairement. */
    private const MAPPING = [
        'Restauration & CHR'          => 'restauration_chr',
        'Santé & Pharmacie'           => 'sante_pharmacie',
        'Commerce alimentaire'        => 'commerce_alimentaire',
        'Commerce non alimentaire'    => 'commerce_non_alimentaire',
        'Commerce & Distribution'     => 'commerce_distribution',
        'Artisanat & Services'        => 'artisanat_services',
        'BTP & Construction'          => 'btp_construction',
        'Transport & Logistique'      => 'transport_logistique',
        'Immobilier'                  => 'immobilier',
        'Tech & Numérique'            => 'tech_numerique',
        'Conseil & Services B2B'      => 'conseil_services_b2b',
        'Industrie & Fabrication'     => 'industrie_fabrication',
        'Finance & Assurance'         => 'finance_assurance',
        'Services aux entreprises'    => 'services_entreprises',
        'Enseignement & Formation'    => 'enseignement_formation',
        'Arts, Sport & Loisirs'       => 'arts_sport_loisirs',
        'Agriculture & Sylviculture'  => 'agriculture_sylviculture',
        'Énergie & Environnement'     => 'energie_environnement',
        'Autres / Non classé'         => 'autres_non_classe',
    ];

    /**
     * ⚠️ `sirene_unites_stage` est volontairement ABSENTE : elle est tronquée à chaque import et
     *    l'import y écrit désormais des slugs. La migrer coûtait plusieurs minutes sur 4,3 M de
     *    lignes pour couvrir le seul cas d'un import interrompu à cheval sur le déploiement —
     *    qui se traite en ne déployant pas pendant un import (`app/Console/Commands/CLAUDE.md`).
     */
    private const TABLES = ['vendeur_potentiels', 'sirene_entreprises'];

    /**
     * Index à retirer AVANT de réécrire `sirene_entreprises`, puis à recréer.
     *
     * ⚠️ Sans ça la migration dure **2 h 23** : la colonne porte trois index, donc chaque ligne
     *    réécrite en réindexe trois. Mesuré sur 50 000 lignes : **99,3 s avec les index, 1,87 s
     *    sans** (×53). Reconstruire les trois index ensuite coûte **53 s** sur 4,3 M de lignes.
     *    Total ramené à ~5 min.
     *
     * ⚠️ Le retrait déplace le coût sans le supprimer : `WHERE famille = ?` devient un scan
     *    complet. C'est borné (19 valeurs distinctes, donc 19 scans), là où la réindexation
     *    était proportionnelle au nombre de lignes.
     */
    private const INDEXES_SIRENE = [
        'sirene_ent_famille_idx'      => '(famille)',
        'sirene_ent_dept_famille_idx' => '(departement, famille)',
        'sirene_ent_famille_dept_idx' => '(famille, departement)',
    ];

    /** Assez large pour que ce soit rapide, assez borné pour ne pas tenir le verrou. */
    private const CHUNK = 50000;

    public function up(): void
    {
        $this->traduire(self::MAPPING);
    }

    public function down(): void
    {
        $this->traduire(array_flip(self::MAPPING));
    }

    /**
     * ⚠️ La restauration se fait depuis `INDEXES_SIRENE`, JAMAIS depuis ce qui était présent avant
     *    le DROP. Un `finally` ne protège pas d'un SIGKILL : les index restent alors absents, et
     *    une relance les trouvant absents n'en droppait aucun — donc n'en recréait aucun. Rejouer
     *    la migration répare désormais l'état, au lieu de le figer.
     */
    private function sansIndexFamille(callable $travail): void
    {
        foreach ($this->indexPresents() as $nom) {
            DB::statement("ALTER TABLE sirene_entreprises DROP INDEX {$nom}");
        }

        try {
            $travail();
        } finally {
            $this->restaurerIndex();
        }
    }

    /** Recrée tout index déclaré et actuellement absent, puis échoue si l'un manque encore. */
    private function restaurerIndex(): void
    {
        $presents = $this->indexPresents();

        foreach (self::INDEXES_SIRENE as $nom => $colonnes) {
            if (! $presents->contains($nom)) {
                DB::statement("ALTER TABLE sirene_entreprises ADD INDEX {$nom} {$colonnes}");
            }
        }

        $manquants = array_diff(array_keys(self::INDEXES_SIRENE), $this->indexPresents()->all());

        if ($manquants !== []) {
            throw new RuntimeException(
                'Index non restaurés sur sirene_entreprises : ' . implode(', ', $manquants)
                . '. Les recréer À LA MAIN avant de rejouer la migration.'
            );
        }
    }

    /** @return \Illuminate\Support\Collection<int, string> */
    private function indexPresents(): \Illuminate\Support\Collection
    {
        return collect(DB::select('SHOW INDEX FROM sirene_entreprises'))
            ->pluck('Key_name')
            ->intersect(array_keys(self::INDEXES_SIRENE))
            ->unique()
            ->values();
    }

    /**
     * Chaque UPDATE est auto-terminant : son `WHERE` cesse de matcher les lignes qu'il vient
     * d'écrire. Relancer la migration après une interruption est donc sans effet de bord.
     *
     * @param array<string, string> $mapping valeur actuelle → valeur cible
     */
    private function traduire(array $mapping): void
    {
        foreach (self::TABLES as $table) {
            if (! DB::getSchemaBuilder()->hasTable($table)) {
                continue;
            }

            $ecrire = function () use ($table, $mapping) {
                foreach ($mapping as $avant => $apres) {
                    do {
                        $touchees = DB::table($table)
                            ->where('famille', $avant)
                            ->limit(self::CHUNK)
                            ->update(['famille' => $apres]);
                    } while ($touchees === self::CHUNK);
                }
            };

            $table === 'sirene_entreprises'
                ? $this->sansIndexFamille($ecrire)   // 4,3 M lignes × 3 index — cf. INDEXES_SIRENE
                : $ecrire();                          // 223 k lignes, 1 index : le jeu n'en vaut pas la chandelle
        }
    }
};
