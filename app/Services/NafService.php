<?php

namespace App\Services;

/**
 * Source de vérité unique de la logique NAF (familles, scores, libellés) — lit `config/naf.php`.
 * ⚠️ Ne jamais hardcoder de famille ou de score sectoriel ailleurs.
 *
 * Toutes les méthodes acceptent les deux formats de code : avec point (« 47.11Z »,
 * `companies.naf_code`) et sans point (« 4711Z », `bodacc_scan.code_naf`).
 *
 * Enregistré comme singleton dans `AppServiceProvider`.
 */
class NafService
{
    /**
     * Millésime de nomenclature par défaut.
     *
     * ⚠️ La NAF 2025 devient la référence INSEE en 2027 : elle RENUMÉROTE les codes, elle ne
     *    change pas nos familles. C'est donc la table préfixe → famille qui est millésimée, pas
     *    la liste des familles. `sirene_entreprises.code_naf_25` porte déjà les codes 2025
     *    (3,4 M valeurs, 100 % pointées) — c'est le point d'entrée prévu, encore inexploité.
     *
     * ⚠️ Reclasser la base au millésime 2025 demandera une commande `sirene:recompute-familles`
     *    (relire `code_naf_25` et reclasser), qui n'existe pas : la migration de phase 4 ne faisait
     *    que TRADUIRE 19 valeurs, ce qui est un autre problème.
     */
    public const MILLESIME_DEFAUT = '2008';

    /**
     * Index inversé préfixe → famille, mémoïsé PAR MILLÉSIME.
     * @var array<string, array<string, string>>
     */
    private array $prefixIndex = [];

    /** Longueurs de préfixe déclarées, décroissantes, par millésime. @var array<string, int[]> */
    private array $prefixLengths = [];

    /** Index de résolution libellé/slug (minuscules) → slug. @var array<string,string>|null */
    private ?array $labelIndex = null;

    /** Index slug historique → familles issues d'un split. @var array<string,string[]>|null */
    private ?array $expansionIndex = null;

    private ?string $catchAll = null;

    // Normalisation

    /**
     * Supprime le séparateur point : "47.11Z" → "4711Z". Forme de COMPARAISON, jamais de stockage.
     */
    public function normalize(string $code): string
    {
        return str_replace('.', '', trim($code));
    }

    /**
     * Forme CANONIQUE, celle qui se stocke et s'affiche : "4711Z" → "47.11Z".
     *
     * Laisse intacts les codes déjà pointés, les divisions seules et tout ce qui ne commence pas
     * par 2 chiffres.
     *
     * ⚠️ Le marqueur « inconnu » 0000Z n'est PAS une exception : il existait déjà en base à 94 %
     *    sous la forme pointée (4 357 contre 255). Le préserver aurait figé l'incohérence.
     *    Il se classe au catch-all dans les deux formes. Ne jamais le passer à NULL en revanche :
     *    `bodacc:fix-naf` re-ciblerait ces lignes chaque nuit via l'API Annuaire.
     */
    public function toCanonical(?string $code): ?string
    {
        $code = trim((string) $code);

        if ($code === '' || str_contains($code, '.')) {
            return $code === '' ? null : $code;
        }

        // Seules les longueurs 3 à 5 peuvent produire un code valide : "471" → "47.1" (préfixe de
        // recherche), "4711Z" → "47.11Z" (code complet, 6 car.). Au-delà, la valeur n'est pas un
        // code NAF et la pointer déborderait du varchar(6) de `bodacc_scan`.
        if (! preg_match('/^\d{2}/', $code) || strlen($code) < 3 || strlen($code) > 5) {
            return $code;
        }

        return substr($code, 0, 2) . '.' . substr($code, 2);
    }

