<?php

/**
 * Lecteur de l'échantillon du lot 6 (`database/audit/echantillon-sources.sql`), partagé par
 * `database/audit/mesure-comptes-inpi.php` (#470) et les essais de #471 et #472, par `require`.
 *
 * Il démarre l'app (configuration, cache, clients Saloon), lit l'échantillon, espace les appels et
 * fait une pause après chaque paquet de SIREN, ces trois valeurs données par l'appelant, et s'arrête
 * après PANNES_DE_SUITE_MAX pannes de suite. Il ne passe pas par la porte des appels externes
 * (`App\Domaines\Commun\AppelsExternes\Porte`) : l'INPI n'est pas un service de
 * `config/appels_externes.php` (son client neuf relève du lot 7) et rien ne s'écrit en base. Les clés
 * d'essai de #471 et #472 se lisent dans `storage/app/audit/cles-essai.json`, hors du dépôt, jamais
 * par `env()`.
 */

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

final class EchantillonSources
{
    /** Même règle que `Banc::PANNES_DE_SUITE_MAX` (`app/Domaines/Commun/Comparaison/Banc.php`). */
    public const PANNES_DE_SUITE_MAX = 3;

    private const LIGNE = '/^(cible|vendeur)\t([0-9]{9})$/';

    /**
     * @param  list<array{0: string, 1: string}>  $lignes  population et SIREN
     */
    private function __construct(private readonly array $lignes) {}

    public static function lire(string $chemin): self
    {
        $contenu = is_file($chemin) ? file($chemin, FILE_IGNORE_NEW_LINES) : false;

        if ($contenu === false) {
            throw new RuntimeException("Échantillon illisible : {$chemin}");
        }

        $lignes = [];

        foreach ($contenu as $rang => $ligne) {
            if (preg_match(self::LIGNE, $ligne, $parties) !== 1) {
                throw new RuntimeException('Échantillon : ligne '.($rang + 1).' hors du format `<population>\t<siren>`.');
            }

            $lignes[] = [$parties[1], $parties[2]];
        }

        if ($lignes === []) {
            throw new RuntimeException("Échantillon vide : {$chemin}");
        }

        return new self($lignes);
    }

    /**
     * Clés d'essai des services de #471 et #472 ; fichier absent : aucune clé.
     *
     * @return array<string, mixed>
     */
    public static function clesEssai(): array
    {
        $chemin = storage_path('app/audit/cles-essai.json');

        if (! is_file($chemin)) {
            return [];
        }

        $cles = json_decode((string) file_get_contents($chemin), true, flags: JSON_THROW_ON_ERROR);

        if (! is_array($cles)) {
            throw new RuntimeException("Clés d'essai : {$chemin} n'est pas un objet JSON.");
        }

        return $cles;
    }

    /**
     * Une panne : aucune réponse (statut nul), 429 ou 5xx.
     */
    public static function estPanne(?int $statut): bool
    {
        return $statut === null || $statut === 429 || $statut >= 500;
    }

    public function nombre(): int
    {
        return count($this->lignes);
    }

    /**
     * @return list<array{0: string, 1: string}> population et SIREN, dans l'ordre de l'échantillon
     */
    public function lignes(): array
    {
        return $this->lignes;
    }

    /**
     * L'échantillon sans les SIREN que `$dejaLu` écarte : une reprise ne relit que ce qui manque.
     *
     * @param  Closure(string, string): bool  $dejaLu  population et SIREN
     */
    public function sauf(Closure $dejaLu): self
    {
        return new self(array_values(array_filter(
            $this->lignes,
            fn (array $ligne): bool => ! $dejaLu($ligne[0], $ligne[1]),
        )));
    }

    /**
     * Appelle `$appel` pour chaque SIREN, dans l'ordre de l'échantillon, avec `$espacementMs`
     * millisecondes entre deux appels et `$pauseS` secondes après chaque paquet de `$paquet` SIREN.
     *
     * @param  Closure(string, string): ?bool  $appel  population et SIREN ; rend true sur une panne,
     *                                                 false sinon, null pour arrêter le parcours
     * @return bool false si le parcours s'est arrêté après PANNES_DE_SUITE_MAX pannes de suite ;
     *              un arrêt demandé par `$appel` rend true
     */
    public function parcourir(int $espacementMs, int $paquet, int $pauseS, Closure $appel): bool
    {
        $pannesDeSuite = 0;
        $total = count($this->lignes);

        foreach ($this->lignes as $rang => [$population, $siren]) {
            if ($rang > 0 && $rang % $paquet === 0) {
                fwrite(STDERR, sprintf("%d/%d SIREN lus, pause de %d s\n", $rang, $total, $pauseS));
                sleep($pauseS);
            } elseif ($rang > 0) {
                usleep($espacementMs * 1000);
            }

            $panne = $appel($population, $siren);

            if ($panne === null) {
                return true;
            }

            $pannesDeSuite = $panne ? $pannesDeSuite + 1 : 0;

            if ($pannesDeSuite >= self::PANNES_DE_SUITE_MAX) {
                fwrite(STDERR, sprintf("Arrêt après %d pannes de suite, au SIREN %d/%d\n", $pannesDeSuite, $rang + 1, $total));

                return false;
            }
        }

        return true;
    }
}
