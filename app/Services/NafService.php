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
     * Index inversé préfixe → famille, construit une fois par instance.
     * @var array<string, string>|null
     */
    private ?array $prefixIndex = null;

    /** Longueurs de préfixe déclarées, décroissantes — l'ordre de test. @var int[]|null */
    private ?array $prefixLengths = null;

    private ?string $catchAll = null;

    // Normalisation

    /**
     * Supprime le séparateur point : "47.11Z" → "4711Z".
     */
    public function normalize(string $code): string
    {
        return str_replace('.', '', trim($code));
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
     * Famille M&A d'un code NAF — le PRÉFIXE LE PLUS LONG gagne : "47.11Z" → "Commerce
     * alimentaire" (471 l'emporte sur 47), quel que soit l'ordre de `config/naf.php`.
     *
     * ⚠️ L'invariant n'est plus l'ordre du tableau mais l'UNICITÉ des préfixes.
     */
    public function famille(string $code): string
    {
        $normalized = $this->normalize($code);
        $index      = $this->prefixIndex();
        $longueur   = strlen($normalized);

        foreach ($this->prefixLengths() as $len) {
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
     * Index inversé préfixe → famille. Le catch-all (liste vide) n'y figure pas.
     *
     * En cas de collision, la première déclaration gagne — mais une collision est un bug de
     * config, pas un cas d'usage : c'est le test d'unicité qui doit la faire échouer.
     *
     * @return array<string, string>
     */
    private function prefixIndex(): array
    {
        if ($this->prefixIndex !== null) {
            return $this->prefixIndex;
        }

        $index = [];

        foreach (config('naf.familles', []) as $famille => $prefixes) {
            foreach ($prefixes as $prefix) {
                $index[$prefix] ??= $famille;
            }
        }

        return $this->prefixIndex = $index;
    }

    /**
     * Longueurs de préfixe réellement déclarées, décroissantes (ex. [4, 3, 2]).
     * Dérivées du config : ajouter un préfixe à 5 chiffres ne demande aucune modification ici.
     *
     * @return int[]
     */
    private function prefixLengths(): array
    {
        if ($this->prefixLengths !== null) {
            return $this->prefixLengths;
        }

        $lengths = array_map('strlen', array_keys($this->prefixIndex()));
        $lengths = array_values(array_unique($lengths));
        rsort($lengths);

        return $this->prefixLengths = $lengths;
    }

    /** Famille de repli — celle dont la liste de préfixes est vide. */
    private function catchAll(): string
    {
        if ($this->catchAll !== null) {
            return $this->catchAll;
        }

        foreach (config('naf.familles', []) as $famille => $prefixes) {
            if (empty($prefixes)) {
                return $this->catchAll = $famille;
            }
        }

        return $this->catchAll = 'Autres / Non classé';
    }

    /**
     * Couleur hex associée à une famille.
     */
    public function familleColor(string $famille): string
    {
        return config("naf.couleurs.{$famille}", '#94a3b8');
    }

    /**
     * Préfixe NAF de lien pour la page /opportunites.
     */
    public function familleToNafFilter(string $famille): string
    {
        return config("naf.famille_naf_filter.{$famille}", '');
    }

    /**
     * Retourne tous les préfixes NAF associés à une famille.
     * Exemple : "BTP & Construction" → ["41", "42", "43"]
     * Retourne un tableau vide pour le catch-all "Autres / Non classé".
     *
     * @return string[]
     */
    public function getPrefixesForFamille(string $famille): array
    {
        return config("naf.familles.{$famille}", []);
    }

    /**
     * Liste des familles avec leurs couleurs.
     *
     * @return array<string, string>  [ 'Restauration & CHR' => '#f59e0b', ... ]
     */
    public function allFamillesWithColors(): array
    {
        $familles = array_keys(config('naf.familles', []));
        $couleurs = config('naf.couleurs', []);

        return collect($familles)
            ->mapWithKeys(fn($f) => [$f => $couleurs[$f] ?? '#94a3b8'])
            ->all();
    }

    // Scoring (Module Reprise)

    /**
     * Score M&A d'attractivité sectorielle (0-30).
     */
    public function scoreValue(string $code): int
    {
        $div = $this->divisionCode($code);

        return (int) config("naf.scores.{$div}", 15); // 15 = score par défaut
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
     * Génère l'expression SQL CASE WHEN qui classe un code NAF en famille.
     * Usage : `->selectRaw($naf->buildFamilleSQL('naf_code', withDot: true) . ' AS famille')`
     *
     * @param string $column  Colonne SQL (ex. « code_naf », « companies.naf_code »)
     * @param bool   $withDot true si la colonne est au format « 47.11Z », false pour « 4711 »
     */
    public function buildFamilleSQL(string $column, bool $withDot = false): string
    {
        $catchAll = addslashes($this->catchAll());
        $lines    = [];

        // NULL / vide en premier
        $lines[] = "WHEN {$column} IS NULL OR {$column} = '' THEN '{$catchAll}'";

        // Regrouper par (longueur de préfixe, famille) — les préfixes LONGS d'abord, pour que le
        // SQL applique la même règle que famille() : le plus spécifique gagne. L'ordre des WHEN
        // est donc produit par la machine, jamais hérité de l'ordre du config.
        $byLength = [];
        foreach ($this->prefixIndex() as $prefix => $famille) {
            $byLength[strlen($prefix)][$famille][] = $prefix;
        }
        krsort($byLength);

        foreach ($byLength as $len => $parFamille) {
            foreach ($parFamille as $famille => $prefixes) {
                $quoted = implode(',', array_map(fn ($v) => "'{$v}'", $prefixes));
                $inList = count($prefixes) === 1 ? "= {$quoted}" : "IN ({$quoted})";

                $cible = ($len <= 2 || ! $withDot)
                    ? $column                              // préfixe court, ou colonne sans point
                    : "REPLACE({$column}, '.', '')";       // colonne pointée : retirer le point

                $lines[] = "WHEN LEFT({$cible}, {$len}) {$inList} THEN '" . addslashes($famille) . "'";
            }
        }

        $lines[] = "ELSE '{$catchAll}'";

        return "CASE\n        " . implode("\n        ", $lines) . "\n    END";
    }
}
