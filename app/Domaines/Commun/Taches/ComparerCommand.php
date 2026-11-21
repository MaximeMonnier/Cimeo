<?php

namespace App\Domaines\Commun\Taches;

use App\Domaines\Commun\Comparaison\Banc;
use App\Domaines\Commun\Comparaison\Rapport;
use Illuminate\Console\Command;

/**
 * Lancée à la main avant une bascule : elle n'entre dans aucune chaîne (ADR-011).
 */
final class ComparerCommand extends Command
{
    protected $signature = 'domaines:comparer
        {domaine : nom inscrit dans config/comparaison.php}
        {--echantillon=1000 : nombre de clés à comparer}
        {--exemples=5 : exemples montrés par colonne}';

    protected $description = 'Compare ce que le nouveau code d\'un domaine écrirait à ce que l\'ancien a écrit, sans rien garder en base';

    public function handle(Banc $banc): int
    {
        $domaine = (string) $this->argument('domaine');
        $classe = config('comparaison.domaines')[$domaine] ?? null;

        if ($classe === null) {
            $this->error("Domaine sans comparaison inscrite dans config/comparaison.php : {$domaine}.");

            return self::FAILURE;
        }

        $echantillon = filter_var($this->option('echantillon'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $exemples = filter_var($this->option('exemples'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

        if ($echantillon === false || $exemples === false) {
            $this->error('--echantillon attend un entier d\'au moins 1, --exemples un entier d\'au moins 0.');

            return self::FAILURE;
        }

        $rapport = $banc->comparer(app($classe), $echantillon, $exemples);

        $this->afficher($rapport);

        return $rapport->clesEnErreur() === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function afficher(Rapport $rapport): void
    {
        $this->table(
            ['colonne', 'identiques', 'différents', 'absents de l\'ancien', 'absents du nouveau'],
            array_map(
                fn (string $colonne, array $compte): array => [
                    $colonne,
                    $compte['identiques'],
                    $compte['differents'],
                    $compte['absents_ancien'],
                    $compte['absents_nouveau'],
                ],
                array_keys($rapport->colonnes()),
                $rapport->colonnes(),
            ),
        );

        foreach ($rapport->colonnes() as $colonne => $compte) {
            foreach ($compte['exemples'] as [$cle, $ancien, $nouveau]) {
                $this->line("{$colonne} · clé {$cle} : ancien {$this->valeur($ancien)}, nouveau {$this->valeur($nouveau)}");
            }
        }

        $this->line("Clés en erreur : {$rapport->clesEnErreur()}");

        if ($rapport->premiereErreur() !== null) {
            $this->error("Première erreur : {$rapport->premiereErreur()}");
        }

        if ($rapport->arret() !== null) {
            $this->error("Comparaison arrêtée : {$rapport->arret()}");
        }
    }

    private function valeur(?string $valeur): string
    {
        return $valeur === null ? 'null' : "« {$valeur} »";
    }
}
