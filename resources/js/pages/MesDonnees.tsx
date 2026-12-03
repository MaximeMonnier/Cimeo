import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { useCsrfToken } from '@/hooks/useCsrfToken';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { estEstimee, getLevelBadgeClass, NON_ESTIMABLE } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import {
    ArrowRight,
    Clock,
    ExternalLink,
    Heart,
    Loader2,
    MapPin,
    Search,
    Trash2,
    Users,
    X,
} from 'lucide-react';
import { useState } from 'react';

// Types

interface OpportunityScore {
    score: number;
    level: string;
    confidence: string;
}

interface Valuation {
    valuation_median: number | null;
    confidence: string;
}

interface FavoriCompany {
    id: number;
    siren: string;
    name: string;
    city: string | null;
    naf_code: string | null;
    ape_label: string | null;
    health_status: string;
    is_target: boolean;
    effectifs: number | null;
    source: string;
    created_at: string | null;
    favorite_note: string | null;
    is_favorite: boolean;
    opportunity_score: OpportunityScore | null;
    valuation: Valuation | null;
}

interface RecentSearch {
    query: string;
    timestamp: number;
    type: 'siren' | 'name';
}

interface Props {
    favoris: FavoriCompany[];
}

// Helpers

const HEALTH_LABELS: Record<string, string> = {
    liquidation: 'Liquidation',
    judicial_recovery: 'Redressement',
    collective_procedure: 'Sauvegarde',
    in_difficulty: 'En difficulté',
    healthy: 'Saine',
    unknown: 'Inconnu',
};

const HEALTH_COLORS: Record<string, string> = {
    liquidation: 'bg-red-50 text-red-700 border-red-200',
    judicial_recovery: 'bg-orange-50 text-orange-700 border-orange-200',
    collective_procedure: 'bg-yellow-50 text-yellow-700 border-yellow-200',
    in_difficulty: 'bg-amber-50 text-amber-700 border-amber-200',
    healthy: 'bg-green-50 text-green-700 border-green-200',
    unknown: 'bg-gray-50 text-gray-600 border-gray-200',
};

function formatEuros(value: number): string {
    if (value >= 1_000_000) return `${(value / 1_000_000).toFixed(1)}M€`;
    if (value >= 1_000) return `${(value / 1_000).toFixed(0)}k€`;
    return `${value}€`;
}

// Tab: Favoris

