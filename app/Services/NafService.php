<?php

namespace App\Services;

/**
 * NafService — Source de vérité unique pour la logique NAF.
 *
 * Remplace les mappings hardcodés dispersés dans :
 *   - SectorCriterion::SECTOR_SCORES / getSectorName()
 *   - AnalyseSectorielleController::FAMILLE_SQL / COMPANY_FAMILLE_SQL / FAMILLE_TO_NAF_FILTER
 *
 * Toutes les méthodes acceptent les deux formats de code NAF :
 *   - Avec point  : "47.11Z" (table companies.naf_code, source SIRENE)
 *   - Sans point  : "4711Z" ou "4711" (table bodacc_scan.code_naf)
 *
 * Enregistré comme singleton dans AppServiceProvider.
 */
class NafService
{
    // ─────────────────────────────────────────────────────────────────────────
    // Normalisation
    // ─────────────────────────────────────────────────────────────────────────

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

    // ─────────────────────────────────────────────────────────────────────────
    // Labels
    // ─────────────────────────────────────────────────────────────────────────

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

    // ─────────────────────────────────────────────────────────────────────────
    // Familles (Module Cessions)
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Retourne la famille M&A d'un code NAF.
     * Exemple : "47.11Z" → "Commerce alimentaire"
     */
    public function famille(string $code): string
    {
        $normalized = $this->normalize($code);
        $familles   = config('naf.familles', []);
        $catchAll   = null;

        foreach ($familles as $famille => $prefixes) {
            if (empty($prefixes)) {
                $catchAll = $famille; // mémoriser le catch-all (liste vide)
                continue;
            }

            foreach ($prefixes as $prefix) {
                if (str_starts_with($normalized, $prefix)) {
                    return $famille;
                }
            }
        }

        // Retourner le catch-all défini dans config, sinon chaîne par défaut
        return $catchAll ?? 'Autres / Non classé';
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

    // ─────────────────────────────────────────────────────────────────────────
    // Scoring (Module Reprise)
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Score M&A d'attractivité sectorielle (0-30).
     */
    public function scoreValue(string $code): int
    {
        $div = $this->divisionCode($code);

        return (int) config("naf.scores.{$div}", 15); // 15 = score par défaut
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Libellés sous-classes (5 caractères)
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Libellé complet d'un code NAF au niveau sous-classe (5 caractères).
     *
     * Priorité :
     *   1. config/naf_libelles.php   (mapping exact "4711Z" → "Hypermarchés")
     *   2. config/naf.divisions      (fallback sur la division à 2 chiffres)
     *   3. "NAF {div}"               (fallback générique)
     *
     * @param string $code  Code NAF avec ou sans point ("4711Z" ou "47.11Z")
     */
    public function getLibelle(string $code): string
    {
        $normalized = $this->normalize($code); // supprime le point

        // 1. Correspondance exacte sur le code complet (5 chars)
        $libelle = config("naf_libelles.{$normalized}");
        if (!empty($libelle)) {
            return $libelle;
        }

        // 2. Fallback sur la division (2 chiffres)
        return $this->divisionLabel($code);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Génération SQL
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Génère une expression SQL CASE WHEN pour classer un code NAF en famille.
     *
     * @param string $column  Nom de la colonne SQL (ex: "code_naf", "companies.naf_code")
     * @param bool   $withDot true si la colonne contient le format "47.11Z" (avec point),
     *                        false si le format est "4711" (sans point, BODACC)
     *
     * Usage :
     *   ->selectRaw($nafService->buildFamilleSQL('code_naf') . ' AS famille')
     *   ->selectRaw($nafService->buildFamilleSQL('naf_code', withDot: true) . ' AS famille')
     */
    public function buildFamilleSQL(string $column, bool $withDot = false): string
    {
        $familles = config('naf.familles', []);
        $lines    = [];

        // NULL / vide en premier
        $lines[] = "WHEN {$column} IS NULL OR {$column} = '' THEN 'Autres / Non classé'";

        foreach ($familles as $famille => $prefixes) {
            if (empty($prefixes)) {
                continue; // catch-all géré par ELSE
            }

            // Grouper les préfixes par longueur pour générer des IN() compacts
            $byLength = [];
            foreach ($prefixes as $p) {
                $byLength[strlen($p)][] = $p;
            }

            $conditions = [];
            foreach ($byLength as $len => $group) {
                $quoted = implode(',', array_map(fn($v) => "'{$v}'", $group));
                $inList = count($group) === 1
                    ? "= {$quoted}"
                    : "IN ({$quoted})";

                if ($len <= 2 || !$withDot) {
                    // Pas de point dans la colonne ou préfixe court (≤2) : LEFT direct
                    $conditions[] = "LEFT({$column}, {$len}) {$inList}";
                } else {
                    // Colonne avec point : supprimer le point avant LEFT
                    $conditions[] = "LEFT(REPLACE({$column}, '.', ''), {$len}) {$inList}";
                }
            }

            $condStr  = implode(' OR ', $conditions);
            $escaped  = addslashes($famille);
            $lines[]  = "WHEN {$condStr} THEN '{$escaped}'";
        }

        $lines[] = "ELSE 'Autres / Non classé'";

        return "CASE\n        " . implode("\n        ", $lines) . "\n    END";
    }
}
