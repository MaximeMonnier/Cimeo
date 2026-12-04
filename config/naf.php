<?php

/**
 * config/naf.php — Source de vérité unique pour les codes NAF (INSEE rev.2)
 *
 * Trois clés :
 *   - 'divisions' : libellés par code à 2 chiffres (88 entrées)
 *   - 'familles'  : regroupements M&A, indexés par SLUG — label, color, naf_filter, prefixes
 *   - 'scores'    : attractivité M&A par division (Module Reprise / scoring)
 *
 * ⚠️ Les familles viennent de `resources/naf/familles.json`, lu AUSSI par le front
 *    (`resources/js/utils/nafData.ts`). C'est la fin de la synchronisation manuelle : une seule
 *    source, la dérive PHP/TS devient structurellement impossible.
 *
 * ⚠️ `config:cache` sérialise le RÉSULTAT — aucun accès disque en production, mais toute édition
 *    du JSON exige `php artisan config:clear` (déjà dans `deploy.sh`).
 *
 * Tout passe par `NafService` — ne jamais lire ces clés directement.
 */

// `dirname(__DIR__)`, pas `base_path()` : les fichiers de config sont chargés avant que le
// conteneur ne soit disponible.
$familles = json_decode(
    file_get_contents(dirname(__DIR__).'/resources/naf/familles.json'),
    true,
    512,
    JSON_THROW_ON_ERROR   // ⚠️ Sans ça, un JSON cassé donnerait `familles => []` en silence,
);                        //    donc TOUTE la base classée « Autres / Non classé », sans erreur.