function TabFavoris({ favoris }: { favoris: FavoriCompany[] }) {
    const csrfToken = useCsrfToken();
    const [localFavoris, setLocalFavoris] = useState(favoris);
    const [removing, setRemoving] = useState<Record<number, boolean>>({});

    const removeFavorite = async (company: FavoriCompany) => {
        setRemoving((p) => ({ ...p, [company.id]: true }));
        try {
            const res = await fetch(
                `/api/opportunites/${company.id}/favorite`,
                {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken },
                },
            );
            if (res.ok) {
                setLocalFavoris((prev) =>
                    prev.filter((c) => c.id !== company.id),
                );
            }
        } finally {
            setRemoving((p) => ({ ...p, [company.id]: false }));
        }
    };

    if (localFavoris.length === 0) {
        return (
            <div className="flex flex-col items-center justify-center py-16 text-center">
                <Heart className="mb-3 h-12 w-12 text-muted-foreground/30" />
                <p className="font-medium text-muted-foreground">
                    Aucun favori
                </p>
                <p className="mt-1 text-sm text-muted-foreground/70">
                    Marquez des reprises en favori depuis la page Reprise.
                </p>
                <Link
                    href="/opportunites"
                    className="mt-4 flex items-center gap-1 text-sm text-primary hover:underline"
                >
                    Voir les reprises
                    <ArrowRight className="h-4 w-4" />
                </Link>
            </div>
        );
    }

    return (
        <div className="space-y-3">
            <p className="text-sm text-muted-foreground">
                {localFavoris.length} favori{localFavoris.length > 1 ? 's' : ''}
            </p>
            {localFavoris.map((company) => (
                <div
                    key={company.siren}
                    className="rounded-lg border bg-card p-4 transition-colors hover:bg-muted/30"
                >
                    <div className="flex items-start justify-between gap-3">
                        <div className="min-w-0 flex-1">
                            <div className="flex flex-wrap items-center gap-2">
                                <Link
                                    href={`/entreprise/${company.siren}`}
                                    className="font-semibold hover:text-primary hover:underline"
                                >
                                    {company.name}
                                </Link>
                                <Badge
                                    variant="outline"
                                    className={`text-[10px] ${HEALTH_COLORS[company.health_status] ?? HEALTH_COLORS.unknown}`}
                                >
                                    {HEALTH_LABELS[company.health_status] ??
                                        company.health_status}
                                </Badge>
                                <Heart className="h-3.5 w-3.5 fill-red-400 text-red-400" />
                            </div>

                            <div className="mt-1 flex flex-wrap items-center gap-3 text-xs text-muted-foreground">
                                <span className="font-mono">
                                    {company.siren}
                                </span>
                                {company.city && (
                                    <span className="flex items-center gap-1">
                                        <MapPin className="h-3 w-3" />
                                        {company.city}
                                    </span>
                                )}
                                {company.effectifs != null &&
                                    company.effectifs > 0 && (
                                        <span className="flex items-center gap-1">
                                            <Users className="h-3 w-3" />
                                            {company.effectifs} emp.
                                        </span>
                                    )}
                            </div>

                            {company.favorite_note && (
                                <p className="mt-2 rounded-md bg-muted/50 px-3 py-2 text-xs text-muted-foreground italic">
                                    "{company.favorite_note}"
                                </p>
                            )}

                            <div className="mt-2 flex items-center gap-3">
                                {company.opportunity_score ? (
                                    <div className="flex items-center gap-1.5">
                                        <span
                                            className={`rounded-full border px-2 py-0.5 text-[10px] font-medium ${getLevelBadgeClass(company.opportunity_score.level)}`}
                                        >
                                            {company.opportunity_score.level}
                                        </span>
                                        <span className="text-sm font-bold">
                                            {company.opportunity_score.score}
                                            <span className="text-xs font-normal text-muted-foreground">
                                                /100
                                            </span>
                                        </span>
                                    </div>
                                ) : null}
                                {company.valuation && (
                                    <span className="text-xs text-muted-foreground">
                                        {estEstimee(company.valuation)
                                            ? `~${formatEuros(company.valuation.valuation_median)}`
                                            : NON_ESTIMABLE}
                                    </span>
                                )}
                            </div>
                        </div>

                        <div className="flex shrink-0 items-center gap-2">
                            <Link
                                href={`/entreprise/${company.siren}`}
                                className="flex items-center gap-1 rounded-md border px-2.5 py-1.5 text-xs font-medium transition-colors hover:bg-accent"
                            >
                                <ExternalLink className="h-3 w-3" />
                                Voir la fiche
                            </Link>
                            <button
                                onClick={() => removeFavorite(company)}
                                disabled={removing[company.id]}
                                title="Retirer des favoris"
                                className="flex items-center justify-center rounded-md border px-2.5 py-1.5 text-xs text-muted-foreground transition-colors hover:border-red-200 hover:bg-red-50 hover:text-red-600 disabled:opacity-50"
                            >
                                {removing[company.id] ? (
                                    <Loader2 className="h-3 w-3 animate-spin" />
                                ) : (
                                    <Trash2 className="h-3 w-3" />
                                )}
                            </button>
                        </div>
                    </div>
                </div>
            ))}
        </div>
    );
}

// Tab: Recherches récentes

function lireRecherchesRecentes(): RecentSearch[] {
    try {
        const stored = localStorage.getItem('ma_recent_searches');
        if (stored) {
            return (JSON.parse(stored) as RecentSearch[]).slice(0, 20);
        }
    } catch {
        // localStorage indisponible
    }

    return [];
}