    /**
     * Équivalent SQL de `toCanonical()`, pour les commandes qui écrivent en masse.
     *
     * ⚠️ La garde `CHAR_LENGTH IN (4,5)` n'est pas cosmétique : `bodacc_scan.code_naf` est un
     *    `varchar(6)` et "47.11Z" fait exactement 6. Une valeur de 6 caractères non pointée
     *    passerait à 7 et serait TRONQUÉE sans erreur.
     *
     * @param string $expr expression SQL produisant le code brut (colonne, COALESCE, JSON…)
     */
    public function buildNormalizeSQL(string $expr): string
    {
        return "CASE
            WHEN {$expr} IS NULL OR {$expr} = '' THEN NULL
            WHEN {$expr} LIKE '%.%' THEN {$expr}
            WHEN CHAR_LENGTH({$expr}) IN (3,4,5) AND {$expr} REGEXP '^[0-9]{2}'
                THEN CONCAT(LEFT({$expr}, 2), '.', SUBSTRING({$expr}, 3))
            ELSE {$expr}
        END";
    }

    /**
     * Extrait les 2 premiers chiffres (division) : "47.11Z" → "47".
     */
    public function divisionCode(string $code): string
    {
        return substr($this->normalize($code), 0, 2);
    }

    // Labels

    /**
     * Libellé de la division (2 chiffres).
     *
     * Utilise en priorité ape_label fourni par la base de données (SIRENE/Pappers),
     * puis le mapping statique du config, puis un fallback générique.
     */
    public function divisionLabel(string $code, ?string $apeLabel = null): string
    {
        if (!empty($apeLabel)) {
            return $apeLabel;
        }

        $div = $this->divisionCode($code);

        return config("naf.divisions.{$div}", "Secteur {$div}");
    }

    /**
     * Libellé court pour un affichage dans un graphique (tronqué à 25 caractères).
     * Utilise le mapping config, jamais l'ape_label (trop long).
     */
    public function shortLabel(string $code): string
    {
        $div   = $this->divisionCode($code);
        $label = config("naf.divisions.{$div}", "NAF {$div}");

        return mb_strlen($label) > 25 ? mb_substr($label, 0, 24) . '…' : $label;
    }

    // Familles (Module Cessions)

    /**
     * SLUG de la famille M&A d'un code NAF — le PRÉFIXE LE PLUS LONG gagne : "47.11Z" →
     * `commerce_alimentaire` (471 l'emporte sur 47), quel que soit l'ordre de `config/naf.php`.
     *
     * ⚠️ C'est CE qui se stocke, se filtre et voyage en URL. Le libellé ne sert qu'à l'affichage.
     */
    public function familleSlug(string $code, ?string $millesime = null): string
    {
        $millesime  = $millesime ?? $this->millesimeDefaut();
        $normalized = $this->normalize($code);
        $index      = $this->prefixIndex($millesime);
        $longueur   = strlen($normalized);

        foreach ($this->prefixLengths($millesime) as $len) {
            if ($len > $longueur) {
                continue;
            }

            $candidat = substr($normalized, 0, $len);

            if (isset($index[$candidat])) {
                return $index[$candidat];
            }
        }

        return $this->catchAll();
    }

    /**
     * Libellé d'affichage d'une famille, depuis son slug.
     * Un slug inconnu est renvoyé tel quel — visible à l'écran, donc diagnosticable.
     */
    public function familleLabel(string $slug): string
    {
        // ⚠️ Repli sur les familles ÉTEINTES avant de rendre le slug nu. Un slug disparu circule
        //    encore — signets, recherches enregistrées, URLs partagées — et le rendre tel quel
        //    affiche « tech_numerique » à l'écran. C'est arrivé sur deux écrans distincts, dont un
        //    bandeau dont le rôle était précisément de signaler ce travers.
        return config("naf.familles.{$slug}.label")
            ?? config("naf.familles_historiques.{$slug}", $slug);
    }

    /** Raccourci code NAF → libellé affichable. */
    public function familleLabelForCode(string $code, ?string $millesime = null): string
    {
        return $this->familleLabel($this->familleSlug($code, $millesime));
    }

    /** Millésime appliqué quand l'appelant n'en impose pas. */
    public function millesimeDefaut(): string
    {
        return (string) config('naf.millesime_defaut', self::MILLESIME_DEFAUT);
    }

