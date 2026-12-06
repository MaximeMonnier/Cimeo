<?php

return [

    /*
    | Services extérieurs appelés par App\Domaines\Commun\AppelsExternes\Porte (ADR-011).
    | Chaque lot déclare les siens, sous leur nom, avec trois valeurs :
    |   par_minute : envois par minute, limite partagée entre app, scheduler et queue ;
    |   envois     : nombre d'envois au plus, premier compris ;
    |   pause_ms   : pause avant le deuxième envoi, doublée à chaque essai suivant.
    | Et, au besoin :
    |   espacement_ms : délai minimal entre deux envois. La limite par minute se compte par
    |                   fenêtres fixes, qui laissent passer deux fois `par_minute` en quelques
    |                   secondes à cheval sur deux fenêtres ; un peu plus de 60 000 / par_minute l'empêche ;
    |   pause_refus_ms : pause au moins, après un 429, dans une tâche ou un job seulement (une
    |                    requête web garde la pause doublée) ; un Retry-After plus long l'emporte.
    | Valeurs scalaires seulement : deploy.sh lance config:cache.
    */

    /*
    | Faux par défaut : seule la production (docker-compose.prod.yml) et la suite de tests
    | (phpunit.xml, réponses simulées) l'allument. Le développement partage les clés et les quotas
    | de la production : ses appels ont fait refuser ceux de la production par l'INSEE (#481).
    | Éteint, la porte et le client des fichiers de l'INPI refusent tout envoi, et les tâches
    | planifiées qui appellent l'extérieur ne partent pas (bootstrap/app.php). Pour un essai réel
    | en développement : APPELS_EXTERNES_ACTIFS=true dans .env le temps de l'essai, puis retiré.
    */
    'actifs' => (bool) env('APPELS_EXTERNES_ACTIFS', false),

    /*
    | Attente au plus, en secondes, d'une requête web à chaque passage par la limite de débit ou
    | avant une relance ; au-delà, l'appel échoue. Deux appels INSEE d'une page (deux envois de
    | 15 s chacun, trois attentes) tiennent ainsi sous les 120 s de nginx (ADR-013).
    */
    'attente_web_max_s' => 8,

    /*
    | Quota publié : chaque service de data.gouv.fr cite sa source, lue le 2026-11-23. Son frontal,
    | qui sert aussi api.gouv.fr, bloque sans prévenir l'adresse d'un serveur qui l'appelle trop
    | (juin et novembre 2026, #482) : rester sous le quota publié, et sous 60 par minute quand
    | aucun n'est publié. Un service qui porte `frontal` compte aussi dans la limite de ce frontal.
    */
    'services' => [
        'bodacc' => ['par_minute' => 60, 'envois' => 3, 'pause_ms' => 1000],
        // 30 appels par minute et par clé. Les 429 des nuits de novembre 2026 venaient du développement,
        // qui appelait avec la clé de la production (`actifs`, plus haut) ; la fenêtre fixe laissait aussi
        // partir 60 appels en une seconde, et la relance tombait 2 s après, dans la même minute (#481).
        // Espacement de 2100 ms : 2000 tout juste laisserait 31 envois dans 60 s fermées.
        'insee' => ['par_minute' => 30, 'envois' => 2, 'pause_ms' => 2000, 'espacement_ms' => 2100, 'pause_refus_ms' => 60_000],
        // Aucun quota publié : « Limite d'appels non documentée »,
        // https://www.data.gouv.fr/fr/dataservices/api-catalogue-des-donnees-ouvertes-data-gouv-fr/
        'datagouv' => ['par_minute' => 60, 'envois' => 3, 'pause_ms' => 1000, 'frontal' => 'datagouv'],
        // Aucun quota publié pour les fichiers ; deux archives SIRENE par mois.
        'datagouv_fichiers' => ['par_minute' => 2, 'envois' => 3, 'pause_ms' => 5000, 'frontal' => 'datagouv'],
        // 50 appels par seconde et par adresse IP, au-delà 429 pendant 5 s,
        // https://www.data.gouv.fr/dataservices/api-adresse-base-adresse-nationale-ban/
        'ban' => ['par_minute' => 600, 'envois' => 3, 'pause_ms' => 500, 'frontal' => 'datagouv'],
        // 7 appels par seconde, « L'administration s'autorise à baisser cette limite en cas de
        // surcharge des serveurs » : 240 par minute, que le frontal espace à 5 par seconde au plus,
        // https://www.data.gouv.fr/dataservices/api-recherche-dentreprises/
        'annuaire' => ['par_minute' => 240, 'envois' => 3, 'pause_ms' => 1000, 'frontal' => 'datagouv'],
        // « 10 000 appels API/IHM ou de 10 000 Mo » par jour, documentation des comptes annuels v4
        // de l'INPI (lue le 2026-11-25) ; l'INPI coupe en 401 vers 250 appels et rend l'accès sous
        // une heure (#470) : 30 par minute, et les passages de dirigeants se bornent par `--limite`.
        'rne' => ['par_minute' => 30, 'envois' => 2, 'pause_ms' => 2000],
        // Aucun quota publié pour le jeu des ratios BCE / INPI de data.economie.gouv.fr,
        // https://data.economie.gouv.fr/explore/dataset/ratios_inpi_bce/ : 30 par minute, sous les 60
        // retenus quand aucun n'est publié. Serveur distinct de data.gouv.fr : aucun frontal.
        'economie' => ['par_minute' => 30, 'envois' => 3, 'pause_ms' => 2000],
        // Aucun quota publié pour l'export du jeu, un fichier par mise à jour du jeu (mensuelle).
        'economie_fichiers' => ['par_minute' => 2, 'envois' => 3, 'pause_ms' => 5000],
        // Serveur de fichiers de l'INPI (FTP) : aucun quota publié ; un listage par nuit et par
        // stock, un téléchargement par stock nouveau (ADR-015, § Fichiers de l'INPI).
        'inpi_fichiers' => ['par_minute' => 6, 'envois' => 3, 'pause_ms' => 5000],
        // API des lots de Claude : les limites dépendent du niveau du compte, publiées avec le
        // niveau, https://platform.claude.com/docs/en/api/rate-limits (non relues pour #533). 30 par
        // minute est le choix du ticket, à confronter à cette page avec la clé du compte (#534) ; un
        // passage n'envoie qu'un lot, relève un lot et télécharge ses résultats.
        'claude' => ['par_minute' => 30, 'envois' => 3, 'pause_ms' => 2000],
        // La création d'un lot ne se renvoie pas : un lot reçu dont la réponse se perd serait payé deux fois.
        'claude_creation' => ['par_minute' => 30, 'envois' => 1, 'pause_ms' => 2000],
        // Pages publiques d'Actify (plans de site et fiches d'offres de reprise) : aucun quota publié,
        // https://actify.fr/robots.txt n'interdit que les PDF (lu le 2026-12-02, #569) ; 30 par minute,
        // sous les 60 retenus quand aucun n'est publié.
        'actify' => ['par_minute' => 30, 'envois' => 3, 'pause_ms' => 2000, 'espacement_ms' => 2100],
        // Flux RSS de presse et d'annonces : aucun quota publié, 30 par minute, sous les 60 retenus quand aucun n'est publié.
        'flux' => ['par_minute' => 30, 'envois' => 3, 'pause_ms' => 2000, 'espacement_ms' => 2100],
        // Pages des offres de Transentreprise, relues par le contrôle des annonces : aucun quota publié,
        // 30 par minute, sous les 60 retenus quand aucun n'est publié.
        'transentreprise' => ['par_minute' => 30, 'envois' => 3, 'pause_ms' => 2000, 'espacement_ms' => 2100],
    ],

    /*
    | Limite commune aux services servis par un même frontal, en plus de la limite de chacun.
    | datagouv : wildcard-api.infra.data.gouv.fr (plage 37.59.183.0/24) sert data.gouv.fr,
    | api-adresse et la recherche d'entreprises, et bloque l'adresse du serveur pour tous à la
    | fois. Le blocage du 2026-11-19 a suivi des appelants simultanés dont chacun restait sous
    | son quota (#482) : au plus 300 par minute, et deux envois séparés d'au moins 200 ms, soit
    | 5 par seconde même en rafale, sous le plus petit quota publié (7 par seconde, recherche
    | d'entreprises). `espacement_ms` est facultatif ; sans lui, seule la minute est bornée.
    */
    'frontaux' => [
        'datagouv' => ['par_minute' => 300, 'espacement_ms' => 200],
    ],

];