function TabRecherches() {
    const [searches, setSearches] = useState<RecentSearch[]>(
        lireRecherchesRecentes,
    );

    const clearAll = () => {
        try {
            localStorage.removeItem('ma_recent_searches');
        } catch {
            // silently fail
        }
        setSearches([]);
    };

    const removeOne = (index: number) => {
        const updated = searches.filter((_, i) => i !== index);
        setSearches(updated);
        try {
            localStorage.setItem('ma_recent_searches', JSON.stringify(updated));
        } catch {
            // silently fail
        }
    };

    if (searches.length === 0) {
        return (
            <div className="flex flex-col items-center justify-center py-16 text-center">
                <Search className="mb-3 h-12 w-12 text-muted-foreground/30" />
                <p className="font-medium text-muted-foreground">
                    Aucune recherche récente
                </p>
                <p className="mt-1 text-sm text-muted-foreground/70">
                    Vos recherches effectuées sur le Dashboard apparaîtront ici.
                </p>
                <Link
                    href="/"
                    className="mt-4 flex items-center gap-1 text-sm text-primary hover:underline"
                >
                    Rechercher une entreprise
                    <ArrowRight className="h-4 w-4" />
                </Link>
            </div>
        );
    }

    return (
        <div className="space-y-3">
            <div className="flex items-center justify-between">
                <p className="text-sm text-muted-foreground">
                    {searches.length} recherche{searches.length > 1 ? 's' : ''}{' '}
                    récente{searches.length > 1 ? 's' : ''}
                </p>
                <button
                    onClick={clearAll}
                    className="text-xs text-muted-foreground transition-colors hover:text-destructive"
                >
                    Tout effacer
                </button>
            </div>

            <div className="divide-y rounded-lg border">
                {searches.map((search, index) => (
                    <div
                        key={index}
                        className="flex items-center gap-3 px-4 py-3 transition-colors hover:bg-muted/30"
                    >
                        <div className="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-muted">
                            {search.type === 'siren' ? (
                                <span className="text-[10px] font-bold text-muted-foreground">
                                    #
                                </span>
                            ) : (
                                <Search className="h-3 w-3 text-muted-foreground" />
                            )}
                        </div>

                        <div className="min-w-0 flex-1">
                            <p className="truncate text-sm font-medium">
                                {search.query}
                            </p>
                            <p className="flex items-center gap-1 text-xs text-muted-foreground">
                                <Clock className="h-3 w-3" />
                                {new Date(search.timestamp).toLocaleDateString(
                                    'fr-FR',
                                    {
                                        day: 'numeric',
                                        month: 'short',
                                        year: 'numeric',
                                        hour: '2-digit',
                                        minute: '2-digit',
                                    },
                                )}
                                {' · '}
                                {search.type === 'siren'
                                    ? 'SIREN/SIRET'
                                    : 'Nom'}
                            </p>
                        </div>

                        <div className="flex shrink-0 items-center gap-1.5">
                            <Link
                                href={`/?q=${encodeURIComponent(search.query)}`}
                                className="flex items-center gap-1 rounded-md border px-2 py-1 text-xs transition-colors hover:bg-accent"
                            >
                                <Search className="h-3 w-3" />
                                Chercher
                            </Link>
                            <button
                                onClick={() => removeOne(index)}
                                className="flex items-center justify-center rounded-md border px-2 py-1 text-xs text-muted-foreground transition-colors hover:border-red-200 hover:bg-red-50 hover:text-red-600"
                            >
                                <X className="h-3 w-3" />
                            </button>
                        </div>
                    </div>
                ))}
            </div>
        </div>
    );
}

// Page principale

type Tab = 'favoris' | 'recherches';

export default function MesDonnees({ favoris }: Props) {
    const [activeTab, setActiveTab] = useState<Tab>('favoris');

    const tabs: {
        id: Tab;
        label: string;
        icon: typeof Heart;
        count?: number;
    }[] = [
        { id: 'favoris', label: 'Favoris', icon: Heart, count: favoris.length },
        { id: 'recherches', label: 'Recherches récentes', icon: Search },
    ];

    return (
        <AppSidebarLayout>
            <div className="space-y-6">
                {/* En-tête */}
                <div>
                    <h1 className="mb-1 text-3xl font-bold">Mes Données</h1>
                    <p className="text-muted-foreground">
                        Favoris et historique de recherches
                    </p>
                </div>

                {/* Onglets */}
                <Card>
                    <CardHeader className="pb-0">
                        <div className="-mx-6 flex gap-1 border-b px-6">
                            {tabs.map((tab) => (
                                <button
                                    key={tab.id}
                                    onClick={() => setActiveTab(tab.id)}
                                    className={`flex items-center gap-2 border-b-2 px-4 py-2.5 text-sm font-medium transition-colors ${
                                        activeTab === tab.id
                                            ? 'border-primary text-primary'
                                            : 'border-transparent text-muted-foreground hover:text-foreground'
                                    }`}
                                >
                                    <tab.icon className="h-4 w-4" />
                                    {tab.label}
                                    {tab.count !== undefined && (
                                        <span
                                            className={`rounded-full px-1.5 py-0.5 text-[10px] font-medium ${
                                                activeTab === tab.id
                                                    ? 'bg-primary/10 text-primary'
                                                    : 'bg-muted text-muted-foreground'
                                            }`}
                                        >
                                            {tab.count}
                                        </span>
                                    )}
                                </button>
                            ))}
                        </div>
                    </CardHeader>

                    <CardContent className="pt-5">
                        {activeTab === 'favoris' && (
                            <TabFavoris favoris={favoris} />
                        )}
                        {activeTab === 'recherches' && <TabRecherches />}
                    </CardContent>
                </Card>
            </div>
        </AppSidebarLayout>
    );
}