    /**
     * Millésimes réellement déclarés dans le fichier partagé (aujourd'hui : ['2008']).
     * Dérivés des données — accueillir la NAF 2025 ne demandera aucune modification ici.
     *
     * @return string[]
     */
    public function millesimes(): array
    {
        $vus = [];

        foreach (config('naf.familles', []) as $famille) {
            foreach (array_keys($famille['prefixes'] ?? []) as $millesime) {
                // ⚠️ `(string)` obligatoire : PHP convertit les clés numériques de tableau en
                //    ENTIERS, donc « 2008 » ressortirait en int et ne serait pas comparable à
                //    `millesimeDefaut()`, qui rend une chaîne. La lecture, elle, tolère les deux.
                $vus[(string) $millesime] = true;
            }
        }

        return array_map('strval', array_keys($vus));
    }

    /**
     * Normalise une famille venue de l'EXTÉRIEUR (URL, recherche enregistrée, API) en slug.
     *
     * Accepte le slug, le libellé exact, et les libellés historiques (`legacy_labels`) — c'est
     * ce qui permet de renommer une famille sans casser les liens déjà partagés.
     *
     * ⚠️ Renvoie `null` si rien ne correspond, et l'appelant doit alors CONSERVER la valeur
     *    telle quelle plutôt que de retirer le filtre : une valeur inconnue doit continuer de
     *    ne rien ramener. Retirer le filtre ferait passer l'écran de 0 résultat à TOUS.
     */
    public function resolveFamille(string $valeur): ?string
    {
        $valeur = trim($valeur);

        if ($valeur === '') {
            return null;
        }

        return $this->labelIndex()[mb_strtolower($valeur)] ?? null;
    }

    /**
     * Normalise une liste venue de l'extérieur. Les valeurs non résolues sont CONSERVÉES telles
     * quelles — elles ne matcheront aucun slug, ce qui préserve le « 0 résultat » attendu.
     *
     * @param  array<int, string> $valeurs
     * @return array<int, string>
     */
    public function resolveFamilles(array $valeurs): array
    {
        $sortie = [];

        foreach ($valeurs as $v) {
            $slug = $this->resolveFamille((string) $v) ?? trim((string) $v);

            if ($slug !== '') {
                array_push($sortie, ...$this->expandFamille($slug));
            }
        }

        return array_values(array_unique($sortie));
    }

    /**
     * Étend un slug DISPARU vers les familles qui en sont issues. Un slug encore déclaré vaut
     * exactement ce qu'il dit, et ne s'étend donc pas (ADR-008).
     *
     * ⚠️ C'est la différence entre une LIGNE et un FILTRE. Une ligne stockée `restauration_chr`
     *    est ambiguë (55 ou 56 ?) et doit être reclassée depuis son code NAF. Un filtre, lui, est
     *    parfaitement traduisible : il peut porter plusieurs familles.
     *
     * ⚠️ La condition de SURVIE est le cœur de la règle. Étendre `restauration` — qui existe
     *    toujours, sous le sens rétréci « collective & traiteur » — faisait rendre la division 56
     *    ENTIÈRE à qui cochait cette case dans la liste déroulante : 8 585 vendeurs pour 548, avec
     *    « Restauration rapide » affiché dans la colonne Secteur. Un signet et un clic arrivent par
     *    la même query string, rien ne les distingue à la lecture — la désambiguïsation se fait
     *    donc à la SOURCE, par `saved-searches:expand-familles`, pas ici.
     *
     * @return string[] au minimum `[$slug]`
     */
    public function expandFamille(string $slug): array
    {
        if (isset(config('naf.familles', [])[$slug])) {
            return [$slug];
        }

        return $this->descendantsDe($slug);
    }

    /**
     * Filiation COMPLÈTE d'un slug — lui-même s'il existe encore, plus toutes les familles nées de
     * ses éclatements successifs, qu'il ait survécu ou non.
     *
     * ⚠️ Ne PAS l'utiliser pour filtrer : c'est `expandFamille()` qui porte la règle des filtres.
     *    Celle-ci sert à réécrire une valeur déjà STOCKÉE — une recherche enregistrée avant un
     *    éclatement, que `saved-searches:expand-familles` traduit une fois pour toutes.
     *
     * @return string[] au minimum `[$slug]`
     */
    public function descendantsDe(string $slug): array
    {
        return $this->expansionIndex()[$slug] ?? [$slug];
    }

