<?php

/**
 * config/naf.php — Source de vérité unique pour les codes NAF (INSEE rev.2)
 *
 * Ce fichier remplace config/naf_familles.php et centralise :
 *   - 'divisions'          : labels humains par code à 2 chiffres (88 entrées)
 *   - 'familles'           : regroupements M&A (Module Cessions)
 *   - 'couleurs'           : couleurs hex associées aux familles
 *   - 'scores'             : attractivité M&A par division (Module Reprise / scoring)
 *   - 'famille_naf_filter' : préfixe NAF de lien vers /opportunites
 *
 * Utilisé par : NafService, SectorCriterion, AnalyseSectorielleController,
 *               AnalyticsController, nafUtils.ts (miroir frontend).
 */

return [

    // ─────────────────────────────────────────────────────────────────────────
    // Labels par division (2 chiffres) — 88 divisions NAF rev.2
    // Source : INSEE, Nomenclature des Activités Françaises révision 2
    // ─────────────────────────────────────────────────────────────────────────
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

    // ─────────────────────────────────────────────────────────────────────────
    // Familles M&A — regroupements sectoriels pour le Module Cessions
    //
    // Priorité d'évaluation : ordre du tableau, premier match gagne.
    // Chaque clé = libellé famille, valeur = liste de préfixes NAF (sans point).
    //   - 2 chars → match sur LEFT(code, 2)
    //   - 3 chars → match sur LEFT(code_sans_point, 3)
    //   - 4 chars → match sur LEFT(code_sans_point, 4)
    // IMPORTANT : les préfixes spécifiques (4773, 471…) doivent précéder les
    // préfixes généraux (47) pour que le premier match gagne correctement.
    // 'Autres / Non classé' avec [] = catch-all (toujours en dernier).
    // ─────────────────────────────────────────────────────────────────────────
    'familles' => [
        'Restauration & CHR'       => ['55', '56'],

        // Commerce — du plus spécifique au plus général (ordre obligatoire)
        'Santé & Pharmacie'        => ['4773', '86', '87', '88'],   // 4773 avant 47 !
        'Commerce alimentaire'     => ['471', '472'],               // 471x avant 47
        'Commerce non alimentaire' => ['47'],                       // catch-all 47
        'Commerce & Distribution'  => ['45', '46'],                 // auto + gros

        'Artisanat & Services'     => ['81', '95', '96'],
        'BTP & Construction'       => ['41', '42', '43'],
        'Transport & Logistique'   => ['49', '50', '51', '52', '53'],
        'Immobilier'               => ['68'],

        // Secteurs ajoutés pour réduire "Autres / Non classé"
        'Tech & Numérique'         => ['58', '59', '60', '61', '62', '63'],
        'Conseil & Services B2B'   => ['69', '70', '71', '72', '73', '74', '75'],
        'Industrie & Fabrication'  => [
            '10', '11', '12', '13', '14', '15', '16', '17', '18', '19',
            '20', '21', '22', '23', '24', '25', '26', '27', '28', '29',
            '30', '31', '32', '33',
        ],
        'Finance & Assurance'      => ['64', '65', '66'],

        // Secteurs ajoutés (juin 2026) pour réduire "Autres / Non classé"
        'Services aux entreprises' => ['77', '78', '79', '80', '82'],  // location, emploi, voyage, sécurité, soutien admin (81 reste dans Artisanat)
        'Enseignement & Formation' => ['85'],
        'Arts, Sport & Loisirs'    => ['90', '91', '92', '93'],
        'Agriculture & Sylviculture' => ['01', '02', '03'],
        'Énergie & Environnement'  => ['35', '36', '37', '38', '39'],  // électricité/gaz, eau, déchets, dépollution

        'Autres / Non classé'      => [],  // catch-all + NULL
    ],

    // ─────────────────────────────────────────────────────────────────────────
    // Couleurs hex par famille (graphiques frontend)
    // ─────────────────────────────────────────────────────────────────────────
    'couleurs' => [
        'Restauration & CHR'       => '#f59e0b',  // amber
        'Santé & Pharmacie'        => '#ec4899',  // pink
        'Commerce alimentaire'     => '#0ea5e9',  // sky
        'Commerce non alimentaire' => '#6366f1',  // indigo
        'Commerce & Distribution'  => '#a855f7',  // purple
        'Artisanat & Services'     => '#8b5cf6',  // violet
        'BTP & Construction'       => '#f97316',  // orange
        'Transport & Logistique'   => '#06b6d4',  // cyan
        'Immobilier'               => '#eab308',  // yellow
        'Tech & Numérique'         => '#3b82f6',  // blue
        'Conseil & Services B2B'   => '#14b8a6',  // teal
        'Industrie & Fabrication'  => '#78716c',  // stone
        'Finance & Assurance'      => '#22c55e',  // green
        'Services aux entreprises' => '#d946ef',  // fuchsia
        'Enseignement & Formation' => '#84cc16',  // lime
        'Arts, Sport & Loisirs'    => '#f43f5e',  // rose
        'Agriculture & Sylviculture' => '#4d7c0f',  // lime-800
        'Énergie & Environnement'  => '#0d9488',  // teal-600
        'Autres / Non classé'      => '#94a3b8',  // slate
    ],

    // ─────────────────────────────────────────────────────────────────────────
    // Scores M&A par division (utilisé par SectorCriterion — 30 pts max)
    // ─────────────────────────────────────────────────────────────────────────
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

    // ─────────────────────────────────────────────────────────────────────────
    // Lien famille → préfixe NAF pour filtrage sur /opportunites
    // ─────────────────────────────────────────────────────────────────────────
    'famille_naf_filter' => [
        'Restauration & CHR'       => '55',
        'Santé & Pharmacie'        => '86',
        'Commerce alimentaire'     => '47',
        'Commerce non alimentaire' => '47',
        'Commerce & Distribution'  => '45',
        'Artisanat & Services'     => '81',
        'BTP & Construction'       => '41',
        'Transport & Logistique'   => '49',
        'Immobilier'               => '68',
        'Tech & Numérique'         => '62',
        'Conseil & Services B2B'   => '70',
        'Industrie & Fabrication'  => '25',
        'Finance & Assurance'      => '64',
        'Services aux entreprises' => '82',
        'Enseignement & Formation' => '85',
        'Arts, Sport & Loisirs'    => '93',
        'Agriculture & Sylviculture' => '01',
        'Énergie & Environnement'  => '35',
        'Autres / Non classé'      => '',
    ],

];
