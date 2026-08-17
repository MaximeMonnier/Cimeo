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
