import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { Button } from '@/components/ui/button';
import { ExportCsvButton } from '@/components/common/ExportCsvButton';
import { CompanyPagination } from '@/components/entreprises/CompanyPagination';
import { CompanyTable } from '@/components/entreprises/CompanyTable';
import { FiltersPanel, type Filters } from '@/components/entreprises/FiltersPanel';
import { OpportunitiesStatsBar } from '@/components/opportunites/OpportunitiesStatsBar';
import { FavoriteNoteModal } from '@/components/opportunites/FavoriteNoteModal';
import type { Company, OpportunityStats } from '@/types';
import { Building2, Filter, Target, X } from 'lucide-react';
import { useState, useEffect, useRef, useMemo } from 'react';
import { useDebounce } from '@/hooks/use-debounce';
import { usePaginatedFetch } from '@/hooks/use-paginated-fetch';
import { useCsrfToken } from '@/hooks/useCsrfToken';
import { cn } from '@/lib/utils';

type ViewMode = 'all' | 'opportunities';

interface EntreprisesProps {
    departments?: string[];
    stats?: OpportunityStats;
    initial_mode?: ViewMode;
}

const defaultFiltersForMode = (mode: ViewMode): Filters => ({
    score_range: [0, 100],
    level: '',
    naf_search: '',
    departments: [],
    effectifs_min: '',
    effectifs_max: '',
    valuation_min: '',
    valuation_max: '',
    has_valuation: false,
    has_financial_data: false,
    has_public_contracts: false,
    plan_cession_only: false,
    favorites_only: false,
    health_status: '',
    procedure_freshness: '',
    sort_by: mode === 'opportunities' ? 'score' : 'name',
    sort_order: mode === 'opportunities' ? 'desc' : 'asc',
});

/** Query string du navigateur — vide côté serveur (garde SSR). */
const urlParams = (): URLSearchParams =>
    new URLSearchParams(typeof window === 'undefined' ? '' : window.location.search);

/** Filtres textuels qu'un lien entrant peut porter — mêmes noms que les paramètres de l'API. */
const HYDRATABLE = ['naf_search', 'level', 'health_status', 'procedure_freshness'] as const;

/**
 * Filtres d'ouverture, hydratés depuis la query string : un lien externe doit pouvoir ouvrir la
 * page DÉJÀ filtrée (« voir les reprises de ce secteur », depuis l'Analyse Sectorielle).
 *
 * ⚠️ Hydratation seulement — la page ne réécrit jamais l'URL ensuite. La query string est donc un
 *    point d'ENTRÉE, pas l'état canonique des filtres comme sur la carte d'accueil.
 * ⚠️ À consommer dans un initialiseur PARESSEUX, jamais dans un `useEffect` : lu après le rendu,
 *    il partirait d'abord une requête avec les filtres par défaut.
 */
function filtersFromUrl(mode: ViewMode): Filters {
    const filters = defaultFiltersForMode(mode);
    const params  = urlParams();

    for (const key of HYDRATABLE) {
        const value = params.get(key);

        if (value) {
            filters[key] = value;
        }
    }

    const departments = params.getAll('departments[]').filter(Boolean);

    if (departments.length > 0) {
        filters.departments = departments;
    }

    return filters;
}

