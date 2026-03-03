import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import {
    AlertCircle,
    ArrowRight,
    Building2,
    Calendar,
    Euro,
    Star,
    Target,
    TrendingUp,
} from 'lucide-react';
import { useEffect, useState } from 'react';

interface DashboardStats {
    total_companies: number;
    total_targets: number;
    total_scored: number;
    total_valuations: number;
    avg_score: number;
    excellent_count: number;
    good_count: number;
    liquidations: number;
    recent_scans: Array<{
        id: number;
        created_at: string;
        total_siren_detected: number;
        companies_synchronized: number;
    }>;
}

interface TopOpportunity {
    id: number;
    siren: string;
    name: string;
    city: string;
    naf_code: string;
    ape_label: string;
    effectifs: number;
    opportunity_score?: {
        score: number;
        level: string;
        level_label: string;
    };
}

function Dashboard() {
    const [stats, setStats] = useState<DashboardStats | null>(null);
    const [topOpportunities, setTopOpportunities] = useState<TopOpportunity[]>(
        [],
    );
    const [loading, setLoading] = useState(true);

    useEffect(() => {
        const fetchDashboardData = async () => {
            try {
                // Fetch stats
                const statsResponse = await fetch('/api/companies/stats');
                const statsData = await statsResponse.json();
                setStats(statsData);

                // Fetch top 10 opportunities
                const oppResponse = await fetch(
                    '/api/opportunites?per_page=10&sort_by=score&sort_order=desc',
                );
                const oppData = await oppResponse.json();
                setTopOpportunities(oppData.data || []);
            } catch (error) {
                console.error('Erreur lors du chargement du dashboard:', error);
            } finally {
                setLoading(false);
            }
        };

        fetchDashboardData();
    }, []);

    const getLevelBadge = (level: string) => {
        const colors = {
            excellent: 'bg-green-100 text-green-800 border-green-200',
            good: 'bg-blue-100 text-blue-800 border-blue-200',
            medium: 'bg-yellow-100 text-yellow-800 border-yellow-200',
            low: 'bg-red-100 text-red-800 border-red-200',
        };
        return colors[level as keyof typeof colors] || colors.medium;
    };

    if (loading) {
        return (
            <AppSidebarLayout>
                <div className="flex h-96 items-center justify-center">
                    <div className="text-center">
                        <div className="mx-auto mb-4 h-12 w-12 animate-spin rounded-full border-b-2 border-primary"></div>
                        <p className="text-muted-foreground">
                            Chargement du dashboard...
                        </p>
                    </div>
                </div>
            </AppSidebarLayout>
        );
    }

    return (
        <AppSidebarLayout>
            <div className="space-y-6">
                {/* Hero Section */}
                <div>
                    <h1 className="mb-2 text-3xl font-bold">
                        Bienvenue sur votre Dashboard M&A
                    </h1>
                    <p className="text-muted-foreground">
                        Vue d'ensemble des opportunités d'acquisition en France
                    </p>
                </div>

                {/* KPIs Grid */}
                <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                    {/* Total Entreprises */}
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium">
                                Total Entreprises
                            </CardTitle>
                            <Building2 className="h-4 w-4 text-muted-foreground" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {(stats?.total_companies ?? 0).toLocaleString()}
                            </div>
                            <p className="mt-1 text-xs text-muted-foreground">
                                En procédure collective
                            </p>
                        </CardContent>
                    </Card>

                    {/* Opportunités Identifiées */}
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium">
                                Opportunités
                            </CardTitle>
                            <Target className="h-4 w-4 text-muted-foreground" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {(stats?.total_scored ?? 0).toLocaleString()}
                            </div>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Avec score M&A calculé
                            </p>
                        </CardContent>
                    </Card>

                    {/* Score Moyen */}
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium">
                                Score Moyen
                            </CardTitle>
                            <TrendingUp className="h-4 w-4 text-muted-foreground" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {Number(stats?.avg_score ?? 0).toFixed(1)}/100
                            </div>
                            <div className="mt-1 flex gap-1">
                                <Badge
                                    variant="outline"
                                    className="border-green-200 bg-green-50 text-xs text-green-700"
                                >
                                    {Number(stats?.excellent_count ?? 0)}{' '}
                                    Excellent
                                </Badge>
                                <Badge
                                    variant="outline"
                                    className="border-blue-200 bg-blue-50 text-xs text-blue-700"
                                >
                                    {Number(stats?.good_count ?? 0)} Good
                                </Badge>
                            </div>
                        </CardContent>
                    </Card>

                    {/* Valorisations */}
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium">
                                Valorisations
                            </CardTitle>
                            <Euro className="h-4 w-4 text-muted-foreground" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {stats?.total_valuations ?? 0}
                            </div>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Entreprises valorisées
                            </p>
                        </CardContent>
                    </Card>
                </div>

                {/* Top 10 Opportunités */}
                <Card>
                    <CardHeader>
                        <div className="flex items-center justify-between">
                            <div>
                                <CardTitle className="flex items-center gap-2">
                                    <Star className="h-5 w-5 text-primary" />
                                    Top 10 Opportunités M&A
                                </CardTitle>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Meilleures cibles d'acquisition par score
                                </p>
                            </div>
                            <a
                                href="/entreprise?view=opportunities"
                                className="flex items-center gap-1 text-sm text-primary hover:underline"
                            >
                                Voir tout
                                <ArrowRight className="h-4 w-4" />
                            </a>
                        </div>
                    </CardHeader>
                    <CardContent>
                        {topOpportunities.length > 0 ? (
                            <div className="space-y-2">
                                {topOpportunities.map((company, index) => (
                                    <div
                                        key={company.id}
                                        className="flex items-center justify-between rounded-lg border bg-card p-3 transition-colors hover:bg-muted/50"
                                    >
                                        <div className="flex flex-1 items-center gap-3">
                                            <div className="flex h-8 w-8 items-center justify-center rounded-full bg-primary/10 text-sm font-bold text-primary">
                                                {index + 1}
                                            </div>
                                            <div className="flex-1">
                                                <a
                                                    href={`/entreprise/${company.siren}`}
                                                    className="font-semibold hover:text-primary hover:underline"
                                                >
                                                    {company.name}
                                                </a>
                                                <div className="mt-1 flex items-center gap-2">
                                                    <span className="text-xs text-muted-foreground">
                                                        {company.naf_code} •{' '}
                                                        {company.city}
                                                    </span>
                                                    {company.effectifs > 0 && (
                                                        <span className="text-xs text-muted-foreground">
                                                            •{' '}
                                                            {company.effectifs}{' '}
                                                            emp.
                                                        </span>
                                                    )}
                                                </div>
                                            </div>
                                        </div>
                                        <div className="flex items-center gap-3">
                                            <div
                                                className={`rounded-full border px-3 py-1 text-xs font-medium ${getLevelBadge(company.opportunity_score?.level ?? 'medium')}`}
                                            >
                                                {company.opportunity_score
                                                    ?.level ?? 'N/A'}
                                            </div>
                                            <div className="text-right">
                                                <div className="text-2xl font-bold">
                                                    {company.opportunity_score
                                                        ?.score ?? '--'}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    /100
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <div className="py-8 text-center text-muted-foreground">
                                <AlertCircle className="mx-auto mb-2 h-12 w-12 opacity-50" />
                                <p>Aucune opportunité trouvée</p>
                            </div>
                        )}
                    </CardContent>
                </Card>

                {/* Scans Récents */}
                {stats?.recent_scans && stats.recent_scans.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <Calendar className="h-5 w-5 text-primary" />
                                Dernières Synchronisations BODACC
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="space-y-3">
                                {stats.recent_scans.slice(0, 5).map((scan) => (
                                    <div
                                        key={scan.id}
                                        className="flex items-center justify-between rounded-lg border bg-card p-3"
                                    >
                                        <div className="flex items-center gap-3">
                                            <div className="flex h-10 w-10 items-center justify-center rounded-full bg-primary/10">
                                                <Calendar className="h-5 w-5 text-primary" />
                                            </div>
                                            <div>
                                                <p className="font-medium">
                                                    Scan du{' '}
                                                    {new Date(
                                                        scan.created_at,
                                                    ).toLocaleDateString(
                                                        'fr-FR',
                                                        {
                                                            day: 'numeric',
                                                            month: 'long',
                                                            year: 'numeric',
                                                        },
                                                    )}
                                                </p>
                                                <p className="text-sm text-muted-foreground">
                                                    {scan.total_siren_detected}{' '}
                                                    SIREN détectés •{' '}
                                                    {
                                                        scan.companies_synchronized
                                                    }{' '}
                                                    entreprises synchronisées
                                                </p>
                                            </div>
                                        </div>
                                        <Badge variant="outline">Terminé</Badge>
                                    </div>
                                ))}
                            </div>
                        </CardContent>
                    </Card>
                )}

                {/* Stats Breakdown */}
                <div className="grid gap-4 md:grid-cols-3">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-sm font-medium text-muted-foreground">
                                Liquidations
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold text-red-600">
                                {stats?.liquidations ?? 0}
                            </div>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Entreprises en liquidation judiciaire
                            </p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-sm font-medium text-muted-foreground">
                                Taux de Qualification
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold text-green-600">
                                {stats?.total_companies && stats?.total_scored
                                    ? (
                                          (stats.total_scored /
                                              stats.total_companies) *
                                          100
                                      ).toFixed(1)
                                    : 0}
                                %
                            </div>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Entreprises avec score calculé
                            </p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-sm font-medium text-muted-foreground">
                                Taux de Valorisation
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold text-blue-600">
                                {stats?.total_scored && stats?.total_valuations
                                    ? (
                                          (stats.total_valuations /
                                              stats.total_scored) *
                                          100
                                      ).toFixed(1)
                                    : 0}
                                %
                            </div>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Opportunités avec valorisation
                            </p>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppSidebarLayout>
    );
}

export default Dashboard;
