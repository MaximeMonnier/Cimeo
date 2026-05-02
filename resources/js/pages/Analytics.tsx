import { useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import {
    TrendingUp,
    Award,
    Target,
    ArrowRight,
    Sparkles,
    CheckCircle2,
    Star,
    MapPin,
} from 'lucide-react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import TimelineChart from '@/components/analytics/TimelineChart';
import SectorChart from '@/components/analytics/SectorChart';
import GeographicMap, { type GeographicMapHandle } from '@/components/analytics/GeographicMap';
import { getLevelBadgeClass } from '@/lib/utils';
import { useCsrfToken } from '@/hooks/useCsrfToken';
import type { AnalyticsStats, GeographicDataPoint, TimelineDataPoint } from '@/types';

interface AnalyticsTopOpportunity {
    id: number;
    siren: string;
    name: string;
    city: string;
    score: number;
    level: string;
    level_label: string;
    confidence: string;
    confidence_label: string;
    naf_code: string;
    ape_label: string;
    effectifs: number;
    is_favorite: boolean;
}

interface AnalyticsProps {
    stats: AnalyticsStats;
    scoreDistribution: Record<string, number>;
    scoreRanges: Record<string, number>;
    topOpportunities: AnalyticsTopOpportunity[];
    confidenceDistribution: Record<string, number>;
    topSectors: Record<string, { count: number; avg_score: number; label?: string }>;
    topRegions: Record<string, { count: number; avg_score: number; department: string }>;
    geographicData: GeographicDataPoint[];
    timelineData: TimelineDataPoint[];
    timeline_months: number;
}

// Mapping complet des 96 départements métropolitains + Corse + DOM-TOM
const departmentNames: Record<string, string> = {
    '01': 'Ain',
    '02': 'Aisne',
    '03': 'Allier',
    '04': 'Alpes-de-Haute-Provence',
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
    '20': 'Corse',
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
    '64': 'Pyrénées-Atlantiques',
    '65': 'Hautes-Pyrénées',
    '66': 'Pyrénées-Orientales',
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
    '90': 'Territoire de Belfort',
    '91': 'Essonne',
    '92': 'Hauts-de-Seine',
    '93': 'Seine-Saint-Denis',
    '94': 'Val-de-Marne',
    '95': "Val-d'Oise",
    '97': 'DOM-TOM',
};

function Analytics({
    stats,
    scoreDistribution,
    scoreRanges,
    topOpportunities,
    confidenceDistribution,
    topSectors,
    topRegions,
    geographicData,
    timelineData,
    timeline_months,
}: AnalyticsProps) {
    const [favorites, setFavorites] = useState<Record<number, boolean>>(
        () => Object.fromEntries(topOpportunities.map(c => [c.id, c.is_favorite]))
    );
    const [favLoading, setFavLoading] = useState<Record<number, boolean>>({});

    const csrfToken = useCsrfToken();
    const geoMapRef   = useRef<GeographicMapHandle>(null);
    const mapSectionRef = useRef<HTMLDivElement>(null);

    const handleMonthsChange = (months: number) => {
        router.visit(route('analytics'), {
            data: { timeline_months: months },
            only: ['timelineData', 'timeline_months'],
            preserveState: true,
            preserveScroll: true,
        });
    };

    const flyToDept = (dept: string) => {
        mapSectionRef.current?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        setTimeout(() => geoMapRef.current?.flyToDepartment(dept), 400);
    };

    const toggleFavorite = async (e: React.MouseEvent, id: number) => {
        e.preventDefault();
        e.stopPropagation();
        setFavLoading(p => ({ ...p, [id]: true }));
        try {
            const res = await fetch(`/api/opportunites/${id}/favorite`, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken },
            });
            if (res.ok) {
                const data = await res.json();
                setFavorites(p => ({ ...p, [id]: data.is_favorite }));
            }
        } finally {
            setFavLoading(p => ({ ...p, [id]: false }));
        }
    };

    const getLevelColor = (level: string) => {
        switch (level) {
            case 'excellent':
                return 'bg-green-500';
            case 'good':
                return 'bg-blue-500';
            case 'medium':
                return 'bg-yellow-500';
            case 'low':
                return 'bg-red-500';
            default:
                return 'bg-gray-500';
        }
    };

    return (
        <AppSidebarLayout>
            <div className="space-y-6">
                {/* Header */}
                <div>
                    <h2 className="text-3xl font-bold">Analytics Dashboard</h2>
                    <p className="text-muted-foreground mt-1">
                        Analyse des opportunités M&A et scoring des entreprises
                        cibles
                    </p>
                </div>

                {/* KPI Cards */}
                <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                    {/* Entreprises scorées */}
                    <Card className="relative overflow-hidden border-0 bg-gradient-to-br from-blue-50 to-blue-100/50 dark:from-blue-950/40 dark:to-blue-900/20">
                        <div className="absolute right-0 top-0 h-20 w-20 translate-x-4 -translate-y-4 rounded-full bg-blue-200/40 dark:bg-blue-700/20" />
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium text-blue-800 dark:text-blue-300">
                                Entreprises scorées
                            </CardTitle>
                            <div className="flex h-8 w-8 items-center justify-center rounded-lg bg-blue-500/15">
                                <Target className="h-4 w-4 text-blue-600 dark:text-blue-400" />
                            </div>
                        </CardHeader>
                        <CardContent>
                            <div className="text-3xl font-bold text-blue-900 dark:text-blue-100">
                                {stats.total_scored.toLocaleString('fr-FR')}
                            </div>
                            <div className="mt-1 flex items-center gap-1.5">
                                <div className="h-1.5 flex-1 overflow-hidden rounded-full bg-blue-200 dark:bg-blue-800">
                                    <div
                                        className="h-full rounded-full bg-blue-500"
                                        style={{ width: `${Math.round((stats.total_scored / stats.total_companies) * 100)}%` }}
                                    />
                                </div>
                                <span className="text-xs text-blue-600/80 dark:text-blue-400">
                                    {Math.round((stats.total_scored / stats.total_companies) * 100)}% des cibles
                                </span>
                            </div>
                        </CardContent>
                    </Card>

                    {/* Score moyen */}
                    <Card className="relative overflow-hidden border-0 bg-gradient-to-br from-violet-50 to-violet-100/50 dark:from-violet-950/40 dark:to-violet-900/20">
                        <div className="absolute right-0 top-0 h-20 w-20 translate-x-4 -translate-y-4 rounded-full bg-violet-200/40 dark:bg-violet-700/20" />
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium text-violet-800 dark:text-violet-300">
                                Score Moyen M&A
                            </CardTitle>
                            <div className="flex h-8 w-8 items-center justify-center rounded-lg bg-violet-500/15">
                                <TrendingUp className="h-4 w-4 text-violet-600 dark:text-violet-400" />
                            </div>
                        </CardHeader>
                        <CardContent>
                            <div className="flex items-baseline gap-1">
                                <span className="text-3xl font-bold text-violet-900 dark:text-violet-100">
                                    {stats.avg_score}
                                </span>
                                <span className="text-sm font-medium text-violet-400">/100</span>
                            </div>
                            <div className="mt-1 h-1.5 overflow-hidden rounded-full bg-violet-200 dark:bg-violet-800">
                                <div
                                    className="h-full rounded-full bg-violet-500"
                                    style={{ width: `${stats.avg_score}%` }}
                                />
                            </div>
                        </CardContent>
                    </Card>

                    {/* Opportunités excellentes */}
                    <Card className="relative overflow-hidden border-0 bg-gradient-to-br from-emerald-50 to-emerald-100/50 dark:from-emerald-950/40 dark:to-emerald-900/20">
                        <div className="absolute right-0 top-0 h-20 w-20 translate-x-4 -translate-y-4 rounded-full bg-emerald-200/40 dark:bg-emerald-700/20" />
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium text-emerald-800 dark:text-emerald-300">
                                Opportunités Excellentes
                            </CardTitle>
                            <div className="flex h-8 w-8 items-center justify-center rounded-lg bg-emerald-500/15">
                                <Sparkles className="h-4 w-4 text-emerald-600 dark:text-emerald-400" />
                            </div>
                        </CardHeader>
                        <CardContent>
                            <div className="text-3xl font-bold text-emerald-900 dark:text-emerald-100">
                                {stats.excellent_count.toLocaleString('fr-FR')}
                            </div>
                            <p className="mt-1 text-xs text-emerald-700/70 dark:text-emerald-400">
                                Score ≥ 75 •{' '}
                                <span className="font-medium">
                                    {Math.round((stats.excellent_count / stats.total_scored) * 100)}%
                                </span>{' '}
                                du total
                            </p>
                        </CardContent>
                    </Card>

                    {/* Haute confiance */}
                    <Card className="relative overflow-hidden border-0 bg-gradient-to-br from-amber-50 to-amber-100/50 dark:from-amber-950/40 dark:to-amber-900/20">
                        <div className="absolute right-0 top-0 h-20 w-20 translate-x-4 -translate-y-4 rounded-full bg-amber-200/40 dark:bg-amber-700/20" />
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium text-amber-800 dark:text-amber-300">
                                Confiance Élevée
                            </CardTitle>
                            <div className="flex h-8 w-8 items-center justify-center rounded-lg bg-amber-500/15">
                                <CheckCircle2 className="h-4 w-4 text-amber-600 dark:text-amber-400" />
                            </div>
                        </CardHeader>
                        <CardContent>
                            <div className="text-3xl font-bold text-amber-900 dark:text-amber-100">
                                {stats.high_confidence_count.toLocaleString('fr-FR')}
                            </div>
                            <p className="mt-1 text-xs text-amber-700/70 dark:text-amber-400">
                                {Math.round((stats.high_confidence_count / stats.total_scored) * 100)}% des scores validés
                            </p>
                        </CardContent>
                    </Card>
                </div>

                {/* Graphique d'évolution temporelle */}
                <TimelineChart
                    data={timelineData}
                    months={timeline_months}
                    onMonthsChange={handleMonthsChange}
                />

                {/* Carte géographique */}
                <div ref={mapSectionRef}>
                    <GeographicMap ref={geoMapRef} data={geographicData} />
                </div>

                {/* Score Distribution */}
                <Card>
                    <CardHeader>
                        <CardTitle>Distribution des Scores par Niveau</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div className="space-y-4">
                            <div>
                                <div className="mb-2 flex items-center justify-between">
                                    <span className="text-sm font-medium">
                                        Excellent (75-100)
                                    </span>
                                    <span className="text-sm text-muted-foreground">
                                        {stats.excellent_count} (
                                        {Math.round(
                                            (stats.excellent_count /
                                                stats.total_scored) *
                                                100
                                        )}
                                        %)
                                    </span>
                                </div>
                                <div className="h-3 w-full overflow-hidden rounded-full bg-secondary">
                                    <div
                                        className="h-full bg-green-500 transition-all"
                                        style={{
                                            width: `${(stats.excellent_count / stats.total_scored) * 100}%`,
                                        }}
                                    />
                                </div>
                            </div>

                            <div>
                                <div className="mb-2 flex items-center justify-between">
                                    <span className="text-sm font-medium">
                                        Good (60-74)
                                    </span>
                                    <span className="text-sm text-muted-foreground">
                                        {stats.good_count} (
                                        {Math.round(
                                            (stats.good_count /
                                                stats.total_scored) *
                                                100
                                        )}
                                        %)
                                    </span>
                                </div>
                                <div className="h-3 w-full overflow-hidden rounded-full bg-secondary">
                                    <div
                                        className="h-full bg-blue-500 transition-all"
                                        style={{
                                            width: `${(stats.good_count / stats.total_scored) * 100}%`,
                                        }}
                                    />
                                </div>
                            </div>

                            <div>
                                <div className="mb-2 flex items-center justify-between">
                                    <span className="text-sm font-medium">
                                        Medium (40-59)
                                    </span>
                                    <span className="text-sm text-muted-foreground">
                                        {stats.medium_count} (
                                        {Math.round(
                                            (stats.medium_count /
                                                stats.total_scored) *
                                                100
                                        )}
                                        %)
                                    </span>
                                </div>
                                <div className="h-3 w-full overflow-hidden rounded-full bg-secondary">
                                    <div
                                        className="h-full bg-yellow-500 transition-all"
                                        style={{
                                            width: `${(stats.medium_count / stats.total_scored) * 100}%`,
                                        }}
                                    />
                                </div>
                            </div>

                            <div>
                                <div className="mb-2 flex items-center justify-between">
                                    <span className="text-sm font-medium">
                                        Low (0-39)
                                    </span>
                                    <span className="text-sm text-muted-foreground">
                                        {stats.low_count} (
                                        {Math.round(
                                            (stats.low_count /
                                                stats.total_scored) *
                                                100
                                        )}
                                        %)
                                    </span>
                                </div>
                                <div className="h-3 w-full overflow-hidden rounded-full bg-secondary">
                                    <div
                                        className="h-full bg-red-500 transition-all"
                                        style={{
                                            width: `${(stats.low_count / stats.total_scored) * 100}%`,
                                        }}
                                    />
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                {/* Distribution par Tranches */}
                <Card>
                    <CardHeader>
                        <CardTitle>Distribution par Tranches de Score</CardTitle>
                        <p className="text-sm text-muted-foreground mt-1">
                            Répartition détaillée des entreprises par tranche de
                            10 points. Plus le score est élevé, plus
                            l'opportunité est attractive pour une acquisition
                            M&A.
                        </p>
                    </CardHeader>
                    <CardContent>
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            {Object.entries(scoreRanges).map(
                                ([range, count]) => (
                                    <div
                                        key={range}
                                        className="flex items-center justify-between rounded-lg border p-3"
                                    >
                                        <div>
                                            <span className="text-sm font-medium">
                                                {range}
                                            </span>
                                            <p className="text-xs text-muted-foreground">
                                                {range.startsWith('90')
                                                    ? 'Exceptionnelles'
                                                    : range.startsWith('80')
                                                      ? 'Excellentes'
                                                      : range.startsWith('70')
                                                        ? 'Très bonnes'
                                                        : range.startsWith('60')
                                                          ? 'Bonnes'
                                                          : range.startsWith('5')
                                                            ? 'Moyennes'
                                                            : range.startsWith(
                                                                    '4'
                                                                )
                                                              ? 'Risquées'
                                                              : 'Faibles'}
                                            </p>
                                        </div>
                                        <span className="text-lg font-bold">
                                            {count}
                                        </span>
                                    </div>
                                )
                            )}
                        </div>
                    </CardContent>
                </Card>

                {/* Top Départements */}
                <Card>
                    <CardHeader>
                        <CardTitle>Top Départements</CardTitle>
                        <p className="text-sm text-muted-foreground mt-1">
                            Départements français avec le plus
                            d'opportunités qualifiées (score 60+). Basé sur
                            le code postal des entreprises.
                        </p>
                    </CardHeader>
                    <CardContent>
                        <div className="space-y-3">
                            {Object.entries(topRegions).map(
                                ([key, data]) => (
                                    <button
                                        key={key}
                                        onClick={() => flyToDept(data.department)}
                                        className="group flex w-full cursor-pointer items-center justify-between rounded-lg border p-3 text-left transition-colors hover:bg-accent hover:border-primary/30"
                                    >
                                        <div>
                                            <div className="flex items-center gap-1.5 font-medium">
                                                {data.department} -{' '}
                                                {departmentNames[data.department] || 'Département'}
                                                <MapPin className="h-3.5 w-3.5 text-muted-foreground opacity-0 group-hover:opacity-100 transition-opacity" />
                                            </div>
                                            <div className="text-sm text-muted-foreground">
                                                {data.count} opportunités qualifiées (score 60+)
                                            </div>
                                        </div>
                                        <div className="text-right">
                                            <div className="text-lg font-bold">
                                                {data.avg_score}
                                                <span className="text-xs text-muted-foreground">
                                                    /100
                                                </span>
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                score moyen
                                            </div>
                                        </div>
                                    </button>
                                )
                            )}
                        </div>
                    </CardContent>
                </Card>

                {/* Graphique par secteur */}
                <SectorChart data={topSectors} />

                {/* Top 10 Opportunités */}
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Award className="h-5 w-5" />
                            Top 10 Meilleures Opportunités
                        </CardTitle>
                        <p className="text-sm text-muted-foreground mt-1">
                            Les 10 entreprises avec les meilleurs scores
                            d'opportunité M&A. Cliquez pour voir les détails
                            complets.
                        </p>
                    </CardHeader>
                    <CardContent>
                        <div className="space-y-3">
                            {topOpportunities.map((company, index) => (
                                <a
                                    key={company.id}
                                    href={`/entreprise/${company.siren}`}
                                    className="group flex items-center justify-between rounded-lg border p-4 transition-colors hover:bg-accent"
                                >
                                    <div className="flex items-center gap-4">
                                        <div className="flex h-10 w-10 items-center justify-center rounded-full bg-primary/10 font-bold text-primary">
                                            {index + 1}
                                        </div>
                                        <div>
                                            <h4 className="font-semibold group-hover:text-primary">
                                                {company.name}
                                            </h4>
                                            <p className="text-sm text-muted-foreground">
                                                {company.city}
                                                {company.ape_label &&
                                                    ` • ${company.ape_label.substring(0, 40)}${company.ape_label.length > 40 ? '...' : ''}`}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                SIREN: {company.siren} •{' '}
                                                {company.effectifs} employés
                                            </p>
                                        </div>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <button
                                            onClick={(e) => toggleFavorite(e, company.id)}
                                            disabled={favLoading[company.id]}
                                            title={favorites[company.id] ? 'Retirer des favoris' : 'Ajouter aux favoris'}
                                            className="rounded-md p-1.5 transition-colors hover:bg-muted disabled:opacity-50"
                                        >
                                            <Star className={`h-4 w-4 ${favorites[company.id] ? 'fill-yellow-400 text-yellow-400' : 'text-muted-foreground'}`} />
                                        </button>
                                        <div className="text-right">
                                            <div className="text-2xl font-bold">
                                                {company.score}
                                            </div>
                                            <span
                                                className={`inline-block rounded-full border px-2 py-1 text-xs font-medium ${getLevelBadgeClass(company.level)}`}
                                            >
                                                {company.level_label}
                                            </span>
                                        </div>
                                        <ArrowRight className="h-5 w-5 text-muted-foreground group-hover:text-primary" />
                                    </div>
                                </a>
                            ))}
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AppSidebarLayout>
    );
}

export default Analytics;
