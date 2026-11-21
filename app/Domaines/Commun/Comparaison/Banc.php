<?php

namespace App\Domaines\Commun\Comparaison;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Porte;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Compare, clé par clé, ce que le nouveau code écrirait à ce que l'ancien a écrit, sans rien
 * garder en base (ADR-011). Une transaction courte par clé : les lignes de prod ne restent pas
 * verrouillées et les compteurs de la limite, écrits hors transaction, ne sont pas annulés.
 */
final class Banc
{
    /** Atteint, le service appelé par `preparer()` est tenu pour en panne : la suite n'est pas essayée (ADR-013). */
    private const PANNES_DE_SUITE_MAX = 3;

    public function __construct(private readonly Porte $porte) {}

    public function comparer(Comparable $comparable, int $echantillon, int $exemples): Rapport
    {
        $rapport = new Rapport($exemples);
        $pannesDeSuite = 0;

        foreach ($comparable->cles($echantillon) as $cle) {
            try {
                $ancien = $comparable->ancien($cle);
                $prepare = $comparable->preparer($cle);
                $nouveau = $this->calculerPuisAnnuler($comparable, $cle, $prepare);
            } catch (Throwable $erreur) {
                $rapport->noterErreur($erreur->getMessage());
                $pannesDeSuite = $erreur instanceof EchecAppelExterne && $erreur->estUnePanne() ? $pannesDeSuite + 1 : 0;

                if ($pannesDeSuite >= self::PANNES_DE_SUITE_MAX) {
                    $rapport->noterArret('arrêt après '.self::PANNES_DE_SUITE_MAX.' pannes de suite d\'un service extérieur');

                    break;
                }

                continue;
            }

            $pannesDeSuite = 0;
            $rapport->noterCle($cle, $ancien, $nouveau);
        }

        return $rapport;
    }

    /**
     * @return array<string, scalar|null>
     */
    private function calculerPuisAnnuler(Comparable $comparable, int|string $cle, mixed $prepare): array
    {
        $niveau = DB::transactionLevel();
        DB::beginTransaction();

        try {
            return $this->porte->sansAppels(fn (): array => $comparable->nouveau($cle, $prepare));
        } finally {
            // Au niveau d'origine : une transaction que `nouveau()` aurait laissée ouverte part aussi.
            DB::rollBack($niveau);
        }
    }
}
