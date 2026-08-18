<?php

namespace Tests\Unit\Services\Scoring;

use App\Services\Scoring\Criteria\Vendeur\VendeurCriterionInterface;
use App\Services\Scoring\VendeurScorer;
use Tests\TestCase;

/**
 * Toute valeur métier citée en dur par un critère de scoring doit exister là où elle est produite.
 *
 * ⚠️ Un `in_array()` strict, un `whereIn()` ou une clé de tableau qui désigne une valeur disparue
 * ne lève RIEN : la branche meurt en silence et le score de dizaines de milliers d'entreprises
 * change sans que personne ne le voie. C'est déjà arrivé cinq fois dans `SecteurCessionCriterion`.
 *
 * Chaque vocabulaire est lu à sa SOURCE (enum de migration, config, requête SQL productrice),
 * jamais recopié ici — un vocabulaire recopié divergerait comme le reste.
 */
class CriteresVocabulaireTest extends TestCase
{
    /** Producteurs de `types_signaux` : trois copies du même CASE SQL, qui doivent rester d'accord. */
    private const PRODUCTEURS_SIGNAUX = [
        'app/Console/Commands/CalculateVendeurScoresCommand.php',
        'app/Console/Commands/RebuildVendeurPotentielsCommand.php',
        'app/Http/Controllers/ModuleVendeur/VendeurEnrichmentController.php',
    ];

    /**
     * Contrôle principal : une liste de valeurs métier ne mélange pas des valeurs réelles et des
     * valeurs qui n'existent nulle part. Le seuil « au moins une reconnue » identifie le
     * vocabulaire de la liste sans avoir à la nommer — c'est le motif exact du bug historique.
     */
    public function test_les_valeurs_metier_citees_par_les_criteres_existent_reellement(): void
    {
        $vocabulaires = $this->vocabulaires();
        $fautifs      = [];

        foreach ($this->fichiersScoring() as $fichier) {
            $code = $this->sansCommentaires(file_get_contents($fichier));

            foreach ($this->groupesDeLitteraux($code) as [$offset, $corps, $valeurs]) {
                foreach ($vocabulaires as $nom => $connus) {
                    if (array_intersect($valeurs, $connus) === []) {
                        continue;
                    }

                    foreach (array_diff($valeurs, $connus) as $inconnu) {
                        $fautifs[] = sprintf(
                            '%s:%d → « %s » absent du vocabulaire %s',
                            $this->relatif($fichier),
                            $this->ligneDe($code, $offset + $this->positionDe($corps, $inconnu)),
                            $inconnu,
                            $nom
                        );
                    }
                }
            }

            // Comparaison directe (`$company->health_status === '…'`) : hors tableau, donc invisible
            // au contrôle ci-dessus, et tout aussi silencieuse quand la valeur n'existe pas.
            preg_match_all('/health_status\s*(?:===|!==|==|!=)\s*\'([^\']+)\'/', $code, $m, PREG_OFFSET_CAPTURE);

            foreach ($m[1] as [$valeur, $offset]) {
                if (in_array($valeur, $vocabulaires['health_status'], true)) {
                    continue;
                }

                $fautifs[] = sprintf(
                    '%s:%d → « %s » absent du vocabulaire health_status',
                    $this->relatif($fichier), $this->ligneDe($code, $offset), $valeur
                );
            }
        }

        $this->assertSame([], $fautifs, sprintf(
            "%d valeur(s) métier inexistante(s) dans un critère de scoring :\n  %s\n\n"
            . "Ces branches sont MORTES — la comparaison ne matchera jamais et le score tombe au\n"
            . "plancher sans qu'aucune erreur ne soit levée.",
            count($fautifs),
            implode("\n  ", $fautifs)
        ));
    }

    /**
     * `types_signaux` n'existe pas en base : c'est un `GROUP_CONCAT` construit par trois CASE SQL
     * dupliqués. Renommer une étiquette dans le SQL fait silencieusement tomber le critère à 2/20.
     */
    public function test_les_types_de_signaux_lus_sont_ceux_produits_par_le_sql(): void
    {
        $produits = [];

        foreach (self::PRODUCTEURS_SIGNAUX as $chemin) {
            $etiquettes = $this->etiquettesDuCaseSignaux(file_get_contents(base_path($chemin)));

            $this->assertNotSame([], $etiquettes, "Aucun CASE de types de signaux trouvé dans {$chemin} — "
                . 'la requête productrice a bougé, ce test ne garde plus rien.');

            $produits[$chemin] = $etiquettes;
        }

        $reference = reset($produits);

        foreach ($produits as $chemin => $etiquettes) {
            $this->assertSame($reference, $etiquettes, "Les producteurs de `types_signaux` ont divergé : "
                . "{$chemin} n'émet pas les mêmes étiquettes que " . array_key_first($produits) . '.');
        }

        $code = file_get_contents(base_path('app/Services/Scoring/Criteria/Vendeur/TypeSignauxCriterion.php'));
        preg_match_all('/in_array\(\s*\'([^\']+)\'/', $this->sansCommentaires($code), $m);

        $this->assertNotSame([], $m[1], 'Aucun type de signal lu dans TypeSignauxCriterion — le test ne garde plus rien.');

        $this->assertSame([], array_values(array_diff($m[1], $reference)), sprintf(
            "TypeSignauxCriterion lit des types que le SQL ne produit pas.\n"
            . "Produits : %s\nLus : %s",
            implode(', ', $reference),
            implode(', ', $m[1])
        ));
    }

