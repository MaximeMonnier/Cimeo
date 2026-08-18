/**
 * Utilitaires NAF côté front : libellés de division, familles M&A, normalisation des codes.
 *
 * Les FAMILLES viennent de `resources/naf/familles.json`, lu aussi par `config/naf.php` — plus
 * de synchronisation manuelle, la dérive est structurellement impossible.
 *
 * ⚠️ Les 88 DIVISIONS restent déclarées ici : elles ne servent qu'à l'affichage front (libellé
 *    d'un code, options du filtre « Codes NAF ») et les mettre dans le fichier partagé
 *    alourdirait le bundle sans rien garantir de plus — aucune valeur métier n'en dépend.
 */

// Divisions (88 entrées, NAF rev.2 INSEE)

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

// Familles M&A — réexportées depuis `nafData.ts`, qui lit le fichier partagé avec le backend.
//
// ⚠️ Le backend n'envoie que des slugs : `famille`, `sector`, les options de filtre et les valeurs
//    d'URL. Le libellé est résolu ICI, au dernier moment. Ne jamais comparer ni stocker un
//    libellé — il peut changer, le slug non.

export { FAMILLE_COLORS, FAMILLE_LABELS, FAMILLES, type FamilleNaf } from './nafData';

import { FAMILLE_COLORS, FAMILLE_LABELS, FAMILLE_LABELS_HISTORIQUES } from './nafData';

// Fonctions utilitaires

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

/**
 * Libellé affichable d'une famille, depuis son slug.
 * Un slug inconnu ressort tel quel : visible à l'écran, donc diagnosticable.
 */
export function familleLabel(slug: string | null | undefined): string {
    if (!slug) return '';
    // Repli sur les familles ÉTEINTES avant le slug nu — un signet d'avant un éclatement en porte
    // encore un, et il s'afficherait tel quel. Miroir de `NafService::familleLabel()`.
    return FAMILLE_LABELS[slug] ?? FAMILLE_LABELS_HISTORIQUES[slug] ?? slug;
}

/**
 * Tick d'un axe de graphique dont le `dataKey` porte le SLUG.
 *
 * ⚠️ Un `<YAxis dataKey="famille">` SANS `tickFormatter` affiche le slug brut (« logiciel_it ») :
 *    c'est le motif qui a échappé à deux passes de correction successives. Toute famille rendue
 *    dans un axe passe par ici.
 *
 * ⚠️ UN SEUL paramètre, délibérément. Recharts appelle `tickFormatter(value, index)` : un second
 *    paramètre optionnel (une longueur max, par exemple) recevrait l'INDEX du tick — l'axe rendait
 *    « … », « M… », « Autres / Non class… ». `tsc` ne le voit pas, la signature restant assignable.
 *    Pour tronquer, envelopper à l'appel : `tickFormatter={(v) => familleAxisTick(v).slice(0, 22)}`.
 */
export function familleAxisTick(slug: string): string {
    const label = familleLabel(slug);

    return label.length > MAX_TICK ? label.slice(0, MAX_TICK - 1) + '…' : label;
}

/** Au-delà, recharts rogne le libellé sur la largeur d'axe — mieux vaut une ellipse explicite. */
const MAX_TICK = 22;

/**
 * Couleur hex d'une famille, depuis son slug.
 *
 * ⚠️ Le repli `#94a3b8` est EXACTEMENT la couleur d'« Autres / Non classé » : une incohérence
 *    slug/libellé se rendrait donc en gris plausible au lieu de casser visiblement. En cas de
 *    doute pendant une refonte, forcer temporairement une couleur criarde ici.
 */
export function familleColor(slug: string): string {
    return FAMILLE_COLORS[slug] ?? '#94a3b8';
}
