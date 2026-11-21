<?php

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Porte;
use App\Domaines\Commun\Comparaison\Banc;
use App\Domaines\Commun\Comparaison\Comparable;
use App\Domaines\Commun\Comparaison\Rapport;
use App\Models\CronRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\Support\AppelsExternes\LireEssai;
use Tests\Support\AppelsExternes\ServiceEssaiConnector;
use Tests\Support\Comparaison\ComparableEssai;
use Tests\Support\Comparaison\ComparableQuiAppelleLaPorteEssai;
use Tests\Support\Comparaison\ComparableQuiEcritEssai;
use Tests\Support\Comparaison\ComparableQuiLeveEssai;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Carbon::setTestNow('2026-11-08 10:00:00');
    Sleep::fake(syncWithCarbon: true);
    config(['appels_externes.services.essai' => ['par_minute' => 1000, 'envois' => 1, 'pause_ms' => 100]]);
});

function comparerAuBanc(Comparable $comparable, int $echantillon = 1000, int $exemples = 5): Rapport
{
    return app(Banc::class)->comparer($comparable, $echantillon, $exemples);
}

/**
 * @param  array<string, mixed>  $options
 */
function lancerLeBancSur(Comparable $comparable, array $options = []): int
{
    config(['comparaison.domaines.essai' => $comparable::class]);
    app()->instance($comparable::class, $comparable);

    return Artisan::call('domaines:comparer', ['domaine' => 'essai', ...$options]);
}

function envoyerParLaPorte(MockClient $client): void
{
    app(Porte::class)->envoyer('essai', (new ServiceEssaiConnector)->withMockClient($client), new LireEssai, ['id']);
}

test('les écarts se comptent par colonne : identiques, différents, absents de chaque côté', function (): void {
    $rapport = comparerAuBanc(new ComparableEssai(
        [
            1 => ['nom' => 'a', 'effectif' => 3, 'ancienne' => 'x'],
            2 => ['nom' => 'b', 'effectif' => 4, 'ancienne' => 'y'],
        ],
        [
            1 => ['nom' => 'a', 'effectif' => '3', 'neuve' => 'u'],
            2 => ['nom' => 'autre', 'effectif' => 5, 'neuve' => 'v'],
        ],
    ));

    expect($rapport->colonnes()['nom'])->toMatchArray(['identiques' => 1, 'differents' => 1, 'absents_ancien' => 0, 'absents_nouveau' => 0])
        ->and($rapport->colonnes()['effectif'])->toMatchArray(['identiques' => 1, 'differents' => 1, 'absents_ancien' => 0, 'absents_nouveau' => 0])
        ->and($rapport->colonnes()['ancienne'])->toMatchArray(['identiques' => 0, 'differents' => 0, 'absents_ancien' => 0, 'absents_nouveau' => 2])
        ->and($rapport->colonnes()['neuve'])->toMatchArray(['identiques' => 0, 'differents' => 0, 'absents_ancien' => 2, 'absents_nouveau' => 0])
        ->and($rapport->clesEnErreur())->toBe(0);
});

test('null reste null : il diffère de la chaîne vide et égale null', function (): void {
    $rapport = comparerAuBanc(new ComparableEssai(
        [1 => ['vide' => null, 'deux_nuls' => null]],
        [1 => ['vide' => '', 'deux_nuls' => null]],
    ));

    expect($rapport->colonnes()['vide'])->toMatchArray(['identiques' => 0, 'differents' => 1])
        ->and($rapport->colonnes()['deux_nuls'])->toMatchArray(['identiques' => 1, 'differents' => 0]);
});

test('un booléen se compare comme le 0 ou le 1 lu en base', function (): void {
    $rapport = comparerAuBanc(new ComparableEssai(
        [1 => ['faux' => 0, 'vrai' => 1, 'ecart' => '']],
        [1 => ['faux' => false, 'vrai' => true, 'ecart' => false]],
    ));

    expect($rapport->colonnes()['faux'])->toMatchArray(['identiques' => 1, 'differents' => 0])
        ->and($rapport->colonnes()['vrai'])->toMatchArray(['identiques' => 1, 'differents' => 0])
        ->and($rapport->colonnes()['ecart'])->toMatchArray(['identiques' => 0, 'differents' => 1]);
});

test('l\'échantillon est transmis au domaine', function (): void {
    $rapport = comparerAuBanc(new ComparableEssai(
        [1 => ['c' => 'a'], 2 => ['c' => 'a'], 3 => ['c' => 'a']],
        [1 => ['c' => 'a'], 2 => ['c' => 'a'], 3 => ['c' => 'a']],
    ), echantillon: 2);

    expect($rapport->colonnes()['c']['identiques'])->toBe(2);
});

