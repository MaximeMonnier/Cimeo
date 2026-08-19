import GeographicMap, {
    type GeographicMapHandle,
} from '@/components/analytics/GeographicMap';
import SectorChart from '@/components/analytics/SectorChart';
import TimelineChart from '@/components/analytics/TimelineChart';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import type { GeographicDataPoint, TimelineDataPoint } from '@/types';
import { familleLabel } from '@/utils/nafUtils';
import { router } from '@inertiajs/react';
import {
    AlertTriangle,
    BarChart2,
    ExternalLink,
    FileText,
    Filter,
    MapPin,
    Newspaper,
    Percent,
    TrendingUp,
    User,
    Users,
    Zap,
} from 'lucide-react';
import { useRef } from 'react';
import {
    Bar,
    BarChart,
    CartesianGrid,
    Cell,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import { route } from 'ziggy-js';

// Types

interface DistributionItem {
    level: string;
    label: string;
    count: number;
    pct: number;
}

interface ScoreFamilleItem {
    famille: string;
    avg_score: number;
    count: number;
}

interface AgeDirigeantItem {
    tranche: number;
    label: string;
    count: number;
}

interface DepartementItem {
    dept: string;
    count: number;
}

interface ConfidenceData {
    high: number;
    medium: number;
    low: number;
}

interface SignalTypes {
    direction: number;
    capital: number;
    siege: number;
}

interface ListingsStats {
    total: number;
    jal_total: number;
    greffe_total: number;
    transentreprise_total: number;
    siren_resolved: number;
    top_depts: Array<{ dept: string; count: number }>;
}

interface MaNewsStats {
    total: number;
    resolves: number;
    today: number;
    pending: number;
}

interface PageProps {
    distribution: DistributionItem[];
    score_by_famille: ScoreFamilleItem[];
    age_dirigeant: AgeDirigeantItem[];
    top_departements: DepartementItem[];
    signaux_mensuel: TimelineDataPoint[];
    carte_data: GeographicDataPoint[];
    total_scores: number;
    total_vendeurs: number;
    avg_score: number;
    confidence: ConfidenceData;
    signal_types: SignalTypes;
    avec_annonce_officielle: number;
    en_dissolution: number;
    listings_stats: ListingsStats;
    ma_news_stats: MaNewsStats;
    months: number;
    familles: string[];
    /** Le secteur demandé a été éclaté depuis : de quoi le dire, sinon `null`. */
    famille_ignoree: {
        demande: string;
        raison: 'scindee' | 'absente' | 'inconnue';
        filles: { slug: string; label: string }[];
    } | null;
    filters: { famille: string; months: number };
}

// Constantes

const LEVEL_COLORS: Record<string, string> = {
    tres_probable: '#16a34a',
    probable: '#2563eb',
    possible: '#ca8a04',
    faible: '#6b7280',
};

const AGE_COLOR = '#8b5cf6';
const DEPT_COLOR = '#10b981';
const LIST_COLOR = '#6366f1';

const DEPT_NAMES: Record<string, string> = {
    '01': 'Ain',
    '02': 'Aisne',
    '03': 'Allier',
    '04': 'Alpes-de-H.-Prov.',
    '05': 'Hautes-Alpes',
    '06': 'Alpes-Maritimes',
    '07': 'Ardèche',
    '08': 'Ardennes',
    '09': 'Ariège',
    '10': 'Aube',
    '11': 'Aude',
    '12': 'Aveyron',
    '13': 'Bouches-du-Rhône',
    '14': 'Calvados',
    '15': 'Cantal',
    '16': 'Charente',
    '17': 'Charente-Maritime',
    '18': 'Cher',
    '19': 'Corrèze',
    '21': "Côte-d'Or",
    '22': "Côtes-d'Armor",
    '23': 'Creuse',
    '24': 'Dordogne',
    '25': 'Doubs',
    '26': 'Drôme',
    '27': 'Eure',
    '28': 'Eure-et-Loir',
    '29': 'Finistère',
    '30': 'Gard',
    '31': 'Haute-Garonne',
    '32': 'Gers',
    '33': 'Gironde',
    '34': 'Hérault',
    '35': 'Ille-et-Vilaine',
    '36': 'Indre',
    '37': 'Indre-et-Loire',
    '38': 'Isère',
    '39': 'Jura',
    '40': 'Landes',
    '41': 'Loir-et-Cher',
    '42': 'Loire',
    '43': 'Haute-Loire',
    '44': 'Loire-Atlantique',
    '45': 'Loiret',
    '46': 'Lot',
    '47': 'Lot-et-Garonne',
    '48': 'Lozère',
    '49': 'Maine-et-Loire',
    '50': 'Manche',
    '51': 'Marne',
    '52': 'Haute-Marne',
    '53': 'Mayenne',
    '54': 'Meurthe-et-Moselle',
    '55': 'Meuse',
    '56': 'Morbihan',
    '57': 'Moselle',
    '58': 'Nièvre',
    '59': 'Nord',
    '60': 'Oise',
    '61': 'Orne',
    '62': 'Pas-de-Calais',
    '63': 'Puy-de-Dôme',
    '64': 'Pyr.-Atlantiques',
    '65': 'Htes-Pyrénées',
    '66': 'Pyr.-Orientales',
    '67': 'Bas-Rhin',
    '68': 'Haut-Rhin',
    '69': 'Rhône',
    '70': 'Haute-Saône',
    '71': 'Saône-et-Loire',
    '72': 'Sarthe',
    '73': 'Savoie',
    '74': 'Haute-Savoie',
    '75': 'Paris',
    '76': 'Seine-Maritime',
    '77': 'Seine-et-Marne',
    '78': 'Yvelines',
    '79': 'Deux-Sèvres',
    '80': 'Somme',
    '81': 'Tarn',
    '82': 'Tarn-et-Garonne',
    '83': 'Var',
    '84': 'Vaucluse',
    '85': 'Vendée',
    '86': 'Vienne',
    '87': 'Haute-Vienne',
    '88': 'Vosges',
    '89': 'Yonne',
    '90': 'T. de Belfort',
    '91': 'Essonne',
    '92': 'Hauts-de-Seine',
    '93': 'Seine-St-Denis',
    '94': 'Val-de-Marne',
    '95': "Val-d'Oise",
    '971': 'Guadeloupe',
    '972': 'Martinique',
    '973': 'Guyane',
    '974': 'Réunion',
    '976': 'Mayotte',
};

// Page

export default function Analyse({
    distribution,
    score_by_famille,
    age_dirigeant,
    top_departements,
    signaux_mensuel,
    carte_data,
    total_scores,
    total_vendeurs,
    avg_score,
    confidence,
    signal_types,
    avec_annonce_officielle,
    en_dissolution,
    listings_stats,
    ma_news_stats,
    months,
    familles,
    famille_ignoree,
    filters,
}: PageProps) {
    const geoMapRef = useRef<GeographicMapHandle>(null);
    const famille = filters.famille;

    function handleMonthsChange(m: number) {
        router.visit(route('module-vendeur.analyse'), {
            data: { months: m, famille },
            only: ['signaux_mensuel', 'months', 'filters'],
            preserveState: true,
            preserveScroll: true,
        });
    }

    function handleFamilleChange(f: string) {
        router.visit(route('module-vendeur.analyse'), {
            data: { famille: f, months },
            only: [
                'distribution',
                'score_by_famille',
                'age_dirigeant',
                'top_departements',
                'signaux_mensuel',
                'carte_data',
                'total_scores',
                'total_vendeurs',
                'avg_score',
                'confidence',
                'signal_types',
                'avec_annonce_officielle',
                'en_dissolution',
                'famille_ignoree',
                'filters',
                'months',
            ],
            preserveState: true,
            preserveScroll: true,
        });
    }

    // Adapter score_by_famille au format attendu par SectorChart
    const secteurData = score_by_famille.reduce<
        Record<string, { count: number; avg_score: number; label?: string }>
    >(
        // ⚠️ `label` est ce que le graphique AFFICHE : y passer le slug rendait « logiciel_it » en
        //    axe. La clé, elle, reste le slug — c'est l'identité de la série.
        (acc, item) => ({
            ...acc,
            [item.famille]: {
                count: item.count,
                avg_score: item.avg_score,
                label: familleLabel(item.famille),
            },
        }),
        {},
    );

    const confTotal = confidence.high + confidence.medium + confidence.low;
    const coveragePct =
        total_vendeurs > 0
            ? Math.round((total_scores / total_vendeurs) * 100)
            : 0;
    const sigTotal =
        signal_types.direction + signal_types.capital + signal_types.siege;
    const sirenPct =
        listings_stats.total > 0
            ? Math.round(
                  (listings_stats.siren_resolved / listings_stats.total) * 100,
              )
            : 0;

    return (
        <AppSidebarLayout>
            <div className="space-y-6">
                {/* ── En-tête + Filtre famille ── */}
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 className="mb-1 text-3xl font-bold">
                            Analyse — Module Vendeur
                        </h1>
                        <p className="text-muted-foreground">
                            Distribution des probabilités de cession et signaux
                            pré-cession
                        </p>
                    </div>
                    {familles.length > 0 && (
                        <div className="flex shrink-0 items-center gap-2">
                            <Filter className="h-4 w-4 text-muted-foreground" />
                            <label
                                htmlFor="famille-select"
                                className="text-sm font-medium whitespace-nowrap text-muted-foreground"
                            >
                                Secteur
                            </label>
                            <select
                                id="famille-select"
                                value={famille}
                                onChange={(e) =>
                                    handleFamilleChange(e.target.value)
                                }
                                className="h-8 rounded-md border bg-background px-2.5 text-sm focus:ring-1 focus:ring-ring focus:outline-none"
                            >
                                <option value="">Tous les secteurs</option>
                                {familles.map((f) => (
                                    <option key={f} value={f}>
                                        {familleLabel(f)}
                                    </option>
                                ))}
                            </select>
                        </div>
                    )}
                </div>

                {/* Le secteur demandé a été éclaté : le repli sur « tous les secteurs » reste le bon
                    choix (ce select est à choix UNIQUE, un parent s'étend en plusieurs filles), mais
                    le faire en silence transformerait « montre-moi la tech » en « montre-moi tout ». */}
                {famille_ignoree && (
                    <div
                        role="status"
                        className="flex flex-wrap items-center gap-x-2 gap-y-1 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-900/50 dark:bg-amber-950/40 dark:text-amber-200"
                    >
                        <AlertTriangle
                            className="h-4 w-4 shrink-0"
                            aria-hidden="true"
                        />
                        {/* Trois causes de repli, trois messages : un secteur SCINDÉ propose ses
                            filles, un secteur VALIDE mais sans vendeur n'a rien à proposer et ne
                            doit surtout pas être annoncé comme inexistant, un secteur INCONNU si. */}
                        <span>
                            {famille_ignoree.raison === 'scindee' && (
                                <>
                                    Le secteur{' '}
                                    <strong>{famille_ignoree.demande}</strong> a
                                    été scindé — tous les secteurs sont
                                    affichés. Choisissez&nbsp;:
                                </>
                            )}
                            {famille_ignoree.raison === 'absente' && (
                                <>
                                    Aucun vendeur potentiel dans le secteur{' '}
                                    <strong>{famille_ignoree.demande}</strong> —
                                    tous les secteurs sont affichés.
                                </>
                            )}
                            {famille_ignoree.raison === 'inconnue' && (
                                <>
                                    Le secteur{' '}
                                    <strong>{famille_ignoree.demande}</strong>{' '}
                                    n'existe pas — tous les secteurs sont
                                    affichés.
                                </>
                            )}
                        </span>
                        {famille_ignoree.filles.map((f) => (
                            <button
                                key={f.slug}
                                type="button"
                                onClick={() => handleFamilleChange(f.slug)}
                                className="rounded-full border border-amber-300 bg-white px-2.5 py-0.5 text-xs font-medium hover:bg-amber-100 dark:border-amber-800 dark:bg-amber-900/40 dark:hover:bg-amber-900/70"
                            >
                                {f.label}
                            </button>
                        ))}
                    </div>
                )}

                {/* ── KPIs (6 cartes) ── */}
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
                    {/* 1 — Vendeurs scorés */}
                    <div className="rounded-lg border bg-card p-5 shadow-sm">
                        <div className="mb-3 flex items-center gap-3">
                            <div className="rounded-full bg-blue-500/10 p-2.5">
                                <BarChart2 className="h-5 w-5 text-blue-500" />
                            </div>
                            <p className="text-sm font-medium text-muted-foreground">
                                Vendeurs scorés
                            </p>
                        </div>
                        <p className="text-3xl font-bold text-blue-600 tabular-nums">
                            {total_scores.toLocaleString('fr-FR')}
                        </p>
                        <p className="mt-1 text-xs text-muted-foreground">
                            scores de probabilité calculés
                        </p>
                    </div>

                    {/* 2 — Très probables */}
                    <div className="rounded-lg border bg-card p-5 shadow-sm">
                        <div className="mb-3 flex items-center gap-3">
                            <div className="rounded-full bg-emerald-500/10 p-2.5">
                                <Zap className="h-5 w-5 text-emerald-500" />
                            </div>
                            <p className="text-sm font-medium text-muted-foreground">
                                Très probables
                            </p>
                        </div>
                        <p className="text-3xl font-bold text-emerald-600 tabular-nums">
                            {(
                                distribution.find(
                                    (d) => d.level === 'tres_probable',
                                )?.count ?? 0
                            ).toLocaleString('fr-FR')}
                        </p>
                        <p className="mt-1 text-xs text-muted-foreground">
                            {distribution.find(
                                (d) => d.level === 'tres_probable',
                            )?.pct ?? 0}
                            % des scorés
                        </p>
                    </div>

                    {/* 3 — Score moyen */}
                    <div className="rounded-lg border bg-card p-5 shadow-sm">
                        <div className="mb-3 flex items-center gap-3">
                            <div className="rounded-full bg-orange-500/10 p-2.5">
                                <TrendingUp className="h-5 w-5 text-orange-500" />
                            </div>
                            <p className="text-sm font-medium text-muted-foreground">
                                Score moyen
                            </p>
                        </div>
                        <p className="text-3xl font-bold text-orange-600 tabular-nums">
                            {avg_score}/100
                        </p>
                        <p className="mt-1 text-xs text-muted-foreground">
                            probabilité de cession
                        </p>
                    </div>

                    {/* 4 — Taux de couverture */}
                    <div className="rounded-lg border bg-card p-5 shadow-sm">
                        <div className="mb-3 flex items-center gap-3">
                            <div className="rounded-full bg-violet-500/10 p-2.5">
                                <Percent className="h-5 w-5 text-violet-500" />
                            </div>
                            <p className="text-sm font-medium text-muted-foreground">
                                Taux de couverture
                            </p>
                        </div>
                        <p className="text-3xl font-bold text-violet-600 tabular-nums">
                            {coveragePct}%
                        </p>
                        <p className="mt-1 text-xs text-muted-foreground">
                            {total_scores.toLocaleString('fr-FR')} scorés /{' '}
                            {total_vendeurs.toLocaleString('fr-FR')} vendeurs
                        </p>
                    </div>

                    {/* 5 — Avec annonce officielle */}
                    <div className="rounded-lg border bg-card p-5 shadow-sm">
                        <div className="mb-3 flex items-center gap-3">
                            <div className="rounded-full bg-red-500/10 p-2.5">
                                <FileText className="h-5 w-5 text-red-500" />
                            </div>
                            <p className="text-sm font-medium text-muted-foreground">
                                Annonce officielle
                            </p>
                        </div>
                        <p className="text-3xl font-bold text-red-600 tabular-nums">
                            {avec_annonce_officielle.toLocaleString('fr-FR')}
                        </p>
                        <p className="mt-1 text-xs text-muted-foreground">
                            cession confirmée JAL ou Greffe
                        </p>
                    </div>

                    {/* 6 — En dissolution amiable */}
                    <div className="rounded-lg border bg-card p-5 shadow-sm">
                        <div className="mb-3 flex items-center gap-3">
                            <div className="rounded-full bg-amber-500/10 p-2.5">
                                <AlertTriangle className="h-5 w-5 text-amber-500" />
                            </div>
                            <p className="text-sm font-medium text-muted-foreground">
                                Dissolution amiable
                            </p>
                        </div>
                        <p className="text-3xl font-bold text-amber-600 tabular-nums">
                            {en_dissolution.toLocaleString('fr-FR')}
                        </p>
                        <p className="mt-1 text-xs text-muted-foreground">
                            signal de dissolution volontaire
                        </p>
                    </div>
                </div>

                {/* ── Distribution + Confiance ── */}
                <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                    {/* Distribution niveaux */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Users className="h-4 w-4 text-primary" />
                                Distribution des niveaux
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {distribution.map((item) => (
                                <div key={item.level}>
                                    <div className="mb-1 flex items-center justify-between text-sm">
                                        <span className="font-medium">
                                            {item.label}
                                        </span>
                                        <span className="text-muted-foreground tabular-nums">
                                            {item.count.toLocaleString('fr-FR')}{' '}
                                            · {item.pct}%
                                        </span>
                                    </div>
                                    <div className="h-2.5 w-full overflow-hidden rounded-full bg-muted">
                                        <div
                                            className="h-full rounded-full transition-all"
                                            style={{
                                                width: `${item.pct}%`,
                                                backgroundColor:
                                                    LEVEL_COLORS[item.level],
                                            }}
                                        />
                                    </div>
                                </div>
                            ))}
                        </CardContent>
                    </Card>

                    {/* Niveau de confiance */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <BarChart2 className="h-4 w-4 text-primary" />
                                Niveau de confiance des scores
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {(
                                [
                                    {
                                        key: 'high',
                                        label: 'Élevé',
                                        color: '#16a34a',
                                    },
                                    {
                                        key: 'medium',
                                        label: 'Moyen',
                                        color: '#ca8a04',
                                    },
                                    {
                                        key: 'low',
                                        label: 'Faible',
                                        color: '#6b7280',
                                    },
                                ] as const
                            ).map(({ key, label, color }) => {
                                const count = confidence[key];
                                const pct =
                                    confTotal > 0
                                        ? Math.round((count / confTotal) * 100)
                                        : 0;
                                return (
                                    <div key={key}>
                                        <div className="mb-1 flex items-center justify-between text-sm">
                                            <span className="font-medium">
                                                {label}
                                            </span>
                                            <span className="text-muted-foreground tabular-nums">
                                                {count.toLocaleString('fr-FR')}{' '}
                                                · {pct}%
                                            </span>
                                        </div>
                                        <div className="h-2.5 w-full overflow-hidden rounded-full bg-muted">
                                            <div
                                                className="h-full rounded-full transition-all"
                                                style={{
                                                    width: `${pct}%`,
                                                    backgroundColor: color,
                                                }}
                                            />
                                        </div>
                                    </div>
                                );
                            })}
                            <p className="pt-1 text-xs text-muted-foreground">
                                La confiance est haute quand ≥ 4 critères sont
                                renseignés (âge dirigeant, date création, code
                                NAF, signaux).
                            </p>
                        </CardContent>
                    </Card>
                </div>

                {/* ── Types de signaux ── */}
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-base">
                            <Zap className="h-4 w-4 text-primary" />
                            Répartition des types de signaux (vendeurs scorés)
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {[
                            {
                                key: 'direction' as const,
                                label: 'Changement de direction',
                                color: '#2563eb',
                            },
                            {
                                key: 'capital' as const,
                                label: 'Modification du capital',
                                color: '#ca8a04',
                            },
                            {
                                key: 'siege' as const,
                                label: 'Changement de siège',
                                color: '#ea580c',
                            },
                        ].map(({ key, label, color }) => {
                            const count = signal_types[key];
                            const pct =
                                sigTotal > 0
                                    ? Math.round((count / sigTotal) * 100)
                                    : 0;
                            return (
                                <div key={key}>
                                    <div className="mb-1 flex items-center justify-between text-sm">
                                        <span className="font-medium">
                                            {label}
                                        </span>
                                        <span className="text-muted-foreground tabular-nums">
                                            {count.toLocaleString('fr-FR')} ·{' '}
                                            {pct}%
                                        </span>
                                    </div>
                                    <div className="h-2.5 w-full overflow-hidden rounded-full bg-muted">
                                        <div
                                            className="h-full rounded-full transition-all"
                                            style={{
                                                width: `${pct}%`,
                                                backgroundColor: color,
                                            }}
                                        />
                                    </div>
                                </div>
                            );
                        })}
                        <p className="pt-1 text-xs text-muted-foreground">
                            Un vendeur potentiel peut cumuler plusieurs types de
                            signaux. Les pourcentages sont calculés sur{' '}
                            {sigTotal.toLocaleString('fr-FR')} signaux
                            distincts.
                        </p>
                    </CardContent>
                </Card>

                {/* ── Annonces de cession officielles + Presse M&A ── */}
                <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                    {/* Card Annonces de cession */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <FileText className="h-4 w-4 text-primary" />
                                Annonces de cession officielles
                                <span className="ml-auto text-sm font-normal text-muted-foreground tabular-nums">
                                    {listings_stats.total} au total
                                </span>
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {/* Badges sources */}
                            <div className="flex flex-wrap gap-2">
                                <span className="inline-flex items-center gap-1.5 rounded border border-blue-200 bg-blue-50 px-2.5 py-1 text-xs font-medium text-blue-700">
                                    JAL
                                    <span className="font-bold">
                                        {listings_stats.jal_total}
                                    </span>
                                </span>
                                <span className="inline-flex items-center gap-1.5 rounded border border-violet-200 bg-violet-50 px-2.5 py-1 text-xs font-medium text-violet-700">
                                    Greffe
                                    <span className="font-bold">
                                        {listings_stats.greffe_total}
                                    </span>
                                </span>
                                <span className="inline-flex items-center gap-1.5 rounded border border-green-200 bg-green-50 px-2.5 py-1 text-xs font-medium text-green-700">
                                    Transentreprise
                                    <span className="font-bold">
                                        {listings_stats.transentreprise_total}
                                    </span>
                                </span>
                            </div>

                            {/* Barre SIREN résolus — même pattern que "Distribution niveaux" */}
                            <div>
                                <div className="mb-1 flex items-center justify-between text-sm">
                                    <span className="font-medium">
                                        SIREN résolus
                                    </span>
                                    <span className="text-muted-foreground tabular-nums">
                                        {listings_stats.siren_resolved}/
                                        {listings_stats.total} · {sirenPct}%
                                    </span>
                                </div>
                                <div className="h-2.5 w-full overflow-hidden rounded-full bg-muted">
                                    <div
                                        className="h-full rounded-full bg-emerald-500 transition-all"
                                        style={{ width: `${sirenPct}%` }}
                                    />
                                </div>
                            </div>

                            {/* Top 5 départements — BarChart horizontal réutilisé */}
                            {listings_stats.top_depts.length > 0 && (
                                <div>
                                    <p className="mb-2 text-xs font-medium text-muted-foreground">
                                        Top départements
                                    </p>
                                    <ResponsiveContainer
                                        width="100%"
                                        height={140}
                                    >
                                        <BarChart
                                            data={listings_stats.top_depts}
                                            layout="vertical"
                                            margin={{
                                                top: 0,
                                                right: 24,
                                                left: 8,
                                                bottom: 0,
                                            }}
                                        >
                                            <CartesianGrid
                                                strokeDasharray="3 3"
                                                horizontal={false}
                                            />
                                            <XAxis
                                                type="number"
                                                tick={{ fontSize: 11 }}
                                            />
                                            <YAxis
                                                dataKey="dept"
                                                type="category"
                                                tick={{ fontSize: 11 }}
                                                width={110}
                                                tickFormatter={(dept: string) =>
                                                    DEPT_NAMES[dept] ??
                                                    `Dép. ${dept}`
                                                }
                                            />
                                            <Tooltip
                                                formatter={(v: number) => [
                                                    v,
                                                    'Annonces',
                                                ]}
                                                labelFormatter={(
                                                    dept: string,
                                                ) =>
                                                    DEPT_NAMES[dept]
                                                        ? `${DEPT_NAMES[dept]} (${dept})`
                                                        : `Dép. ${dept}`
                                                }
                                            />
                                            <Bar
                                                dataKey="count"
                                                fill={LIST_COLOR}
                                                radius={[0, 4, 4, 0]}
                                                maxBarSize={16}
                                            />
                                        </BarChart>
                                    </ResponsiveContainer>
                                </div>
                            )}

                            <a
                                href={route('module-vendeur.annonces')}
                                className="inline-flex items-center gap-1.5 pt-1 text-xs text-primary hover:underline"
                            >
                                Voir toutes les annonces
                                <ExternalLink className="h-3 w-3" />
                            </a>
                        </CardContent>
                    </Card>

                    {/* Card Veille Presse */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Newspaper className="h-4 w-4 text-primary" />
                                Veille Presse
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {/* 3 métriques en ligne */}
                            <div className="grid grid-cols-3 gap-3 text-center">
                                <div className="rounded-lg bg-muted/50 p-3">
                                    <p className="text-2xl font-bold text-foreground tabular-nums">
                                        {ma_news_stats.total.toLocaleString(
                                            'fr-FR',
                                        )}
                                    </p>
                                    <p className="mt-0.5 text-xs text-muted-foreground">
                                        Pertinents
                                    </p>
                                </div>
                                <div className="rounded-lg bg-muted/50 p-3">
                                    <p className="text-2xl font-bold text-foreground tabular-nums">
                                        {ma_news_stats.resolves.toLocaleString(
                                            'fr-FR',
                                        )}
                                    </p>
                                    <p className="mt-0.5 text-xs text-muted-foreground">
                                        SIREN résolus
                                    </p>
                                </div>
                                <div className="rounded-lg bg-muted/50 p-3">
                                    <p className="text-2xl font-bold text-foreground tabular-nums">
                                        {ma_news_stats.today.toLocaleString(
                                            'fr-FR',
                                        )}
                                    </p>
                                    <p className="mt-0.5 text-xs text-muted-foreground">
                                        Aujourd'hui
                                    </p>
                                </div>
                            </div>

                            {/* Sources */}
                            <div className="space-y-1.5">
                                <p className="text-xs font-medium text-muted-foreground">
                                    Sources actives
                                </p>
                                <div className="flex flex-wrap gap-1.5">
                                    {[
                                        {
                                            label: 'La Tribune',
                                            color: 'bg-sky-50 text-sky-700 border-sky-200',
                                        },
                                        {
                                            label: 'Google News M&A',
                                            color: 'bg-indigo-50 text-indigo-700 border-indigo-200',
                                        },
                                        {
                                            label: 'Google News OPA',
                                            color: 'bg-purple-50 text-purple-700 border-purple-200',
                                        },
                                        {
                                            label: 'Google News PME',
                                            color: 'bg-lime-50 text-lime-700 border-lime-200',
                                        },
                                        {
                                            label: 'Maddyness',
                                            color: 'bg-fuchsia-50 text-fuchsia-700 border-fuchsia-200',
                                        },
                                    ].map(({ label, color }) => (
                                        <span
                                            key={label}
                                            className={`inline-flex items-center rounded border px-2 py-0.5 text-xs font-medium ${color}`}
                                        >
                                            {label}
                                        </span>
                                    ))}
                                </div>
                            </div>

                            {ma_news_stats.pending > 0 && (
                                <p className="text-xs text-muted-foreground">
                                    {ma_news_stats.pending} article
                                    {ma_news_stats.pending > 1 ? 's' : ''} en
                                    attente de traitement Claude.
                                </p>
                            )}

                            <a
                                href={route('module-vendeur.presse-ma')}
                                className="inline-flex items-center gap-1.5 pt-1 text-xs text-primary hover:underline"
                            >
                                Voir la veille M&A
                                <ExternalLink className="h-3 w-3" />
                            </a>
                        </CardContent>
                    </Card>
                </div>

                {/* ── Évolution signaux (TimelineChart réutilisé) ── */}
                <TimelineChart
                    data={signaux_mensuel}
                    months={months}
                    onMonthsChange={handleMonthsChange}
                />

                {/* ── Carte géographique des vendeurs potentiels (GeographicMap réutilisé) ── */}
                <GeographicMap
                    ref={geoMapRef}
                    data={carte_data}
                    apiEndpoint="/api/module-vendeur/companies-map"
                    title="Carte Géographique des Vendeurs Potentiels"
                    entityLabel="vendeurs potentiels"
                    detailUrlPrefix="/module-vendeur/vendeurs/"
                    showLevelLegend={false}
                />

                {/* ── Score moyen par secteur (SectorChart réutilisé) ── */}
                {Object.keys(secteurData).length > 0 && (
                    <SectorChart data={secteurData} />
                )}

                {/* ── Âge dirigeants + Top départements ── */}
                <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                    {/* Âge des dirigeants */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <User className="h-4 w-4 text-primary" />
                                Âge des dirigeants (vendeurs scorés)
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            {age_dirigeant.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Données insuffisantes.
                                </p>
                            ) : (
                                <ResponsiveContainer width="100%" height={240}>
                                    <BarChart
                                        data={age_dirigeant}
                                        margin={{
                                            top: 4,
                                            right: 8,
                                            left: -20,
                                            bottom: 0,
                                        }}
                                    >
                                        <CartesianGrid
                                            strokeDasharray="3 3"
                                            vertical={false}
                                        />
                                        <XAxis
                                            dataKey="label"
                                            tick={{ fontSize: 11 }}
                                        />
                                        <YAxis tick={{ fontSize: 11 }} />
                                        <Tooltip
                                            formatter={(v: number) => [
                                                v.toLocaleString('fr-FR'),
                                                'Dirigeants',
                                            ]}
                                            labelFormatter={(l) =>
                                                `Tranche : ${l}`
                                            }
                                        />
                                        <Bar
                                            dataKey="count"
                                            fill={AGE_COLOR}
                                            radius={[4, 4, 0, 0]}
                                            maxBarSize={48}
                                        >
                                            {age_dirigeant.map((entry) => (
                                                <Cell
                                                    key={entry.tranche}
                                                    fill={
                                                        entry.tranche >= 60
                                                            ? '#d97706'
                                                            : AGE_COLOR
                                                    }
                                                />
                                            ))}
                                        </Bar>
                                    </BarChart>
                                </ResponsiveContainer>
                            )}
                        </CardContent>
                    </Card>

                    {/* Top départements très probables */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <MapPin className="h-4 w-4 text-primary" />
                                Top 10 départements — Très probables
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            {top_departements.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Données insuffisantes.
                                </p>
                            ) : (
                                <ResponsiveContainer width="100%" height={240}>
                                    <BarChart
                                        data={top_departements}
                                        layout="vertical"
                                        margin={{
                                            top: 4,
                                            right: 24,
                                            left: 8,
                                            bottom: 0,
                                        }}
                                    >
                                        <CartesianGrid
                                            strokeDasharray="3 3"
                                            horizontal={false}
                                        />
                                        <XAxis
                                            type="number"
                                            tick={{ fontSize: 11 }}
                                        />
                                        <YAxis
                                            dataKey="dept"
                                            type="category"
                                            tick={{ fontSize: 11 }}
                                            width={130}
                                            tickFormatter={(dept: string) =>
                                                DEPT_NAMES[dept] ??
                                                `Dép. ${dept}`
                                            }
                                        />
                                        <Tooltip
                                            formatter={(v: number) => [
                                                v.toLocaleString('fr-FR'),
                                                'Très probables',
                                            ]}
                                            labelFormatter={(dept: string) =>
                                                DEPT_NAMES[dept]
                                                    ? `${DEPT_NAMES[dept]} (${dept})`
                                                    : `Dép. ${dept}`
                                            }
                                        />
                                        <Bar
                                            dataKey="count"
                                            fill={DEPT_COLOR}
                                            radius={[0, 4, 4, 0]}
                                            maxBarSize={20}
                                            style={{ cursor: 'pointer' }}
                                            onClick={(data: unknown) => {
                                                const d =
                                                    data as DepartementItem;
                                                geoMapRef.current?.flyToDepartment(
                                                    d.dept,
                                                    9,
                                                );
                                            }}
                                        />
                                    </BarChart>
                                </ResponsiveContainer>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppSidebarLayout>
    );
}
