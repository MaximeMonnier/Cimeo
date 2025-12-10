import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import {
    BarChart3,
    TrendingUp,
    Award,
    Target,
    ArrowRight,
} from 'lucide-react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

interface AnalyticsProps {
    stats: {
        total_companies: number;
        total_scored: number;
        excellent_count: number;
        good_count: number;
        medium_count: number;
        low_count: number;
        avg_score: number;
        high_confidence_count: number;
    };
    scoreDistribution: Record<string, number>;
    scoreRanges: Record<string, number>;
    topOpportunities: Array<{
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
    }>;
    confidenceDistribution: Record<string, number>;
    topSectors: Record<string, { count: number; avg_score: number }>;
    topRegions: Record<
        string,
        { count: number; avg_score: number; department: string }
    >;
}

// Mapping des départements français
const departmentNames: Record<string, string> = {
    '01': 'Ain',
    '02': 'Aisne',
    '03': 'Allier',
    '06': 'Alpes-Maritimes',
    '13': 'Bouches-du-Rhône',
    '14': 'Calvados',
    '21': "Côte-d'Or",
    '31': 'Haute-Garonne',
    '33': 'Gironde',
    '34': 'Hérault',
    '35': 'Ille-et-Vilaine',
    '38': 'Isère',
    '44': 'Loire-Atlantique',
    '49': 'Maine-et-Loire',
    '54': 'Meurthe-et-Moselle',
    '57': 'Moselle',
    '59': 'Nord',
    '62': 'Pas-de-Calais',
    '63': 'Puy-de-Dôme',
    '64': 'Pyrénées-Atlantiques',
    '67': 'Bas-Rhin',
    '68': 'Haut-Rhin',
    '69': 'Rhône',
    '75': 'Paris',
    '76': 'Seine-Maritime',
    '77': 'Seine-et-Marne',
    '78': 'Yvelines',
    '83': 'Var',
    '84': 'Vaucluse',
    '91': 'Essonne',
    '92': 'Hauts-de-Seine',
    '93': 'Seine-Saint-Denis',
    '94': 'Val-de-Marne',
    '95': "Val-d'Oise",
};

function Analytics({
    stats,
    scoreDistribution,
    scoreRanges,
    topOpportunities,
    confidenceDistribution,
    topSectors,
    topRegions,
}: AnalyticsProps) {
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

    const getLevelBadgeColor = (level: string) => {
        switch (level) {
            case 'excellent':
                return 'bg-green-100 text-green-800 border-green-200';
            case 'good':
                return 'bg-blue-100 text-blue-800 border-blue-200';
            case 'medium':
                return 'bg-yellow-100 text-yellow-800 border-yellow-200';
            case 'low':
                return 'bg-red-100 text-red-800 border-red-200';
            default:
                return 'bg-gray-100 text-gray-800 border-gray-200';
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
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium">
                                Entreprises Analysées
                            </CardTitle>
                            <Target className="h-4 w-4 text-muted-foreground" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {stats.total_scored.toLocaleString()}
                            </div>
                            <p className="text-xs text-muted-foreground">
                                sur {stats.total_companies.toLocaleString()}{' '}
                                cibles
                            </p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium">
                                Score Moyen
                            </CardTitle>
                            <TrendingUp className="h-4 w-4 text-muted-foreground" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {stats.avg_score}
                                <span className="text-sm text-muted-foreground">
                                    /100
                                </span>
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Moyenne générale
                            </p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium">
                                Opportunités Excellentes
                            </CardTitle>
                            <Award className="h-4 w-4 text-muted-foreground" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {stats.excellent_count.toLocaleString()}
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Score 75+
                            </p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium">
                                Confiance Élevée
                            </CardTitle>
                            <BarChart3 className="h-4 w-4 text-muted-foreground" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {stats.high_confidence_count.toLocaleString()}
                            </div>
                            <p className="text-xs text-muted-foreground">
                                {Math.round(
                                    (stats.high_confidence_count /
                                        stats.total_scored) *
                                        100
                                )}
                                % du total
                            </p>
                        </CardContent>
                    </Card>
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
                                    <div className="flex items-center gap-3">
                                        <div className="text-right">
                                            <div className="text-2xl font-bold">
                                                {company.score}
                                            </div>
                                            <span
                                                className={`inline-block rounded-full border px-2 py-1 text-xs font-medium ${getLevelBadgeColor(company.level)}`}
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

                {/* Top Secteurs et Régions */}
                <div className="grid gap-4 md:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle>Top Secteurs d'Activité</CardTitle>
                            <p className="text-sm text-muted-foreground mt-1">
                                Secteurs d'activité (code NAF) avec le plus
                                d'opportunités de score 60+. Le code NAF
                                identifie le secteur (ex: 62=Informatique,
                                47=Commerce).
                            </p>
                        </CardHeader>
                        <CardContent>
                            <div className="space-y-3">
                                {Object.entries(topSectors).map(
                                    ([naf, data]) => (
                                        <div
                                            key={naf}
                                            className="flex items-center justify-between rounded-lg border p-3"
                                        >
                                            <div>
                                                <div className="font-medium">
                                                    Secteur NAF {naf}
                                                </div>
                                                <div className="text-sm text-muted-foreground">
                                                    {data.count} opportunités
                                                    qualifiées (score 60+)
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
                                        </div>
                                    )
                                )}
                            </div>
                        </CardContent>
                    </Card>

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
                                        <div
                                            key={key}
                                            className="flex items-center justify-between rounded-lg border p-3"
                                        >
                                            <div>
                                                <div className="font-medium">
                                                    {data.department} -{' '}
                                                    {departmentNames[
                                                        data.department
                                                    ] || 'Département'}
                                                </div>
                                                <div className="text-sm text-muted-foreground">
                                                    {data.count} opportunités
                                                    qualifiées (score 60+)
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
                                        </div>
                                    )
                                )}
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppSidebarLayout>
    );
}

export default Analytics;