    /**
     * Les niveaux et confiances rendus par `VendeurScorer` sont écrits dans deux colonnes ENUM :
     * une valeur hors enum fait échouer l'insertion de tout le lot, une valeur d'enum jamais
     * produite est une branche morte.
     */
    public function test_les_niveaux_et_confiances_vendeur_couvrent_exactement_leurs_enums(): void
    {
        $paires = [
            'level'      => ['resolveLevel', $this->enumDeMigration('vendeur_scores', 'level')],
            'confidence' => ['resolveConfidence', $this->enumDeMigration('vendeur_scores', 'confidence')],
        ];

        foreach ($paires as $colonne => [$methode, $enum]) {
            preg_match_all('/=>\s*\'([a-z_]+)\'/', $this->corpsDeMethode(VendeurScorer::class, $methode), $m);

            $produits = array_values(array_unique($m[1]));
            sort($produits);
            sort($enum);

            $this->assertSame($enum, $produits, sprintf(
                "VendeurScorer::%s() et l'enum vendeur_scores.%s ont divergé.\n"
                . "Enum : %s\nProduits : %s",
                $methode, $colonne, implode(', ', $enum), implode(', ', $produits)
            ));
        }
    }

    /**
     * Un critère renommé sans son libellé n'échoue pas : `getCriterionLabel()` retombe sur son
     * `default` et l'interface affiche le slug brut à la place du libellé.
     */
    public function test_chaque_critere_vendeur_porte_un_libelle_dans_le_scorer(): void
    {
        $noms = [];

        foreach (glob(base_path('app/Services/Scoring/Criteria/Vendeur/*.php')) as $fichier) {
            $classe = 'App\\Services\\Scoring\\Criteria\\Vendeur\\' . basename($fichier, '.php');

            if (! class_exists($classe) || ! is_subclass_of($classe, VendeurCriterionInterface::class)) {
                continue;
            }

            // Sans constructeur : `getName()` est pur, aucun critère n'a besoin de ses dépendances.
            $noms[] = (new \ReflectionClass($classe))->newInstanceWithoutConstructor()->getName();
        }

        sort($noms);

        preg_match_all('/\'([a-z_]+)\'\s*=>/', $this->corpsDeMethode(VendeurScorer::class, 'getCriterionLabel'), $m);
        $libelles = array_values(array_unique($m[1]));
        sort($libelles);

        $this->assertSame($noms, $libelles, sprintf(
            "Critères et libellés de VendeurScorer ont divergé.\n"
            . "Critères : %s\nLibellés : %s",
            implode(', ', $noms), implode(', ', $libelles)
        ));
    }

    /**
     * Vocabulaires métier, chacun lu à sa source.
     *
     * @return array<string, list<string>>
     */
    private function vocabulaires(): array
    {
        $familles = array_keys(config('naf.familles', []));

        $this->assertNotSame([], $familles, 'config(naf.familles) est vide — la source du vocabulaire '
            . 'des familles a bougé, ce contrôle ne garde plus rien.');

        return [
            'famille'           => $familles,
            'health_status'     => $this->enumDeMigration('companies', 'health_status'),
            'difficulty_reason' => $this->enumDeMigration('difficulty_reasons', 'reason'),
            'listing_source'    => $this->sourcesDeListings(),
        ];
    }

    /**
     * Dernière déclaration ENUM d'une colonne, forme Blueprint ou SQL brut. C'est le schéma qui
     * arbitre : MySQL en mode strict refuse toute autre valeur.
     *
     * @return list<string>
     */
    private function enumDeMigration(string $table, string $colonne): array
    {
        $fichiers = glob(base_path('database/migrations/*.php'));
        sort($fichiers);

        $valeurs = null;
        $t       = preg_quote($table, '/');
        $c       = preg_quote($colonne, '/');

        foreach ($fichiers as $fichier) {
            $code = file_get_contents($fichier);

            // Seul `up()` fait foi : le `down()` d'une migration de changement d'enum reporte
            // l'ANCIENNE liste, et c'est elle qu'on lirait en parcourant le fichier entier.
            if (preg_match('/function up\(\).*?(?=function down\(\)|$)/s', $code, $m)) {
                $code = $m[0];
            }

            if (preg_match_all('/Schema::(?:create|table)\(\s*[\'"]' . $t . '[\'"].*?\n\s*\}\);/s', $code, $blocs)) {
                foreach ($blocs[0] as $bloc) {
                    if (preg_match('/->enum\(\s*[\'"]' . $c . '[\'"]\s*,\s*\[(.*?)\]/s', $bloc, $m)) {
                        $valeurs = $this->litteraux($m[1]);
                    }
                }
            }

            if (preg_match('/ALTER TABLE\s+`?' . $t . '`?.*?MODIFY COLUMN\s+`?' . $c . '`?\s+ENUM\s*\((.*?)\)/is', $code, $m)) {
                $valeurs = $this->litteraux($m[1]);
            }
        }

        $this->assertNotNull($valeurs, "Aucune déclaration ENUM trouvée pour {$table}.{$colonne} — "
            . 'la source de vérité a bougé, ce test ne garde plus rien.');

        return $valeurs;
    }

