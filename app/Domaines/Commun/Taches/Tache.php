<?php

namespace App\Domaines\Commun\Taches;

use App\Models\TacheAvancement;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Console\Input\InputOption;
use Throwable;

/**
 * Commande du code réécrit qui reprend où elle s'est arrêtée et rend ses échecs visibles
 * (ADR-011, règles 4 et 5 de l'ADR-010). Une tâche avance par clé ou par jour, jamais les deux.
 */
abstract class Tache extends Command
{
    private int $traites = 0;

    private int $echecs = 0;

    private ?string $premiereErreur = null;

    public function __construct()
    {
        parent::__construct();

        $this->addOption('depuis-le-debut', null, InputOption::VALUE_NONE, 'Efface le point de reprise avant de lancer la tâche');
    }

    final public function handle(): int
    {
        $this->traites = 0;
        $this->echecs = 0;
        $this->premiereErreur = null;

        if ($this->option('depuis-le-debut')) {
            TacheAvancement::query()->where('tache', $this->getName())->delete();
        }

        try {
            $this->executer();
        } catch (Throwable $erreur) {
            $this->echec($erreur);
        }

        $this->line("traités : {$this->traites}, échecs : {$this->echecs}");

        return $this->echecs > 0 ? self::FAILURE : self::SUCCESS;
    }

    abstract protected function executer(): void;

    /**
     * Chaîne dont `taches:enchainer` lance cette tâche ; `null` : hors de toute chaîne.
     */
    public function chaine(): ?string
    {
        return null;
    }

    /**
     * @return list<string> noms des commandes de la même chaîne qui doivent avoir réussi avant
     */
    public function apres(): array
    {
        return [];
    }

    protected function traite(int $nombre = 1): void
    {
        $this->traites += $nombre;
    }

    /**
     * @param  array<string, mixed>  $contexte
     */
    protected function echec(Throwable|string $motif, array $contexte = []): void
    {
        $message = $motif instanceof Throwable ? $motif->getMessage() : $motif;

        $this->echecs++;
        $this->premiereErreur ??= $message;

        if ($motif instanceof Throwable) {
            $contexte['exception'] = $motif;
        }

        Log::warning("Tâche {$this->getName()} : échec", ['motif' => $message] + $contexte);
    }

    protected function position(): ?string
    {
        return TacheAvancement::query()->where('tache', $this->getName())->value('position');
    }

    protected function avancer(?string $position): void
    {
        TacheAvancement::query()->updateOrCreate(['tache' => $this->getName()], ['position' => $position]);
    }

    /**
     * Parcourt dans l'ordre de la clé, tri de `$requete` retiré : la reprise filtre sur la clé.
     * Une exception dans `$lot` laisse la position au dernier lot fini ; un parcours terminé
     * efface la position, pour que le passage suivant reparte du début. Un `orWhere` de `$requete`
     * se groupe dans une fermeture : sinon il échappe à la borne de clé et le parcours ne finit pas.
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $requete
     * @param  Closure(Collection<int, \Illuminate\Database\Eloquent\Model>): void  $lot
     */
    protected function parcourirParCle(Builder $requete, int $taille, Closure $lot): void
    {
        $position = $this->position();

        (clone $requete)
            ->reorder()
            ->when($position !== null, fn (Builder $suite): Builder => $suite->where($requete->getModel()->getKeyName(), '>', $position))
            ->chunkById($taille, function (Collection $lignes) use ($lot): void {
                $lot($lignes);

                $this->avancer((string) $lignes->last()->getKey());
            });

        $this->avancer(null);
    }

    /**
     * Du lendemain du dernier jour couvert (`$premierJour` sans position) à `$dernierJour` inclus.
     *
     * @return list<CarbonImmutable>
     */
    protected function joursACouvrir(CarbonImmutable $premierJour, CarbonImmutable $dernierJour): array
    {
        $position = $this->position();

        $jour = $position === null
            ? $premierJour->startOfDay()
            : CarbonImmutable::parse($position, $premierJour->getTimezone())->addDay();

        $jours = [];

        while ($jour->lessThanOrEqualTo($dernierJour)) {
            $jours[] = $jour;
            $jour = $jour->addDay();
        }

        return $jours;
    }

    protected function jourCouvert(CarbonImmutable $jour): void
    {
        $this->avancer($jour->toDateString());
    }

    public function bilan(): Bilan
    {
        return new Bilan($this->traites, $this->echecs, $this->premiereErreur);
    }
}
