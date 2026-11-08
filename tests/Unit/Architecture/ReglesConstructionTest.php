<?php

use App\Domaines\Commun\Taches\Tache;

/*
 * Règles de construction du code réécrit : ADR-010 de `DECISIONS.md`.
 *
 * Vérifie sur `app/Domaines/` le rangement (aucun appel à l'ancien code, fonctions interdites),
 * les règles 1, 2 et 5, et que toute tâche d'un domaine passe par la pièce d'enchaînement
 * (ADR-011). Les règles 3, 4 et 6 restent à la relecture et aux tests de chaque domaine. Tant
 * que `app/Domaines/` n'existe pas, la couche est vide et chaque test passe.
 */

$racine = dirname(__DIR__, 3);
$domaines = $racine.'/app/Domaines';

$fichiersPhp = static function (string $dossier): array {
    if (! is_dir($dossier)) {
        return [];
    }

    $chemins = [];
    $fichiers = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dossier, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($fichiers as $fichier) {
        if (str_ends_with($fichier->getPathname(), '.php')) {
            $chemins[] = $fichier->getPathname();
        }
    }

    return $chemins;
};

arch('rangement · aucun appel à l\'ancien code')
    ->expect('App\Domaines')
    ->not->toUse([
        'App\Services',
        'App\Repository',
        'App\DTO',
        'App\Console\Commands',
        'App\Http\Controllers',
        'App\Jobs',
        'App\Listeners',
    ])
    ->ignoring('App\Services\NafService');

arch('règle 2 · appels externes par AppelsExternes seul')
    ->expect('App\Domaines')
    ->not->toUse([
        'Saloon',
        'Illuminate\Support\Facades\Http',
        'Illuminate\Http\Client',
        'GuzzleHttp',
        'App\Http\Integrations',
    ])
    ->ignoring('App\Domaines\Commun\AppelsExternes');

test('règle 2 · aucun appel réseau direct', function () use ($racine, $domaines, $fichiersPhp): void {
    $fonctionsReseau = [
        'curl_init',
        'curl_exec',
        'curl_multi_init',
        'curl_multi_exec',
        'fsockopen',
        'pfsockopen',
        'stream_socket_client',
        'get_headers',
    ];
    $avantUnNonAppel = [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW];
    $fautifs = [];

    foreach ($fichiersPhp($domaines) as $chemin) {
        if (str_starts_with($chemin, $domaines.'/Commun/AppelsExternes/')) {
            continue;
        }

        $jetons = array_values(array_filter(
            token_get_all((string) file_get_contents($chemin)),
            fn (array|string $jeton): bool => ! is_array($jeton)
                || ! in_array($jeton[0], [T_COMMENT, T_DOC_COMMENT, T_WHITESPACE], true)
        ));

        foreach ($jetons as $rang => $jeton) {
            if (! is_array($jeton) || ! in_array($jeton[0], [T_STRING, T_NAME_FULLY_QUALIFIED], true)) {
                continue;
            }

            $nom = strtolower(ltrim($jeton[1], '\\'));
            $precedent = $jetons[$rang - 1] ?? null;
            $suivant = $jetons[$rang + 1] ?? null;

            $fonctionAppelee = in_array($nom, $fonctionsReseau, true)
                && $suivant === '('
                && ! (is_array($precedent) && in_array($precedent[0], $avantUnNonAppel, true));
            $raccourciHttp = $nom === 'http' && is_array($suivant) && $suivant[0] === T_DOUBLE_COLON;

            if ($fonctionAppelee || $raccourciHttp) {
                $fautifs[] = substr($chemin, strlen($racine) + 1).':'.$jeton[2].' — '.$jeton[1];
            }
        }
    }

    sort($fautifs);

    expect($fautifs)->toBe([], "Appels réseau directs dans app/Domaines/ :\n".implode("\n", $fautifs));
});

if (is_dir($domaines)) {
    foreach (scandir($domaines) as $domaine) {
        if (in_array($domaine, ['.', '..', 'Commun'], true) || ! is_dir($domaines.'/'.$domaine)) {
            continue;
        }

        arch("règle 1 · propriétaire des colonnes · {$domaine}")
            ->expect("App\\Domaines\\{$domaine}\\Ecriture")
            ->toOnlyBeUsedIn("App\\Domaines\\{$domaine}");
    }
}

test('règle 5 · aucun échec masqué', function () use ($racine, $domaines, $fichiersPhp): void {
    $fautifs = [];

    foreach ($fichiersPhp($domaines) as $chemin) {
        $code = '';
        $silence = false;

        foreach (token_get_all((string) file_get_contents($chemin)) as $jeton) {
            if ($jeton === '@') {
                $silence = true;
            }

            if (is_array($jeton) && in_array($jeton[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            $code .= is_array($jeton) ? $jeton[1] : $jeton;
        }

        $relatif = substr($chemin, strlen($racine) + 1);

        if ($silence) {
            $fautifs[] = $relatif.' — opérateur @';
        }

        if (preg_match('/catch\s*\([^)]*\)\s*\{\s*\}/', $code) === 1) {
            $fautifs[] = $relatif.' — catch vide';
        }
    }

    sort($fautifs);

    expect($fautifs)->toBe([], "Échecs masqués dans app/Domaines/ :\n".implode("\n", $fautifs));
});

test('tâches · par la pièce d\'enchaînement', function () use ($domaines, $fichiersPhp): void {
    $fautifs = [];

    foreach (glob($domaines.'/*/Taches', GLOB_ONLYDIR) ?: [] as $dossier) {
        if ($dossier === $domaines.'/Commun/Taches') {
            continue;
        }

        foreach ($fichiersPhp($dossier) as $chemin) {
            $relatif = substr($chemin, strlen($domaines) + 1, -strlen('.php'));
            $classe = 'App\\Domaines\\'.str_replace('/', '\\', $relatif);

            if (! is_subclass_of($classe, Tache::class)) {
                $fautifs[] = $classe;
            }
        }
    }

    sort($fautifs);

    expect($fautifs)->toBe([], "Classes de Taches/ qui n'étendent pas Tache :\n".implode("\n", $fautifs));
});

arch('rangement · fonctions interdites')
    ->expect('App\Domaines')
    ->not->toUse(['env', 'dd', 'dump', 'var_dump']);