return [

    // Labels par division (2 chiffres) — 88 divisions NAF rev.2
    // Source : INSEE, Nomenclature des Activités Françaises révision 2
    'divisions' => [
        // Section A — Agriculture, sylviculture et pêche
        '01' => 'Agriculture et production animale',
        '02' => 'Sylviculture et exploitation forestière',
        '03' => 'Pêche et aquaculture',

        // Section B — Industries extractives
        '05' => 'Extraction de houille et de lignite',
        '06' => 'Extraction d\'hydrocarbures',
        '07' => 'Extraction de minerais métalliques',
        '08' => 'Autres industries extractives',
        '09' => 'Services de soutien aux industries extractives',

        // Section C — Industrie manufacturière
        '10' => 'Industries alimentaires',
        '11' => 'Fabrication de boissons',
        '12' => 'Fabrication de produits à base de tabac',
        '13' => 'Fabrication de textiles',
        '14' => 'Industrie de l\'habillement',
        '15' => 'Industrie du cuir et de la chaussure',
        '16' => 'Travail du bois et fabrication d\'articles en bois',
        '17' => 'Industrie du papier et du carton',
        '18' => 'Imprimerie et reproduction d\'enregistrements',
        '19' => 'Cokéfaction et raffinage',
        '20' => 'Industrie chimique',
        '21' => 'Industrie pharmaceutique',
        '22' => 'Fabrication de produits en caoutchouc et en plastique',
        '23' => 'Fabrication d\'autres produits minéraux non métalliques',
        '24' => 'Métallurgie',
        '25' => 'Fabrication de produits métalliques',
        '26' => 'Fabrication de produits informatiques, électroniques et optiques',
        '27' => 'Fabrication d\'équipements électriques',
        '28' => 'Fabrication de machines et équipements',
        '29' => 'Industrie automobile',
        '30' => 'Fabrication d\'autres matériels de transport',
        '31' => 'Fabrication de meubles',
        '32' => 'Autres industries manufacturières',
        '33' => 'Réparation et installation de machines et d\'équipements',

        // Section D — Énergie
        '35' => 'Production et distribution d\'électricité, de gaz, de vapeur',

        // Section E — Eau, assainissement, déchets
        '36' => 'Captage, traitement et distribution d\'eau',
        '37' => 'Collecte et traitement des eaux usées',
        '38' => 'Collecte, traitement et élimination des déchets',
        '39' => 'Dépollution et gestion des déchets',

        // Section F — Construction
        '41' => 'Construction de bâtiments',
        '42' => 'Génie civil',
        '43' => 'Travaux de construction spécialisés',

        // Section G — Commerce
        '45' => 'Commerce et réparation d\'automobiles et de motocycles',
        '46' => 'Commerce de gros',
        '47' => 'Commerce de détail',

        // Section H — Transports et entreposage
        '49' => 'Transports terrestres',
        '50' => 'Transports par eau',
        '51' => 'Transports aériens',
        '52' => 'Entreposage et services auxiliaires des transports',
        '53' => 'Activités de poste et de courrier',

        // Section I — Hébergement et restauration
        '55' => 'Hébergement',
        '56' => 'Restauration',

        // Section J — Information et communication
        '58' => 'Édition',
        '59' => 'Production de films et de programmes de télévision',
        '60' => 'Programmation et diffusion',
        '61' => 'Télécommunications',
        '62' => 'Programmation informatique et conseil',
        '63' => 'Services d\'information',

        // Section K — Activités financières et d'assurance
        '64' => 'Activités des services financiers',
        '65' => 'Assurance',
        '66' => 'Activités auxiliaires de services financiers et d\'assurance',

        // Section L — Activités immobilières
        '68' => 'Activités immobilières',

        // Section M — Activités spécialisées, scientifiques et techniques
        '69' => 'Activités juridiques et comptables',
        '70' => 'Conseil de gestion',
        '71' => 'Architecture et ingénierie',
        '72' => 'Recherche-développement scientifique',
        '73' => 'Publicité et études de marché',
        '74' => 'Autres activités spécialisées et scientifiques',
        '75' => 'Activités vétérinaires',

        // Section N — Activités de services administratifs et de soutien
        '77' => 'Activités de location et location-bail',
        '78' => 'Activités liées à l\'emploi',
        '79' => 'Activités des agences de voyage',
        '80' => 'Enquêtes et sécurité',
        '81' => 'Services relatifs aux bâtiments et aménagement paysager',
        '82' => 'Activités administratives et de soutien aux entreprises',

        // Section O — Administration publique
        '84' => 'Administration publique et défense',

        // Section P — Enseignement
        '85' => 'Enseignement',

        // Section Q — Santé humaine et action sociale
        '86' => 'Activités pour la santé humaine',
        '87' => 'Hébergement médico-social et social',
        '88' => 'Action sociale sans hébergement',

        // Section R — Arts, spectacles et activités récréatives
        '90' => 'Activités créatives, artistiques et de spectacle',
        '91' => 'Bibliothèques, archives, musées et activités culturelles',
        '92' => 'Organisation de jeux de hasard et d\'argent',
        '93' => 'Activités sportives, récréatives et de loisirs',

        // Section S — Autres activités de services
        '94' => 'Activités des organisations associatives',
        '95' => 'Réparation d\'ordinateurs et de biens personnels',
        '96' => 'Autres services personnels',

        // Section T — Ménages
        '97' => 'Activités des ménages en tant qu\'employeurs',
        '98' => 'Activités indifférenciées des ménages',

        // Section U — Activités extra-territoriales
        '99' => 'Activités des organisations extraterritoriales',
    ],

    // Familles M&A — définies dans `resources/naf/familles.json` (partagé avec le front).
    //
    // Le PRÉFIXE LE PLUS LONG gagne : 4773 (pharmacies) l'emporte sur 47, quel que soit l'ordre
    // du fichier. L'ordre ne sert qu'à l'affichage des listes déroulantes.
    //
    // ⚠️ Un préfixe ne peut appartenir qu'à UNE famille — seul invariant du classement.
    // ⚠️ Un slug ne se renomme JAMAIS : éditer `label` et pousser l'ancien dans `legacy_labels`.
    'familles' => array_combine(
        array_column($familles['familles'], 'slug'),
        array_map(fn ($f) => [
            'label' => $f['label'],
            'color' => $f['color'],
            'naf_filter' => $f['naf_filter'],
            'prefixes' => $f['prefixes'],   // indexés par millésime : ['2008' => [...]]
            'legacy_labels' => $f['legacy_labels'] ?? [],
            'expands_from' => $f['expands_from'] ?? [],
        ], $familles['familles'])
    ),

    // Millésime de nomenclature utilisé par défaut. La NAF 2025 devient la référence INSEE en
    // 2027 : elle renumérote les CODES, pas nos familles — d'où des préfixes par millésime et
    // des familles inchangées.
    'millesime_defaut' => $familles['millesime_defaut'],

    // Slug disparu (éclaté) → son ancien libellé. Sert uniquement à la résolution des filtres
    // déjà en circulation : un signet portant le libellé doit s'étendre comme celui portant le slug.
    'familles_historiques' => $familles['familles_historiques'] ?? [],

    // Scores M&A d'attractivité sectorielle (0-30) — critère secteur du score reprise (`App\Domaines\Scores\Regles\Reprise\Secteur`), 30 pts du score.
    //
    // ⚠️ Indexés par PRÉFIXE, comme les familles, et résolus par la MÊME règle : le préfixe le
    //    plus long gagne. Un mapping par division ne pouvait pas suivre un classement à 4
    //    chiffres — « 58 » valait 28, calibré sur l'édition de LOGICIELS, ce qui notait la presse
    //    au même niveau ; et une pharmacie héritait du 18 du commerce de détail.
    //
    // Tout ce qui n'est pas listé vaut 15 (défaut).
    'scores' => [
        // Sous-classes — elles l'emportent sur leur division
        '5829' => 30,  // Édition de logiciels        ← se valorise comme du logiciel, pas de l'édition
        '5821' => 30,  // Édition de jeux électroniques
        '4773' => 25,  // Pharmacies                  ← ne vaut pas un magasin de vêtements (47 = 18)

        // Tech
        '62' => 30,  // Programmation informatique, conseil
        '63' => 30,  // Services d'information
        '58' => 16,  // Édition (livre, presse) — hors logiciels, sortis ci-dessus

        // Services B2B
        '69' => 25,  // Activités juridiques et comptables
        '70' => 25,  // Conseil de gestion
        '71' => 25,  // Architecture, ingénierie
        '75' => 25,  // Activités vétérinaires        ← marché de roll-up actif
        '73' => 23,  // Publicité et études de marché
        '74' => 22,  // Autres activités spécialisées

        // Commerce
        '45' => 20,  // Commerce et réparation automobile
        '46' => 20,  // Commerce de gros
        '47' => 18,  // Commerce de détail

        // Industrie
        '28' => 22,  // Fabrication de machines
        '27' => 21,  // Fabrication d'équipements électriques
        '25' => 20,  // Fabrication de produits métalliques

        // Moins attractifs
        '49' => 18,  // Transports terrestres
        '55' => 15,  // Hébergement
        '56' => 12,  // Restauration
    ],

    // Tables sectorielles de VALORISATION (Module Reprise) — indexées par DIVISION (2 chiffres).
    //
    // ⚠️ Elles vivaient en constantes de classe dans les 3 stratégies, hors de toute source NAF
    //    commune — alors que la règle du projet est de ne jamais hardcoder un barème sectoriel
    //    ailleurs qu'ici. Lues par `NafService::prixParEmploye()` / `multipleCa()` /
    //    `qualiteActifs()`, jamais en direct. Golden : `ValuationGoldenTest`.
    //
    // ⚠️ Indexées par DIVISION et non par préfixe, contrairement à `scores` : ces barèmes n'ont
    //    jamais été calibrés plus finement, et les affiner est une décision métier, pas un
    //    refactor. La clé `defaut` s'applique à tout ce qui n'est pas listé.
    'valorisation' => [

        // Prix par employé, en euros (méthode « multiples d'effectifs »)
        'prix_par_employe' => [
            // Tech & services informatiques
            '62' => 100000,  // Programmation, conseil informatique
            '63' => 90000,   // Services d'information

            // Conseil & services B2B
            '70' => 80000,   // Conseil en gestion
            '71' => 75000,   // Architecture, ingénierie
            '73' => 70000,   // Publicité et études de marché
            '74' => 70000,   // Design, photographie

            // Commerce de gros
            '46' => 65000,

            // Industrie & production
            '10' => 90000,   // Industries alimentaires
            '20' => 95000,   // Industrie chimique
            '25' => 100000,  // Fabrication de produits métalliques
            '26' => 110000,  // Fabrication de produits informatiques
            '27' => 105000,  // Fabrication d'équipements électriques
            '28' => 100000,  // Fabrication de machines

            // Commerce de détail
            '47' => 50000,

            // Restauration
            '56' => 40000,

            // Construction
            '41' => 70000,
            '42' => 75000,
            '43' => 65000,

            // Transport
            '49' => 60000,
            '50' => 65000,
            '51' => 70000,

            // Hébergement
            '55' => 45000,

            'defaut' => 60000,
        ],

        // Multiples de chiffre d'affaires — moyennes de marché M&A pour PME françaises
        'multiple_ca' => [
            // Tech & services informatiques
            '62' => 1.5,  // Programmation, conseil informatique
            '63' => 1.3,  // Services d'information

            // Conseil & services B2B
            '70' => 1.2,  // Conseil en gestion
            '71' => 1.0,  // Architecture, ingénierie
            '73' => 1.1,  // Publicité et études de marché
            '74' => 0.9,  // Design, photographie

            // Commerce de gros
            '46' => 0.4,  // Marges faibles, volumes élevés

            // Industrie & production
            '10' => 0.6,  // Industries alimentaires
            '20' => 0.8,  // Industrie chimique
            '25' => 0.7,  // Fabrication de produits métalliques
            '26' => 1.2,  // Fabrication de produits informatiques
            '27' => 0.9,  // Fabrication d'équipements électriques
            '28' => 0.8,  // Fabrication de machines

            // Commerce de détail
            '47' => 0.3,  // Marges très faibles

            // Restauration
            '56' => 0.5,  // Marges moyennes, actifs limités

            // Construction
            '41' => 0.6,
            '42' => 0.7,
            '43' => 0.5,

            // Transport
            '49' => 0.5,
            '50' => 0.6,
            '51' => 0.7,

            // Hébergement
            '55' => 0.8,  // Hôtellerie — actifs immobiliers

            'defaut' => 0.6,
        ],

        // Qualité des actifs (méthode patrimoniale) — facilité de réalisation en cas de cession
        'qualite_actifs' => [
            // Actifs facilement réalisables
            '68' => 1.10,  // Activités immobilières
            '46' => 1.05,  // Commerce de gros (stocks facilement vendables)

            // Actifs moyennement réalisables
            '41' => 1.00,  // Construction
            '42' => 1.00,
            '43' => 1.00,
            '47' => 1.00,  // Commerce de détail
            '55' => 1.05,  // Hébergement (immobilier)

            // Actifs difficilement réalisables
            '62' => 0.85,  // Informatique (actifs immatériels)
            '63' => 0.85,
            '70' => 0.80,  // Conseil (peu d'actifs corporels)
            '73' => 0.80,
            '74' => 0.80,

            // Industrie — variable selon les machines
            '10' => 0.90,
            '20' => 0.95,
            '25' => 0.95,
            '26' => 0.90,
            '27' => 0.95,
            '28' => 0.95,

            'defaut' => 0.90,
        ],
    ],

];
