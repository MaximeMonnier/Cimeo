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

    'services' => [],

];
