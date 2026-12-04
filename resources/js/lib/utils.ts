import { departmentCoordinates } from '@/lib/departmentCoordinates';
import type { ScoreLevel } from '@/types';
import { clsx, type ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

/**
 * Bornes des niveaux du score M&A — miroir de `App\Support\NiveauOpportunite` (sync manuelle).
 *
 * ⚠️ Le scorer produit du 36-100, jamais du 0-100 : chaque critère a un minimum non nul sur une
 * entreprise déjà en procédure. Des bornes calées sur une note sur 100 laissent un palier bas
 * inatteignable — c'est ce qui a maintenu `low` à 5 entreprises sur 42 752.
 */
export const LEVEL_THRESHOLDS = {
    excellent: 75,
    good: 65,
    medium: 55,
} as const;

/** Du meilleur au moins bon — miroir de `NiveauOpportunite::NIVEAUX`, ordre d'affichage. */
export const SCORE_LEVELS: readonly ScoreLevel[] = [
    'excellent',
    'good',
    'medium',
    'low',
] as const;

/** Niveau d'un score, ou null si le score est absent (l'appelant affiche « — »). */
export function getLevelFromScore(score?: number | null): ScoreLevel | null {
    if (score === null || score === undefined) return null;
    if (score >= LEVEL_THRESHOLDS.excellent) return 'excellent';
    if (score >= LEVEL_THRESHOLDS.good) return 'good';
    if (score >= LEVEL_THRESHOLDS.medium) return 'medium';
    return 'low';
}

/** Plage affichable d'un niveau, ex. « 65-74 » — pour les libellés de filtre et de légende. */
export function getLevelRange(level: ScoreLevel): string {
    if (level === 'excellent') return `${LEVEL_THRESHOLDS.excellent}-100`;
    if (level === 'good')
        return `${LEVEL_THRESHOLDS.good}-${LEVEL_THRESHOLDS.excellent - 1}`;
    if (level === 'medium')
        return `${LEVEL_THRESHOLDS.medium}-${LEVEL_THRESHOLDS.good - 1}`;
    return `< ${LEVEL_THRESHOLDS.medium}`;
}

/** Couleurs des graphiques et de la carte (recharts/leaflet veulent une couleur résolue). */
export const LEVEL_HEX: Record<ScoreLevel, string> = {
    excellent: '#16a34a',
    good: '#2563eb',
    medium: '#eab308',
    low: '#dc2626',
};

/** Couleur de TEXTE d'un score, déclinée en sombre. */
export const LEVEL_TEXT_CLASSES: Record<ScoreLevel, string> = {
    excellent: 'text-green-600 dark:text-green-400',
    good: 'text-blue-600 dark:text-blue-400',
    medium: 'text-yellow-600 dark:text-yellow-400',
    low: 'text-red-600 dark:text-red-400',
};

export const LEVEL_COLORS: Record<ScoreLevel, string> = {
    excellent: 'bg-green-100 text-green-800 border-green-200',
    good: 'bg-blue-100 text-blue-800 border-blue-200',
    medium: 'bg-yellow-100 text-yellow-800 border-yellow-200',
    low: 'bg-red-100 text-red-800 border-red-200',
};

export function getLevelBadgeClass(level: string): string {
    return LEVEL_COLORS[level as ScoreLevel] ?? LEVEL_COLORS.medium;
}

/**
 * Libellés lisibles des niveaux, pour les DEUX échelles de la plateforme :
 *   – score M&A / opportunité (`excellent`…`low`, cf. `NiveauOpportunite`) ;
 *   – probabilité de cession du Module Vendeur (`tres_probable`…`faible`, cf. `ScoreVendeur`).
 * Source unique — ne pas redéfinir de table de libellés en local dans une page/composant.
 */
export const LEVEL_LABELS: Record<string, string> = {
    excellent: 'Excellent',
    good: 'Bon',
    medium: 'Moyen',
    low: 'Faible',
    tres_probable: 'Très probable',
    probable: 'Probable',
    possible: 'Possible',
    faible: 'Faible',
};

/** Libellé lisible d'un niveau ; renvoie null si le niveau est absent (l'appelant affiche « — »). */
export function getLevelLabel(level?: string | null): string | null {
    if (!level) return null;
    return LEVEL_LABELS[level] ?? level;
}

/**
 * Zone de cession d'un dirigeant, d'après son âge.
 *
 * Miroir de `App\Support\AgeDirigeant` (seuils 55/60/70), partagés avec `AgeDirigeantCriterion` —
 * le critère le plus lourd du score vendeur (30 pts / 100). Une ligne affiche donc l'âge sur la
 * même échelle que celle qui a produit son score.
 *
 * ⚠️ NE PAS caler ces seuils sur le panneau « Profil d'âge des repreneurs » du Module Cessions :
 *    il mesure l'âge des ACHETEURS (41 ans de moyenne), pas des cédants.
 * ⚠️ Ne s'applique QU'AUX vendeurs potentiels : sur une reprise la vente est déjà déclenchée par
 *    la procédure, l'âge n'y prédit plus rien. L'appelant affiche alors l'âge sans coloration.
 */
export type AgeZone = { label: string; className: string };

const AGE_ZONE_NEUTRAL = 'text-muted-foreground border-transparent';

export function getAgeZone(age?: number | null): AgeZone | null {
    if (age == null) return null;

    if (age > 70)
        return {
            label: 'Transmission tardive',
            className: 'text-red-600 bg-red-50 border-red-200',
        };
    if (age >= 60)
        return {
            label: 'Zone de cession',
            className: 'text-orange-600 bg-orange-50 border-orange-200',
        };
    if (age >= 55)
        return {
            label: 'Approche de la zone de cession',
            className: 'text-amber-600 bg-amber-50 border-amber-200',
        };

    return { label: '', className: AGE_ZONE_NEUTRAL };
}

/**
 * Neutralise les valeurs non diffusibles de l'INSEE (`[ND]`, `[NON-DIFFUSIBLE]`…) et les chaînes
 * vides : elles ne doivent jamais être affichées telles quelles à l'utilisateur.
 */
export function cleanText(v?: string | null): string | null {
    if (!v) return null;
    const t = v.trim();
    return t === '' || /^\[.*\]$/.test(t) ? null : t;
}

/** Ligne minimale de la carte d'accueil, du point de vue de la localisation. */
type LocatableRow = { location?: string | null; dept?: string | null };

/**
 * Ville exploitable d'une ligne (affichage ET géocodage BAN), ou null.
 * ⚠️ Sur la couche Vendeurs, `location` vaut aujourd'hui le code département (le code postal est
 * tronqué à 2 caractères dans `vendeur_potentiels`) — ce n'est pas une ville : ni à afficher comme
 * telle, ni à envoyer à la BAN (qui renverrait n'importe quoi pour « 34 »).
 */
export function rowCity(row: LocatableRow): string | null {
    const city = cleanText(row.location);
    return city && city !== row.dept ? city : null;
}

/**
 * Localisation lisible d'une ligne de la carte d'accueil : « Ville (dept) », à défaut le nom du
 * département. Retourne null si rien d'exploitable (l'appelant affiche « — »).
 */
export function rowLocation(row: LocatableRow): string | null {
    const dept = row.dept && departmentCoordinates[row.dept] ? row.dept : null;
    const city = rowCity(row);

    if (city) return dept ? `${city} (${dept})` : city;

    return dept ? `${departmentCoordinates[dept].name} (${dept})` : null;
}

/**
 * La localisation de cette ligne vaut-elle pour tout un département plutôt que pour une commune ?
 *
 * ⚠️ Les annonces JAL n'indiquent pas de commune : leur champ « commune » porte le nom du
 * DÉPARTEMENT (« Rhône », « Hauts-de-Seine »). C'est ce qui permet de les placer sur la carte, mais
 * le point géocodé est alors le même pour toutes les annonces du département (163 annonces pour
 * 40 positions distinctes). L'appelant doit le signaler, sinon un repère unique se lit comme une
 * adresse précise.
 *
 * ⚠️ Comparaison insensible à la casse : les portails écrivent « Hauts-de-seine ».
 */
export function isDeptLevelLocation(row: LocatableRow): boolean {
    const dept = row.dept ? departmentCoordinates[row.dept] : null;
    if (!dept) return false;

    const city = rowCity(row);

    // Pas de ville du tout : la ligne retombe déjà sur le nom du département (cf. rowLocation).
    return !city || city.toLowerCase() === dept.name.toLowerCase();
}

/** Date courte fr (YYYY-MM-DD → JJ/MM/AAAA), tolérante aux valeurs invalides/nulles. */
export function formatDateShort(d?: string | null): string | null {
    if (!d) return null;
    const t = Date.parse(d);
    return Number.isNaN(t) ? null : new Date(t).toLocaleDateString('fr-FR');
}

/**
 * Formate un montant en euros, en notation compacte lisible :
 *   1 250 000 → « 1,3 M€ » · 450 000 → « 450 k€ » · 8 500 → « 8 500 € ».
 * Retourne null pour les valeurs nulles/non finies (laisse l'appelant afficher « — »).
 */
export function formatEuro(value: number | null | undefined): string | null {
    if (value == null || !Number.isFinite(value)) return null;
    const abs = Math.abs(value);
    if (abs >= 1_000_000) {
        return `${(value / 1_000_000).toLocaleString('fr-FR', { maximumFractionDigits: 1 })} M€`;
    }
    if (abs >= 1_000) {
        return `${Math.round(value / 1_000).toLocaleString('fr-FR')} k€`;
    }
    return `${Math.round(value).toLocaleString('fr-FR')} €`;
}

/** Libellé d'une valorisation dont la fourchette est vide : l'entreprise n'a aucune base pour l'estimer (ADR-016). */
export const NON_ESTIMABLE = 'Non estimable';

/** Une fourchette de prix telle que la lisent les écrans : bornes vides ensemble, ou toutes trois renseignées. */
type Fourchette = {
    valuation_median: number | null;
    valuation_min?: number | null;
    valuation_max?: number | null;
};

/**
 * Vrai quand la valorisation porte une fourchette : `scores:valoriser` écrit les trois bornes vides pour une entreprise
 * non estimable, jamais zéro. Une fourchette vide se lit `NON_ESTIMABLE`, jamais « 0 € ».
 */
export function estEstimee<T extends Fourchette>(
    valuation: T,
): valuation is T & {
    valuation_median: number;
    valuation_min: NonNullable<T['valuation_min']>;
    valuation_max: NonNullable<T['valuation_max']>;
} {
    return (
        valuation.valuation_median !== null &&
        valuation.valuation_min !== null &&
        valuation.valuation_max !== null
    );
}
