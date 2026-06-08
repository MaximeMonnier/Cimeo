/**
 * nafUtils.ts — Miroir frontend de config/naf.php + NafService
 *
 * Source de vérité unique côté TypeScript pour :
 *   - Labels lisibles par division (2 chiffres)
 *   - Familles M&A et leurs couleurs
 *   - Normalisation des codes NAF
 *
 * Synchronisé manuellement avec config/naf.php.
 * En cas de modification des familles/couleurs, mettre à jour les deux fichiers.
 */

// ─────────────────────────────────────────────────────────────────────────────
// Divisions (88 entrées, NAF rev.2 INSEE)
// ─────────────────────────────────────────────────────────────────────────────

export const NAF_DIVISIONS: Record<string, string> = {
    // Section A — Agriculture
    '01': 'Agriculture et production animale',
    '02': 'Sylviculture et exploitation forestière',
    '03': 'Pêche et aquaculture',
    // Section B — Industries extractives
    '05': 'Extraction de houille et de lignite',
    '06': "Extraction d'hydrocarbures",
    '07': 'Extraction de minerais métalliques',
    '08': 'Autres industries extractives',
    '09': 'Services de soutien aux industries extractives',
    // Section C — Industrie manufacturière
    '10': 'Industries alimentaires',
    '11': 'Fabrication de boissons',
    '12': 'Fabrication de produits à base de tabac',
    '13': 'Fabrication de textiles',
    '14': "Industrie de l'habillement",
    '15': 'Industrie du cuir et de la chaussure',
    '16': "Travail du bois et fabrication d'articles en bois",
    '17': 'Industrie du papier et du carton',
    '18': "Imprimerie et reproduction d'enregistrements",
    '19': 'Cokéfaction et raffinage',
    '20': 'Industrie chimique',
    '21': 'Industrie pharmaceutique',
    '22': 'Fabrication de produits en caoutchouc et en plastique',
    '23': "Fabrication d'autres produits minéraux non métalliques",
    '24': 'Métallurgie',
    '25': 'Fabrication de produits métalliques',
    '26': 'Fabrication de produits informatiques, électroniques et optiques',
    '27': "Fabrication d'équipements électriques",
    '28': 'Fabrication de machines et équipements',
    '29': 'Industrie automobile',
    '30': "Fabrication d'autres matériels de transport",
    '31': 'Fabrication de meubles',
    '32': 'Autres industries manufacturières',
    '33': "Réparation et installation de machines et d'équipements",
    // Section D — Énergie
    '35': "Production et distribution d'électricité, de gaz, de vapeur",
    // Section E — Eau, assainissement
    '36': "Captage, traitement et distribution d'eau",
    '37': 'Collecte et traitement des eaux usées',
    '38': 'Collecte, traitement et élimination des déchets',
    '39': 'Dépollution et gestion des déchets',
    // Section F — Construction
    '41': 'Construction de bâtiments',
    '42': 'Génie civil',
    '43': 'Travaux de construction spécialisés',
    // Section G — Commerce
    '45': "Commerce et réparation d'automobiles et de motocycles",
    '46': 'Commerce de gros',
    '47': 'Commerce de détail',
    // Section H — Transports
    '49': 'Transports terrestres',
    '50': 'Transports par eau',
    '51': 'Transports aériens',
    '52': 'Entreposage et services auxiliaires des transports',
    '53': 'Activités de poste et de courrier',
    // Section I — Hébergement & Restauration
    '55': 'Hébergement',
    '56': 'Restauration',
    // Section J — Information et communication
    '58': 'Édition',
    '59': 'Production de films et de programmes de télévision',
    '60': 'Programmation et diffusion',
    '61': 'Télécommunications',
    '62': 'Programmation informatique et conseil',
    '63': "Services d'information",
    // Section K — Finances et assurance
    '64': 'Activités des services financiers',
    '65': 'Assurance',
    '66': "Activités auxiliaires de services financiers et d'assurance",
    // Section L — Immobilier
    '68': 'Activités immobilières',
    // Section M — Activités spécialisées
    '69': 'Activités juridiques et comptables',
    '70': 'Conseil de gestion',
    '71': 'Architecture et ingénierie',
    '72': 'Recherche-développement scientifique',
    '73': 'Publicité et études de marché',
    '74': 'Autres activités spécialisées et scientifiques',
    '75': 'Activités vétérinaires',
    // Section N — Services administratifs
    '77': 'Activités de location et location-bail',
    '78': "Activités liées à l'emploi",
    '79': 'Activités des agences de voyage',
    '80': 'Enquêtes et sécurité',
    '81': 'Services relatifs aux bâtiments et aménagement paysager',
    '82': 'Activités administratives et de soutien aux entreprises',
    // Section O-U
    '84': 'Administration publique et défense',
    '85': 'Enseignement',
    '86': 'Activités pour la santé humaine',
    '87': 'Hébergement médico-social et social',
    '88': 'Action sociale sans hébergement',
    '90': 'Activités créatives, artistiques et de spectacle',
    '91': 'Bibliothèques, archives, musées et activités culturelles',
    '92': "Organisation de jeux de hasard et d'argent",
    '93': 'Activités sportives, récréatives et de loisirs',
    '94': 'Activités des organisations associatives',
    '95': "Réparation d'ordinateurs et de biens personnels",
    '96': 'Autres services personnels',
    '97': "Activités des ménages en tant qu'employeurs",
    '98': 'Activités indifférenciées des ménages',
    '99': 'Activités des organisations extraterritoriales',
};

// ─────────────────────────────────────────────────────────────────────────────
// Familles M&A et couleurs (synchronisé avec config/naf.php)
// ─────────────────────────────────────────────────────────────────────────────

