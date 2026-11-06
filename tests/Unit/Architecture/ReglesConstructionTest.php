<?php

/*
 * Règles de construction du code réécrit : ADR-010 de `DECISIONS.md`.
 *
 * Vérifie sur `app/Domaines/` le rangement (aucun appel à l'ancien code, fonctions interdites)
 * et les règles 1, 2 et 5. Les règles 3, 4 et 6 restent à la relecture et aux tests de chaque
 * domaine. Tant que `app/Domaines/` n'existe pas, la couche est vide et chaque test passe.
 */

$racine = dirname(__DIR__, 3);
$domaines = $racine.'/app/Domaines';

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

test('règle 5 · aucun échec masqué', function () use ($racine, $domaines): void {
    $fautifs = [];

    if (is_dir($domaines)) {
        $fichiers = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($domaines, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($fichiers as $fichier) {
            if (! str_ends_with($fichier->getPathname(), '.php')) {
                continue;
            }

            $code = '';
            $silence = false;

            foreach (token_get_all((string) file_get_contents($fichier->getPathname())) as $jeton) {
                if ($jeton === '@') {
                    $silence = true;
                }

                if (is_array($jeton) && in_array($jeton[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }

                $code .= is_array($jeton) ? $jeton[1] : $jeton;
            }

            $relatif = substr($fichier->getPathname(), strlen($racine) + 1);

            if ($silence) {
                $fautifs[] = $relatif.' — opérateur @';
            }

            if (preg_match('/catch\s*\([^)]*\)\s*\{\s*\}/', $code) === 1) {
                $fautifs[] = $relatif.' — catch vide';
            }
        }
    }

    sort($fautifs);

    expect($fautifs)->toBe([], "Échecs masqués dans app/Domaines/ :\n".implode("\n", $fautifs));
});

arch('rangement · fonctions interdites')
    ->expect('App\Domaines')
    ->not->toUse(['env', 'dd', 'dump', 'var_dump']);
