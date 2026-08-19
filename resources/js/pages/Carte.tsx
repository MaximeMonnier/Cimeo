import HomeMap, { type LayerDeptPoint } from '@/components/carte/HomeMap';
import CitySearchBox from '@/components/common/CitySearchBox';
import { ExportCsvButton } from '@/components/common/ExportCsvButton';
import {
    FilterMultiSelect,
    FilterSelect,
    type FilterOption,
} from '@/components/common/FilterSelect';
import { StatusBadge } from '@/components/common/StatusBadge';
import { CompanyPagination } from '@/components/entreprises/CompanyPagination';
import {
    Card,
    CardAction,
    CardContent,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { useDebounce } from '@/hooks/use-debounce';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { departmentCoordinates } from '@/lib/departmentCoordinates';
import {
    cleanText,
    cn,
    formatDateShort,
    formatEuro,
    getAgeZone,
    getLevelLabel,
    isDeptLevelLocation,
    rowLocation,
} from '@/lib/utils';
import type {
    CarteFreshnessCounts,
    CarteLayer,
    CarteListingItem,
    CartePageProps,
    CartePeriod,
    CarteSortColumn,
    CarteTableRow,
    CarteTableSource,
} from '@/types';
import { familleLabel, NAF_DIVISIONS } from '@/utils/nafUtils';
import { router } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    ArrowUpDown,
    Building2,
    Check,
    Clock,
    ExternalLink,
    Gavel,
    Hash,
    Map as MapIcon,
    MapPin,
    Search,
    Table2,
    Tag,
    Target,
    UserRound,
    Users,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { route } from 'ziggy-js';

import SavedSearches from '@/components/carte/SavedSearches';

/** Alias du type partagé, pour la lisibilité des constantes ci-dessous. */
type Opt = FilterOption;

const LAYER_PILLS: {
    id: CarteLayer;
    label: string;
    color: string;
    icon: typeof Target;
}[] = [
    {
        id: 'opportunites',
        label: 'Reprises',
        color: '#e11d48',
        icon: Target,
    },
    { id: 'vendeurs', label: 'Vendeurs', color: '#2563eb', icon: Tag },
    { id: 'annonces', label: 'Annonces', color: '#059669', icon: Building2 },
];

const LAYER_ORDER: CarteLayer[] = ['opportunites', 'vendeurs', 'annonces'];

/**
 * Source « Marché » — le stock SIRENE des 4,3 M de sociétés actives (`CarteController::MARKET_LAYER`).
 *
 * ⚠️ Elle vit dans un sélecteur À PART, jamais dans les cases à cocher des couches : celles-ci
 * pilotent la carte ET le tableau (« ce qui est coché s'affiche dans les deux vues »), or le marché
 * n'a pas de cercles. Une 4ᵉ case apparaîtrait en vue Carte sans rien y représenter.
 *
 * ⚠️ Elle est EXCLUSIVE : on regarde SES opportunités, ou on regarde LE marché — jamais les deux
 * mélangés (4,3 M contre 188 k noieraient les secondes sur tout tri partagé).
 */
const MARKET_SOURCE: CarteTableSource = 'actives';

/** Couleur d'identification de chaque catégorie (cercles carte, badge « Type » du tableau). */
const LAYER_COLOR = Object.fromEntries(
    LAYER_PILLS.map((p) => [p.id, p.color]),
) as Record<CarteLayer, string>;
const LAYER_LABEL: Record<CarteLayer, string> = {
    opportunites: 'Reprises',
    vendeurs: 'Vendeurs',
    annonces: 'Annonces',
};

/** Tranches de fraîcheur (alignées sur App\Support\Freshness côté back). 'all' = aucun filtre. */
const PERIOD_OPTIONS: { id: CartePeriod; label: string }[] = [
    { id: 'all', label: 'Tout' },
    { id: '7', label: '7 j' },
    { id: '30', label: '30 j' },
    { id: '90', label: '90 j' },
    { id: '365', label: '1 an' },
];
/** Période → nombre de jours envoyé au backend (`since_days`). null = pas de filtre. */
const PERIOD_DAYS: Record<CartePeriod, number | null> = {
    all: null,
    '7': 7,
    '30': 30,
    '90': 90,
    '365': 365,
};
/** Période → champ de compteur pré-calculé utilisé pour dimensionner les cercles de la carte. */
const PERIOD_FIELD: Record<CartePeriod, keyof CarteFreshnessCounts> = {
    all: 'count',
    '7': 'count_7d',
    '30': 'count_30d',
    '90': 'count_90d',
    '365': 'count_365d',
};

/**
 * Tailles de page — miroir de `CarteController::TABLE_PER_PAGE_OPTIONS`. La première est le défaut.
 *
 * ⚠️ Monter la taille de page RÉDUIT le nombre de pages atteignables en vue fusionnée : la borne
 * backend est un budget de LIGNES (~3 000 par catégorie), soit 200 pages à 15 mais 30 à 100.
 */
const PER_PAGE_OPTIONS = [15, 50, 100];

/**
 * Tranches du filtre « Effectifs », envoyées en `eff_min`/`eff_max` (le backend prend deux bornes
 * libres et n'impose aucune tranche).
 *
 * ⚠️ Toutes commencent à 1, jamais à 0 : sur `companies.effectifs` comme sur `vendeur_potentiels`,
 * `0` signifie « non renseigné » et non « aucun salarié » (71 % des vendeurs). Une tranche partant
 * de 0 ramènerait surtout des lignes dont on ne sait rien.
 */
type EffOpt = { value: string; label: string; min: number; max: number | null };
const EFFECTIFS_OPTIONS: EffOpt[] = [
    { value: '1-9', label: '1 à 9 salariés', min: 1, max: 9 },
    { value: '10-19', label: '10 à 19 salariés', min: 10, max: 19 },
    { value: '20-49', label: '20 à 49 salariés', min: 20, max: 49 },
    { value: '50-99', label: '50 à 99 salariés', min: 50, max: 99 },
    { value: '100-249', label: '100 à 249 salariés', min: 100, max: 249 },
    { value: '250+', label: '250 salariés et plus', min: 250, max: null },
];

/** « a », « a et b », « a, b et c » — première lettre capitalisée (le fragment ouvre la phrase). */
function joinFr(parts: string[]): string {
    const phrase =
        parts.length <= 1
            ? (parts[0] ?? '')
            : `${parts.slice(0, -1).join(', ')} et ${parts[parts.length - 1]}`;

    return phrase.charAt(0).toUpperCase() + phrase.slice(1);
}

/**
 * Tranches du filtre « Âge du dirigeant », envoyées en `age_min`/`age_max` (le backend prend deux
 * bornes libres et les ramène lui-même dans la plausibilité 18-110).
 *
 * Les seuils suivent `App\Support\AgeDirigeant`, partagés avec `AgeDirigeantCriterion` — le critère
 * le plus lourd du score vendeur (30 pts / 100). La tranche 60-70 est celle où la transmission se
 * décide, d'où sa présence comme tranche à part entière.
 *
 * ⚠️ Ne PAS caler ces tranches sur le panneau « Profil d'âge des repreneurs » du Module Cessions :
 * il mesure l'âge des ACHETEURS d'un fonds (41 ans de moyenne), pas des cédants.
 */
type AgeOpt = { value: string; label: string; min: number; max: number | null };
const AGE_OPTIONS: AgeOpt[] = [
    { value: '-49', label: 'Moins de 50 ans', min: 18, max: 49 },
    { value: '50-54', label: '50 à 54 ans', min: 50, max: 54 },
    { value: '55-59', label: '55 à 59 ans — approche', min: 55, max: 59 },
    {
        value: '60-70',
        label: '60 à 70 ans — zone de cession',
        min: 60,
        max: 70,
    },
    { value: '71+', label: 'Plus de 70 ans', min: 71, max: null },
];

/**
 * Options du filtre « Codes NAF » : les 88 divisions INSEE de `nafUtils.NAF_DIVISIONS`.
 * La saisie libre reste possible (`CreatableSelect`) pour un code précis type `62.01Z` — le filtre
 * backend est un LIKE par préfixe, il accepte les deux granularités.
 *
 * ⚠️ Tri explicite obligatoire : JavaScript énumère les clés numériques (« 10 », « 11 »…) AVANT
 * celles à zéro initial (« 01 », « 02 »…), la liste s'ouvrirait donc sur la division 10.
 */
const NAF_OPTIONS: Opt[] = Object.entries(NAF_DIVISIONS)
    .map(([code, label]) => ({ value: code, label: `${code} — ${label}` }))
    .sort((a, b) => a.value.localeCompare(b.value));

/** Libellé d'un code retenu : division connue → « 56 — Restauration… », sinon le code saisi tel quel. */
function nafChipLabel(code: string): string {
    return NAF_DIVISIONS[code] ? `${code} — ${NAF_DIVISIONS[code]}` : code;
}

/** En-tête de la colonne de score — l'échelle diffère selon la couche (M&A ≠ probabilité de cession). */
const SCORE_HEADER: Record<CarteLayer, string> = {
    opportunites: 'Score M&A',
    vendeurs: 'Prob. cession',
    annonces: 'Score vendeur',
};

/**
 * Colonnes triables par couche — miroir exact de `CarteController::SORTABLE`.
 * Une colonne absente ici est rendue en en-tête inerte (pas de bouton, pas d'indicateur).
 *
 * Absences volontaires (mesurées en base, cf. la constante backend) : `value` sur les vendeurs
 * (valorisation connue sur 0,7 % des lignes), `score` sur les annonces (3 %), et la colonne CA
 * sur les 3 couches (attachée après pagination → un tri ne porterait que sur la page affichée).
 */
const SORTABLE_COLS: Record<CarteLayer, CarteSortColumn[]> = {
    opportunites: [
        'name',
        'location',
        'sector',
        'staff',
        'value',
        'date',
        'score',
    ],
    vendeurs: [
        'name',
        'location',
        'sector',
        'staff',
        'signals',
        'date',
        'score',
    ],
    annonces: ['name', 'location', 'value', 'date'],
};

/**
 * Critères triables en vue fusionnée — miroir de `CarteController::MERGED_SORTABLE`. Seulement ceux
 * qui existent dans les trois catégories : `staff` et `signals` en sont exclus (pas d'équivalent sur
 * les annonces), sinon une partie de la liste serait ordonnée au hasard.
 */
const MERGED_SORTABLE_COLS: CarteSortColumn[] = [
    'name',
    'location',
    'sector',
    'value',
    'date',
    'score',
];

/**
 * Colonnes triables de la source « Marché » — miroir de `CarteController::SORTABLE['actives']`.
 * `value` et `score` en sont absents : SIRENE est un registre d'identité, il ne porte ni
 * valorisation ni score.
 */
const MARKET_SORTABLE_COLS: CarteSortColumn[] = [
    'name',
    'location',
    'sector',
    'staff',
    'date',
];

/** Colonnes triables pour la sélection courante : propres à la couche en solo, communes en fusion. */
function sortableFor(layers: CarteLayer[]): CarteSortColumn[] {
    return layers.length === 1
        ? SORTABLE_COLS[layers[0]]
        : MERGED_SORTABLE_COLS;
}

/**
 * Nature de la date affichée, par catégorie. En vue fusionnée la colonne « Date » mélange trois
 * événements distincts : sans cette précision, une date de procédure se lirait comme une date de
 * publication. C'est exactement ce que compare déjà le filtre « Fraîcheur » de la page.
 */
const DATE_LABEL: Record<CarteLayer, string> = {
    opportunites: 'procédure',
    vendeurs: 'dernier signal',
    annonces: 'publiée',
};

/** Sens naturel au premier clic : alphabétique croissant pour du texte, décroissant pour un chiffre. */
const DEFAULT_DIR: Record<CarteSortColumn, 'asc' | 'desc'> = {
    name: 'asc',
    location: 'asc',
    sector: 'asc',
    staff: 'desc',
    value: 'desc',
    signals: 'desc',
    date: 'desc',
    score: 'desc',
};

/**
 * En-tête de colonne du tableau : bouton de tri si la colonne est triable pour la couche active,
 * simple libellé sinon (les colonnes non triables le sont pour une raison mesurée, cf. SORTABLE_COLS).
 */
function SortableTh({
    col,
    label,
    sortable,
    sort,
    onSort,
}: {
    col?: CarteSortColumn;
    label: string;
    sortable: CarteSortColumn[];
    sort: { col: CarteSortColumn; dir: 'asc' | 'desc' } | null;
    onSort: (col: CarteSortColumn) => void;
}) {
    if (!col || !sortable.includes(col)) {
        return <th className="px-3 py-2 font-medium">{label}</th>;
    }

    const active = sort?.col === col;

    return (
        <th
            // aria-sort appartient à l'en-tête de colonne (role=columnheader), pas au bouton :
            // porté par le <button>, l'attribut est ignoré par les lecteurs d'écran.
            aria-sort={
                active
                    ? sort.dir === 'asc'
                        ? 'ascending'
                        : 'descending'
                    : 'none'
            }
            className="px-3 py-2 font-medium"
        >
            <button
                type="button"
                onClick={() => onSort(col)}
                className={cn(
                    'flex items-center gap-1 transition-colors hover:text-foreground',
                    active && 'text-foreground',
                )}
            >
                {label}
                {active ? (
                    sort.dir === 'asc' ? (
                        <ArrowUp className="h-3 w-3" />
                    ) : (
                        <ArrowDown className="h-3 w-3" />
                    )
                ) : (
                    <ArrowUpDown className="h-3 w-3 opacity-40" />
                )}
            </button>
        </th>
    );
}

/** Valeur absente : un tiret discret, jamais une cellule vide (l'absence est une information). */
const DASH = <span className="text-muted-foreground">—</span>;

/** Libellés FR des natures de signal renvoyées dans `signal_types` (« capital,direction »). */
const SIGNAL_LABELS: Record<string, string> = {
    direction: 'direction',
    capital: 'capital',
    siege: 'siège',
    activite: 'activité',
    autre: 'autre',
};

function formatSignalTypes(raw?: string | null): string | null {
    if (!raw) return null;
    return (
        raw
            .split(',')
            .map((t) => SIGNAL_LABELS[t.trim()] ?? t.trim())
            .filter(Boolean)
            .join(', ') || null
    );
}

/**
 * Secteur d'une annonce, ou null s'il n'apprend rien. Le champ vient du portail d'origine et n'est
 * pas un code d'activité : absent sur JAL et Greffe, il recopie le titre sur la quasi-totalité des
 * annonces Transentreprise. On ne garde que les cas où il dit vraiment autre chose.
 */
function annonceSector(row: CarteTableRow): string | null {
    const sector = cleanText(row.sector);
    if (!sector) return null;
    const name = cleanText(row.name);

    return name && sector.toLowerCase() === name.toLowerCase() ? null : sector;
}

/**
 * Ligne secondaire sous le nom — ne porte que ce qui n'a PAS sa propre colonne, pour éviter
 * d'afficher deux fois la même donnée.
 */
function rowSubtitle(row: CarteTableRow, tab: CarteLayer): string {
    const parts: string[] = [];
    if (tab === 'annonces') {
        // Secteur du portail : affiché seulement s'il apporte autre chose que le titre. Sur les
        // annonces qui en portent un (Transentreprise), il RECOPIE le titre 9 fois sur 10 — d'où le
        // retrait de la colonne dédiée, vide sur JAL et Greffe et redondante ailleurs.
        const sector = annonceSector(row);
        if (sector) parts.push(sector);
        if (row.motif) parts.push(row.motif);
        // Effectifs (22/501) et valorisation (rarissime) : trop rares pour justifier une colonne,
        // mais l'information existe — affichée sur les lignes qui la portent plutôt que jetée.
        if (row.effectifs) parts.push(`${row.effectifs} sal.`);
        const valuation = formatEuro(row.valuation);
        if (valuation) parts.push(`valorisée ${valuation}`);
    } else if (tab === 'opportunites') {
        if (row.legal_form) parts.push(row.legal_form);
    }
    return parts.join(' · ');
}

/** Une colonne du tableau : `sort` absent = en-tête inerte (colonne non triable pour la couche). */
type CarteColumn = {
    id: string;
    label: string;
    sort?: CarteSortColumn;
    className?: string;
    render: (row: CarteTableRow) => React.ReactNode;
};

/**
 * Cellule « Localisation ». Le `~` signale une position valable pour tout le département et non pour
 * une commune : les annonces JAL, par exemple, ne publient pas de commune — leur point sur la carte
 * est celui du chef-lieu, partagé par toutes les annonces du même département.
 */
function LocationCell({ row }: { row: CarteTableRow }) {
    const label = rowLocation(row);
    if (!label) return DASH;

    return (
        <span
            title={
                isDeptLevelLocation(row)
                    ? 'Localisation au niveau du département — la commune exacte n’est pas publiée.'
                    : undefined
            }
        >
            {label}
            {isDeptLevelLocation(row) && (
                <span className="ml-1 text-muted-foreground">~</span>
            )}
        </span>
    );
}

/**
 * Colonne « Secteur » — famille NAF pour les reprises et les vendeurs (renseignée à 100 %). Utilisée
 * telle quelle en vue fusionnée, où elle croise aussi des annonces : celles-ci n'ont pas de code
 * d'activité, et le libellé de leur portail recopie le plus souvent leur titre — d'où `annonceSector`,
 * qui n'affiche que ce qui n'est pas déjà lu dans la colonne d'à côté.
 */
const SECTOR_COL: CarteColumn = {
    id: 'sector',
    label: 'Secteur',
    sort: 'sector',
    className: 'px-3 py-2',
    render: (row) => {
        // ⚠️ Le backend n'envoie que des SLUGS (`famille`) : le libellé se résout ICI, au dernier
        //    moment. Sans `familleLabel`, la colonne affichait « industrie_fabrication ».
        //    Les annonces font exception — leur `secteur_raw` est un texte libre de portail.
        const sector =
            row.layer === 'annonces'
                ? annonceSector(row)
                : familleLabel(cleanText(row.sector) ?? '') || null;
        if (!sector) return DASH;
        return (
            <div>
                <span>{sector}</span>
                {row.naf_code && (
                    <div className="text-[11px] text-muted-foreground">
                        {row.naf_code}
                    </div>
                )}
            </div>
        );
    },
};

/** Colonne « Effectifs » — `0` vaut « non renseigné » sur ce stock, affiché comme une absence. */
const STAFF_COL: CarteColumn = {
    id: 'staff',
    label: 'Effectifs',
    sort: 'staff',
    className: 'px-3 py-2 whitespace-nowrap tabular-nums',
    render: (row) =>
        row.effectifs ? row.effectifs.toLocaleString('fr-FR') : DASH,
};

/**
 * Colonne « CA » — dernier exercice déposé (`financial_data`), avec son millésime.
 * Non triable sur toutes les couches : la valeur est attachée par page côté back.
 */
const REVENUE_COL: CarteColumn = {
    id: 'revenue',
    label: 'CA',
    className: 'px-3 py-2 whitespace-nowrap tabular-nums',
    render: (row) => {
        const amount = formatEuro(row.revenue);
        if (!amount) return DASH;
        return (
            <div>
                <span>{amount}</span>
                {row.fiscal_year && (
                    <div className="text-[11px] text-muted-foreground">
                        {row.fiscal_year}
                    </div>
                )}
            </div>
        );
    },
};

/**
 * Colonne « Dirigeant » — nom, fonction, âge. Servie par `attachDirigeants()` côté back (une requête
 * par page), donc **non triable** : un tri ne porterait que sur les lignes affichées.
 *
 * `showZone` décide LIGNE PAR LIGNE si l'âge est coloré selon la zone de cession (`getAgeZone`),
 * la vue fusionnée mêlant les trois catégories dans une même colonne :
 *  – vendeurs → oui : l'âge est le critère le plus lourd de leur score (30 pts / 100) ;
 *  – reprises → non : l'entreprise est déjà en procédure, l'âge n'y prédit plus rien. Afficher une
 *    « zone de cession » y annoncerait un signal que la plateforme ne calcule pas.
 */
function dirigeantCol(showZone: (row: CarteTableRow) => boolean): CarteColumn {
    return {
        id: 'dirigeant',
        label: 'Dirigeant',
        className: 'px-3 py-2',
        render: (row) => {
            const name = cleanText(row.dirigeant);
            if (!name && row.age == null) return DASH;

            const role = cleanText(row.dirigeant_role);
            const zone = showZone(row) ? getAgeZone(row.age) : null;

            return (
                <div>
                    <span>{name ?? DASH}</span>
                    {/* Fonction + âge sous le nom : la fonction seule ne dit rien sans le nom,
                        l'âge seul ne dit pas de qui il s'agit. */}
                    {(role || row.age != null) && (
                        <div className="flex items-center gap-1 text-[11px] text-muted-foreground">
                            {role && <span>{role}</span>}
                            {role && row.age != null && <span>·</span>}
                            {row.age != null &&
                                (zone ? (
                                    <span
                                        title={zone.label || undefined}
                                        className={cn(
                                            'rounded border px-1 tabular-nums',
                                            zone.className,
                                        )}
                                    >
                                        {row.age} ans
                                    </span>
                                ) : (
                                    <span className="tabular-nums">
                                        {row.age} ans
                                    </span>
                                ))}
                        </div>
                    )}
                </div>
            );
        },
    };
}

/**
 * Colonnes de la vue FUSIONNÉE (plusieurs catégories cochées) : uniquement ce que les trois ont en
 * commun, plus une colonne « Type ». Le spécifique de chaque catégorie (signaux, dirigeant, plan de
 * cession, motif…) reste visible sous le nom, via les badges et la ligne secondaire.
 */
function buildMergedColumns(
    nameCell: (row: CarteTableRow) => React.ReactNode,
): CarteColumn[] {
    return [
        {
            id: 'layer',
            label: 'Type',
            className: 'px-3 py-2 whitespace-nowrap',
            render: (row) =>
                row.layer ? (
                    <span
                        className="rounded-full px-2 py-0.5 text-[11px] font-medium"
                        style={{
                            color: LAYER_COLOR[row.layer],
                            backgroundColor: `${LAYER_COLOR[row.layer]}14`,
                        }}
                    >
                        {LAYER_LABEL[row.layer]}
                    </span>
                ) : (
                    DASH
                ),
        },
        {
            id: 'name',
            label: 'Nom',
            sort: 'name',
            className: 'px-3 py-2 font-medium',
            render: nameCell,
        },
        {
            id: 'siren',
            label: 'SIREN',
            className: 'px-3 py-2 font-mono text-xs text-muted-foreground',
            render: (row) => row.siren ?? DASH,
        },
        {
            id: 'location',
            label: 'Localisation',
            sort: 'location',
            className: 'px-3 py-2 text-muted-foreground',
            render: (row) => <LocationCell row={row} />,
        },
        SECTOR_COL,
        // Zone de cession colorée sur les seules lignes « vendeurs » : dans une liste fusionnée, la
        // même colonne porte des lignes dont l'âge prédit une vente et d'autres où il ne prédit rien.
        dirigeantCol((row) => row.layer === 'vendeurs'),
        {
            // Une annonce affiche un prix demandé là où une entreprise affiche une valorisation :
            // même colonne, même critère de tri (cf. CarteController::sortMerged).
            id: 'value',
            label: 'Montant',
            sort: 'value',
            className: 'px-3 py-2 whitespace-nowrap tabular-nums',
            render: (row) => {
                const amount = formatEuro(row.price ?? row.valuation);
                if (!amount) return DASH;
                return (
                    <div>
                        <span>{amount}</span>
                        <div className="text-[11px] text-muted-foreground">
                            {row.layer === 'annonces' ? 'demandé' : 'estimée'}
                        </div>
                    </div>
                );
            },
        },
        REVENUE_COL,
        {
            id: 'date',
            label: 'Date',
            sort: 'date',
            className: 'px-3 py-2 whitespace-nowrap text-muted-foreground',
            render: (row) => {
                const d = formatDateShort(row.date);
                if (!d) return DASH;
                return (
                    <div>
                        <span>{d}</span>
                        {row.layer && (
                            <div className="text-[11px] opacity-70">
                                {DATE_LABEL[row.layer]}
                            </div>
                        )}
                    </div>
                );
            },
        },
        {
            // ⚠️ Trois échelles différentes réunies sous un même en-tête (score M&A, probabilité de
            // cession, score vendeur) : la nature du score est rappelée sous la valeur.
            id: 'score',
            label: 'Score',
            sort: 'score',
            className: 'px-3 py-2 whitespace-nowrap',
            render: (row) => {
                if (row.score == null) return DASH;
                return (
                    <div>
                        <span className="font-semibold">{row.score}</span>
                        {getLevelLabel(row.level) && (
                            <span className="ml-1 text-xs text-muted-foreground">
                                {getLevelLabel(row.level)}
                            </span>
                        )}
                        {row.layer && (
                            <div className="text-[11px] text-muted-foreground">
                                {row.layer === 'opportunites'
                                    ? 'M&A'
                                    : 'cession'}
                            </div>
                        )}
                    </div>
                );
            },
        },
    ];
}

/** Colonnes du tableau pour la couche active — chaque couche expose ce qu'elle a réellement. */
function buildColumns(
    tab: CarteLayer,
    nameCell: (row: CarteTableRow) => React.ReactNode,
): CarteColumn[] {
    const common: CarteColumn[] = [
        {
            id: 'name',
            label: tab === 'annonces' ? 'Annonce' : 'Nom',
            sort: 'name',
            className: 'px-3 py-2 font-medium',
            render: nameCell,
        },
        {
            id: 'siren',
            label: 'SIREN',
            className: 'px-3 py-2 font-mono text-xs text-muted-foreground',
            render: (row) => row.siren ?? DASH,
        },
        {
            id: 'location',
            label: 'Localisation',
            sort: 'location',
            className: 'px-3 py-2 text-muted-foreground',
            render: (row) => <LocationCell row={row} />,
        },
    ];

    // Secteur : colonne à part entière là où c'est une famille NAF fiable (100 % des reprises et des
    // vendeurs). Sur les annonces, le champ vient du portail — vide sur JAL et Greffe, recopie du
    // titre ailleurs : il passe sous le nom via `rowSubtitle` quand il apporte quelque chose.
    if (tab !== 'annonces') {
        common.push(SECTOR_COL);
    }

    const scoreCol: CarteColumn = {
        id: 'score',
        label: SCORE_HEADER[tab],
        sort: 'score',
        className: 'px-3 py-2 whitespace-nowrap',
        render: (row) => (
            <>
                {row.score != null ? (
                    <span className="font-semibold">{row.score}</span>
                ) : (
                    DASH
                )}
                {getLevelLabel(row.level) && (
                    <span className="ml-1 text-xs text-muted-foreground">
                        {getLevelLabel(row.level)}
                    </span>
                )}
            </>
        ),
    };

    if (tab === 'vendeurs') {
        return [
            ...common,
            {
                id: 'signals',
                label: 'Signaux',
                sort: 'signals',
                className: 'px-3 py-2 whitespace-nowrap',
                render: (row) => {
                    if (row.signals == null) return DASH;
                    const types = formatSignalTypes(row.signal_types);
                    return (
                        <div>
                            <span className="tabular-nums">{row.signals}</span>
                            {types && (
                                <div className="text-[11px] text-muted-foreground">
                                    {types}
                                </div>
                            )}
                        </div>
                    );
                },
            },
            dirigeantCol(() => true),
            STAFF_COL,
            REVENUE_COL,
            {
                id: 'date',
                label: 'Dernier signal',
                sort: 'date',
                className: 'px-3 py-2 whitespace-nowrap text-muted-foreground',
                render: (row) => formatDateShort(row.date) ?? DASH,
            },
            scoreCol,
        ];
    }

    if (tab === 'annonces') {
        return [
            ...common,
            {
                id: 'value',
                label: 'Prix demandé',
                sort: 'value',
                className: 'px-3 py-2 whitespace-nowrap tabular-nums',
                render: (row) => formatEuro(row.price) ?? DASH,
            },
            {
                // CA comptable si les comptes sont déposés, sinon la fourchette annoncée par le
                // cédant sur le portail — deux sources distinctes pour une même question.
                ...REVENUE_COL,
                render: (row) => {
                    const amount = formatEuro(row.revenue);
                    if (amount) {
                        return (
                            <div>
                                <span>{amount}</span>
                                {row.fiscal_year && (
                                    <div className="text-[11px] text-muted-foreground">
                                        {row.fiscal_year}
                                    </div>
                                )}
                            </div>
                        );
                    }
                    if (row.ca_min == null && row.ca_max == null) return DASH;
                    return (
                        <div>
                            <span>
                                {[
                                    formatEuro(row.ca_min),
                                    formatEuro(row.ca_max),
                                ]
                                    .filter(Boolean)
                                    .join(' – ')}
                            </span>
                            <div className="text-[11px] text-muted-foreground">
                                annoncé
                            </div>
                        </div>
                    );
                },
            },
            {
                id: 'date',
                label: 'Publiée le',
                sort: 'date',
                className: 'px-3 py-2 whitespace-nowrap text-muted-foreground',
                render: (row) => formatDateShort(row.date) ?? DASH,
            },
        ];
    }

    // Reprises. Le dirigeant y était absent alors que sa date de naissance couvre 89 % des lignes
    // (import INPI RNE) — sans badge de zone : sur une procédure judiciaire, l'âge décrit
    // l'interlocuteur, il ne prédit pas la vente (cf. `dirigeantCol`).
    return [
        ...common,
        dirigeantCol(() => false),
        STAFF_COL,
        REVENUE_COL,
        {
            id: 'value',
            label: 'Valorisation',
            sort: 'value',
            className: 'px-3 py-2 whitespace-nowrap tabular-nums',
            render: (row) => formatEuro(row.valuation) ?? DASH,
        },
        {
            id: 'date',
            label: 'Procédure',
            sort: 'date',
            className: 'px-3 py-2 whitespace-nowrap text-muted-foreground',
            render: (row) => formatDateShort(row.date) ?? DASH,
        },
        scoreCol,
    ];
}

/**
 * Colonnes de la source « Marché » (stock SIRENE).
 *
 * ⚠️ Ni score, ni valorisation, ni CA, ni dirigeant — et ce n'est pas une omission. SIRENE est un
 * registre d'IDENTITÉ : il ne contient aucune de ces données. Les afficher donnerait des colonnes
 * de « — » sur 4,3 M de lignes, et laisserait croire que la plateforme qualifie ce marché alors
 * qu'elle ne fait que le décrire. Même doctrine que le module `/entreprises-actives`.
 */
function buildMarketColumns(
    nameCell: (row: CarteTableRow) => React.ReactNode,
): CarteColumn[] {
    return [
        {
            id: 'name',
            label: 'Entreprise',
            sort: 'name',
            className: 'px-3 py-2 font-medium',
            render: nameCell,
        },
        {
            id: 'siren',
            label: 'SIREN',
            className: 'px-3 py-2 font-mono text-xs text-muted-foreground',
            render: (row) => row.siren ?? DASH,
        },
        {
            id: 'location',
            label: 'Localisation',
            sort: 'location',
            className: 'px-3 py-2 text-muted-foreground',
            render: (row) => <LocationCell row={row} />,
        },
        SECTOR_COL,
        {
            // Le LIBELLÉ de la tranche INSEE, jamais `effectifs` : le stock ne publie pas un
            // décompte (« 20 à 49 salariés », pas « 34 »). Le tri, lui, porte bien sur la valeur
            // numérique approchée — d'où la colonne triable malgré le libellé affiché.
            id: 'staff',
            label: 'Effectif',
            sort: 'staff',
            className: 'px-3 py-2 whitespace-nowrap text-muted-foreground',
            render: (row) => cleanText(row.effectif_label) ?? DASH,
        },
        {
            id: 'legal_form',
            label: 'Forme',
            className: 'px-3 py-2 whitespace-nowrap text-muted-foreground',
            render: (row) => cleanText(row.legal_form) ?? DASH,
        },
        {
            // Catégorie INSEE — absente sur 37,9 % du stock, très inégalement selon la forme
            // juridique (74 % des SA). Affichée telle quelle, sans invention.
            id: 'categorie',
            label: 'Catégorie',
            className: 'px-3 py-2 whitespace-nowrap',
            render: (row) => cleanText(row.categorie) ?? DASH,
        },
        {
            id: 'date',
            label: 'Créée le',
            sort: 'date',
            className: 'px-3 py-2 whitespace-nowrap text-muted-foreground',
            render: (row) => formatDateShort(row.date) ?? DASH,
        },
    ];
}

/**
 * Carte d'accueil — vue géographique unifiée des 3 couches (reprises / vendeurs / annonces).
 *
 * Carte : données en props Inertia (caches chauds), filtrage couches/secteur/département 100 % client.
 * Tableau : liste des résultats de la couche active (toggle), chargée à la demande via Inertia::optional
 * (`tableData`), filtrée par les mêmes critères. Lignes cliquables → fiche / annonce.
 */
/**
 * Sérialise les critères en query string (`familles[]=x&q=y`).
 *
 * ⚠️ Crochets nus, comme ce qu'émet Inertia et ce que relit `URLSearchParams` : c'est la
 * MÊME chaîne qui part au serveur, s'écrit dans l'URL et se mémorise dans une recherche
 * enregistrée. Une seule forme, donc rien à resynchroniser entre les trois.
 */
function toQueryString(params: Record<string, unknown>): string {
    const parts: string[] = [];
    const push = (key: string, value: unknown) => {
        if (value === undefined || value === null || value === '') return;
        parts.push(
            `${encodeURIComponent(key)}=${encodeURIComponent(String(value))}`,
        );
    };

    for (const [key, value] of Object.entries(params)) {
        if (Array.isArray(value)) {
            value.forEach((v) => push(`${key}[]`, v));
        } else {
            push(key, value);
        }
    }

    return parts.join('&');
}

/** État des filtres reconstruit depuis l'URL au montage. */
type InitialFilters = {
    layers: CarteLayer[];
    /** La source « Marché » était-elle sélectionnée ? (paramètre `tabs[]=actives`) */
    market: boolean;
    familles: string[];
    depts: string[];
    naf: string[];
    eff: EffOpt | null;
    age: AgeOpt | null;
    period: CartePeriod;
    perPage: number;
    search: string;
    sort: { col: CarteSortColumn; dir: 'asc' | 'desc' } | null;
    view: 'carte' | 'tableau';
};

/**
 * Relit les filtres depuis la query string — F5, bouton retour, lien partagé, recherche
 * enregistrée rejouée.
 *
 * ⚠️ L'URL portait DÉJÀ ces paramètres (Inertia fusionne le `data` d'une visite GET dans la
 * query string) : ce qui manquait, c'était de les relire. Sans ça, un rechargement repartait
 * sur les valeurs par défaut alors que l'adresse décrivait autre chose.
 *
 * ⚠️ Toute valeur est validée contre la liste qui la produit (`LAYER_ORDER`,
 * `EFFECTIFS_OPTIONS`, `AGE_OPTIONS`, `PERIOD_DAYS`, `PER_PAGE_OPTIONS`, `DEFAULT_DIR`) :
 * une URL bricolée à la main retombe sur le défaut, jamais sur un état impossible.
 *
 * ⚠️ `page` n'est PAS relu : rouvrir en page 7 n'a pas de sens sur des données reconstruites
 * chaque nuit — et la profondeur atteignable dépend de la taille de page.
 */
function readFiltersFromUrl(): InitialFilters {
    const p = new URLSearchParams(
        typeof window === 'undefined' ? '' : window.location.search,
    );

    /**
     * Valeurs d'un filtre multi-valeurs, quelle que soit la forme des crochets.
     *
     * ⚠️ DEUX formes circulent, et il faut lire les deux :
     *  – `familles[]=x` — ce qu'ÉMET le front (et Inertia, en `arrayFormat: 'brackets'`) ;
     *  – `familles[0]=x` — ce que RENVOIE Laravel dans `page.url` (`fullUrl()` passe par
     *    `http_build_query`, qui indexe), et c'est cette URL-là qu'Inertia écrit dans la barre
     *    d'adresse.
     *
     * Ne lire que `[]` marchait sur l'URL qu'on venait de construire et échouait sur celle que
     * le navigateur affichait réellement : les filtres scalaires (âge, effectifs) revenaient,
     * les multi-valeurs (couches, secteurs, départements) étaient silencieusement perdus.
     */
    const list = (key: string) => {
        const indexed = new RegExp(`^${key}\\[\\d+\\]$`);

        return [...p.entries()]
            .filter(([name]) => name === `${key}[]` || indexed.test(name))
            .map(([, value]) => value)
            .filter((value) => value !== '');
    };

    const num = (key: string) => {
        const raw = p.get(key);
        return raw !== null && raw !== '' && Number.isFinite(Number(raw))
            ? Number(raw)
            : null;
    };

    const rawTabs = list('tabs');
    const sortCol = p.get('sort');
    const dir = p.get('dir');
    const days = num('since_days');
    const perPage = num('per_page');

    // La source « Marché » voyage dans le MÊME paramètre `tabs` que les couches (le backend la
    // reconnaît et la rend exclusive). Elle est donc mémorisée par une recherche enregistrée sans
    // qu'aucune règle ne soit à ajouter — ni ici, ni dans `SavedSearchRequest`.
    const market = rawTabs.includes(MARKET_SOURCE);

    return {
        market,
        // ⚠️ Même règle que le backend : paramètre ABSENT → les trois couches (état d'ouverture) ;
        // PRÉSENT mais sans couche valide → aucune (c'est la sentinelle `aucune`).
        // ⚠️ En mode Marché, `tabs` ne porte QUE `actives` : les cases des couches retombent sur
        // l'état d'ouverture (les trois) plutôt que sur « aucune » — sinon revenir sur « Mes
        // opportunités » ouvrirait sur un tableau vide.
        layers:
            rawTabs.length === 0 || market
                ? [...LAYER_ORDER]
                : LAYER_ORDER.filter((l) => rawTabs.includes(l)),
        familles: list('familles'),
        depts: list('departements'),
        naf: list('naf'),
        eff:
            EFFECTIFS_OPTIONS.find(
                (o) => o.min === num('eff_min') && o.max === num('eff_max'),
            ) ?? null,
        age:
            AGE_OPTIONS.find(
                (o) => o.min === num('age_min') && o.max === num('age_max'),
            ) ?? null,
        period:
            (Object.keys(PERIOD_DAYS) as CartePeriod[]).find(
                (k) => PERIOD_DAYS[k] === days,
            ) ?? 'all',
        perPage:
            perPage !== null && PER_PAGE_OPTIONS.includes(perPage)
                ? perPage
                : PER_PAGE_OPTIONS[0],
        search: p.get('q') ?? '',
        sort:
            sortCol !== null &&
            sortCol in DEFAULT_DIR &&
            (dir === 'asc' || dir === 'desc')
                ? { col: sortCol as CarteSortColumn, dir }
                : null,
        // Vue enregistrée avec la recherche. Toute autre valeur → le défaut de la page.
        view: p.get('view') === 'carte' ? 'carte' : 'tableau',
    };
}

export default function Carte({
    layers,
    familles,
    // ⚠️ `freshness` n'est plus consommé depuis le retrait de la ligne « Données jusqu'au… », mais
    //    le serveur continue de l'envoyer (2 agrégats cachés, réchauffés par `carte:warm`).
    //    Le restituer ne demande donc que de le redestructurer — cf. `CartePageProps`.
    savedSearches,
    tableData,
    annoncesItems,
    planCessionByDept,
}: CartePageProps) {
    /**
     * Filtres de l'URL, lus UNE fois au montage (initialiseur paresseux, pas un effet).
     *
     * ⚠️ Une visite Inertia sans `preserveState` remonte la page : les initialiseurs se
     * rejouent et relisent la nouvelle adresse. C'est ce qui fait qu'appliquer une recherche
     * enregistrée n'a besoin d'aucun setter — il suffit de naviguer.
     */
    const [initialFilters] = useState(readFiltersFromUrl);

    const [activeLayers, setActiveLayers] = useState<CarteLayer[]>(
        initialFilters.layers,
    );
    // Filtres multi-sélection (carte d'accueil) : plusieurs secteurs / départements / codes NAF.
    const [selFamilles, setSelFamilles] = useState<string[]>(
        initialFilters.familles,
    );
    const [selDepts, setSelDepts] = useState<string[]>(initialFilters.depts);
    const [nafCodes, setNafCodes] = useState<string[]>(initialFilters.naf);
    const [effRange, setEffRange] = useState<EffOpt | null>(initialFilters.eff);
    const [ageRange, setAgeRange] = useState<AgeOpt | null>(initialFilters.age);
    // Fraîcheur : tranche de période active (carte + tableau). 'all' = tout, sinon 7/30/90/365 jours.
    const [period, setPeriod] = useState<CartePeriod>(initialFilters.period);

    // Zoom courant de la carte (remonté par HomeMap) → déclenche le lazy-load des markers d'annonces.
    const [mapZoom, setMapZoom] = useState(6);
    const annoncesRequested = useRef(false);

    // Ville recherchée (barre de filtres) → HomeMap.flyTo. `nonce` force le recentrage même
    // si l'utilisateur resélectionne la même ville (nouvelle identité d'objet à chaque sélection).
    const [cityFocus, setCityFocus] = useState<{
        lat: number;
        lng: number;
        nonce: number;
    } | null>(null);

    // Drill-down carte : couche + département du cercle cliqué (popup détaillé). Réutilise `tableData`.
    const [drill, setDrill] = useState<{
        layer: CarteLayer;
        dept: string;
    } | null>(null);
    const [drillLoading, setDrillLoading] = useState(false);

    // Vue tableau / carte — le tableau est la vue par défaut (la plus utilisée)
    const [viewMode, setViewMode] = useState<'carte' | 'tableau'>(
        initialFilters.view,
    );

    /**
     * Ce que le TABLEAU liste : les opportunités de la plateforme, ou le marché actif.
     *
     * ⚠️ État SÉPARÉ de `activeLayers`, pas une 4ᵉ valeur dedans. Deux raisons :
     *  – les cases à cocher pilotent aussi la carte, qui n'a pas de couche « marché » ;
     *  – passer sur le marché puis revenir doit retrouver les cases exactement comme on les avait
     *    laissées, ce qu'un état partagé ne permettrait pas.
     */
    const [tableSource, setTableSource] = useState<'opportunites' | 'marche'>(
        initialFilters.market ? 'marche' : 'opportunites',
    );

    /** Le tableau affiche-t-il le marché ? (jamais en vue carte, qui n'a pas cette source) */
    const marketMode = viewMode === 'tableau' && tableSource === 'marche';
    const [tablePage, setTablePage] = useState(1);
    // Taille de page — miroir de `CarteController::TABLE_PER_PAGE_OPTIONS` (whitelist côté serveur).
    const [perPage, setPerPage] = useState<number>(initialFilters.perPage);
    const [tableSearch, setTableSearch] = useState(initialFilters.search);
    const [tableLoading, setTableLoading] = useState(false);
    // Réglage de l'EXPORT seul (case « Inclure le marché ») — ni un filtre, ni un état de page :
    // hors URL et hors recherches enregistrées, cf. `exportParams`.
    const [withMarket, setWithMarket] = useState(false);
    // Tri du tableau — null = tri par défaut de la couche (score / nb signaux / date).
    const [sort, setSort] = useState<{
        col: CarteSortColumn;
        dir: 'asc' | 'desc';
    } | null>(initialFilters.sort);
    const debouncedSearch = useDebounce(tableSearch, 300);

    /** Clic sur un en-tête : nouvelle colonne → sens naturel ; même colonne → inverse le sens. */
    const toggleSort = (col: CarteSortColumn) =>
        setSort((prev) =>
            prev?.col === col
                ? { col, dir: prev.dir === 'asc' ? 'desc' : 'asc' }
                : { col, dir: DEFAULT_DIR[col] },
        );

    // Catégories cochées par l'utilisateur — les MÊMES cases que la carte : cocher une catégorie
    // l'affiche dans les deux vues.
    const checkedLayers = useMemo(
        () => LAYER_ORDER.filter((l) => activeLayers.includes(l)),
        [activeLayers],
    );

    /**
     * Filtres actifs qui ne s'appliquent PAS aux cercles de la carte — leurs agrégats sont figés par
     * (département × famille) et n'ont ni dimension NAF, ni effectif, ni âge. Ils portent en
     * revanche sur le tableau et le drill-down, d'où la mention affichée.
     */
    const offMapFilters = useMemo(
        () =>
            [
                nafCodes.length > 0 ? 'les codes NAF' : null,
                effRange !== null ? 'les effectifs' : null,
                ageRange !== null ? "l'âge du dirigeant" : null,
            ].filter((v): v is string => v !== null),
        [nafCodes, effRange, ageRange],
    );

    /**
     * Y a-t-il quelque chose à enregistrer ? Sans filtre, une « recherche » ne serait qu'un
     * raccourci vers la page telle qu'elle s'ouvre déjà.
     *
     * ⚠️ Ni le tri ni la taille de page n'entrent dans ce test : ce sont des réglages
     * d'affichage. Ils sont mémorisés avec la recherche, mais ne suffisent pas à en faire une.
     */
    const hasActiveFilters =
        selFamilles.length > 0 ||
        selDepts.length > 0 ||
        nafCodes.length > 0 ||
        effRange !== null ||
        ageRange !== null ||
        period !== 'all' ||
        debouncedSearch !== '' ||
        activeLayers.length !== LAYER_ORDER.length ||
        // Regarder le marché plutôt que ses opportunités est en soi ce qu'on peut vouloir
        // retrouver d'un clic, même sans autre critère.
        marketMode;

    /**
     * Nom pré-rempli de la recherche à enregistrer — « Restauration · Dépt 33 · 60-70 ans ».
     *
     * Construit ICI et pas dans le composant d'enregistrement : la page est la seule à connaître
     * les LIBELLÉS (le composant ne voit qu'une query string, où « 33 » ou « 56 » ne parlent à
     * personne).
     */
    const suggestedName = useMemo(() => {
        const bits = [
            // En tête : sans ça, « Restauration · Dépt 33 » ne dit pas si la recherche rejouera
            // les opportunités ou le marché — deux listes très différentes sous le même nom.
            marketMode ? 'Marché' : null,
            selFamilles.length === 1
                ? selFamilles[0]
                : selFamilles.length > 1
                  ? `${selFamilles[0]} +${selFamilles.length - 1}`
                  : null,
            selDepts.length === 1
                ? `Dépt ${selDepts[0]}`
                : selDepts.length > 1
                  ? `${selDepts.length} départements`
                  : null,
            nafCodes.length === 1
                ? nafChipLabel(nafCodes[0])
                : nafCodes.length > 1
                  ? `${nafCodes.length} codes NAF`
                  : null,
            effRange?.label ?? null,
            ageRange?.label ?? null,
            period === 'all'
                ? null
                : (PERIOD_OPTIONS.find((o) => o.id === period)?.label ?? null),
            debouncedSearch ? `« ${debouncedSearch} »` : null,
        ].filter((v): v is string => v !== null && v !== '');

        // 60 = `SavedSearchRequest::rules()['name']` (max:60) — proposer plus long ferait
        // échouer l'enregistrement sur une valeur que l'utilisateur n'a pas saisie.
        return bits.join(' · ').slice(0, 60) || 'Ma recherche';
    }, [
        marketMode,
        selFamilles,
        selDepts,
        nafCodes,
        effRange,
        ageRange,
        period,
        debouncedSearch,
    ]);

    // Portée réelle des filtres, par vue/catégorie. Reprises et vendeurs portent tous deux un code
    // NAF par ligne ; les annonces n'en ont pas (le portail ne publie pas d'activité codifiée).
    // Le marché porte un code NAF sur 100 % de ses lignes : les deux filtres s'y appliquent
    // pleinement (c'est la seule des quatre sources dont l'activité est intégralement codifiée).
    const nafApplies =
        viewMode === 'tableau' &&
        (marketMode ||
            checkedLayers.some(
                (l) => l === 'opportunites' || l === 'vendeurs',
            ));
    const familleApplies =
        viewMode === 'carte' ||
        marketMode ||
        checkedLayers.some((l) => l !== 'annonces');

    // Un filtre secteur ou NAF EXCLUT les annonces du tableau, faute de pouvoir les classer — le
    // backend fait de même (`sector_excluded`). On reproduit la règle ici pour que `layersKey`
    // corresponde aux `tabs` renvoyés : sans ça, la réponse serait jugée obsolète et le tableau
    // resterait vide. Même intention qu'en vue carte, où la couche est grisée.
    const annoncesExcluded =
        viewMode === 'tableau' &&
        !marketMode &&
        checkedLayers.includes('annonces') &&
        (selFamilles.length > 0 ||
            (nafApplies && nafCodes.length > 0) ||
            effRange !== null ||
            ageRange !== null);

    /**
     * Le marché est-il hors d'atteinte des filtres courants ? Miroir de
     * `CarteController::excludesActives()` : SIRENE ne contient AUCUN dirigeant, donc un filtre
     * d'âge l'écarte. La case « Inclure le marché » se désactive alors plutôt que de promettre
     * des lignes que le serveur ne rendra pas.
     */
    const marketExcluded = ageRange !== null;

    /** Catégories réellement listées par le tableau. Plusieurs → liste fusionnée. */
    const tableLayers = useMemo(
        () =>
            annoncesExcluded
                ? checkedLayers.filter((l) => l !== 'annonces')
                : checkedLayers,
        [checkedLayers, annoncesExcluded],
    );
    // Le marché est toujours seul (exclusif) : jamais de vue fusionnée sur cette source.
    const merged = !marketMode && tableLayers.length > 1;
    // Clé stable des catégories courantes — sert à savoir si `tableData` correspond bien à la
    // sélection affichée (une réponse en vol peut porter une sélection déjà obsolète).
    const layersKey = marketMode ? MARKET_SOURCE : tableLayers.join(',');

    /**
     * Ce que compte le total affiché sous le tableau : « reprises + vendeurs » en vue fusionnée,
     * le nom de la catégorie seule sinon. Les nommer est indispensable — un total de 217 283 ne dit
     * ni ce qu'il mélange, ni pourquoi une petite catégorie semble absente des premières pages.
     *
     * ⚠️ Le cas « aucune catégorie » est atteignable (tout décoché, ou seules les annonces cochées
     * et exclues par un filtre secteur). Sans ce repli, `tableLayers[0]` vaut `undefined` et le
     * rendu plante — `tsc` ne l'attrape pas sans `noUncheckedIndexedAccess`.
     */
    const summaryNoun = useMemo(
        () =>
            marketMode
                ? 'entreprises actives'
                : tableLayers.length === 0
                  ? 'résultat — aucune catégorie'
                  : tableLayers
                        .map((l) => LAYER_LABEL[l].toLowerCase())
                        .join(' + '),
        [marketMode, tableLayers],
    );

    // Départements présents dans les données (avec centroïde connu) — pour le select.
    const departementOptions = useMemo(() => {
        const set = new Set<string>();
        layers.opportunites.forEach((p) => set.add(p.department));
        layers.vendeurs.forEach((p) => set.add(p.department));
        layers.annonces.forEach((p) => set.add(p.department));
        return [...set]
            .filter((d) => departmentCoordinates[d])
            .sort()
            .map((d) => ({ code: d, name: departmentCoordinates[d].name }));
    }, [layers]);

    // Options react-select (multi-sélection).
    const familleOptions = useMemo<Opt[]>(
        () => familles.map((f) => ({ value: f, label: familleLabel(f) })),
        [familles],
    );
    const deptOptions = useMemo<Opt[]>(
        () =>
            departementOptions.map((d) => ({
                value: d.code,
                label: `${d.code} — ${d.name}`,
            })),
        [departementOptions],
    );

    // Agrégation filtrée (département + famille), sommée par département (pour la carte).
    const mapLayers = useMemo<Record<CarteLayer, LayerDeptPoint[]>>(() => {
        // Champ de compteur selon la période active ('all' → count, sinon count_7d/30d/90d/365d).
        const field = PERIOD_FIELD[period];
        const aggregate = (
            rows: (CarteFreshnessCounts & {
                department: string;
                famille?: string;
            })[],
            applyFamille: boolean,
        ): LayerDeptPoint[] => {
            const acc: Record<string, number> = {};
            for (const r of rows) {
                if (selDepts.length && !selDepts.includes(r.department))
                    continue;
                if (
                    applyFamille &&
                    selFamilles.length &&
                    (r.famille == null || !selFamilles.includes(r.famille))
                )
                    continue;
                acc[r.department] = (acc[r.department] ?? 0) + r[field];
            }
            return Object.entries(acc).map(([department, count]) => ({
                department,
                count,
            }));
        };
        return {
            opportunites: aggregate(layers.opportunites, true),
            vendeurs: aggregate(layers.vendeurs, true),
            annonces: aggregate(layers.annonces, false),
        };
    }, [layers, selFamilles, selDepts, period]);

    const totals = useMemo(
        () => ({
            opportunites: mapLayers.opportunites.reduce(
                (s, p) => s + p.count,
                0,
            ),
            vendeurs: mapLayers.vendeurs.reduce((s, p) => s + p.count, 0),
            annonces: mapLayers.annonces.reduce((s, p) => s + p.count, 0),
        }),
        [mapLayers],
    );

    /**
     * Compteur affiché sur une case à cocher.
     *  – vue carte   : entités localisables (agrégats déjà en props, instantané) ;
     *  – vue tableau : résultats réels pour les filtres courants, renvoyés par le serveur — la carte
     *    ne compte que ce qui a un département et ignore la recherche texte et les codes NAF.
     * `null` tant que la première réponse n'est pas arrivée : mieux vaut pas de nombre qu'un faux.
     */
    const pillCount = (layer: CarteLayer): number | null =>
        viewMode === 'carte'
            ? totals[layer]
            : (tableData?.counts?.[layer] ?? null);

    // Items d'annonces filtrés (département + fraîcheur) → markers individuels au zoom ≥ 8.
    // Pas de filtre secteur : les annonces n'ont pas de code NAF (cohérent avec les cercles).
    const annonceMarkers = useMemo<CarteListingItem[]>(() => {
        if (!annoncesItems) return [];
        const cutoff =
            period === 'all'
                ? null
                : new Date(Date.now() - (PERIOD_DAYS[period] ?? 0) * 86400000)
                      .toISOString()
                      .slice(0, 10);
        return annoncesItems.filter((item) => {
            if (selDepts.length && !selDepts.includes(item.departement))
                return false;
            if (
                cutoff &&
                (!item.date_publication || item.date_publication < cutoff)
            )
                return false;
            return true;
        });
    }, [annoncesItems, selDepts, period]);

    const orderedActive = LAYER_ORDER.filter((l) => activeLayers.includes(l));
    const toggleLayer = (l: CarteLayer) =>
        setActiveLayers((prev) =>
            prev.includes(l) ? prev.filter((x) => x !== l) : [...prev, l],
        );

    // Changement de page depuis la pagination : le tableau est en bas de page, une nouvelle page
    // s'ouvrirait sinon sur sa dernière ligne. Même comportement que la page Entreprises.
    const goToTablePage = (page: number) => {
        setTablePage(page);
        window.scrollTo({ top: 0, behavior: 'smooth' });
    };

    const sortableCols = useMemo(
        () => (marketMode ? MARKET_SORTABLE_COLS : sortableFor(tableLayers)),
        [marketMode, tableLayers],
    );

    /**
     * Tri réellement applicable. Les colonnes triables changent avec la sélection (la vue fusionnée
     * n'accepte que les critères communs aux 3 catégories) : un tri devenu impossible retombe sur le
     * défaut de la couche.
     *
     * ⚠️ Dérivé, et NON remis à zéro dans un effet : un `setSort(null)` post-rendu produirait un
     * second rendu donc un second chargement, le premier parti avec un tri que le serveur aurait
     * refusé. Le tri reste ainsi mémorisé — re-cocher la catégorie qui le validait le réactive.
     */
    const effectiveSort = useMemo(
        () => (sort && sortableCols.includes(sort.col) ? sort : null),
        [sort, sortableCols],
    );

    /**
     * Signature des critères qui doivent ramener à la première page. Changer de filtre en étant en
     * page 5 doit repartir de la page 1 : la page courante n'a aucun sens sur un autre jeu de
     * résultats, et à 100 lignes/page elle peut même sortir des pages restantes (la borne de la
     * fusion se resserre quand la taille de page monte).
     */
    const filtersKey = [
        // `layersKey` et non `tableLayers` : basculer entre « Mes opportunités » et « Marché »
        // change le jeu de résultats, donc doit repartir de la page 1.
        layersKey,
        selFamilles.join(','),
        selDepts.join(','),
        debouncedSearch,
        nafCodes.join(','),
        period,
        effRange?.value ?? '',
        ageRange?.value ?? '',
        perPage,
        effectiveSort ? `${effectiveSort.col}:${effectiveSort.dir}` : '',
    ].join('|');

    /**
     * Remise à la page 1 PENDANT le rendu, jamais dans un `useEffect`.
     *
     * ⚠️ Dans un effet, `setTablePage(1)` s'exécute après le rendu — donc après que l'effet de
     * chargement a déjà tiré une requête avec l'ANCIENNE page. Tout changement de filtre depuis une
     * page > 1 partait deux fois ; Inertia annulant la première en vol (`interruptible`,
     * `maxConcurrent: 1`), c'était invisible à l'écran mais coûtait au serveur une pagination
     * fusionnée pour rien (0,5 à 1,4 s).
     *
     * Un `setState` appelé pendant le rendu re-rend immédiatement, sans commit ni effets : le
     * chargement ne voit que les valeurs finales. Pattern React « adjusting state when props change ».
     */
    const [pagedFor, setPagedFor] = useState(filtersKey);
    if (pagedFor !== filtersKey) {
        setPagedFor(filtersKey);
        setTablePage(1);
    }

    /**
     * Critères de la vue, hors pagination — source UNIQUE de ce qui part au serveur, de ce qui
     * s'écrit dans l'URL et de ce que mémorise une recherche enregistrée.
     *
     * ⚠️ Ne pas reconstruire cette liste ailleurs : trois copies d'une même règle finissent
     * toujours par diverger (c'est ce qui a fait annoncer « 488 résultats » sur une catégorie
     * déjà retirée de la liste, côté backend).
     */
    const filterParams = useMemo(
        () => ({
            // ⚠️ Les cases RÉELLEMENT COCHÉES (`checkedLayers`), pas les catégories effectivement
            // listées (`tableLayers`). L'exclusion des annonces sous filtre secteur/NAF/effectif/âge
            // est une conséquence d'affichage, pas un choix de l'utilisateur : l'écrire ici la
            // ferait entrer dans l'URL — donc dans une recherche enregistrée — et la case Annonces
            // reviendrait décochée au rejeu, alors qu'il ne l'avait jamais décochée.
            // Le serveur applique la règle de son côté (`CarteController::excludesAnnonces()`,
            // appliquée par `buildTableData` ET `layerCounts`) : la lui envoyer n'est pas nécessaire.
            //
            // Sentinelle quand tout est décoché : un tableau vide disparaîtrait de la requête,
            // et le backend le lirait comme « paramètre absent » → les trois catégories.
            //
            // ⚠️ En mode Marché, `tabs` ne porte QUE cette source — le backend la rend exclusive de
            // toute façon, mais l'envoyer seule garde l'URL (donc la recherche enregistrée) fidèle
            // à ce qui est affiché.
            tabs: marketMode
                ? [MARKET_SOURCE]
                : checkedLayers.length > 0
                  ? checkedLayers
                  : ['aucune'],
            familles: selFamilles,
            departements: selDepts,
            q: debouncedSearch,
            naf: nafApplies ? nafCodes : [],
            eff_min: effRange?.min,
            eff_max: effRange?.max ?? undefined,
            // Âge du dirigeant : jamais envoyé sur le marché (aucun dirigeant dans SIRENE — le
            // serveur retirerait la source et le tableau s'ouvrirait vide). Même traitement que
            // les codes NAF sur les annonces : le filtre est neutralisé à l'écran, donc il ne
            // part pas. L'état est conservé et repart dès le retour sur « Mes opportunités ».
            age_min: marketMode ? undefined : ageRange?.min,
            age_max: marketMode ? undefined : (ageRange?.max ?? undefined),
            since_days: PERIOD_DAYS[period] ?? undefined,
            per_page: perPage,
            ...(effectiveSort
                ? { sort: effectiveSort.col, dir: effectiveSort.dir }
                : {}),
        }),
        [
            marketMode,
            checkedLayers,
            selFamilles,
            selDepts,
            debouncedSearch,
            nafCodes,
            nafApplies,
            period,
            effRange,
            ageRange,
            perPage,
            effectiveSort,
        ],
    );

    /**
     * Paramètres de l'EXPORT — les filtres courants, plus le marché si la case est cochée.
     *
     * ⚠️ Volontairement séparé de `filterParams` et absent de l'URL : « inclure le marché » décrit
     * ce qu'on emporte, pas ce qu'on regarde. L'y mettre le ferait entrer dans les recherches
     * enregistrées et dans le rechargement du tableau, où il n'a aucun sens (le marché y est
     * exclusif des autres sources).
     */
    const exportParams = useMemo(
        () =>
            withMarket && !marketExcluded && !marketMode
                ? { ...filterParams, with_market: 1 }
                : filterParams,
        [filterParams, withMarket, marketExcluded, marketMode],
    );

    /**
     * Query string des filtres courants — écrite dans l'URL et mémorisée telle quelle par une
     * recherche enregistrée.
     *
     * ⚠️ `view` s'y ajoute : sans lui, une recherche enregistrée depuis la carte se rouvrait dans
     * le tableau (la vue par défaut). L'utilisateur enregistre ce qu'il a sous les yeux.
     * Le backend l'ignore — c'est un paramètre d'affichage, pas un filtre.
     */
    const currentQuery = useMemo(
        () => toQueryString({ ...filterParams, view: viewMode }),
        [filterParams, viewMode],
    );

    // Charge la liste à la demande (mode tableau uniquement) via partial reload Inertia.
    // Chargée MÊME si aucune catégorie n'est cochée : la réponse ne contient alors aucune ligne,
    // mais porte les compteurs qui indiquent ce que chaque case à cocher rendrait.
    useEffect(() => {
        if (viewMode !== 'tableau') return;
        setTableLoading(true);
        /**
         * ⚠️ `router.visit(route('home'))` et NON `router.reload()`.
         *
         * `reload()` part de `window.location.href` et FUSIONNE le `data` par-dessus la query
         * string existante : un filtre qui redevient vide (`familles: []`) ne s'écrit pas, donc
         * l'ancienne valeur RESTE dans l'URL. L'adresse décrivait alors un état que la page
         * n'affichait plus — et une recherche enregistrée depuis là aurait mémorisé le mauvais
         * filtre. Visiter l'URL de base avec le `data` complet rend la query string canonique.
         *
         * `replace: true` : ces visites partent à chaque frappe débouncée et à chaque page ;
         * empiler une entrée d'historique par requête rendrait le bouton retour inutilisable.
         */
        router.visit(route('home'), {
            only: ['tableData'],
            data: {
                ...filterParams,
                // Écrit dans l'URL avec le reste (Inertia y reporte le `data`) pour qu'un
                // rechargement rouvre bien le tableau. Constante ici — l'effet sort plus haut
                // si la vue n'est pas le tableau.
                view: 'tableau',
                // Compteurs des cases à cocher : demandés seulement ici. Le drill-down de la carte
                // utilise le même endpoint mais affiche les compteurs déjà présents en props.
                counts: 1,
                page: tablePage,
            },
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onFinish: () => setTableLoading(false),
        });
    }, [viewMode, filterParams, tablePage]);

    /**
     * Miroir de l'URL en vue CARTE.
     *
     * ⚠️ Sans ça, « F5 conserve les filtres » ne serait vrai que dans le tableau : la carte
     * filtre ses cercles côté client, aucune requête ne part quand on change de secteur, donc
     * rien n'écrit l'adresse. Un rechargement depuis la carte repartait sur les valeurs par
     * défaut — et un lien copié depuis là ne décrivait pas ce qu'on avait sous les yeux.
     *
     * ⚠️ `window.history.state` est repassé TEL QUEL : Inertia y stocke l'état de la page, et
     * l'écraser (en passant `null`, réflexe habituel) casserait la restauration au retour
     * arrière. Seule l'adresse change.
     */
    useEffect(() => {
        if (viewMode !== 'carte' || typeof window === 'undefined') return;
        const { pathname } = window.location;
        window.history.replaceState(
            window.history.state,
            '',
            currentQuery ? `${pathname}?${currentQuery}` : pathname,
        );
    }, [viewMode, currentQuery]);

    // Drill-down (vue carte) : charge les entités du département cliqué via le même `tableData`.
    useEffect(() => {
        if (viewMode !== 'carte' || !drill) return;
        setDrillLoading(true);
        router.reload({
            only: ['tableData'],
            data: {
                // Le drill part d'un cercle, donc d'UNE couche : la liste du popup n'est jamais
                // fusionnée, même si plusieurs catégories sont cochées sur la carte.
                tabs: [drill.layer],
                departements: [drill.dept],
                // Filtres de secteur : envoyés seulement aux couches qui savent les appliquer.
                // Les cercles Annonces de la carte ne sont PAS filtrés par secteur (leur agrégat n'a
                // pas de dimension famille) — la liste du popup doit donc correspondre au cercle
                // cliqué. Les envoyer ferait en plus retirer la couche côté serveur (cf. exclusion
                // sur filtre secteur) et ouvrirait un popup vide sur un cercle pourtant cliquable.
                familles: drill.layer === 'annonces' ? [] : selFamilles,
                // Codes NAF : envoyés aux DEUX couches qui en portent un (reprises et vendeurs),
                // comme le tableau. Ils ne l'étaient qu'aux reprises, reste de l'époque où le
                // filtre NAF ne s'appliquait qu'à elles : le popup d'un cercle Vendeurs ignorait
                // donc le filtre et montrait plus de lignes que le tableau pour le même
                // département. Jamais aux annonces (cf. commentaire ci-dessus).
                naf: drill.layer === 'annonces' ? [] : nafCodes,
                // Effectifs : même choix que les codes NAF — les cercles ne sont pas filtrés dessus
                // (leur agrégat n'a pas cette dimension), mais le détail suit le tableau, pas le
                // cercle. Jamais envoyé aux annonces, dont l'effectif est connu sur 4,2 % des lignes
                // (le serveur retirerait la couche et le popup s'ouvrirait vide).
                eff_min: drill.layer === 'annonces' ? undefined : effRange?.min,
                eff_max:
                    drill.layer === 'annonces'
                        ? undefined
                        : (effRange?.max ?? undefined),
                // Âge du dirigeant : même règle que les effectifs et les codes NAF — le détail suit
                // le tableau, jamais le cercle (les agrégats n'ont pas cette dimension).
                age_min: drill.layer === 'annonces' ? undefined : ageRange?.min,
                age_max:
                    drill.layer === 'annonces'
                        ? undefined
                        : (ageRange?.max ?? undefined),
                since_days: PERIOD_DAYS[period] ?? undefined,
                q: '',
                page: 1,
            },
            // ⚠️ L'URL ne doit PAS bouger ici. Ces paramètres décrivent un cercle cliqué
            // (une seule couche, un seul département), pas l'état des filtres : sans ce garde,
            // ouvrir un popup réécrirait l'adresse, et enregistrer une recherche juste après
            // aurait mémorisé le drill-down au lieu de la vue de l'utilisateur.
            preserveUrl: true,
            onFinish: () => setDrillLoading(false),
        });
    }, [viewMode, drill, selFamilles, nafCodes, effRange, ageRange, period]);

    // Lazy-load des items d'annonces : seulement au 1er zoom ≥ 8 avec la couche annonces active
    // (chargés une fois via Inertia::optional — pattern identique à tableData, pas de fetch brut).
    useEffect(() => {
        if (viewMode !== 'carte') return;
        if (mapZoom < 8 || !activeLayers.includes('annonces')) return;
        if (annoncesItems || annoncesRequested.current) return;
        annoncesRequested.current = true;
        router.reload({ only: ['annoncesItems'] });
    }, [viewMode, mapZoom, activeLayers, annoncesItems]);

    // Les lignes ne s'affichent que si elles correspondent à la sélection courante : une réponse
    // encore en vol peut porter une sélection déjà abandonnée par l'utilisateur.
    const rows =
        tableData && (tableData.tabs ?? []).join(',') === layersKey
            ? tableData.rows
            : [];

    // Colonnes du tableau : propres à la catégorie quand elle est seule (vue la plus riche),
    // communes aux trois dès que plusieurs sont cochées (vue fusionnée).
    const columns = useMemo(() => {
        // La catégorie d'une ligne : la sienne en fusion, sinon l'unique catégorie affichée.
        const layerOf = (row: CarteTableRow): CarteLayer =>
            row.layer ?? tableLayers[0] ?? 'opportunites';

        const nameCell = (row: CarteTableRow) => {
            const tableTab = layerOf(row);
            const subtitle = rowSubtitle(row, tableTab);
            // Badges d'état — signalent en un coup d'œil ce qui change la lecture de la ligne :
            // procédure en cours, vente judiciaire ouverte, dissolution, annonce publiée.
            const badges = [
                tableTab === 'opportunites' && row.health_status && (
                    <StatusBadge
                        key="health"
                        healthStatus={row.health_status}
                    />
                ),
                // Sur la couche Vendeurs, 98,7 % des lignes sont « healthy » : n'afficher le
                // statut que lorsqu'il apporte une information (entreprise en procédure).
                tableTab === 'vendeurs' &&
                    row.health_status &&
                    row.health_status !== 'healthy' &&
                    row.health_status !== 'unknown' && (
                        <StatusBadge
                            key="health"
                            healthStatus={row.health_status}
                        />
                    ),
                tableTab === 'opportunites' && row.has_plan_cession && (
                    <span
                        key="plan"
                        className="inline-flex items-center gap-0.5 rounded bg-amber-100 px-1.5 py-0.5 font-medium text-amber-700"
                    >
                        <Gavel className="h-3 w-3" /> Plan de cession
                    </span>
                ),
                tableTab === 'vendeurs' && row.en_dissolution && (
                    <span
                        key="dissolution"
                        className="rounded bg-orange-100 px-1.5 py-0.5 font-medium text-orange-700"
                    >
                        Dissolution
                    </span>
                ),
                tableTab === 'vendeurs' && row.has_listing && (
                    <span
                        key="listing"
                        className="rounded bg-emerald-100 px-1.5 py-0.5 font-medium text-emerald-700"
                    >
                        Annonce active
                    </span>
                ),
                // Annonce dont le SIREN est résolu : la ligne mène à la fiche entreprise, donc
                // l'annonce d'origine deviendrait inatteignable sans ce lien explicite.
                tableTab === 'annonces' && !row.external && row.listing_url && (
                    <a
                        key="source"
                        href={row.listing_url}
                        target="_blank"
                        rel="noopener noreferrer"
                        onClick={(e) => e.stopPropagation()}
                        className="inline-flex items-center gap-0.5 underline underline-offset-2 hover:text-foreground"
                    >
                        <ExternalLink className="h-3 w-3" /> annonce d'origine
                    </a>
                ),
            ].filter(Boolean);

            return (
                <>
                    <div className="flex items-center gap-2">
                        <span>{cleanText(row.name) ?? '—'}</span>
                        {row.badge && (
                            <span className="rounded bg-muted px-1.5 py-0.5 text-[10px] text-muted-foreground">
                                {row.badge}
                            </span>
                        )}
                    </div>
                    {(subtitle || badges.length > 0) && (
                        <div className="mt-0.5 flex flex-wrap items-center gap-1.5 text-[11px] text-muted-foreground">
                            {badges}
                            {subtitle && <span>{subtitle}</span>}
                        </div>
                    )}
                </>
            );
        };

        // Marché : ligne sans badge ni sous-titre — aucun des états signalés (procédure, plan de
        // cession, dissolution, annonce) n'existe sur cette source.
        if (marketMode) {
            return buildMarketColumns((row) => (
                <span>{cleanText(row.name) ?? '—'}</span>
            ));
        }

        return merged
            ? buildMergedColumns(nameCell)
            : buildColumns(tableLayers[0] ?? 'opportunites', nameCell);
    }, [tableLayers, merged, marketMode]);

    // Données du drill (vue carte) — issues du même `tableData`, sur la seule couche cliquée.
    const drillMatches =
        !!drill && (tableData?.tabs ?? []).join(',') === drill.layer;
    const drillRows = drillMatches ? (tableData?.rows ?? []) : [];
    const drillTotal = drillMatches ? (tableData?.total ?? 0) : 0;

    // « Voir tout dans le tableau » depuis le popup → vue Tableau, restreinte à la catégorie du
    // cercle cliqué et à son département (l'utilisateur peut recocher les autres ensuite).
    const openInTable = (layer: CarteLayer, dept: string) => {
        setDrill(null);
        setActiveLayers([layer]);
        setSelDepts([dept]);
        setViewMode('tableau');
    };

    return (
        <AppSidebarLayout title="Carte d'accueil">
            <div className="space-y-4">
                {/* Barre de filtres unifiée — habillage aligné sur le widget « Rechercher une entreprise » */}
                <Card className="border-primary/20 bg-gradient-to-br from-background to-primary/5">
                    <CardHeader className="pb-3">
                        <CardTitle className="flex items-center gap-2 text-base">
                            <div className="flex h-7 w-7 items-center justify-center rounded-lg bg-primary/10">
                                <MapIcon className="h-4 w-4 text-primary" />
                            </div>
                            Explorer le marché
                        </CardTitle>
                        <p className="text-xs text-muted-foreground">
                            Reprises, vendeurs potentiels et annonces
                            officielles — filtrez par couche, secteur, code NAF,
                            département ou recherchez une ville.
                        </p>

                        {/* Toggle Tableau / Carte — action en haut à droite */}
                        <CardAction>
                            <div className="flex items-center rounded-lg border bg-background p-0.5">
                                <button
                                    onClick={() => {
                                        setDrill(null);
                                        setViewMode('tableau');
                                    }}
                                    className={cn(
                                        'flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium transition-colors',
                                        viewMode === 'tableau'
                                            ? 'bg-primary text-primary-foreground'
                                            : 'text-muted-foreground hover:bg-accent',
                                    )}
                                >
                                    <Table2 className="h-4 w-4" /> Tableau
                                </button>
                                <button
                                    onClick={() => setViewMode('carte')}
                                    className={cn(
                                        'flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium transition-colors',
                                        viewMode === 'carte'
                                            ? 'bg-primary text-primary-foreground'
                                            : 'text-muted-foreground hover:bg-accent',
                                    )}
                                >
                                    <MapIcon className="h-4 w-4" /> Carte
                                </button>
                            </div>
                        </CardAction>
                    </CardHeader>

                    <CardContent className="space-y-4">
                        {/* Recherche héro — pleine largeur */}
                        <div className="w-full">
                            {viewMode === 'carte' ? (
                                <CitySearchBox
                                    size="lg"
                                    className="w-full"
                                    placeholder="Rechercher une ville sur la carte…"
                                    onSelect={(lat, lng) =>
                                        setCityFocus((prev) => ({
                                            lat,
                                            lng,
                                            nonce: (prev?.nonce ?? 0) + 1,
                                        }))
                                    }
                                />
                            ) : (
                                <div className="relative">
                                    <Search className="pointer-events-none absolute top-1/2 left-3.5 h-5 w-5 -translate-y-1/2 text-muted-foreground" />
                                    <input
                                        type="text"
                                        value={tableSearch}
                                        onChange={(e) =>
                                            setTableSearch(e.target.value)
                                        }
                                        placeholder="Rechercher (nom, SIREN, commune…)"
                                        className="h-11 w-full rounded-lg border bg-background pr-3 pl-11 text-base shadow-sm placeholder:text-muted-foreground focus:ring-1 focus:ring-ring focus:outline-none"
                                    />
                                </div>
                            )}
                        </div>

                        {/* Fraîcheur — segmented control (s'applique à la carte ET au tableau) */}
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="flex items-center gap-1.5 text-xs font-medium text-muted-foreground">
                                <Clock className="h-3.5 w-3.5" /> Fraîcheur
                            </span>
                            <div className="flex items-center rounded-lg border bg-background p-0.5">
                                {PERIOD_OPTIONS.map((opt) => (
                                    <button
                                        key={opt.id}
                                        onClick={() => setPeriod(opt.id)}
                                        aria-pressed={period === opt.id}
                                        className={cn(
                                            'rounded-md px-3 py-1 text-sm font-medium transition-colors',
                                            period === opt.id
                                                ? 'bg-primary text-primary-foreground'
                                                : 'text-muted-foreground hover:bg-accent',
                                        )}
                                    >
                                        {opt.label}
                                    </button>
                                ))}
                            </div>
                        </div>

                        {/* Ce que le tableau liste : mes opportunités, ou le marché actif.
                            ⚠️ Rendu en vue TABLEAU seulement — la carte n'a pas de couche
                            « marché » (pas de cercles, pas d'agrégat par département). */}
                        {viewMode === 'tableau' && (
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="flex items-center gap-1.5 text-xs font-medium text-muted-foreground">
                                    <Table2 className="h-3.5 w-3.5" /> Je
                                    regarde
                                </span>
                                <div className="flex items-center rounded-lg border bg-background p-0.5">
                                    {(
                                        [
                                            {
                                                id: 'opportunites' as const,
                                                label: 'Mes opportunités',
                                            },
                                            {
                                                id: 'marche' as const,
                                                label: 'Le marché',
                                            },
                                        ] satisfies {
                                            id: 'opportunites' | 'marche';
                                            label: string;
                                        }[]
                                    ).map((opt) => {
                                        const active = tableSource === opt.id;
                                        const count =
                                            opt.id === 'marche'
                                                ? (tableData?.counts?.[
                                                      MARKET_SOURCE
                                                  ] ?? null)
                                                : null;

                                        return (
                                            <button
                                                key={opt.id}
                                                onClick={() =>
                                                    setTableSource(opt.id)
                                                }
                                                aria-pressed={active}
                                                className={cn(
                                                    'rounded-md px-3 py-1 text-sm font-medium transition-colors',
                                                    active
                                                        ? 'bg-primary text-primary-foreground'
                                                        : 'text-muted-foreground hover:bg-accent',
                                                )}
                                            >
                                                {opt.label}
                                                {count !== null && (
                                                    <span className="ml-1.5 tabular-nums opacity-70">
                                                        {count.toLocaleString(
                                                            'fr-FR',
                                                        )}
                                                    </span>
                                                )}
                                            </button>
                                        );
                                    })}
                                </div>
                            </div>
                        )}

                        {/* Couches — chips à cocher, pleine largeur (3 colonnes égales).
                            Masquées en mode Marché : elles ne s'y appliquent pas, et leur état est
                            conservé tel quel pour le retour sur « Mes opportunités ». */}
                        <div
                            className={cn(
                                'grid grid-cols-1 gap-2 sm:grid-cols-3',
                                marketMode && 'hidden',
                            )}
                        >
                            {LAYER_PILLS.map((pill) => {
                                const Icon = pill.icon;
                                // Même sélection dans les deux vues : ce qui est coché s'affiche
                                // sur la carte ET dans le tableau, qui fusionne les catégories.
                                const active = activeLayers.includes(pill.id);
                                const onClick = () => toggleLayer(pill.id);
                                return (
                                    <button
                                        key={pill.id}
                                        onClick={onClick}
                                        aria-pressed={active}
                                        className={cn(
                                            'flex w-full items-center justify-center gap-2 rounded-full border px-3 py-2 text-sm font-medium transition-colors',
                                            !active &&
                                                'border-border bg-background text-muted-foreground hover:bg-accent',
                                        )}
                                        style={
                                            active
                                                ? {
                                                      borderColor: pill.color,
                                                      color: pill.color,
                                                      backgroundColor: `${pill.color}14`,
                                                  }
                                                : undefined
                                        }
                                        title={`${active ? 'Masquer' : 'Afficher'} ${pill.label}`}
                                    >
                                        {/* Case à cocher visible */}
                                        <span
                                            className={cn(
                                                'flex h-4 w-4 items-center justify-center rounded border-2 transition-colors',
                                                !active &&
                                                    'border-muted-foreground/40',
                                            )}
                                            style={
                                                active
                                                    ? {
                                                          backgroundColor:
                                                              pill.color,
                                                          borderColor:
                                                              pill.color,
                                                      }
                                                    : undefined
                                            }
                                        >
                                            {active && (
                                                <Check
                                                    className="h-3 w-3 text-white"
                                                    strokeWidth={3}
                                                />
                                            )}
                                        </span>
                                        <Icon className="h-3.5 w-3.5" />
                                        {pill.label}
                                        {pillCount(pill.id) !== null && (
                                            <span
                                                title={
                                                    viewMode === 'carte'
                                                        ? `${totals[pill.id].toLocaleString('fr-FR')} entités localisables sur la carte (le tableau, lui, liste aussi celles sans adresse)`
                                                        : `${pillCount(pill.id)?.toLocaleString('fr-FR')} résultats pour les filtres courants`
                                                }
                                                className={cn(
                                                    'rounded px-1 text-xs',
                                                    !active && 'bg-muted',
                                                )}
                                                style={
                                                    active
                                                        ? {
                                                              backgroundColor: `${pill.color}24`,
                                                              color: pill.color,
                                                          }
                                                        : undefined
                                                }
                                            >
                                                {pillCount(
                                                    pill.id,
                                                )?.toLocaleString('fr-FR')}
                                            </span>
                                        )}
                                    </button>
                                );
                            })}
                        </div>

                        {/* Ce que la couche Vendeurs ne montre pas. Sans cette ligne, chercher une
                            SCI qu'on sait exister fait conclure que la plateforme ne l'a pas.
                            ⚠️ Pas de bascule ici, contrairement au Module Vendeur : les cercles sont
                            un agrégat précalculé (dept × famille × 4 tranches de fraîcheur) — la
                            rendre optionnelle imposerait de doubler ce cube, et les compteurs de
                            période deviendraient ambigus. La carte découvre, le Module prospecte. */}
                        {!marketMode && activeLayers.includes('vendeurs') && (
                            <p className="text-xs text-muted-foreground">
                                Vendeurs potentiels : les sociétés de détention
                                (SCI, foncières, holdings sans salarié) sont
                                écartées — un patrimoine détenu, pas une
                                entreprise à céder. Elles restent consultables
                                depuis le Module Vendeur.
                            </p>
                        )}

                        {/* Filtres multi-sélection — plusieurs secteurs / codes NAF / départements */}
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            {/* Secteurs (familles) — multi */}
                            <FilterMultiSelect
                                label="Secteurs"
                                icon={Tag}
                                disabled={!familleApplies}
                                options={familleOptions}
                                values={selFamilles}
                                onChange={setSelFamilles}
                                placeholder={
                                    familleApplies
                                        ? 'Rechercher un secteur…'
                                        : 'Sans objet sur les annonces'
                                }
                                emptyMessage="Aucun secteur"
                            />

                            {/* Codes NAF — multi : liste cherchable des 88 divisions INSEE,
                                + saisie libre pour un code précis (« 62.01Z » + Entrée). */}
                            <FilterMultiSelect
                                label="Codes NAF"
                                icon={Hash}
                                creatable
                                disabled={viewMode === 'tableau' && !nafApplies}
                                options={NAF_OPTIONS}
                                values={nafCodes}
                                onChange={setNafCodes}
                                labelFor={nafChipLabel}
                                placeholder={
                                    viewMode === 'tableau' && !nafApplies
                                        ? 'Reprises uniquement'
                                        : 'Rechercher une activité ou un code…'
                                }
                                createLabel={(v) =>
                                    `Filtrer sur le code « ${v} »`
                                }
                                emptyMessage="Aucune activité — tapez un code précis (62.01Z) puis Entrée"
                            />

                            {/* Départements — multi */}
                            <FilterMultiSelect
                                label="Départements"
                                icon={MapPin}
                                options={deptOptions}
                                values={selDepts}
                                onChange={setSelDepts}
                                placeholder="Rechercher un département…"
                                emptyMessage="Aucun département"
                            />

                            {/* Effectifs — tranche unique (des tranches multiples voudraient dire
                                un OR d'intervalles côté SQL, pour un gain d'usage nul). */}
                            <FilterSelect
                                label="Effectifs"
                                icon={Users}
                                options={EFFECTIFS_OPTIONS}
                                value={effRange}
                                onChange={setEffRange}
                                placeholder="Tous les effectifs"
                                emptyMessage="Aucune tranche"
                            />

                            {/* Âge du dirigeant — le meilleur prédicteur de transmission dont
                                dispose la plateforme (30 des 100 points du score vendeur). Tranche
                                unique, comme les effectifs. */}
                            <FilterSelect
                                label="Âge du dirigeant"
                                icon={UserRound}
                                // Le stock SIRENE ne contient AUCUN dirigeant (c'est un registre
                                // d'identité d'entreprises, pas de personnes) : le filtre n'a rien
                                // sur quoi porter, on le neutralise plutôt que de le laisser vider
                                // la liste.
                                disabled={marketMode}
                                options={AGE_OPTIONS}
                                value={ageRange}
                                onChange={setAgeRange}
                                placeholder={
                                    marketMode
                                        ? 'Non publié par l’INSEE'
                                        : 'Tous les âges'
                                }
                                emptyMessage="Aucune tranche"
                            />
                        </div>

                        {/* Enregistrer / rejouer un jeu de filtres. Le composant ne reçoit que la
                            query string : ajouter un 6ᵉ filtre ne le touchera pas. */}
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <SavedSearches
                                searches={savedSearches ?? []}
                                currentQuery={currentQuery}
                                hasActiveFilters={hasActiveFilters}
                                suggestedName={suggestedName}
                                className="flex-wrap"
                            />

                            {/* L'export rend la SÉLECTION entière (plafonnée côté serveur), pas la
                                page affichée. Il vit avec les filtres parce que c'est eux qu'il
                                emporte : il réutilise `filterParams`, donc ajouter un 6ᵉ filtre
                                demain ne le touchera pas. */}
                            <div className="flex flex-wrap items-center gap-3">
                                {/* Le Marché s'AJOUTE ici alors qu'il REMPLACE les autres sources
                                    dans le tableau : l'export écrit les couches l'une après
                                    l'autre, sans fusion ni tri commun, donc son volume et sa date
                                    de création ne faussent rien. L'exclusivité du tableau, elle,
                                    ne bouge pas. */}
                                {!marketMode && (
                                    <label
                                        className={cn(
                                            'flex items-center gap-2 text-xs',
                                            marketExcluded
                                                ? 'cursor-not-allowed text-muted-foreground/60'
                                                : 'cursor-pointer text-muted-foreground',
                                        )}
                                        title={
                                            marketExcluded
                                                ? 'L’INSEE ne publie pas les dirigeants : filtrer par âge écarte le marché.'
                                                : undefined
                                        }
                                    >
                                        <Checkbox
                                            checked={
                                                withMarket && !marketExcluded
                                            }
                                            disabled={marketExcluded}
                                            onCheckedChange={(v) =>
                                                setWithMarket(v === true)
                                            }
                                        />
                                        Inclure le marché
                                    </label>
                                )}

                                <ExportCsvButton
                                    href={`${route('home.export')}?${toQueryString(exportParams)}`}
                                    disabled={
                                        tableLoading ||
                                        (!marketMode &&
                                            tableLayers.length === 0 &&
                                            !withMarket)
                                    }
                                />
                            </div>
                        </div>

                        {/* Indices contextuels sur la portée des filtres */}
                        {viewMode === 'carte' && offMapFilters.length > 0 && (
                            <p className="text-xs text-muted-foreground">
                                {joinFr(offMapFilters)}{' '}
                                {offMapFilters.length > 1
                                    ? 'ne filtrent pas'
                                    : 'ne filtre pas'}{' '}
                                les cercles de la carte — ils s'appliquent au
                                tableau et au détail par département.
                            </p>
                        )}
                        {/* Ces deux données ne sont connues que sur une partie des lignes : filtrer
                            dessus écarte silencieusement le reste. Mesuré en base — à dire, pas à
                            subir. L'âge est deux fois mieux couvert que l'effectif. */}
                        {effRange !== null && (
                            <p className="text-xs text-muted-foreground">
                                {marketMode
                                    ? 'L’INSEE ne publie qu’une TRANCHE d’effectif, et seulement sur 27 % des entreprises actives : filtrer dessus écarte les 73 % restantes, dont on ne sait rien.'
                                    : 'L’effectif n’est renseigné que sur 45 % des reprises et 29 % des vendeurs : filtrer dessus écarte les entreprises dont il est inconnu.'}
                            </p>
                        )}
                        {marketMode && selDepts.length > 0 && (
                            <p className="text-xs text-muted-foreground">
                                Le siège n’est rattaché que sur 78 % des
                                entreprises actives : filtrer par département
                                écarte les 944 000 lignes sans adresse connue.
                            </p>
                        )}
                        {marketMode && period !== 'all' && (
                            <p className="text-xs text-muted-foreground">
                                Sur le marché, la fraîcheur porte sur la date de{' '}
                                <strong>création</strong> de l’entreprise — les
                                autres catégories datent un événement
                                (procédure, signal, publication).
                            </p>
                        )}
                        {!marketMode && ageRange !== null && (
                            <p className="text-xs text-muted-foreground">
                                L'âge du dirigeant est connu sur 89 % des
                                reprises et 72 % des vendeurs : filtrer dessus
                                écarte les entreprises dont il est inconnu.
                            </p>
                        )}
                        {viewMode === 'tableau' && !familleApplies && (
                            <p className="text-xs text-muted-foreground">
                                Les annonces officielles n'ont pas de code NAF :
                                les filtres Secteurs et Codes NAF ne
                                s'appliquent pas à cette couche.
                            </p>
                        )}
                    </CardContent>
                </Card>

                {/* Contenu : carte ou tableau */}
                {viewMode === 'carte' ? (
                    <Card>
                        <CardContent className="pt-4">
                            <HomeMap
                                layers={mapLayers}
                                activeLayers={orderedActive}
                                focusCoords={cityFocus}
                                sectorFilterActive={selFamilles.length > 0}
                                drill={drill}
                                drillRows={drillRows}
                                drillTotal={drillTotal}
                                drillLoading={drillLoading}
                                onDrill={(layer, dept) =>
                                    setDrill({ layer, dept })
                                }
                                onOpenInTable={openInTable}
                                annonceItems={annonceMarkers}
                                onZoomChange={setMapZoom}
                                planCessionByDept={planCessionByDept ?? {}}
                            />
                            {selFamilles.length > 0 &&
                                activeLayers.includes('annonces') && (
                                    <p className="mt-2 text-center text-xs text-muted-foreground">
                                        Le filtre secteur ne s'applique pas aux
                                        annonces officielles (sans code NAF).
                                    </p>
                                )}
                        </CardContent>
                    </Card>
                ) : (
                    <Card>
                        <CardContent className="space-y-3 pt-4">
                            {/* Tableau */}
                            <div className="overflow-x-auto rounded-md border">
                                <table className="w-full text-sm">
                                    <thead className="border-b bg-muted/50 text-left text-xs text-muted-foreground">
                                        <tr>
                                            {columns.map((c) => (
                                                <SortableTh
                                                    key={c.id}
                                                    col={c.sort}
                                                    label={c.label}
                                                    sortable={sortableCols}
                                                    sort={effectiveSort}
                                                    onSort={toggleSort}
                                                />
                                            ))}
                                            <th className="px-3 py-2 font-medium"></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {tableLoading && (
                                            <tr>
                                                <td
                                                    colSpan={columns.length + 1}
                                                    className="px-3 py-8 text-center text-muted-foreground"
                                                >
                                                    Chargement…
                                                </td>
                                            </tr>
                                        )}
                                        {!tableLoading && rows.length === 0 && (
                                            <tr>
                                                <td
                                                    colSpan={columns.length + 1}
                                                    className="px-3 py-8 text-center text-muted-foreground"
                                                >
                                                    {!marketMode &&
                                                    tableLayers.length === 0
                                                        ? annoncesExcluded
                                                            ? 'Les annonces ne portent pas de secteur d’activité : elles sont exclues tant qu’un filtre Secteur ou Code NAF est actif.'
                                                            : 'Coche au moins une catégorie ci-dessus pour afficher des résultats.'
                                                        : 'Aucun résultat pour ces filtres.'}
                                                </td>
                                            </tr>
                                        )}
                                        {!tableLoading &&
                                            rows.map((row, i) => {
                                                const cells = (
                                                    <>
                                                        {columns.map((c) => (
                                                            <td
                                                                key={c.id}
                                                                className={
                                                                    c.className
                                                                }
                                                            >
                                                                {c.render(row)}
                                                            </td>
                                                        ))}
                                                        <td className="px-3 py-2 text-right text-primary">
                                                            <ExternalLink className="ml-auto h-3.5 w-3.5" />
                                                        </td>
                                                    </>
                                                );
                                                const rowClass =
                                                    'cursor-pointer border-b transition-colors hover:bg-accent/50';
                                                return row.external ? (
                                                    <tr
                                                        key={`${row.siren ?? row.url}-${i}`}
                                                        className={rowClass}
                                                        onClick={() =>
                                                            window.open(
                                                                row.url,
                                                                '_blank',
                                                                'noopener',
                                                            )
                                                        }
                                                    >
                                                        {cells}
                                                    </tr>
                                                ) : (
                                                    <tr
                                                        key={`${row.siren ?? row.url}-${i}`}
                                                        className={rowClass}
                                                        onClick={() =>
                                                            router.visit(
                                                                row.url,
                                                            )
                                                        }
                                                    >
                                                        {cells}
                                                    </tr>
                                                );
                                            })}
                                    </tbody>
                                </table>
                            </div>

                            {/* Compteur + pagination — composant partagé CompanyPagination (style
                                identique à /entreprise). Le compteur maison est passé en `summary` :
                                il nomme les catégories incluses, ce que la phrase par défaut du
                                composant ne porte pas. Il reste affiché même sur une seule page
                                (la navigation, elle, disparaît). */}
                            {tableData &&
                                (tableData.tabs ?? []).join(',') ===
                                    layersKey && (
                                    <CompanyPagination
                                        pagination={{
                                            currentPage: tableData.current_page,
                                            lastPage: tableData.last_page,
                                            total: tableData.total,
                                            perPage: tableData.per_page,
                                        }}
                                        onPageChange={goToTablePage}
                                        disabled={tableLoading}
                                        // Alignée à droite (le résumé occupe la gauche) plutôt que
                                        // centrée sur la largeur restante.
                                        className="sm:mx-0 sm:w-auto sm:justify-end"
                                        summary={
                                            <div className="flex items-center gap-3">
                                                <span
                                                    className="text-sm text-muted-foreground"
                                                    // La borne de profondeur ne prend plus une
                                                    // phrase entière : la dernière page de la
                                                    // pagination la montre déjà. Elle dépend de
                                                    // la taille de page (budget de lignes côté
                                                    // serveur), d'où le nombre lu sur la réponse.
                                                    title={
                                                        tableData.depth_capped
                                                            ? `Pagination limitée à ${tableData.last_page} pages — affinez les filtres pour atteindre les résultats suivants.`
                                                            : undefined
                                                    }
                                                >
                                                    {tableData.total.toLocaleString(
                                                        'fr-FR',
                                                    )}{' '}
                                                    {summaryNoun}
                                                </span>

                                                {/* Taille de page — même contrôle que la liste
                                                    Vendeurs (Module Vendeur). Repasse en page 1,
                                                    sinon la page courante peut sortir des pages
                                                    restantes (la borne de la fusion se resserre
                                                    quand la taille de page monte). */}
                                                <label className="flex items-center gap-2 text-xs text-muted-foreground">
                                                    Par page
                                                    <select
                                                        value={perPage}
                                                        onChange={(e) =>
                                                            setPerPage(
                                                                Number(
                                                                    e.target
                                                                        .value,
                                                                ),
                                                            )
                                                        }
                                                        disabled={tableLoading}
                                                        className="rounded border bg-background px-2 py-1 text-xs disabled:opacity-50"
                                                    >
                                                        {PER_PAGE_OPTIONS.map(
                                                            (n) => (
                                                                <option
                                                                    key={n}
                                                                    value={n}
                                                                >
                                                                    {n}
                                                                </option>
                                                            ),
                                                        )}
                                                    </select>
                                                </label>
                                            </div>
                                        }
                                    />
                                )}

                            {/* L'absence des annonces est dite, jamais laissée à deviner : elles
                                n'ont pas de code d'activité, les garder dans la liste y mélangerait
                                des lignes filtrées et non filtrées. */}
                            {annoncesExcluded && tableLayers.length > 0 && (
                                <p className="text-xs text-muted-foreground">
                                    Annonces exclues : elles ne portent pas de
                                    secteur d’activité et ne peuvent pas être
                                    filtrées ainsi.
                                </p>
                            )}
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppSidebarLayout>
    );
}
