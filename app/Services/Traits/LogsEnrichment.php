<?php

namespace App\Services\Traits;

use App\Models\Company;
use App\Models\EnrichmentLog;

/**
 * Centralise la création des logs d'enrichissement dans enrichment_logs.
 *
 * Chaque service doit implémenter getEnrichmentSourceType() pour déclarer
 * son identifiant de source (ex: 'annuaire', 'pappers', 'legifrance'…).
 */
trait LogsEnrichment
{
    /**
     * Identifiant de la source d'enrichissement à stocker dans source_type.
     * Doit être implémenté par la classe utilisatrice.
     */
    abstract protected function getEnrichmentSourceType(): string;

    /**
     * Crée un enregistrement dans enrichment_logs.
     *
     * @param float $startTime  Résultat de microtime(true) au début de l'opération
     */
    protected function logEnrichment(
        Company $company,
        string $status,
        int $added,
        int $updated,
        int $deleted,
        ?string $errorMessage,
        float $startTime
    ): void {
        EnrichmentLog::create([
            'company_id'      => $company->id,
            'source_type'     => $this->getEnrichmentSourceType(),
            'status'          => $status,
            'records_added'   => $added,
            'records_updated' => $updated,
            'records_deleted' => $deleted,
            'error_message'   => $errorMessage,
            'duration_ms'     => (int) ((microtime(true) - $startTime) * 1000),
        ]);
    }
}
