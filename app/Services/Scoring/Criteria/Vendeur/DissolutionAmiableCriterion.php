<?php

namespace App\Services\Scoring\Criteria\Vendeur;

use Illuminate\Support\Facades\DB;

/**
 * Critère : Dissolution amiable déclarée au BODACC
 *
 * Détecte les entreprises qui ont officiellement déclaré leur dissolution dans
 * les modifications BODACC. Une dissolution amiable (à l'initiative du dirigeant)
 * publiée au RCS est un signal fort de cession imminente des actifs / fonds de commerce.
 *
 * Source : table `bodacc_scan` — champ `modificationsgenerales` dans `bodacc_raw` JSON
 * Mots-clés détectés : "dissolution", "liquidation amiable"
 *
 * Contexte : 49 211 enregistrements de ce type dans la base (mai 2026).
 *
 * Max : 12 pts
 */
class DissolutionAmiableCriterion implements VendeurCriterionInterface
{
    /** Fenêtre de détection : modifications des 36 derniers mois */
    private const WINDOW_MONTHS = 36;

    public function getName(): string
    {
        return 'dissolution_amiable';
    }

    /**
     * Critère bonus : s'ajoute directement au score normalisé sans gonfler le dénominateur.
     * 49k dissolutions dans la base → traiter comme exception, pas comme norme.
     */
    public function isBonus(): bool
    {
        return true;
    }

    public function evaluate(array $data): array
    {
        $siren = $data['siren'] ?? null;

        if (! $siren) {
            return ['score' => 0, 'max' => 12, 'details' => 'SIREN indisponible'];
        }

        $cutoff = now()->subMonths(self::WINDOW_MONTHS)->format('Y-m-d');

        $record = DB::table('bodacc_scan')
            ->where('siren', $siren)
            ->where('type_annonce', 'modification')
            ->where('date_publication', '>=', $cutoff)
            // ⚠️ `bodacc_raw` est une colonne JSON : MySQL la collationne en BINAIRE, donc un
            //    `LIKE` direct y est sensible à la casse, contrairement au reste de la base.
            //    Mesuré avant correctif : 38 082 lignes matchées sur les 55 632 qui contiennent le
            //    mot — 31,5 % des dissolutions ne déclenchaient jamais leurs 12 points.
            ->where(function ($q) {
                $q->whereRaw('LOWER(bodacc_raw) LIKE ?', ['%dissolution%'])
                  ->orWhereRaw('LOWER(bodacc_raw) LIKE ?', ['%liquidation amiable%']);
            })
            ->orderByDesc('date_publication')
            ->select(['date_publication', 'bodacc_raw'])
            ->first();

        if (! $record) {
            return ['score' => 0, 'max' => 12, 'details' => 'Aucune dissolution amiable déclarée au BODACC'];
        }

        $date = substr($record->date_publication ?? '', 0, 10);

        // Extraire le libellé exact depuis le JSON si disponible
        $raw        = is_string($record->bodacc_raw) ? json_decode($record->bodacc_raw, true) : null;
        $descriptif = null;

        if (is_array($raw)) {
            $modifRaw = $raw['fields']['modificationsgenerales'] ?? null;

            if (is_array($modifRaw)) {
                $descriptif = $modifRaw['descriptif'] ?? null;
            } elseif (is_string($modifRaw)) {
                $inner = json_decode($modifRaw, true);

                if (is_array($inner)) {
                    $descriptif = $inner['descriptif'] ?? null;
                } else {
                    $descriptif = $modifRaw;
                }
            }
        }

        $motif = $descriptif
            ? '"' . substr(strip_tags((string) $descriptif), 0, 80) . '"'
            : 'dissolution déclarée';

        $detail = "Dissolution amiable publiée au BODACC le {$date} : {$motif}";

        return ['score' => 12, 'max' => 12, 'details' => $detail];
    }
}
