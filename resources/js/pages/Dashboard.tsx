import { useState } from 'react';
import { useCsrfToken } from '@/hooks/useCsrfToken';
import { Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import CompanySearchWidget from '@/components/dashboard/CompanySearchWidget';
import { getLevelBadgeClass } from '@/lib/utils';
import type { DashboardStats, DashboardOpportunity } from '@/types';
import {
    AlertCircle,
    ArrowRight,
    Building2,
    Calendar,
    CheckCircle,
    AlertTriangle,
    XCircle,
    Euro,
    Star,
    Target,
    TrendingUp,
} from 'lucide-react';

interface DashboardProps {
    stats: DashboardStats;
    topOpportunities: DashboardOpportunity[];
}

const SCAN_STATUS = {
    success: { icon: CheckCircle, label: 'Succès', className: 'text-green-600' },
    partial: { icon: AlertTriangle, label: 'Partiel', className: 'text-yellow-600' },
    failed:  { icon: XCircle,      label: 'Échec',   className: 'text-red-600' },
} as const;

function Dashboard({ stats, topOpportunities }: DashboardProps) {
    const [favorites, setFavorites] = useState<Record<number, boolean>>(
        () => Object.fromEntries(topOpportunities.map(c => [c.id, c.is_favorite]))
    );
    const [favLoading, setFavLoading] = useState<Record<number, boolean>>({});

    const csrf = useCsrfToken;

    const toggleFavorite = async (id: number) => {
        setFavLoading(p => ({ ...p, [id]: true }));
        try {
            const res = await fetch(`/api/opportunites/${id}/favorite`, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf() },
            });
            if (res.ok) {
                const data = await res.json();
                setFavorites(p => ({ ...p, [id]: data.is_favorite }));
            }
        } finally {
            setFavLoading(p => ({ ...p, [id]: false }));
        }
    };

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

                {/* Moteur de recherche */}
                <CompanySearchWidget />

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
                                Référencées dans la plateforme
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
                            <Link
                                href="/entreprise?view=opportunities"
                                className="flex items-center gap-1 text-sm text-primary hover:underline"
                            >
                                Voir tout
                                <ArrowRight className="h-4 w-4" />
                            </Link>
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
                                                <Link
                                                    href={`/entreprise/${company.siren}`}
                                                    className="font-semibold hover:text-primary hover:underline"
                                                >
                                                    {company.name}
                                                </Link>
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
                                        <div className="flex items-center gap-2">
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                onClick={() => toggleFavorite(company.id)}
                                                disabled={favLoading[company.id]}
                                                title={favorites[company.id] ? 'Retirer des favoris' : 'Ajouter aux favoris'}
                                            >
                                                <Star className={`h-4 w-4 ${favorites[company.id] ? 'fill-yellow-400 text-yellow-400' : ''}`} />
                                            </Button>
                                            <div
                                                className={`rounded-full border px-3 py-1 text-xs font-medium ${getLevelBadgeClass(company.opportunity_score?.level ?? 'medium')}`}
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
                                                    {scan.companies_synchronized}{' '}
                                                    entreprises synchronisées
                                                </p>
                                            </div>
                                        </div>
                                        {(() => {
                                            const s = SCAN_STATUS[scan.status] ?? SCAN_STATUS.success;
                                            const Icon = s.icon;
                                            return (
                                                <span className={`flex items-center gap-1 text-xs font-medium ${s.className}`}>
                                                    <Icon className="h-4 w-4" />
                                                    {s.label}
                                                </span>
                                            );
                                        })()}
                                    </div>
                                ))}
                            </div>
                        </CardContent>
                    </Card>
                )}

                {/* Stats Breakdown */}
                <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-sm font-medium text-muted-foreground">
                                Cibles M&A
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold text-primary">
                                {(stats?.total_targets ?? 0).toLocaleString()}
                            </div>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Entreprises en procédure collective
                            </p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-sm font-medium text-muted-foreground">
                                Liquidations
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold text-red-600">
                                {(stats?.liquidations ?? 0).toLocaleString()}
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
                                {stats?.total_targets && stats?.total_scored
                                    ? (
                                          (stats.total_scored /
                                              stats.total_targets) *
                                          100
                                      ).toFixed(1)
                                    : 0}
                                %
                            </div>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Cibles avec score calculé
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