    /**
     * Index slug → familles issues, obtenu en INVERSANT les `expands_from`. Décrit la FILIATION,
     * pas la règle de filtrage : `expandFamille()` n'en retient que les slugs disparus (ADR-008).
     *
     * Déclarer la filiation sur la fille (et non dans une table centrale) fait qu'un futur split
     * se décrit au même endroit que la famille qu'il crée.
     *
     * @return array<string, string[]>
     */
    private function expansionIndex(): array
    {
        if ($this->expansionIndex !== null) {
            return $this->expansionIndex;
        }

        $familles = config('naf.familles', []);
        $index    = [];

        foreach ($familles as $slug => $famille) {
            foreach ($famille['expands_from'] ?? [] as $ancien) {
                // Le slug d'origine reste dans son expansion s'il existe encore (cas du sens rétréci).
                $index[$ancien] ??= isset($familles[$ancien]) ? [$ancien] : [];
                $index[$ancien][] = $slug;
            }
        }

        return $this->expansionIndex = $this->fermerTransitivement($index);
    }

    /**
     * Ferme l'index sur lui-même : une famille éclatée une deuxième fois doit s'étendre jusqu'aux
     * feuilles, pas jusqu'à la génération suivante.
     *
     * ⚠️ Sans cette fermeture, chaque split obligerait ses filles à déclarer TOUS leurs ancêtres
     *    dans `expands_from` — un oubli ne lèverait rien et rétrécirait silencieusement un filtre
     *    déjà en circulation. `restauration_chr` → `restauration` → `restauration_rapide` est le
     *    premier cas réel : sans fermeture, un signet « Restauration & CHR » perdrait les trois
     *    familles nées de l'éclatement de la division 56.
     *
     * @param  array<string, string[]> $index
     * @return array<string, string[]>
     */
    private function fermerTransitivement(array $index): array
    {
        $ferme = [];

        foreach ($index as $ancien => $issues) {
            $vus   = [];
            $aVoir = $issues;

            // Parcours en largeur, `$vus` servant aussi de garde anti-cycle.
            while ($aVoir !== []) {
                $slug = array_shift($aVoir);

                if (isset($vus[$slug])) {
                    continue;
                }

                $vus[$slug] = true;

                foreach ($index[$slug] ?? [] as $fille) {
                    $aVoir[] = $fille;
                }
            }

            $ferme[$ancien] = array_keys($vus);
        }

        return $ferme;
    }

    /**
     * Familles pour l'affichage : slug → libellé, dans l'ordre du config.
     *
     * @return array<string, string>
     */
    public function allFamilles(): array
    {
        return array_map(fn ($f) => $f['label'], config('naf.familles', []));
    }

    /**
     * Index inversé préfixe → SLUG. Le catch-all (liste vide) n'y figure pas.
     *
     * En cas de collision, la première déclaration gagne — mais une collision est un bug de
     * config, pas un cas d'usage : c'est le test d'unicité qui doit la faire échouer.
     *
     * @return array<string, string>
     */
    private function prefixIndex(string $millesime): array
    {
        if (isset($this->prefixIndex[$millesime])) {
            return $this->prefixIndex[$millesime];
        }

        $index = [];

        foreach (config('naf.familles', []) as $slug => $famille) {
            foreach ($famille['prefixes'][$millesime] ?? [] as $prefix) {
                $index[$prefix] ??= $slug;
            }
        }

        return $this->prefixIndex[$millesime] = $index;
    }

