import HomeMap, { type LayerDeptPoint } from '@/components/carte/HomeMap';
import CitySearchBox from '@/components/common/CitySearchBox';
import { StatusBadge } from '@/components/common/StatusBadge';
import {
    Card,
    CardAction,
    CardContent,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { useDebounce } from '@/hooks/use-debounce';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { departmentCoordinates } from '@/lib/departmentCoordinates';
import {
    cleanText,
    cn,
    formatDateShort,
    formatEuro,
    getLevelLabel,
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
} from '@/types';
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
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import Select from 'react-select';
import CreatableSelect from 'react-select/creatable';

/** Option react-select (value = clé envoyée au backend, label = affichage). */
type Opt = { value: string; label: string };

/** Style react-select aligné sur le thème (cf. FiltersPanel). Portail pour passer au-dessus de la carte. */
const RS_STYLES = {
    control: (base: object) => ({
        ...base,
        minHeight: '38px',
        backgroundColor: 'hsl(var(--background))',
        borderColor: 'hsl(var(--input))',
        '&:hover': { borderColor: 'hsl(var(--input))' },
    }),
    menuPortal: (base: object) => ({ ...base, zIndex: 9999 }),
};
const RS_PORTAL = typeof document !== 'undefined' ? document.body : undefined;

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
    annonces: ['name', 'location', 'sector', 'value', 'date'],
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
 * Ligne secondaire sous le nom — ne porte que ce qui n'a PAS sa propre colonne, pour éviter
 * d'afficher deux fois la même donnée.
 */
function rowSubtitle(row: CarteTableRow, tab: CarteLayer): string {
    const parts: string[] = [];
    if (tab === 'annonces') {
        if (row.motif) parts.push(row.motif);
        // Effectifs (13/326) et valorisation (2/326) : trop rares pour justifier une colonne, mais
        // l'information existe — elle apparaît sur les lignes qui la portent plutôt que d'être jetée.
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

/** Colonne « Secteur » — famille NAF (reprises/vendeurs) ou libellé du portail (annonces). */
const SECTOR_COL: CarteColumn = {
    id: 'sector',
    label: 'Secteur',
    sort: 'sector',
    className: 'px-3 py-2',
    render: (row) => {
        const sector = cleanText(row.sector);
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
            render: (row) => rowLocation(row) ?? DASH,
        },
        SECTOR_COL,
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
            render: (row) => rowLocation(row) ?? DASH,
        },
        SECTOR_COL,
    ];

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
            {
                id: 'dirigeant',
                label: 'Dirigeant',
                className: 'px-3 py-2',
                render: (row) => {
                    const name = cleanText(row.dirigeant);
                    if (!name && row.age == null) return DASH;
                    // Fonction + âge sur la ligne secondaire : « Gérant · 63 ans ». La fonction seule
                    // ne dit rien sans le nom, l'âge seul ne dit pas de qui il s'agit.
                    const detail = [
                        cleanText(row.dirigeant_role),
                        row.age != null ? `${row.age} ans` : null,
                    ]
                        .filter(Boolean)
                        .join(' · ');

                    return (
                        <div>
                            <span>{name ?? DASH}</span>
                            {detail && (
                                <div className="text-[11px] text-muted-foreground">
                                    {detail}
                                </div>
                            )}
                        </div>
                    );
                },
            },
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

    return [
        ...common,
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
 * Carte d'accueil — vue géographique unifiée des 3 couches (reprises / vendeurs / annonces).
 *
 * Carte : données en props Inertia (caches chauds), filtrage couches/secteur/département 100 % client.
 * Tableau : liste des résultats de la couche active (toggle), chargée à la demande via Inertia::optional
 * (`tableData`), filtrée par les mêmes critères. Lignes cliquables → fiche / annonce.
 */
export default function Carte({
    layers,
    familles,
    tableData,
    annoncesItems,
    planCessionByDept,
}: CartePageProps) {
    const [activeLayers, setActiveLayers] = useState<CarteLayer[]>([
        ...LAYER_ORDER,
    ]);
    // Filtres multi-sélection (carte d'accueil) : plusieurs secteurs / départements / codes NAF.
    const [selFamilles, setSelFamilles] = useState<string[]>([]);
    const [selDepts, setSelDepts] = useState<string[]>([]);
    const [nafCodes, setNafCodes] = useState<string[]>([]);
    // Fraîcheur : tranche de période active (carte + tableau). 'all' = tout, sinon 7/30/90/365 jours.
    const [period, setPeriod] = useState<CartePeriod>('all');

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

    // Vue carte / tableau
    const [viewMode, setViewMode] = useState<'carte' | 'tableau'>('carte');
    const [tablePage, setTablePage] = useState(1);
    const [tableSearch, setTableSearch] = useState('');
    const [tableLoading, setTableLoading] = useState(false);
    // Tri du tableau — null = tri par défaut de la couche (score / nb signaux / date).
    const [sort, setSort] = useState<{
        col: CarteSortColumn;
        dir: 'asc' | 'desc';
    } | null>(null);
    const debouncedSearch = useDebounce(tableSearch, 300);

    /** Clic sur un en-tête : nouvelle colonne → sens naturel ; même colonne → inverse le sens. */
    const toggleSort = (col: CarteSortColumn) =>
        setSort((prev) =>
            prev?.col === col
                ? { col, dir: prev.dir === 'asc' ? 'desc' : 'asc' }
                : { col, dir: DEFAULT_DIR[col] },
        );

    // Catégories affichées par le tableau — les MÊMES cases à cocher que la carte : cocher une
    // catégorie l'affiche dans les deux vues. Plusieurs cochées → liste fusionnée.
    const tableLayers = useMemo(
        () => LAYER_ORDER.filter((l) => activeLayers.includes(l)),
        [activeLayers],
    );
    const merged = tableLayers.length > 1;
    // Clé stable des catégories courantes — sert à savoir si `tableData` correspond bien à la
    // sélection affichée (une réponse en vol peut porter une sélection déjà obsolète).
    const layersKey = tableLayers.join(',');

    // Portée réelle des filtres, par vue/catégorie :
    //  – code NAF : tableau uniquement, et seulement si les Reprises sont affichées (seule couche
    //    à porter un code NAF fiable par ligne) ;
    //  – secteur  : partout SAUF si le tableau n'affiche QUE des annonces (listings sans NAF).
    const nafApplies =
        viewMode === 'tableau' && tableLayers.includes('opportunites');
    const familleApplies =
        viewMode === 'carte' || tableLayers.some((l) => l !== 'annonces');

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
        () => familles.map((f) => ({ value: f, label: f })),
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

    // Réinitialise la page quand les catégories / filtres / recherche / période / tri changent.
    useEffect(() => {
        setTablePage(1);
    }, [
        tableLayers,
        selFamilles,
        selDepts,
        debouncedSearch,
        nafCodes,
        period,
        sort,
    ]);

    // Les colonnes triables changent avec la sélection (la vue fusionnée n'accepte que les critères
    // communs aux 3 catégories) : un tri devenu impossible est abandonné au profit du défaut.
    useEffect(() => {
        setSort((prev) =>
            prev && !sortableFor(tableLayers).includes(prev.col) ? null : prev,
        );
    }, [tableLayers]);

    // Charge la liste à la demande (mode tableau uniquement) via partial reload Inertia.
    // Chargée MÊME si aucune catégorie n'est cochée : la réponse ne contient alors aucune ligne,
    // mais porte les compteurs qui indiquent ce que chaque case à cocher rendrait.
    useEffect(() => {
        if (viewMode !== 'tableau') return;
        setTableLoading(true);
        router.reload({
            only: ['tableData'],
            data: {
                // Sentinelle quand tout est décoché : un tableau vide disparaîtrait de la requête,
                // et le backend le lirait comme « paramètre absent » → les trois catégories.
                tabs: tableLayers.length > 0 ? tableLayers : ['aucune'],
                // Compteurs des cases à cocher : demandés seulement ici. Le drill-down de la carte
                // utilise le même endpoint mais affiche les compteurs déjà présents en props.
                counts: 1,
                familles: selFamilles,
                departements: selDepts,
                q: debouncedSearch,
                naf: nafApplies ? nafCodes : [],
                since_days: PERIOD_DAYS[period] ?? undefined,
                page: tablePage,
                ...(sort ? { sort: sort.col, dir: sort.dir } : {}),
            },
            onFinish: () => setTableLoading(false),
        });
    }, [
        viewMode,
        tableLayers,
        selFamilles,
        selDepts,
        debouncedSearch,
        nafCodes,
        nafApplies,
        period,
        tablePage,
        sort,
    ]);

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
                familles: selFamilles,
                naf: drill.layer === 'opportunites' ? nafCodes : [],
                since_days: PERIOD_DAYS[period] ?? undefined,
                q: '',
                page: 1,
            },
            onFinish: () => setDrillLoading(false),
        });
    }, [viewMode, drill, selFamilles, nafCodes, period]);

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

    const sortableCols = useMemo(() => sortableFor(tableLayers), [tableLayers]);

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

        return merged
            ? buildMergedColumns(nameCell)
            : buildColumns(tableLayers[0] ?? 'opportunites', nameCell);
    }, [tableLayers, merged]);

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
                            Explorer le marché M&amp;A
                        </CardTitle>
                        <p className="text-xs text-muted-foreground">
                            Reprises, vendeurs potentiels et annonces
                            officielles — filtrez par couche, secteur, code NAF,
                            département ou recherchez une ville.
                        </p>

                        {/* Toggle Carte / Tableau — action en haut à droite */}
                        <CardAction>
                            <div className="flex items-center rounded-lg border bg-background p-0.5">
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

                        {/* Couches — chips à cocher, pleine largeur (3 colonnes égales) */}
                        <div className="grid grid-cols-1 gap-2 sm:grid-cols-3">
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

                        {/* Filtres multi-sélection — plusieurs secteurs / codes NAF / départements */}
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            {/* Secteurs (familles) — multi */}
                            <div>
                                <label className="mb-1 flex items-center gap-1.5 text-xs font-medium text-muted-foreground">
                                    <Tag className="h-3.5 w-3.5" /> Secteurs
                                </label>
                                <Select
                                    isMulti
                                    isDisabled={!familleApplies}
                                    options={familleOptions}
                                    value={familleOptions.filter((o) =>
                                        selFamilles.includes(o.value),
                                    )}
                                    onChange={(opts) =>
                                        setSelFamilles(
                                            (opts as Opt[]).map((o) => o.value),
                                        )
                                    }
                                    placeholder={
                                        familleApplies
                                            ? 'Tous les secteurs'
                                            : 'Sans objet sur les annonces'
                                    }
                                    noOptionsMessage={() => 'Aucun secteur'}
                                    classNamePrefix="react-select"
                                    styles={RS_STYLES}
                                    menuPortalTarget={RS_PORTAL}
                                />
                            </div>

                            {/* Codes NAF — multi (saisie libre : taper un code + Entrée) — tableau Reprises */}
                            <div>
                                <label className="mb-1 flex items-center gap-1.5 text-xs font-medium text-muted-foreground">
                                    <Hash className="h-3.5 w-3.5" /> Codes NAF
                                </label>
                                <CreatableSelect
                                    isMulti
                                    isDisabled={
                                        viewMode === 'tableau' && !nafApplies
                                    }
                                    value={nafCodes.map((c) => ({
                                        value: c,
                                        label: c,
                                    }))}
                                    onChange={(opts) =>
                                        setNafCodes(
                                            (opts as Opt[]).map((o) =>
                                                o.value.trim(),
                                            ),
                                        )
                                    }
                                    placeholder={
                                        viewMode === 'tableau' && !nafApplies
                                            ? 'Reprises uniquement'
                                            : 'Ex. 62.01Z, 41…'
                                    }
                                    formatCreateLabel={(v) =>
                                        `Ajouter « ${v} »`
                                    }
                                    noOptionsMessage={() => 'Tapez un code NAF'}
                                    classNamePrefix="react-select"
                                    styles={RS_STYLES}
                                    menuPortalTarget={RS_PORTAL}
                                />
                            </div>

                            {/* Départements — multi */}
                            <div>
                                <label className="mb-1 flex items-center gap-1.5 text-xs font-medium text-muted-foreground">
                                    <MapPin className="h-3.5 w-3.5" />{' '}
                                    Départements
                                </label>
                                <Select
                                    isMulti
                                    options={deptOptions}
                                    value={deptOptions.filter((o) =>
                                        selDepts.includes(o.value),
                                    )}
                                    onChange={(opts) =>
                                        setSelDepts(
                                            (opts as Opt[]).map((o) => o.value),
                                        )
                                    }
                                    placeholder="Tous les départements"
                                    noOptionsMessage={() => 'Aucun département'}
                                    classNamePrefix="react-select"
                                    styles={RS_STYLES}
                                    menuPortalTarget={RS_PORTAL}
                                />
                            </div>
                        </div>

                        {/* Indices contextuels sur la portée des filtres */}
                        {viewMode === 'carte' && nafCodes.length > 0 && (
                            <p className="text-xs text-muted-foreground">
                                Les codes NAF ne filtrent pas les cercles de la
                                carte — ils s'appliquent au tableau et au détail
                                par département (couche Reprises).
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
                                                    sort={sort}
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
                                                    {tableLayers.length === 0
                                                        ? 'Coche au moins une catégorie ci-dessus pour afficher des résultats.'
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

                            {/* Compteur + pagination — le total est TOUJOURS affiché, même sur une seule page */}
                            {tableData &&
                                (tableData.tabs ?? []).join(',') ===
                                    layersKey && (
                                    <div className="flex items-center justify-between text-sm">
                                        <span className="text-muted-foreground">
                                            {tableData.total.toLocaleString(
                                                'fr-FR',
                                            )}{' '}
                                            {merged
                                                ? // En fusion, nommer les catégories incluses : sans ça, un
                                                  // total de 217 283 ne dit pas ce qu'il mélange, ni pourquoi
                                                  // une catégorie peu volumineuse semble absente des premières
                                                  // pages (les 488 annonces face à 181 542 vendeurs).
                                                  `résultats · ${tableLayers.map((l) => LAYER_LABEL[l].toLowerCase()).join(' + ')}`
                                                : LAYER_LABEL[
                                                      tableLayers[0]
                                                  ].toLowerCase()}
                                            {tableData.last_page > 1 &&
                                                ` · page ${tableData.current_page}/${tableData.last_page}`}
                                            {tableData.depth_capped &&
                                                ' · affine les filtres pour aller plus loin'}
                                        </span>
                                        <div
                                            className={cn(
                                                'flex gap-2',
                                                tableData.last_page <= 1 &&
                                                    'hidden',
                                            )}
                                        >
                                            <button
                                                onClick={() =>
                                                    setTablePage((p) =>
                                                        Math.max(1, p - 1),
                                                    )
                                                }
                                                disabled={
                                                    tablePage <= 1 ||
                                                    tableLoading
                                                }
                                                className="rounded-md border px-3 py-1 transition-colors hover:bg-accent disabled:opacity-40"
                                            >
                                                Précédent
                                            </button>
                                            <button
                                                onClick={() =>
                                                    setTablePage((p) =>
                                                        Math.min(
                                                            tableData.last_page,
                                                            p + 1,
                                                        ),
                                                    )
                                                }
                                                disabled={
                                                    tablePage >=
                                                        tableData.last_page ||
                                                    tableLoading
                                                }
                                                className="rounded-md border px-3 py-1 transition-colors hover:bg-accent disabled:opacity-40"
                                            >
                                                Suivant
                                            </button>
                                        </div>
                                    </div>
                                )}

                            <p className="text-xs text-muted-foreground">
                                Cliquez sur une ligne pour ouvrir la fiche
                                détaillée.
                            </p>
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppSidebarLayout>
    );
}
