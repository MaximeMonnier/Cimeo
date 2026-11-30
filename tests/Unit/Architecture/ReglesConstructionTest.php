<?php

use App\Domaines\Commun\Taches\Tache;

/*
 * Règles de construction du code réécrit : ADR-010 de `DECISIONS.md`.
 *
 * Vérifie sur `app/Domaines/` le rangement (aucun appel à l'ancien code, fonctions interdites),
 * les règles 1, 2 et 5, et que toute tâche d'un domaine passe par la pièce d'enchaînement
 * (ADR-011). Les règles 3, 4 et 6 restent à la relecture et aux tests de chaque domaine. Les
 * détecteurs sont aussi éprouvés sur du code d'essai : sans domaine écrit, ils passent à vide.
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

/** @return list<array{int, string}> ligne et nom de chaque appel réseau direct de `$code` */
$appelsReseau = static function (string $code): array {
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
    $appels = [];

    $jetons = array_values(array_filter(
        token_get_all($code),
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
            $appels[] = [$jeton[2], $jeton[1]];
        }
    }

    return $appels;
};

test('règle 2 · aucun appel réseau direct', function () use ($racine, $domaines, $fichiersPhp, $appelsReseau): void {
    $fautifs = [];

    foreach ($fichiersPhp($domaines) as $chemin) {
        if (str_starts_with($chemin, $domaines.'/Commun/AppelsExternes/')) {
            continue;
        }

        foreach ($appelsReseau((string) file_get_contents($chemin)) as [$ligne, $nom]) {
            $fautifs[] = substr($chemin, strlen($racine) + 1).':'.$ligne.' — '.$nom;
        }
    }

    sort($fautifs);

    expect($fautifs)->toBe([], "Appels réseau directs dans app/Domaines/ :\n".implode("\n", $fautifs));
});

test('règle 2 · le détecteur voit les appels directs et laisse le reste', function () use ($appelsReseau): void {
    $code = <<<'PHP'
        <?php
        curl_init();
        \curl_exec($c);
        \Http::get('https://exemple.test');
        Http::post('https://exemple.test');
        $client->curl_init();
        Outil::fsockopen();
        function get_headers() {}
        // curl_init();
        PHP;

    expect(array_column($appelsReseau($code), 1))->toBe(['curl_init', '\curl_exec', '\Http', 'Http']);
});

if (is_dir($domaines)) {
    foreach (scandir($domaines) as $domaine) {
        if (in_array($domaine, ['.', '..', 'Commun'], true) || ! is_dir($domaines.'/'.$domaine)) {
            continue;
        }

        arch("règle 1 · propriétaire des colonnes · {$domaine}")
            ->expect("App\\Domaines\\{$domaine}\\Ecriture")
            ->toOnlyBeUsedIn("App\\Domaines\\{$domaine}");

        // Les règles reçoivent leurs données : la dépendance va de l'écriture vers les règles, jamais
        // l'inverse, et une règle ne construit pas de requête.
        arch("rangement · règles sans écriture ni requête · {$domaine}")
            ->expect("App\\Domaines\\{$domaine}\\Regles")
            ->not->toUse(["App\\Domaines\\{$domaine}\\Ecriture", 'Illuminate\\Database\\Eloquent\\Builder']);
    }
}

/** @return list<string> les échecs masqués de `$code` : opérateur @, catch vide */
$echecsMasques = static function (string $code): array {
    $sansCommentaires = '';
    $echecs = [];

    foreach (token_get_all($code) as $jeton) {
        if ($jeton === '@') {
            $echecs['@'] = 'opérateur @';
        }

        if (is_array($jeton) && in_array($jeton[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }

        $sansCommentaires .= is_array($jeton) ? $jeton[1] : $jeton;
    }

    if (preg_match('/catch\s*\([^)]*\)\s*\{\s*\}/', $sansCommentaires) === 1) {
        $echecs['catch'] = 'catch vide';
    }

    return array_values($echecs);
};

test('règle 5 · aucun échec masqué', function () use ($racine, $domaines, $fichiersPhp, $echecsMasques): void {
    $fautifs = [];

    foreach ($fichiersPhp($domaines) as $chemin) {
        foreach ($echecsMasques((string) file_get_contents($chemin)) as $echec) {
            $fautifs[] = substr($chemin, strlen($racine) + 1).' — '.$echec;
        }
    }

    sort($fautifs);

    expect($fautifs)->toBe([], "Échecs masqués dans app/Domaines/ :\n".implode("\n", $fautifs));
});

test('règle 5 · le détecteur voit @ et un catch vide, même commenté au-dedans', function () use ($echecsMasques): void {
    expect($echecsMasques("<?php\n\$x = @file('a');"))->toBe(['opérateur @'])
        ->and($echecsMasques("<?php\ntry { f(); } catch (E \$e) { /* rien */ }"))->toBe(['catch vide'])
        ->and($echecsMasques("<?php\ntry { f(); } catch (E \$e) { report(\$e); }\n// @ et catch () {}"))->toBe([]);
});

$classeDuFichier = static fn (string $domaines, string $chemin): string => 'App\\Domaines\\'
    .str_replace('/', '\\', substr($chemin, strlen($domaines) + 1, -strlen('.php')));

test('tâches · par la pièce d\'enchaînement', function () use ($domaines, $fichiersPhp, $classeDuFichier): void {
    $fautifs = [];

    foreach (glob($domaines.'/*/Taches', GLOB_ONLYDIR) ?: [] as $dossier) {
        if ($dossier === $domaines.'/Commun/Taches') {
            continue;
        }

        foreach ($fichiersPhp($dossier) as $chemin) {
            $classe = $classeDuFichier($domaines, $chemin);

            if (! is_subclass_of($classe, Tache::class)) {
                $fautifs[] = $classe;
            }
        }
    }

    sort($fautifs);

    expect($fautifs)->toBe([], "Classes de Taches/ qui n'étendent pas Tache :\n".implode("\n", $fautifs));
});

test('tâches · la classe se déduit du chemin, sous-dossiers compris', function () use ($domaines, $classeDuFichier): void {
    expect($classeDuFichier($domaines, $domaines.'/Commun/Taches/EnchainerCommand.php'))
        ->toBe('App\\Domaines\\Commun\\Taches\\EnchainerCommand')
        ->and(is_subclass_of($classeDuFichier($domaines, $domaines.'/Commun/Taches/Tache.php'), Tache::class))->toBeFalse()
        ->and($classeDuFichier($domaines, $domaines.'/Vente/Taches/Import/Annonces.php'))
        ->toBe('App\\Domaines\\Vente\\Taches\\Import\\Annonces');
});

test('tâches · une option entière se lit par OptionEntiere seul', function () use ($racine, $domaines, $fichiersPhp): void {
    $trait = $domaines.'/Commun/Taches/OptionEntiere.php';
    $fautifs = [];

    foreach ($fichiersPhp($domaines) as $chemin) {
        if ($chemin !== $trait && str_contains((string) file_get_contents($chemin), 'FILTER_VALIDATE_INT')) {
            $fautifs[] = substr($chemin, strlen($racine) + 1);
        }
    }

    sort($fautifs);

    expect(file_get_contents($trait))->toContain('FILTER_VALIDATE_INT')
        ->and($fautifs)->toBe([], "Lectures d'option entière hors d'OptionEntiere :\n".implode("\n", $fautifs));
});

arch('rangement · fonctions interdites')
    ->expect('App\Domaines')
    ->not->toUse(['env', 'dd', 'dump', 'var_dump']);