    /**
     * Index de résolution (minuscules) → slug : slugs, libellés courants et libellés historiques.
     *
     * @return array<string, string>
     */
    private function labelIndex(): array
    {
        if ($this->labelIndex !== null) {
            return $this->labelIndex;
        }

        $index = [];

        foreach (config('naf.familles', []) as $slug => $famille) {
            $index[mb_strtolower($slug)] = $slug;
            $index[mb_strtolower($famille['label'])] = $slug;

            foreach ($famille['legacy_labels'] ?? [] as $ancien) {
                $index[mb_strtolower($ancien)] = $slug;
            }
        }

        // Familles ÉCLATÉES : leur libellé pointe vers l'ancien slug, que `expandFamille()`
        // ouvre ensuite vers toutes les filles. Sans ça, « Tech & Numérique » ne rendrait que
        // `logiciel_it` alors que `tech_numerique` rend les deux — deux signets, deux résultats.
        foreach (config('naf.familles_historiques', []) as $ancienSlug => $ancienLabel) {
            $index[mb_strtolower($ancienLabel)] = $ancienSlug;
            $index[mb_strtolower($ancienSlug)]  = $ancienSlug;
        }

        return $this->labelIndex = $index;
    }

    /**
     * Longueurs de préfixe réellement déclarées, décroissantes (ex. [4, 3, 2]).
     * Dérivées du config : ajouter un préfixe à 5 chiffres ne demande aucune modification ici.
     *
     * @return int[]
     */
    private function prefixLengths(string $millesime): array
    {
        if (isset($this->prefixLengths[$millesime])) {
            return $this->prefixLengths[$millesime];
        }

        $lengths = array_map('strlen', array_keys($this->prefixIndex($millesime)));
        $lengths = array_values(array_unique($lengths));
        rsort($lengths);

        return $this->prefixLengths[$millesime] = $lengths;
    }

    /** Slug de repli — la famille dont la liste de préfixes est vide. */
    public function catchAll(): string
    {
        if ($this->catchAll !== null) {
            return $this->catchAll;
        }

        // ⚠️ Les préfixes sont indexés par millésime : `['2008' => []]` n'est PAS vide. Le repli
        //    est la famille qui n'a de préfixe dans AUCUN millésime.
        foreach (config('naf.familles', []) as $slug => $famille) {
            if (empty(array_filter($famille['prefixes'] ?? []))) {
                return $this->catchAll = $slug;
            }
        }

        return $this->catchAll = 'autres_non_classe';
    }

    /** Couleur hex d'une famille, depuis son slug. */
    public function familleColor(string $slug): string
    {
        return config("naf.familles.{$slug}.color", '#94a3b8');
    }

    /** Préfixe NAF de lien vers /opportunites, depuis le slug. */
    public function familleToNafFilter(string $slug): string
    {
        return config("naf.familles.{$slug}.naf_filter", '');
    }

    // Scoring (Module Reprise)

    /**
     * Score M&A d'attractivité sectorielle (0-30) — le PRÉFIXE LE PLUS LONG gagne, exactement
     * comme pour les familles.
     *
     * ⚠️ Le score était indexé par DIVISION, ce qui ne pouvait pas suivre un classement à
     *    4 chiffres : « 58 » valait 28 parce que calibré sur l'édition de LOGICIELS, ce qui
     *    notait la presse au même niveau ; et une pharmacie héritait du 18 du commerce de détail.
     *    Une sous-classe l'emporte désormais sur sa division (`5829` → 30, `4773` → 25).
     */
    public function scoreValue(string $code): int
    {
        $normalized = $this->normalize($code);
        $scores     = config('naf.scores', []);
        $longueur   = strlen($normalized);

        // Du plus spécifique au plus général : 5, 4, 3, puis la division.
        for ($len = min(5, $longueur); $len >= 2; $len--) {
            $candidat = substr($normalized, 0, $len);

            if (isset($scores[$candidat])) {
                return (int) $scores[$candidat];
            }
        }

        return 15; // défaut — 71 divisions sur 88 ne sont pas notées explicitement
    }

    // Barèmes de valorisation (Module Reprise)

    /**
     * Prix par employé (méthode « multiples d'effectifs »), en euros.
     */
    public function prixParEmploye(?string $code): int
    {
        return (int) $this->baremeValorisation('prix_par_employe', $code);
    }

    /**
     * Multiple de chiffre d'affaires appliqué au CA du dernier exercice.
     */
    public function multipleCa(?string $code): float
    {
        return (float) $this->baremeValorisation('multiple_ca', $code);
    }