export const FAMILLE_COLORS: Record<string, string> = {
    'Restauration & CHR':       '#f59e0b',  // amber
    'Santé & Pharmacie':        '#ec4899',  // pink
    'Commerce alimentaire':     '#0ea5e9',  // sky
    'Commerce non alimentaire': '#6366f1',  // indigo
    'Commerce & Distribution':  '#a855f7',  // purple
    'Artisanat & Services':     '#8b5cf6',  // violet
    'BTP & Construction':       '#f97316',  // orange
    'Transport & Logistique':   '#06b6d4',  // cyan
    'Immobilier':               '#eab308',  // yellow
    'Tech & Numérique':         '#3b82f6',  // blue
    'Conseil & Services B2B':   '#14b8a6',  // teal
    'Industrie & Fabrication':  '#78716c',  // stone
    'Finance & Assurance':      '#22c55e',  // green
    'Services aux entreprises': '#d946ef',  // fuchsia
    'Enseignement & Formation': '#84cc16',  // lime
    'Arts, Sport & Loisirs':    '#f43f5e',  // rose
    'Agriculture & Sylviculture': '#4d7c0f', // lime-800
    'Énergie & Environnement':  '#0d9488',  // teal-600
    'Autres / Non classé':      '#94a3b8',  // slate
};

/**
 * Mapping préfixe NAF → famille.
 * IMPORTANT : ordre de priorité, du plus spécifique au plus général.
 * Les préfixes à 3-4 chars (4773, 471…) doivent précéder les préfixes à 2 chars (47).
 */
const FAMILLE_RULES: Array<{ prefixes: string[]; famille: string }> = [
    { prefixes: ['55', '56'],                                                        famille: 'Restauration & CHR' },
    // Commerce — spécifique avant générique
    { prefixes: ['4773', '86', '87', '88'],                                          famille: 'Santé & Pharmacie' },
    { prefixes: ['471', '472'],                                                      famille: 'Commerce alimentaire' },
    { prefixes: ['47'],                                                              famille: 'Commerce non alimentaire' },
    { prefixes: ['45', '46'],                                                        famille: 'Commerce & Distribution' },
    { prefixes: ['81', '95', '96'],                                                  famille: 'Artisanat & Services' },
    { prefixes: ['41', '42', '43'],                                                  famille: 'BTP & Construction' },
    { prefixes: ['49', '50', '51', '52', '53'],                                      famille: 'Transport & Logistique' },
    { prefixes: ['68'],                                                              famille: 'Immobilier' },
    { prefixes: ['58', '59', '60', '61', '62', '63'],                                famille: 'Tech & Numérique' },
    { prefixes: ['69', '70', '71', '72', '73', '74', '75'],                          famille: 'Conseil & Services B2B' },
    { prefixes: ['10','11','12','13','14','15','16','17','18','19',
                 '20','21','22','23','24','25','26','27','28','29',
                 '30','31','32','33'],                                                famille: 'Industrie & Fabrication' },
    { prefixes: ['64', '65', '66'],                                                  famille: 'Finance & Assurance' },
    // Secteurs ajoutés (juin 2026) pour réduire "Autres / Non classé"
    { prefixes: ['77', '78', '79', '80', '82'],                                      famille: 'Services aux entreprises' },
    { prefixes: ['85'],                                                              famille: 'Enseignement & Formation' },
    { prefixes: ['90', '91', '92', '93'],                                            famille: 'Arts, Sport & Loisirs' },
    { prefixes: ['01', '02', '03'],                                                  famille: 'Agriculture & Sylviculture' },
    { prefixes: ['35', '36', '37', '38', '39'],                                      famille: 'Énergie & Environnement' },
];

// ─────────────────────────────────────────────────────────────────────────────
// Fonctions utilitaires
// ─────────────────────────────────────────────────────────────────────────────

/** Supprime le(s) point(s) séparateur(s) : "47.11Z" → "4711Z" */
export function nafNormalize(code: string): string {
    return code.replace(/\./g, '').trim();
}

/** Extrait les 2 premiers chiffres (division) : "47.11Z" → "47" */
export function nafDivision(code: string): string {
    return nafNormalize(code).slice(0, 2);
}

/**
 * Label lisible d'une division.
 * Utilise le label fourni par le backend si disponible (ape_label),
 * sinon le mapping statique.
 */
export function nafLabel(code: string, apeLabel?: string | null): string {
    if (apeLabel) return apeLabel;
    const div = nafDivision(code);
    return NAF_DIVISIONS[div] ?? `NAF ${div}`;
}

/**
 * Label court pour les axes de graphiques (jamais l'ape_label).
 * Tronqué à 25 caractères si nécessaire.
 */
export function nafShortLabel(code: string, maxLen = 25): string {
    const div   = nafDivision(code);
    const label = NAF_DIVISIONS[div] ?? `NAF ${div}`;
    return label.length > maxLen ? label.slice(0, maxLen - 1) + '…' : label;
}

/** Famille M&A d'un code NAF : "47.11Z" → "Commerce alimentaire" */
export function nafFamille(code: string): string {
    const normalized = nafNormalize(code);
    for (const { prefixes, famille } of FAMILLE_RULES) {
        if (prefixes.some(p => normalized.startsWith(p))) {
            return famille;
        }
    }
    return 'Autres / Non classé';
}

/** Couleur hex associée à une famille */
export function familleColor(famille: string): string {
    return FAMILLE_COLORS[famille] ?? '#94a3b8';
}

/**
 * Retourne le libellé d'un code NAF à 5 caractères fourni par le backend.
 * Si le libellé n'est pas fourni, fallback sur nafLabel() (division 2 chiffres).
 */
export function nafCodeLabel(code: string, backendLabel?: string | null): string {
    return backendLabel ?? nafLabel(code);
}
