<?php

namespace App\Domaines\Commun\Taches;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Models\TacheAvancement;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Console\Input\InputOption;
use Throwable;

/**
 * Commande du code réécrit qui reprend où elle s'est arrêtée et rend ses échecs visibles
 * (ADR-011, règles 4 et 5 de l'ADR-010). Une tâche avance par clé ou par jour, jamais les deux.
 */
abstract class Tache extends Command
{
    use OptionEntiere;

    /** Atteint dans un parcours borné, le service appelé est tenu pour en panne (ADR-013). */
    protected const ECHECS_DE_SUITE_MAX = 3;

    /** Lignes lues par requête dans un parcours borné. */
    private const LOT_BORNE = 1000;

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
     * @return list<string> noms des commandes de la même chaîne qui doivent être passées avant
     *                      (`taches:enchainer` dit quand un échec de l'une empêche celle-ci)
     */
    public function apres(): array
    {
        return [];
    }

    /**
     * Vrai : un passage en échec qui n'a rien traité empêche les tâches qui attendent celle-ci. Faux
     * seulement pour une tâche dont l'échec laisse intactes les données que lisent ses suivantes.
     */
    public function echecBloquant(): bool
    {
        return true;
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

    /**
     * Lance `$travail` sous un verrou partagé entre app, scheduler et queue (store `database`), libéré
     * à la fin, exception comprise ; au-delà de `$secondes`, un travail est tenu pour mort et le
     * verrou se libère. Verrou déjà pris : un échec compté, rien n'est lancé.
     *
     * @param  Closure(): void  $travail
     */
    protected function sousVerrou(string $nom, int $secondes, Closure $travail): void
    {
        $verrou = Cache::lock($nom, $secondes);

        if (! $verrou->get()) {
            $this->echec('chargement déjà en cours');

            return;
        }

        try {
            $travail();
        } finally {
            $verrou->release();
        }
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
     * Un lot se lit par `lot()`.
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $requete
     * @param  Closure(Collection<int, \Illuminate\Database\Eloquent\Model>): void  $lot
     */
    protected function parcourirParCle(Builder $requete, int $taille, Closure $lot): void
    {
        $position = $this->position();

        do {
            [$cles, $lignes] = $this->lot($requete, $position, $taille);

            if ($lignes->isNotEmpty()) {
                $lot($lignes);
            }

            if ($cles !== []) {
                $position = (string) end($cles);
                $this->avancer($position);
            }
        } while (count($cles) === $taille);

        $this->avancer(null);
    }

    /**
     * Les `$taille` clés de `$requete` qui suivent `$apres`, puis leurs lignes, dans l'ordre de la
     * clé. Seules les clés se trient, quel que soit le `select` de `$requete` : trier des lignes
     * entières (colonnes JSON comprises) dépasse la mémoire de tri de MySQL (« Out of sort memory »,
     * #589). Les lignes se chargent par leurs clés, sans tri en base, rangées dans l'ordre des clés
     * lues, avec les colonnes et relations demandées par `$requete`, qui les
     * filtre de nouveau : une ligne sortie de la sélection entre les deux lectures n'est pas rendue.
     *
     * @template TModele of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModele>  $requete
     * @return array{0: list<int|string>, 1: Collection<int, TModele>} les clés lues et leurs lignes
     */
    private function lot(Builder $requete, ?string $apres, int $taille): array
    {
        $cle = $requete->getModel()->getQualifiedKeyName();

        $cles = (clone $requete)
            ->toBase()
            ->select($cle)
            ->reorder($cle)
            ->when($apres !== null, fn (QueryBuilder $suite): QueryBuilder => $suite->where($cle, '>', $apres))
            ->limit($taille)
            ->pluck($cle)
            ->all();

        if ($cles === []) {
            return [[], $requete->getModel()->newCollection()];
        }

        $rang = array_flip($cles);

        $lignes = (clone $requete)
            ->reorder()
            ->whereKey($cles)
            ->get()
            ->sortBy(fn (Model $ligne): int => $rang[$ligne->getKey()])
            ->values();

        return [$cles, $lignes];
    }

    /**
     * L'option `--limite` de la tâche, entier positif ; sinon un échec est compté et rien n'est rendu.
     */
    protected function limite(): ?int
    {
        $limite = $this->optionEntiere('limite', 1);

        if ($limite === null) {
            $this->echec('--limite doit être un entier positif');

            return null;
        }

        return $limite;
    }

    /**
     * Erreur qui compte parmi les pannes de suite d'un parcours (`ECHECS_DE_SUITE_MAX`) : toute
     * exception autre qu'un échec d'appel, et l'échec d'appel d'un service indisponible ; un refus
     * propre à la ligne (4xx, réponse mal formée) n'en est pas une.
     */
    protected function estUnePanne(Throwable $erreur): bool
    {
        return ! $erreur instanceof EchecAppelExterne || $erreur->estUnePanne();
    }

    /**
     * Essaie au plus `$limite` lignes de `$requete`, dans l'ordre de la clé, tri de `$requete`
     * retiré, à partir de la position, en lisant par lots (`lot()`). `$traiter` rend vrai pour une ligne
     * traitée (comptée, position posée après elle), faux pour une ligne passée, qui ne compte pas
     * dans la limite. Une exception est un échec compté, qui compte dans la limite, et la ligne est
     * passée ; après trois pannes de suite (`estUnePanne()`, ou toute autre exception qu'un échec
     * d'appel), le parcours s'arrête, position laissée avant elles : le passage suivant les relit en
     * premier. Un refus propre à la ligne (4xx, réponse mal formée) ne compte pas parmi les pannes,
     * sans quoi trois lignes refusées à chaque passage arrêteraient la tâche pour de bon, au même
     * endroit, et remet leur compte à zéro : le service a répondu. Limite atteinte, la position est la dernière ligne
     * essayée ; requête épuisée avant, elle est effacée, pour que le passage suivant reparte du
     * début. Une `ArretDeTache` levée par `$traiter` n'est pas comptée parmi les pannes : elle arrête le
     * passage, position laissée avant la ligne en cours. Un `orWhere` de `$requete` se groupe dans
     * une fermeture, comme pour `parcourirParCle()`.
     *
     * @template TModele of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModele>  $requete
     * @param  Closure(TModele): bool  $traiter
     * @param  (Closure(TModele): array<string, mixed>)|null  $contexte  journalisé avec un échec
     */
    protected function parcourirParCleBorne(Builder $requete, int $limite, Closure $traiter, ?Closure $contexte = null): void
    {
        $curseur = $this->position();
        $essais = 0;
        $echecsDeSuite = 0;

        do {
            [$cles, $lignes] = $this->lot($requete, $curseur, self::LOT_BORNE);

            foreach ($lignes as $ligne) {
                try {
                    $traitee = $traiter($ligne);
                } catch (ArretDeTache $arret) {
                    // Remonte à `handle()`, qui compte l'échec : la position reste avant la ligne en cours.
                    throw $arret;
                } catch (Throwable $erreur) {
                    $this->echec($erreur, ['cle' => $ligne->getKey()] + ($contexte === null ? [] : $contexte($ligne)));
                    $echecsDeSuite = $this->estUnePanne($erreur) ? $echecsDeSuite + 1 : 0;

                    if ($echecsDeSuite >= self::ECHECS_DE_SUITE_MAX) {
                        $this->warn('Arrêt après '.self::ECHECS_DE_SUITE_MAX.' échecs de suite : service en panne.');

                        return;
                    }

                    $traitee = null;
                }

                if ($traitee === true) {
                    $echecsDeSuite = 0;
                    $this->traite();
                    $this->avancer((string) $ligne->getKey());
                }

                if ($traitee !== false && ++$essais >= $limite) {
                    $this->avancer((string) $ligne->getKey());

                    return;
                }
            }

            $curseur = $cles === [] ? $curseur : (string) end($cles);
        } while (count($cles) === self::LOT_BORNE);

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
