<?php

namespace App\Domaines\Commun\Taches;

use App\Models\CronRun;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Symfony\Component\Console\Input\ArrayInput;
use Throwable;

/**
 * Lance les tâches d'une chaîne dans l'ordre de leurs dépendances et journalise chacune dans
 * `cron_runs` (ADR-011). Une chaîne mal décrite est refusée avant tout lancement.
 */
final class EnchainerCommand extends Command
{
    private const LONGUEUR_MAX_ERREUR = 2000;

    protected $signature = 'taches:enchainer {chaine : nom de la chaîne}';

    protected $description = 'Lance les tâches d\'une chaîne dans l\'ordre de leurs dépendances';

    public function handle(): int
    {
        $chaine = (string) $this->argument('chaine');
        $taches = $this->tachesDeLaChaine($chaine);

        if ($taches === []) {
            $this->line("Aucune tâche dans la chaîne {$chaine}.");

            return self::SUCCESS;
        }

        $horsChaine = $this->dependancesHorsChaine($taches);

        if ($horsChaine !== []) {
            $this->error("Dépendances hors de la chaîne {$chaine} : ".implode(' ; ', $horsChaine));

            return self::FAILURE;
        }

        [$ordre, $bloquees] = $this->ordonner($taches);

        if ($bloquees !== []) {
            $this->error("Cycle de dépendances dans la chaîne {$chaine} : ".implode(', ', $this->tachesDuCycle($bloquees)));

            return self::FAILURE;
        }

        $statuts = [];
        $bloquantes = [];

        foreach ($ordre as $nom => $tache) {
            [$statuts[$nom], $bloquantes[$nom]] = $this->passer($tache, $bloquantes);
        }

        return array_diff($statuts, ['success']) === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return array<string, Tache> rangées par nom croissant
     */
    private function tachesDeLaChaine(string $chaine): array
    {
        $taches = [];

        foreach ($this->getApplication()->all() as $commande) {
            if ($commande instanceof Tache && $commande->chaine() === $chaine) {
                $taches[(string) $commande->getName()] = $commande;
            }
        }

        ksort($taches, SORT_STRING);

        return $taches;
    }

    /**
     * @param  array<string, Tache>  $taches
     * @return list<string>
     */
    private function dependancesHorsChaine(array $taches): array
    {
        $horsChaine = [];

        foreach ($taches as $nom => $tache) {
            foreach (array_diff($tache->apres(), array_keys($taches)) as $dependance) {
                $horsChaine[] = "{$nom} attend {$dependance}";
            }
        }

        return $horsChaine;
    }

    /**
     * À chaque tour passe la première tâche, par nom, dont toutes les dépendances sont placées.
     *
     * @param  array<string, Tache>  $restantes  rangées par nom croissant
     * @return array{0: array<string, Tache>, 1: array<string, Tache>} l'ordre, puis les tâches qu'un cycle bloque
     */
    private function ordonner(array $restantes): array
    {
        $ordre = [];

        do {
            $prete = Arr::first(
                $restantes,
                fn (Tache $tache): bool => array_diff($tache->apres(), array_keys($ordre)) === [],
            );

            if ($prete !== null) {
                $ordre[(string) $prete->getName()] = $prete;
                unset($restantes[$prete->getName()]);
            }
        } while ($prete !== null);

        return [$ordre, $restantes];
    }

    /**
     * Retire des tâches bloquées celles qui ne sont bloquées qu'en aval d'un cycle : personne
     * parmi les restantes ne les attend.
     *
     * @param  array<string, Tache>  $bloquees
     * @return list<string>
     */
    private function tachesDuCycle(array $bloquees): array
    {
        do {
            $avant = count($bloquees);
            $attendues = array_merge(...array_values(array_map(fn (Tache $tache): array => $tache->apres(), $bloquees)));
            $bloquees = array_intersect_key($bloquees, array_flip($attendues));
        } while (count($bloquees) < $avant);

        return array_keys($bloquees);
    }

    /**
     * Une tâche passée bloque celles qui l'attendent quand elle n'a pas été lancée, quand elle s'est
     * arrêtée avant ou hors de son exécution (exception levée par `run()`), ou quand elle finit en
     * échec sans avoir rien traité et que son échec est bloquant (`Tache::echecBloquant()`). Une tâche
     * qui finit en échec après avoir traité des lignes laisse passer la suite : ses lignes en échec
     * restent à traiter au passage suivant, et son statut `failed` reste au journal.
     *
     * @param  array<string, bool>  $bloquantes  tâches déjà passées : vrai pour celles qui bloquent la suite
     * @return array{0: string, 1: bool} le statut journalisé, puis vrai si la tâche bloque la suite
     */
    private function passer(Tache $tache, array $bloquantes): array
    {
        $enEchec = array_filter($tache->apres(), fn (string $dependance): bool => $bloquantes[$dependance]);

        if ($enEchec !== []) {
            $motif = 'non lancée : '.implode(', ', array_unique($enEchec)).' en échec';
            $this->warn("{$tache->getName()} {$motif}");
            $this->journaliser($tache, 'ignored', erreur: $motif);

            return ['ignored', true];
        }

        $debut = hrtime(true);

        try {
            $code = $tache->run(new ArrayInput([]), $this->output);
        } catch (Throwable $erreur) {
            $this->error("{$tache->getName()} : {$erreur->getMessage()}");
            $this->journaliser($tache, 'failed', $this->millisecondesDepuis($debut), erreur: $erreur->getMessage());

            return ['failed', true];
        }

        $statut = $code === self::SUCCESS ? 'success' : 'failed';
        $bilan = $tache->bilan();
        $this->journaliser($tache, $statut, $this->millisecondesDepuis($debut), $bilan, $bilan->premiereErreur);

        return [$statut, $statut === 'failed' && $bilan->traites === 0 && $tache->echecBloquant()];
    }

    private function millisecondesDepuis(int $debut): int
    {
        return (int) round((hrtime(true) - $debut) / 1_000_000);
    }

    private function journaliser(Tache $tache, string $statut, ?int $dureeMs = null, ?Bilan $bilan = null, ?string $erreur = null): void
    {
        CronRun::query()->create([
            'command' => $tache->getName(),
            'status' => $statut,
            'runtime_ms' => $dureeMs,
            'traites' => $bilan?->traites,
            'echecs' => $bilan?->echecs,
            'erreur' => $erreur === null ? null : mb_substr($erreur, 0, self::LONGUEUR_MAX_ERREUR),
            'ran_at' => now(),
        ]);
    }
}
