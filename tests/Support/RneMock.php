<?php

namespace Tests\Support;

use App\Domaines\Commun\AppelsExternes\Rne\LireEntreprise;
use App\Domaines\Commun\AppelsExternes\Rne\SeConnecter;
use Closure;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;

/**
 * Réponses simulées du RNE, par `MockClient` : `Http::fake()` n'intercepte pas Saloon.
 */
final class RneMock
{
    /**
     * @param  list<string>  $jetons  un par connexion, dans l'ordre ; le dernier se répète
     * @param  MockResponse  ...$fiches  une par lecture, dans l'ordre ; la dernière se répète
     */
    public static function repond(array $jetons, MockResponse ...$fiches): void
    {
        // `MockClient::global()` garde le client déjà posé : un nouvel appel repart d'un client neuf.
        MockClient::destroyGlobal();
        MockClient::global([
            SeConnecter::class => self::enSequence(...array_map(fn (string $jeton): MockResponse => MockResponse::make(['token' => $jeton]), $jetons)),
            LireEntreprise::class => self::enSequence(...$fiches),
        ]);
    }

    /**
     * La connexion rend un jeton ; chaque fiche est servie selon son SIREN, un SIREN sans réponse est introuvable (404).
     *
     * @param  array<string, MockResponse|Closure>  $fiches  réponse ou séquence (`enSequence()`), par SIREN
     */
    public static function parSiren(array $fiches): void
    {
        // `MockClient::global()` garde le client déjà posé : un nouvel appel repart d'un client neuf.
        MockClient::destroyGlobal();
        MockClient::global([
            SeConnecter::class => MockResponse::make(['token' => 'jeton-de-test']),
            LireEntreprise::class => function (PendingRequest $envoi) use ($fiches): MockResponse {
                $reponse = $fiches[basename($envoi->getRequest()->resolveEndpoint())] ?? MockResponse::make([], 404);

                return $reponse instanceof Closure ? $reponse($envoi) : $reponse;
            },
        ]);
    }

    /**
     * Une réponse par envoi, dans l'ordre ; la dernière se répète.
     */
    public static function enSequence(MockResponse ...$reponses): Closure
    {
        $rang = 0;

        return function () use ($reponses, &$rang): MockResponse {
            return $reponses[min($rang++, count($reponses) - 1)];
        };
    }

    /**
     * @return list<string> le SIREN de chaque lecture envoyée, dans l'ordre
     */
    public static function sirenLus(): array
    {
        $sirens = [];

        foreach (MockClient::getGlobal()->getRecordedResponses() as $reponse) {
            if ($reponse->getRequest() instanceof LireEntreprise) {
                $sirens[] = basename($reponse->getRequest()->resolveEndpoint());
            }
        }

        return $sirens;
    }

    /**
     * @return list<string> l'en-tête Authorization de chaque lecture envoyée, dans l'ordre
     */
    public static function jetonsEnvoyes(): array
    {
        $jetons = [];

        foreach (MockClient::getGlobal()->getRecordedResponses() as $reponse) {
            if ($reponse->getRequest() instanceof LireEntreprise) {
                $jetons[] = (string) $reponse->getPendingRequest()->headers()->get('Authorization');
            }
        }

        return $jetons;
    }

    public static function connexions(): int
    {
        return count(array_filter(
            MockClient::getGlobal()->getRecordedResponses(),
            fn ($reponse): bool => $reponse->getRequest() instanceof SeConnecter,
        ));
    }
}