test('--echantillon borne les clés comparées par la commande', function (): void {
    lancerLeBancSur(new ComparableEssai(
        [1 => ['c' => 'a1'], 2 => ['c' => 'a2'], 3 => ['c' => 'a3']],
        [1 => ['c' => 'n1'], 2 => ['c' => 'n2'], 3 => ['c' => 'n3']],
    ), ['--echantillon' => '2']);

    $sortie = Artisan::output();

    expect($sortie)->toContain('c · clé 2')
        ->and($sortie)->not->toContain('c · clé 3');
});

test('les exemples sont plafonnés à --exemples par colonne, écarts tous comptés', function (): void {
    $code = lancerLeBancSur(new ComparableEssai(
        [1 => ['c' => 'a1'], 2 => ['c' => 'a2'], 3 => ['c' => 'a3']],
        [1 => ['c' => 'n1'], 2 => ['c' => 'n2'], 3 => ['c' => 'n3']],
    ), ['--exemples' => 2]);

    $sortie = Artisan::output();

    expect($code)->toBe(0)
        ->and($sortie)->toContain('c · clé 1 : ancien « a1 », nouveau « n1 »')
        ->and($sortie)->toContain('c · clé 2 : ancien « a2 », nouveau « n2 »')
        ->and($sortie)->not->toContain('c · clé 3')
        ->and($sortie)->toMatch('/\|\s*c\s*\|\s*0\s*\|\s*3\s*\|\s*0\s*\|\s*0\s*\|/');
});

test('un exemple garde la clé, l\'ancienne et la nouvelle valeur', function (): void {
    $rapport = comparerAuBanc(new ComparableEssai([7 => ['c' => null]], [7 => ['c' => 12]]));

    expect($rapport->colonnes()['c']['exemples'])->toBe([[7, null, '12']]);
});

test('la commande affiche le tableau par colonne et les clés en erreur', function (): void {
    lancerLeBancSur(new ComparableEssai([1 => ['nom' => 'a']], [1 => ['nom' => 'b']]));

    $sortie = Artisan::output();

    expect($sortie)->toContain('colonne')
        ->and($sortie)->toContain('identiques')
        ->and($sortie)->toContain('différents')
        ->and($sortie)->toContain('absents de l\'ancien')
        ->and($sortie)->toContain('absents du nouveau')
        ->and($sortie)->toMatch('/\|\s*nom\s*\|\s*0\s*\|\s*1\s*\|\s*0\s*\|\s*0\s*\|/')
        ->and($sortie)->toContain('Clés en erreur : 0');
});

test('une ligne écrite par nouveau() est absente de la base après le passage', function (): void {
    $rapport = comparerAuBanc(new ComparableQuiEcritEssai);

    expect(CronRun::query()->count())->toBe(0)
        ->and($rapport->colonnes()['colonne']['identiques'])->toBe(1);
});

test('une ligne écrite avant une exception de nouveau() est annulée aussi', function (): void {
    $rapport = comparerAuBanc(new ComparableQuiEcritEssai(leveApresEcriture: true));

    expect(CronRun::query()->count())->toBe(0)
        ->and($rapport->clesEnErreur())->toBe(1);
});

test('une transaction laissée ouverte par nouveau() est annulée et ne fuit pas', function (): void {
    $niveau = DB::transactionLevel();

    comparerAuBanc(new ComparableQuiEcritEssai(laisseUneTransactionOuverte: true));

    expect(DB::transactionLevel())->toBe($niveau)
        ->and(CronRun::query()->count())->toBe(0);
});

test('un appel à la porte dans nouveau() est refusé sans envoi, la clé en erreur, code 1', function (): void {
    $client = new MockClient([MockResponse::make(['id' => '7'])]);

    $code = lancerLeBancSur(new ComparableQuiAppelleLaPorteEssai(app(Porte::class), $client, enPreparation: false));

    $sortie = Artisan::output();

    expect($code)->toBe(1)
        ->and($sortie)->toContain('Clés en erreur : 1')
        ->and($sortie)->toContain('appel refusé pendant une comparaison');
    $client->assertNothingSent();
});

test('un appel à la porte dans preparer() est permis', function (): void {
    $client = new MockClient([MockResponse::make(['id' => '7'])]);

    $rapport = comparerAuBanc(new ComparableQuiAppelleLaPorteEssai(app(Porte::class), $client, enPreparation: true));

    $client->assertSentCount(1);
    expect($rapport->clesEnErreur())->toBe(0)
        ->and($rapport->colonnes()['id']['identiques'])->toBe(1);
});

test('la garde se lève après une exception : un appel suivant passe', function (): void {
    $client = new MockClient([MockResponse::make(['id' => '7'])]);

    comparerAuBanc(new ComparableQuiLeveEssai([1 => ['c' => 'a']], [], erreursDuCalcul: [1 => 'panne']));
    envoyerParLaPorte($client);

    $client->assertSentCount(1);
});

