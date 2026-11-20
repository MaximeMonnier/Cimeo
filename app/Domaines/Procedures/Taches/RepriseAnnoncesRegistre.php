<?php

namespace App\Domaines\Procedures\Taches;

use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Procedures\Regles\LectureAnnonce;
use App\Models\BodaccScan;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Relit dans le JSON brut des anciennes lignes du registre l'identifiant et le numéro de
 * l'annonce, et le nom resté vide, par la règle de `LectureAnnonce` (H7, #392 ; R3, ADR-012).
 * Rien d'autre ne change. Hors de toute chaîne : lancée une fois, à la main, à la bascule.
 */
final class RepriseAnnoncesRegistre extends Tache
{
    private const TAILLE_LOT = 500;

    protected $signature = 'procedures:reprendre-registre';

    protected $description = 'Reprend identifiant, numéro et nom vide des anciennes annonces du registre depuis leur JSON brut';

    protected function executer(): void
    {
        $this->parcourirParCle(
            BodaccScan::query()->whereNull('annonce_id'),
            self::TAILLE_LOT,
            fn (Collection $lignes) => DB::transaction(fn () => $lignes->each($this->reprendre(...))),
        );
    }

    private function reprendre(BodaccScan $ligne): void
    {
        $champs = $ligne->bodacc_raw['fields'] ?? null;

        if (! is_array($champs)) {
            return;
        }

        $lecture = LectureAnnonce::registre($champs);
        $ligne->annonce_id = $lecture['annonce_id'];
        $ligne->numero_annonce = $lecture['numero_annonce'] ?? $ligne->numero_annonce;

        if (($ligne->raison_sociale === null || trim($ligne->raison_sociale) === '') && $lecture['raison_sociale'] !== null) {
            $ligne->raison_sociale = $lecture['raison_sociale'];
        }

        if ($ligne->isDirty()) {
            $ligne->save();
            $this->traite();
        }
    }
}