    /**
     * Ajustement « qualité des actifs » de la méthode patrimoniale.
     */
    public function qualiteActifs(?string $code): float
    {
        return (float) $this->baremeValorisation('qualite_actifs', $code);
    }

    /**
     * Lecture d'un barème sectoriel de `config/naf.php`, indexé par DIVISION.
     *
     * ⚠️ Passe par `divisionCode()`, donc par `normalize()` : les 3 stratégies extrayaient la
     *    division avec un `substr($naf, 0, 2)` NON normalisé, qui renvoyait le barème par défaut
     *    dès qu'un espace parasite précédait le code.
     */
    private function baremeValorisation(string $bareme, ?string $code): int|float
    {
        $table  = config("naf.valorisation.{$bareme}", []);
        $defaut = $table['defaut'] ?? 0;

        if ($code === null || trim($code) === '') {
            return $defaut;
        }

        return $table[$this->divisionCode($code)] ?? $defaut;
    }

    // Libellés sous-classes (5 caractères)

    /**
     * Libellé complet d'un code NAF (sous-classe, 5 caractères), par ordre de priorité :
     * `config/naf_libelles.php` → division à 2 chiffres → « NAF {div} ».
     *
     * @param string $code Code NAF avec ou sans point
     */
    public function getLibelle(string $code): string
    {
        $normalized = $this->normalize($code);

        $libelle = config("naf_libelles.{$normalized}");
        if (!empty($libelle)) {
            return $libelle;
        }

        return $this->divisionLabel($code);
    }

    // Génération SQL

    /**
     * Expression SQL `CASE WHEN` qui classe un code NAF en famille.
     * Usage : `->selectRaw($naf->buildFamilleSQL('naf_code') . ' AS famille')`
     *
     * Chaque préfixe est émis dans SES DEUX FORMES — "4773" et "47.73" — donc l'expression
     * classe correctement une colonne pointée comme non pointée, sans `REPLACE()`. Les deux
     * formes ne peuvent pas se confondre : le point est toujours en 3ᵉ position ou absent.
     *
     * ⚠️ Supprimer le `REPLACE()` est ce qui rend la colonne indexable : sur `sirene_entreprises`,
     *    un filtre par préfixe passe de 4 280 405 lignes parcourues (`type=index`) à 107 722
     *    (`type=range`).
     *
     * @param string $emit `slug` pour WHERE/GROUP BY (la valeur stockée), `label` pour ORDER BY —
     *                     un tri par secteur doit suivre l'ordre alphabétique AFFICHÉ, pas celui
     *                     des slugs.
     */
    public function buildFamilleSQL(string $column, string $emit = 'slug', ?string $millesime = null): string
    {
        $millesime = $millesime ?? $this->millesimeDefaut();

        $valeur = fn (string $slug) => addslashes(
            $emit === 'label' ? $this->familleLabel($slug) : $slug
        );

        $catchAll = $valeur($this->catchAll());
        $lines    = ["WHEN {$column} IS NULL OR {$column} = '' THEN '{$catchAll}'"];

        // Grouper par (longueur de la forme testée, famille). Les formes LONGUES d'abord : c'est
        // ce qui rejoue « le préfixe le plus long gagne » côté SQL. L'ordre est produit par la
        // machine, jamais hérité de l'ordre du config.
        $parLongueur = [];

        foreach ($this->prefixIndex($millesime) as $prefix => $slug) {
            foreach (array_unique([$prefix, $this->toCanonical($prefix)]) as $forme) {
                $parLongueur[strlen($forme)][$slug][] = $forme;
            }
        }

        krsort($parLongueur);

        foreach ($parLongueur as $len => $parSlug) {
            foreach ($parSlug as $slug => $formes) {
                $quoted = implode(',', array_map(fn ($v) => "'{$v}'", $formes));
                $test   = count($formes) === 1 ? "= {$quoted}" : "IN ({$quoted})";

                $lines[] = "WHEN LEFT({$column}, {$len}) {$test} THEN '" . $valeur($slug) . "'";
            }
        }

        $lines[] = "ELSE '{$catchAll}'";

        return "CASE\n        " . implode("\n        ", $lines) . "\n    END";
    }
}
