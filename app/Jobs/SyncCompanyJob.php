<?php

namespace App\Jobs;

use App\Services\Company\CompanySynchronizer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SyncCompanyJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public string $siren)
    {
    }

    public function handle(CompanySynchronizer $syncer): void
    {
        try {
            $syncer->sync($this->siren);
        } catch (\Throwable $e) {
            Log::error("SyncCompanyJob: erreur sync SIREN {$this->siren}", [
                'siren'     => $this->siren,
                'exception' => $e,
            ]);
            throw $e;
        }
    }
}
