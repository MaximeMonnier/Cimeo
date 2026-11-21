<?php

namespace App\Services;

use App\Http\Integrations\Insee\GetInseeSirene;
use App\Http\Integrations\Insee\InseeConnector;
use App\Models\BodaccScan;
use App\Services\Insee\InseeService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Enrichissement SIRENE des lignes `bodacc_scan`, gardé par les tâches SIRENE jusqu'au lot 5.
 * La lecture du BODACC est faite par le domaine procédures (ADR-012).
 */
class BodaccScanService
{
    public function __construct(
        protected InseeService $inseeService,
        protected InseeConnector $inseeConnector,
        protected NafService $naf,
    ) {}

    /**
     * Enrichit les enregistrements `bodacc_scan` d'un SIREN via l'API INSEE (SIRENE).
     * Idempotent : aucun appel API si `enriched_at` est déjà renseigné.
     *
     * @param  int  $year  Année à cibler, 2025 si nulle ; ignorée si $allYears.
     */
    public function enrichWithSirene(string $siren, int $year = 0, bool $allYears = false): void
    {
        if (! $allYears) {
            $year = $year ?: 2025;
        }

        // Pas d'appel si toutes les lignes concernées sont déjà enrichies
        $checkQuery = BodaccScan::where('siren', $siren)->whereNull('enriched_at');
        if (! $allYears) {
            $checkQuery->where('scan_year', $year);
        }
        if (! $checkQuery->exists()) {
            return;
        }

        try {
            // Appel structuré via InseeService existant
            $dto = $this->inseeService->fetch($siren);

            // Appel raw via InseeConnector pour sirene_raw (servi du cache 24h si InseeService a déjà appelé)
            $rawResponse = $this->inseeConnector->send(new GetInseeSirene($siren));
            $raw = $rawResponse->json();
            $httpStatus = $rawResponse->status();

            // ⚠️ Ne JAMAIS marquer enriched_at sur une erreur transitoire (429 rate-limit, 5xx).
            // bodacc:enrich-sirene ne re-traite QUE whereNull('enriched_at') : une ligne marquée
            // enriched_at sur un 429 est figée à jamais sans code_naf → "Non classé".
            // Seuls 200 (données réelles) et 404 (SIREN définitivement absent) sont des réponses finales.
            if ($httpStatus !== 200 && $httpStatus !== 404) {
                Log::warning("BodaccScan: SIRENE HTTP {$httpStatus} pour {$siren} — non marqué enriched_at (sera re-tenté)", [
                    'siren' => $siren,
                    'status' => $httpStatus,
                ]);

                return;
            }

            $uniteLegale = $raw['uniteLegale'] ?? [];
            $periode = $uniteLegale['periodesUniteLegale'][0] ?? [];

            $denomination = $this->truncate(
                $periode['denominationUniteLegale']
                    ?? $uniteLegale['denominationUniteLegale']
                    ?? ($dto->name !== 'N/A' ? $dto->name : null),
                255
            );

            $updateQuery = BodaccScan::where('siren', $siren)->whereNull('enriched_at');
            if (! $allYears) {
                $updateQuery->where('scan_year', $year);
            }

            $updateQuery->update([
                // Expression SQL : un `update()` d'Eloquent ne sait pas garder la valeur déjà présente de la ligne.
                'raison_sociale' => DB::raw(
                    'COALESCE(raison_sociale, '.DB::connection()->getPdo()->quote($denomination ?? '').')'
                ),
                // `truncate` par-dessus `toCanonical()` : varchar(6) en mode strict, une valeur
                // non-code plus longue ferait échouer l'enrichissement.
                'code_naf' => $this->truncate($this->naf->toCanonical(
                    $periode['activitePrincipaleUniteLegale'] ?? $dto->activity
                ), 6),
                'tranche_effectif' => $uniteLegale['trancheEffectifsUniteLegale']
                                              ?? ($dto->effectifs !== null ? (string) $dto->effectifs : null),
                'forme_juridique' => $this->truncate(
                    $periode['categorieJuridiqueUniteLegale'] ?? null,
                    100
                ),
                'date_creation_entreprise' => $uniteLegale['dateCreationUniteLegale'] ?? $dto->creationDate,
                'sirene_raw' => json_encode($raw),
                'enriched_at' => now(),
            ]);

        } catch (\Throwable $e) {
            Log::warning("BodaccScan: enrichissement INSEE échoué pour {$siren}", [
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function truncate(?string $value, int $maxLength): ?string
    {
        if ($value === null) {
            return null;
        }

        return mb_strlen($value) > $maxLength ? mb_substr($value, 0, $maxLength) : $value;
    }
}