    /** Sources réellement scrapées, déclarées par la commande qui les alimente. @return list<string> */
    private function sourcesDeListings(): array
    {
        $code = file_get_contents(base_path('app/Console/Commands/ScrapeListingsCommand.php'));

        preg_match('/\$validSources\s*=\s*\[(.*?)\]/s', $code, $m);

        $this->assertNotEmpty($m, 'ScrapeListingsCommand ne déclare plus $validSources — source de vérité perdue.');

        // 'all' est un mot-clé de la commande, pas une valeur stockée dans `listings.source`.
        return array_values(array_diff($this->litteraux($m[1]), ['all']));
    }

    /**
     * Étiquettes du CASE SQL des types de signaux, reconnu par son CONTENU (`%dirigeant%`) et non
     * par un nom de variable — les trois copies ne le nomment pas pareil.
     *
     * @return list<string>
     */
    private function etiquettesDuCaseSignaux(string $code): array
    {
        $etiquettes = [];

        preg_match_all('/CASE(.*?)\bEND\b/s', $code, $blocs);

        foreach ($blocs[1] as $bloc) {
            if (! str_contains($bloc, '%dirigeant%')) {
                continue;
            }

            preg_match_all('/(?:THEN|ELSE)\s+\'([a-z_]+)\'/', $bloc, $m);
            $etiquettes = array_merge($etiquettes, $m[1]);
        }

        $etiquettes = array_values(array_unique($etiquettes));
        sort($etiquettes);

        return $etiquettes;
    }

    /**
     * Groupes de littéraux entre crochets, non imbriqués — couvre aussi bien une constante de
     * classe qu'un `whereIn()` écrit à la volée.
     *
     * @return iterable<array{0: int, 1: string, 2: list<string>}> offset du corps, corps, littéraux
     */
    private function groupesDeLitteraux(string $code): iterable
    {
        preg_match_all('/\[([^\[\]]*)\]/s', $code, $groupes, PREG_OFFSET_CAPTURE);

        foreach ($groupes[1] as [$corps, $offset]) {
            $valeurs = $this->litteraux($corps);

            if ($valeurs === []) {
                continue;
            }

            yield [$offset, $corps, $valeurs];
        }
    }

    /** Position du littéral dans son groupe, pour pointer la VALEUR fautive et non l'ouverture de la liste. */
    private function positionDe(string $corps, string $valeur): int
    {
        foreach (["'{$valeur}'", "\"{$valeur}\""] as $litteral) {
            $position = strpos($corps, $litteral);

            if ($position !== false) {
                return $position;
            }
        }

        return 0;
    }

    /** @return list<string> */
    private function litteraux(string $corps): array
    {
        preg_match_all('/[\'"]([^\'"]+)[\'"]/', $corps, $m);

        return array_values(array_unique($m[1]));
    }

    private function corpsDeMethode(string $classe, string $methode): string
    {
        $reflexion = new \ReflectionMethod($classe, $methode);
        $lignes    = file($reflexion->getFileName());

        return implode('', array_slice(
            $lignes,
            $reflexion->getStartLine() - 1,
            $reflexion->getEndLine() - $reflexion->getStartLine() + 1
        ));
    }

    /** @return list<string> */
    private function fichiersScoring(): array
    {
        $fichiers  = [];
        $iterateur = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(base_path('app/Services/Scoring'), \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterateur as $fichier) {
            if ($fichier->getExtension() === 'php') {
                $fichiers[] = $fichier->getPathname();
            }
        }

        sort($fichiers);

        return $fichiers;
    }

    /** Les commentaires cèdent la place à autant de sauts de ligne : sinon tous les numéros de ligne rapportés décalent. */
    private function sansCommentaires(string $code): string
    {
        return preg_replace_callback(
            '~//[^\n]*|/\*.*?\*/~s',
            fn (array $m) => str_repeat("\n", substr_count($m[0], "\n")),
            $code
        );
    }

    private function ligneDe(string $code, int $offset): int
    {
        return substr_count(substr($code, 0, $offset), "\n") + 1;
    }

    private function relatif(string $chemin): string
    {
        return str_replace(base_path() . '/', '', $chemin);
    }
}