function Entreprises({ departments = [], stats, initial_mode = 'opportunities' }: EntreprisesProps) {
    const [viewMode, setViewMode] = useState<ViewMode>(initial_mode);
    const [filters, setFilters] = useState<Filters>(() => filtersFromUrl(initial_mode));
    const [showFilters, setShowFilters] = useState(true);
    const [searchInput, setSearchInput] = useState(() => urlParams().get('search') ?? '');
    const search = useDebounce(searchInput, 300);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);
    const errorTimeoutRef = useRef<ReturnType<typeof setTimeout> | null>(null);
    const [noteTarget, setNoteTarget] = useState<Company | null>(null);
    const [favoriteOverrides, setFavoriteOverrides] = useState<
        Map<number, { is_favorite: boolean; favorite_note: string | null }>
    >(new Map());
    const csrf = useCsrfToken();

    const endpoint = viewMode === 'all' ? '/api/companies' : '/api/opportunites';

    const fetchParams = useMemo(() => {
        const p: Record<string, string | number | boolean | string[] | null | undefined> = {
            sort_by: filters.sort_by,
            sort_order: filters.sort_order,
            search: search || undefined,
            naf_search: filters.naf_search || undefined,
            'departments[]': filters.departments.length > 0 ? filters.departments : undefined,
            effectifs_min: filters.effectifs_min || undefined,
            effectifs_max: filters.effectifs_max || undefined,
            health_status: filters.health_status || undefined,
        };

        if (viewMode === 'opportunities') {
            if (filters.procedure_freshness) p.procedure_freshness = filters.procedure_freshness;
            if (filters.score_range[0] > 0) p.score_min = filters.score_range[0];
            if (filters.score_range[1] < 100) p.score_max = filters.score_range[1];
            if (filters.level) p['level[]'] = filters.level;
            if (filters.valuation_min) p.valuation_min = filters.valuation_min;
            if (filters.valuation_max) p.valuation_max = filters.valuation_max;
            if (filters.has_valuation) p.has_valuation = true;
            if (filters.has_financial_data) p.has_financial_data = true;
            if (filters.has_public_contracts) p.has_public_contracts = true;
            if (filters.plan_cession_only) p.plan_cession_only = true;
            if (filters.favorites_only) p.favorites_only = true;
        }

        return p;
    }, [filters, search, viewMode]);

    const { data: pagedData, loading, error, pagination, setPage } = usePaginatedFetch<Company>(
        endpoint,
        fetchParams,
        { perPage: 20 },
    );

    // Réinitialiser les overrides locaux au changement de page
    useEffect(() => {
        setFavoriteOverrides(new Map());
    }, [pagination.currentPage]);

    // Fusionner les données paginées avec les mutations optimistes
    const companies = pagedData.map((c) => ({ ...c, ...(favoriteOverrides.get(c.id) ?? {}) }));

    const showError = (msg: string) => {
        if (errorTimeoutRef.current !== null) {
            clearTimeout(errorTimeoutRef.current);
            errorTimeoutRef.current = null;
        }
        setErrorMessage(msg);
        errorTimeoutRef.current = setTimeout(() => {
            setErrorMessage(null);
            errorTimeoutRef.current = null;
        }, 4000);
    };

    const parseJsonResponse = async (response: Response): Promise<unknown> => {
        const body = await response.text();
        if (!body) return null;
        try {
            return JSON.parse(body);
        } catch {
            return null;
        }
    };

    const isRecord = (value: unknown): value is Record<string, unknown> => typeof value === 'object' && value !== null;

    useEffect(() => {
        return () => {
            if (errorTimeoutRef.current !== null) clearTimeout(errorTimeoutRef.current);
        };
    }, []);

    const handleViewModeChange = (mode: ViewMode) => {
        if (mode === viewMode) return;
        setViewMode(mode);
        setFilters(defaultFiltersForMode(mode));
        setSearchInput('');
        setFavoriteOverrides(new Map());
    };

    const toggleFavorite = async (companyId: number) => {
        try {
            const response = await fetch(`/api/opportunites/${companyId}/favorite`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
            });
            const result = await parseJsonResponse(response);
            if (response.status === 419) {
                showError('Votre session a expiré. Rechargez la page puis réessayez.');
                return;
            }
            if (!response.ok || !isRecord(result) || result.success !== true) {
                showError('Impossible de modifier le favori. Vérifiez votre connexion.');
                return;
            }
            const isFavorite = typeof result.is_favorite === 'boolean' ? result.is_favorite : undefined;
            const favoriteNote = typeof result.favorite_note === 'string' || result.favorite_note === null ? result.favorite_note : null;
            if (isFavorite !== undefined) {
                setFavoriteOverrides((prev) => {
                    const next = new Map(prev);
                    next.set(companyId, { is_favorite: isFavorite, favorite_note: favoriteNote });
                    return next;
                });
            }
        } catch {
            showError('Impossible de modifier le favori. Vérifiez votre connexion.');
        }
    };

    const saveNote = async (companyId: number, note: string) => {
        try {
            const response = await fetch(`/api/opportunites/${companyId}/favorite/note`, {
                method: 'PATCH',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                body: JSON.stringify({ notes: note }),
            });
            const result = await parseJsonResponse(response);
            if (response.status === 419) {
                showError('Votre session a expiré. Rechargez la page puis réessayez.');
                return;
            }
            if (!response.ok || !isRecord(result) || result.success !== true) {
                showError('Impossible de sauvegarder la note. Réessayez.');
                return;
            }
            const favoriteNote = typeof result.favorite_note === 'string' || result.favorite_note === null ? result.favorite_note : undefined;
            if (favoriteNote !== undefined) {
                setFavoriteOverrides((prev) => {
                    const next = new Map(prev);
                    const existing = next.get(companyId);
                    next.set(companyId, {
                        is_favorite: existing?.is_favorite ?? pagedData.find((c) => c.id === companyId)?.is_favorite ?? false,
                        favorite_note: favoriteNote,
                    });
                    return next;
                });
            }
        } catch {
            showError('Impossible de sauvegarder la note. Réessayez.');
        }
    };

    const exportUrl = (() => {
        if (viewMode === 'all') {
            const params = new URLSearchParams();
            if (search) params.append('search', search);
            return `/api/companies/export?${params}`;
        } else {
            const params = new URLSearchParams();
            if (search) params.append('search', search);
            if (filters.score_range[0] > 0) params.append('score_min', filters.score_range[0].toString());
            if (filters.score_range[1] < 100) params.append('score_max', filters.score_range[1].toString());
            if (filters.level) params.append('level[]', filters.level);
            if (filters.favorites_only) params.append('favorites_only', 'true');
            if (filters.has_financial_data) params.append('has_financial_data', 'true');
            if (filters.has_public_contracts) params.append('has_public_contracts', 'true');
            if (filters.plan_cession_only) params.append('plan_cession_only', 'true');
            if (filters.procedure_freshness) params.append('procedure_freshness', filters.procedure_freshness);
            if (filters.health_status) params.append('health_status', filters.health_status);
            return `/api/opportunites/export?${params}`;
        }
    })();

    const resetFilters = () => {
        setSearchInput('');
        setFilters(defaultFiltersForMode(viewMode));
    };

    const changePage = (newPage: number) => {
        if (newPage >= 1 && newPage <= pagination.lastPage) {
            setPage(newPage);
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    };

    return (
        <AppSidebarLayout>
            <div className="space-y-6">
                {/* Header */}
                <div className="flex items-start justify-between">
                    <div>
                        <div className="flex items-center gap-2">
                            {viewMode === 'all'
                                ? <Building2 className="h-6 w-6 text-primary" />
                                : <Target className="h-6 w-6 text-primary" />
                            }
                            <h2 className="text-3xl font-bold">
                                {viewMode === 'all' ? 'Entreprises' : 'Reprises'}
                            </h2>
                        </div>
                        <p className="mt-1 text-muted-foreground">
                            {pagination.total.toLocaleString('fr-FR')}{' '}
                            {viewMode === 'all' ? 'entreprises' : 'reprises scorées'}
                        </p>
                    </div>
                    <div className="flex gap-2">
                        <Button variant="outline" onClick={() => setShowFilters(!showFilters)}>
                            <Filter className="mr-2 h-4 w-4" />
                            {showFilters ? 'Masquer' : 'Afficher'} filtres
                        </Button>
                        <ExportCsvButton
                            href={exportUrl}
                            variant="default"
                            size="default"
                        />
                    </div>
                </div>

                {/* Toggle mode */}
                <div className="flex items-center gap-1 rounded-lg border bg-muted/30 p-1 w-fit">
                    <button
                        onClick={() => handleViewModeChange('all')}
                        className={cn(
                            'flex items-center gap-2 rounded-md px-4 py-1.5 text-sm font-medium transition-colors cursor-pointer',
                            viewMode === 'all'
                                ? 'bg-background shadow-sm text-foreground'
                                : 'text-muted-foreground hover:text-foreground',
                        )}
                    >
                        <Building2 className="h-4 w-4" />
                        Toutes les entreprises
                    </button>
                    <button
                        onClick={() => handleViewModeChange('opportunities')}
                        className={cn(
                            'flex items-center gap-2 rounded-md px-4 py-1.5 text-sm font-medium transition-colors cursor-pointer',
                            viewMode === 'opportunities'
                                ? 'bg-background shadow-sm text-foreground'
                                : 'text-muted-foreground hover:text-foreground',
                        )}
                    >
                        <Target className="h-4 w-4" />
                        Reprise
                    </button>
                </div>

                {/* Stats bar (mode reprises uniquement) */}
                {viewMode === 'opportunities' && stats && (
                    <OpportunitiesStatsBar stats={stats} />
                )}

                {/* Filtres */}
                {showFilters && (
                    <FiltersPanel
                        viewMode={viewMode}
                        filters={filters}
                        setFilters={setFilters}
                        searchInput={searchInput}
                        setSearchInput={setSearchInput}
                        onReset={resetFilters}
                        departments={departments}
                    />
                )}

                {/* Erreurs */}
                {error && (
                    <div className="rounded-md border border-destructive/30 bg-destructive/10 px-4 py-3 text-sm text-destructive">
                        {error}
                    </div>
                )}
                {errorMessage && (
                    <div className="flex items-center justify-between rounded-md border border-destructive/30 bg-destructive/10 px-4 py-3 text-sm text-destructive">
                        <span>{errorMessage}</span>
                        <button
                            onClick={() => setErrorMessage(null)}
                            className="ml-4 shrink-0 cursor-pointer rounded p-0.5 hover:bg-destructive/10"
                            aria-label="Fermer"
                        >
                            <X className="h-4 w-4" />
                        </button>
                    </div>
                )}

                {/* Tableau */}
                <CompanyTable
                    viewMode={viewMode}
                    companies={companies}
                    loading={loading}
                    sortBy={filters.sort_by}
                    sortOrder={filters.sort_order}
                    onSortChange={(sortBy, sortOrder) =>
                        setFilters({ ...filters, sort_by: sortBy, sort_order: sortOrder })
                    }
                    onToggleFavorite={toggleFavorite}
                    onEditNote={viewMode === 'opportunities' ? setNoteTarget : undefined}
                />

                {/* Pagination */}
                {pagination.lastPage > 1 && !loading && (
                    <CompanyPagination
                        pagination={pagination}
                        onPageChange={changePage}
                        searchQuery={searchInput}
                    />
                )}
            </div>

            {/* Modal note favori */}
            <FavoriteNoteModal
                company={noteTarget}
                onClose={() => setNoteTarget(null)}
                onSave={saveNote}
            />
        </AppSidebarLayout>
    );
}

export default Entreprises;
