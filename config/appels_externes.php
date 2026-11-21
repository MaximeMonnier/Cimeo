<?php

return [

    /*
    | Services extérieurs appelés par App\Domaines\Commun\AppelsExternes\Porte (ADR-011).
    | Chaque lot déclare les siens, sous leur nom, avec trois valeurs :
    |   par_minute : envois par minute, limite partagée entre app, scheduler et queue ;
    |   envois     : nombre d'envois au plus, premier compris ;
    |   pause_ms   : pause avant le deuxième envoi, doublée à chaque essai suivant.
    | Valeurs scalaires seulement : deploy.sh lance config:cache.
    */

    /*
    | Attente au plus, en secondes, d'une requête web à chaque passage par la limite de débit ou
    | avant une relance ; au-delà, l'appel échoue. Deux appels INSEE d'une page (deux envois de
    | 15 s chacun, trois attentes) tiennent ainsi sous les 120 s de nginx (ADR-013).
    */
    'attente_web_max_s' => 8,

    'services' => [
        'bodacc' => ['par_minute' => 60, 'envois' => 3, 'pause_ms' => 1000],
        'insee' => ['par_minute' => 30, 'envois' => 2, 'pause_ms' => 2000],
        'datagouv' => ['par_minute' => 60, 'envois' => 3, 'pause_ms' => 1000],
        'datagouv_fichiers' => ['par_minute' => 2, 'envois' => 3, 'pause_ms' => 5000],
        'ban' => ['par_minute' => 600, 'envois' => 3, 'pause_ms' => 500],
    ],

];