test('sansAppels lève sa garde après une exception et relaie cette exception', function (): void {
    $client = new MockClient([MockResponse::make(['id' => '7'])]);
    $porte = app(Porte::class);

    expect(fn () => $porte->sansAppels(function (): void {
        throw new DomainException('panne du calcul');
    }))->toThrow(DomainException::class, 'panne du calcul');

    envoyerParLaPorte($client);

    $client->assertSentCount(1);
});

test('sansAppels refuse tout envoi par une EchecAppelExterne, sans envoi', function (): void {
    $client = new MockClient([MockResponse::make(['id' => '7'])]);
    $porte = app(Porte::class);

    expect(fn () => $porte->sansAppels(fn () => envoyerParLaPorte($client)))
        ->toThrow(function (EchecAppelExterne $echec): void {
            expect($echec->motif)->toBe('appel refusé pendant une comparaison')
                ->and($echec->service)->toBe('essai')
                ->and($echec->statut)->toBeNull();
        });

    $client->assertNothingSent();
});

test('deux sansAppels imbriqués gardent la garde jusqu\'à la sortie du premier', function (): void {
    $client = new MockClient([MockResponse::make(['id' => '7'])]);
    $porte = app(Porte::class);

    expect(fn () => $porte->sansAppels(function () use ($porte, $client): void {
        $porte->sansAppels(fn (): null => null);
        envoyerParLaPorte($client);
    }))->toThrow(EchecAppelExterne::class);

    $client->assertNothingSent();
});

test('une exception de ancien(), preparer() ou nouveau() compte la clé en erreur et passe à la suivante', function (): void {
    $rapport = comparerAuBanc(new ComparableQuiLeveEssai(
        [1 => ['c' => 'a'], 2 => ['c' => 'a'], 3 => ['c' => 'a'], 4 => ['c' => 'a']],
        [3 => ['c' => 'a']],
        erreursDeLecture: [4 => 'troisième panne'],
        erreursDePreparation: [1 => 'première panne'],
        erreursDuCalcul: [2 => 'seconde panne'],
    ));

    expect($rapport->clesEnErreur())->toBe(3)
        ->and($rapport->premiereErreur())->toBe('première panne')
        ->and($rapport->colonnes()['c']['identiques'])->toBe(1);
});

test('trois pannes de suite d\'un service arrêtent la comparaison ; un refus ou une clé comparée remet leur compte à zéro', function (array $statuts, int $comparees, ?string $arret): void {
    $anciens = array_fill_keys(range(1, 6), ['c' => 'a']);
    $comparable = new class($anciens, $anciens, $statuts) extends ComparableEssai
    {
        /** @param array<int, int> $statuts statut de l'échec de `preparer()`, par clé */
        public function __construct(array $anciens, array $nouveaux, private readonly array $statuts)
        {
            parent::__construct($anciens, $nouveaux);
        }

        public function preparer(int|string $cle): mixed
        {
            return isset($this->statuts[$cle]) ? throw new EchecAppelExterne('essai', $this->statuts[$cle], 'refusée') : null;
        }
    };

    $rapport = comparerAuBanc($comparable);

    expect($rapport->colonnes()['c']['identiques'] ?? 0)->toBe($comparees)
        ->and($rapport->arret())->toBe($arret);
})->with([
    'trois pannes' => [[2 => 503, 3 => 503, 4 => 503], 1, 'arrêt après 3 pannes de suite d\'un service extérieur'],
    'un refus entre les pannes' => [[2 => 503, 3 => 400, 4 => 503, 5 => 503], 2, null],
    'une clé comparée entre les pannes' => [[1 => 503, 2 => 503, 4 => 503, 5 => 503], 2, null],
]);

test('un domaine absent de la configuration sort avec le code 1', function (): void {
    $code = Artisan::call('domaines:comparer', ['domaine' => 'inconnu']);

    expect($code)->toBe(1)
        ->and(Artisan::output())->toContain('inconnu');
});

test('aucune erreur, écarts compris, sort avec le code 0', function (): void {
    expect(lancerLeBancSur(new ComparableEssai([1 => ['c' => 'a']], [1 => ['c' => 'b']])))->toBe(0);
});

test('une option qui n\'est pas un entier valable sort avec le code 1, sans comparer', function (array $options): void {
    $comparable = new ComparableQuiEcritEssai(leveApresEcriture: true);

    expect(lancerLeBancSur($comparable, $options))->toBe(1)
        ->and(Artisan::output())->not->toContain('Clés en erreur');
})->with([
    'échantillon non entier' => [['--echantillon' => 'abc']],
    'échantillon nul' => [['--echantillon' => '0']],
    'exemples négatifs' => [['--exemples' => '-1']],
]);
