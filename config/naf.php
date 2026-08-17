<?php

/**
 * config/naf.php — Source de vérité unique pour les codes NAF (INSEE rev.2)
 *
 * Trois clés :
 *   - 'divisions' : libellés par code à 2 chiffres (88 entrées)
 *   - 'familles'  : regroupements M&A, indexés par SLUG — label, color, naf_filter, prefixes
 *   - 'scores'    : attractivité M&A par division (Module Reprise / scoring)
 *
 * ⚠️ `couleurs` et `famille_naf_filter` ont fusionné dans `familles` : c'étaient trois tables
 *    parallèles indexées par libellé, que rien n'obligeait à rester alignées.
 *
 * Tout passe par `NafService` — ne jamais lire ces clés directement.
 */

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

    // Familles M&A — regroupements sectoriels du Module Cessions.
    //
    // La CLÉ est un slug stable : c'est lui qui circule en base, en SQL et dans les URLs.
    // Le libellé n'est qu'un affichage — le renommer ne casse plus ni les recherches
    // enregistrées, ni les liens partagés, ni les colonnes `famille` figées.
    //
    // Le PRÉFIXE LE PLUS LONG gagne : 4773 (pharmacies) l'emporte sur 47, quel que soit
    // l'ordre des lignes ci-dessous.
    //
    // ⚠️ Un préfixe ne peut appartenir qu'à UNE famille — seul invariant à respecter en
    //    ajoutant un secteur (tenu par NafServiceTest).
    // ⚠️ Un slug ne se renomme JAMAIS. Pour changer un libellé, éditer `label` et pousser
    //    l'ancien dans `legacy_labels` : `resolveFamille()` continuera d'accepter les URLs
    //    déjà en circulation.
    'familles' => [
        'restauration_chr' => [
            'label' => 'Restauration & CHR',   'color' => '#f59e0b', 'naf_filter' => '55',
            'prefixes' => ['55', '56'],
        ],

        // Commerce — 47 est éclaté en 3 familles, l'INSEE ne le fait pas
        'sante_pharmacie' => [
            'label' => 'Santé & Pharmacie',    'color' => '#ec4899', 'naf_filter' => '86',
            'prefixes' => ['4773', '86', '87', '88'],   // 4773 = pharmacies
        ],
        'commerce_alimentaire' => [
            'label' => 'Commerce alimentaire', 'color' => '#0ea5e9', 'naf_filter' => '47',
            'prefixes' => ['471', '472'],
        ],
        'commerce_non_alimentaire' => [
            'label' => 'Commerce non alimentaire', 'color' => '#6366f1', 'naf_filter' => '47',
            'prefixes' => ['47'],                       // le reste du détail
        ],
        'commerce_distribution' => [
            'label' => 'Commerce & Distribution', 'color' => '#a855f7', 'naf_filter' => '45',
            'prefixes' => ['45', '46'],                 // auto + gros
        ],

        'artisanat_services' => [
            'label' => 'Artisanat & Services', 'color' => '#8b5cf6', 'naf_filter' => '81',
            'prefixes' => ['81', '95', '96'],
        ],
        'btp_construction' => [
            'label' => 'BTP & Construction',   'color' => '#f97316', 'naf_filter' => '41',
            'prefixes' => ['41', '42', '43'],
        ],
        'transport_logistique' => [
            'label' => 'Transport & Logistique', 'color' => '#06b6d4', 'naf_filter' => '49',
            'prefixes' => ['49', '50', '51', '52', '53'],
        ],
        'immobilier' => [
            'label' => 'Immobilier',           'color' => '#eab308', 'naf_filter' => '68',
            'prefixes' => ['68'],
        ],

        'tech_numerique' => [
            'label' => 'Tech & Numérique',     'color' => '#3b82f6', 'naf_filter' => '62',
            'prefixes' => ['58', '59', '60', '61', '62', '63'],
        ],
        'conseil_services_b2b' => [
            'label' => 'Conseil & Services B2B', 'color' => '#14b8a6', 'naf_filter' => '70',
            'prefixes' => ['69', '70', '71', '72', '73', '74', '75'],
        ],
        'industrie_fabrication' => [
            'label' => 'Industrie & Fabrication', 'color' => '#78716c', 'naf_filter' => '25',
            'prefixes' => [
                '10', '11', '12', '13', '14', '15', '16', '17', '18', '19',
                '20', '21', '22', '23', '24', '25', '26', '27', '28', '29',
                '30', '31', '32', '33',
            ],
        ],
        'finance_assurance' => [
            'label' => 'Finance & Assurance',  'color' => '#22c55e', 'naf_filter' => '64',
            'prefixes' => ['64', '65', '66'],
        ],

        'services_entreprises' => [
            'label' => 'Services aux entreprises', 'color' => '#d946ef', 'naf_filter' => '82',
            'prefixes' => ['77', '78', '79', '80', '82'],  // 81 reste dans Artisanat
        ],
        'enseignement_formation' => [
            'label' => 'Enseignement & Formation', 'color' => '#84cc16', 'naf_filter' => '85',
            'prefixes' => ['85'],
        ],
        'arts_sport_loisirs' => [
            'label' => 'Arts, Sport & Loisirs', 'color' => '#f43f5e', 'naf_filter' => '93',
            'prefixes' => ['90', '91', '92', '93'],
        ],
        'agriculture_sylviculture' => [
            'label' => 'Agriculture & Sylviculture', 'color' => '#4d7c0f', 'naf_filter' => '01',
            'prefixes' => ['01', '02', '03'],
        ],
        'energie_environnement' => [
            'label' => 'Énergie & Environnement', 'color' => '#0d9488', 'naf_filter' => '35',
            'prefixes' => ['35', '36', '37', '38', '39'],  // électricité/gaz, eau, déchets
        ],

        'autres_non_classe' => [
            'label' => 'Autres / Non classé',  'color' => '#94a3b8', 'naf_filter' => '',
            'prefixes' => [],                              // catch-all + NULL
        ],
    ],

    // Scores M&A par division (utilisé par SectorCriterion — 30 pts max)
    'scores' => [
        // Tech & Digital
        '62' => 30,  // Programmation informatique, conseil
        '63' => 30,  // Services d'information
        '58' => 28,  // Édition (dont édition de logiciels)

        // Services B2B attractifs
        '70' => 25,  // Conseil de gestion
        '71' => 25,  // Architecture, ingénierie
        '69' => 25,  // Activités juridiques et comptables
        '73' => 23,  // Publicité et études de marché
        '74' => 22,  // Autres activités spécialisées

        // Commerce
        '46' => 20,  // Commerce de gros
        '47' => 18,  // Commerce de détail
        '45' => 20,  // Commerce et réparation automobile

        // Industrie
        '25' => 20,  // Fabrication de produits métalliques
        '28' => 22,  // Fabrication de machines
        '27' => 21,  // Fabrication d'équipements électriques

        // Services moins attractifs
        '56' => 12,  // Restauration
        '55' => 15,  // Hébergement
        '49' => 18,  // Transports terrestres
    ],

];
