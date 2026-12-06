<?php

return [

    /*
    | Comparaisons lancées par `domaines:comparer` (ADR-011) : nom du domaine → nom de classe d'un
    | App\Domaines\Commun\Comparaison\Comparable. Chaque lot de domaine y inscrit le sien.
    | Noms de classe seulement : deploy.sh lance config:cache.
    */

    'domaines' => [
        'procedures' => \App\Domaines\Procedures\Comparaison\ComparaisonProcedures::class,
        'identite' => \App\Domaines\Identite\Comparaison\ComparaisonIdentite::class,
        'dirigeants' => \App\Domaines\Dirigeants\Comparaison\ComparaisonDirigeants::class,
        'comptes' => \App\Domaines\Comptes\Comparaison\ComparaisonComptes::class,
        'effectifs' => \App\Domaines\Effectifs\Comparaison\ComparaisonEffectifs::class,
        'vendeurs' => \App\Domaines\Scores\Comparaison\ComparaisonVendeurs::class,
        'reprise' => \App\Domaines\Scores\Comparaison\ComparaisonReprise::class,
        'presse' => \App\Domaines\Presse\Comparaison\ComparaisonPresse::class,
        'valorisations' => \App\Domaines\Scores\Comparaison\ComparaisonValorisations::class,
        'mises-en-vente' => \App\Domaines\MisesEnVente\Comparaison\ComparaisonAnnonces::class,
    ],

];
