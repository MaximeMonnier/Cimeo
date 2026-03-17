import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { Button } from '@/components/ui/button';
import { CompanyPagination } from '@/components/entreprises/CompanyPagination';
import { CompanyTable } from '@/components/entreprises/CompanyTable';
import { FiltersPanel, type Filters } from '@/components/entreprises/FiltersPanel';
import { FavoriteNoteModal } from '@/components/opportunites/FavoriteNoteModal';
import type { Company } from '@/types';
import { Building2, Download, Filter, Target, X } from 'lucide-react';
import { useState, useEffect, useRef, useMemo } from 'react';
import { router } from '@inertiajs/react';
import { useDebounce } from '@/hooks/use-debounce';
import { usePaginatedFetch } from '@/hooks/use-paginated-fetch';
import { useCsrfToken } from '@/hooks/useCsrfToken';

interface EntreprisesProps {
    sectors?: Array<{ value: string; label: string }>;
    departments?: string[];
}

type ViewMode = 'all' | 'opportunities';

const defaultFilters = (mode: ViewMode): Filters => ({
    score_range: [0, 100],
    level: '',
    sectors: [],
    departments: [],
    effectifs_min: '',
    effectifs_max: '',
    valuation_min: '',
    valuation_max: '',
    has_valuation: false,
    has_financial_data: false,
    favorites_only: false,
    health_status: '',
    procedure_freshness: '',
    sort_by: mode === 'opportunities' ? 'score' : 'name',
    sort_order: mode === 'opportunities' ? 'desc' : 'asc',
});

function Entreprises({ sectors = [], departments = [] }: EntreprisesProps) {
    const [viewMode, setViewMode] = useState<ViewMode>(() => {
        const urlParams = new URLSearchParams(window.location.search);
        return (urlParams.get('view') as ViewMode) || 'all';
    });

    const [filters, setFilters] = useState<Filters>(() => defaultFilters(viewMode));
    const [showFilters, setShowFilters] = useState(true);
    const [searchInput, setSearchInput] = useState('');
    const search = useDebounce(searchInput, 300);
    const [noteTarget, setNoteTarget] = useState<Company | null>(null);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);
    const errorTimeoutRef = useRef<ReturnType<typeof setTimeout> | null>(null);
    const csrf = useCsrfToken;

    const endpoint = viewMode === 'opportunities' ? '/api/opportunites' : '/api/companies';

    const fetchParams = useMemo(() => {
        const p: Record<string, string | number | boolean | string[] | null | undefined> = {
            sort_by: filters.sort_by,
            sort_order: filters.sort_order,
            search: search || undefined,
            'sectors[]': filters.sectors.length > 0 ? filters.sectors : undefined,
            'departments[]': filters.departments.length > 0 ? filters.departments : undefined,
            effectifs_min: filters.effectifs_min || undefined,
            effectifs_max: filters.effectifs_max || undefined,
            health_status: filters.health_status || undefined,
        };

        if (viewMode === 'opportunities') {
            if (filters.score_range[0] > 0) p.score_min = filters.score_range[0];
            if (filters.score_range[1] < 100) p.score_max = filters.score_range[1];
            if (filters.level) p['level[]'] = filters.level;
            if (filters.valuation_min) p.valuation_min = filters.valuation_min;
            if (filters.valuation_max) p.valuation_max = filters.valuation_max;
            if (filters.has_valuation) p.has_valuation = true;
            if (filters.has_financial_data) p.has_financial_data = true;
            if (filters.favorites_only) p.favorites_only = true;
            if (filters.procedure_freshness) p.procedure_freshness = filters.procedure_freshness;
        }

        return p;
    }, [viewMode, filters, search]);

    const { data: pagedData, loading, error, pagination, setPage } = usePaginatedFetch<Company>(
        endpoint,
        fetchParams,
        { perPage: 20 },
    );

    const [companies, setCompanies] = useState<Company[]>([]);
    useEffect(() => {
        setCompanies(pagedData);
    }, [pagedData]);

    const switchViewMode = (mode: ViewMode) => {
        setViewMode(mode);
        router.get(window.location.pathname, { view: mode }, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
        setFilters(defaultFilters(mode));
    };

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

    useEffect(() => {
        return () => {
            if (errorTimeoutRef.current !== null) {
                clearTimeout(errorTimeoutRef.current);
            }
        };
    }, []);

    const toggleFavorite = async (companyId: number) => {
        try {
            const response = await fetch(`/api/opportunites/${companyId}/favorite`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf(),
                },
            });
            const result = await response.json();
            if (result.success) {
                setCompanies((prev) =>
                    prev.map((c) =>
                        c.id === companyId
                            ? { ...c, is_favorite: result.is_favorite, favorite_note: result.favorite_note }
                            : c,
                    ),
                );
            }
        } catch {
            showError('Impossible de modifier le favori. Vérifiez votre connexion.');
        }
    };

    const saveNote = async (companyId: number, note: string) => {
        try {
            const response = await fetch(`/api/opportunites/${companyId}/favorite/note`, {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf(),
                },
                body: JSON.stringify({ notes: note }),
            });
            const result = await response.json();
            if (result.success) {
                setCompanies((prev) =>
                    prev.map((c) =>
                        c.id === companyId ? { ...c, favorite_note: result.favorite_note } : c,
                    ),
                );
            }
        } catch {
            showError('Impossible de sauvegarder la note. Vérifiez votre connexion.');
        }
    };

    const exportCsv = () => {
        const params = new URLSearchParams();
        if (search) params.append('search', search);
        if (viewMode === 'opportunities') {
            if (filters.score_range[0] > 0)
                params.append('score_min', filters.score_range[0].toString());
            if (filters.score_range[1] < 100)
                params.append('score_max', filters.score_range[1].toString());
            if (filters.level) params.append('level[]', filters.level);
            if (filters.favorites_only) params.append('favorites_only', 'true');
            if (filters.has_financial_data) params.append('has_financial_data', 'true');
            if (filters.procedure_freshness) params.append('procedure_freshness', filters.procedure_freshness);
            if (filters.health_status) params.append('health_status', filters.health_status);
        }
        const exportEndpoint =
            viewMode === 'opportunities' ? '/api/opportunites/export' : '/api/companies/export';
        window.location.href = `${exportEndpoint}?${params}`;
    };

    const resetFilters = () => {
        setSearchInput('');
        setFilters(defaultFilters(viewMode));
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
                <div>
                    <div className="mb-4 flex items-center justify-between">
                        <div>
                            <h2 className="text-3xl font-bold">Entreprises</h2>
                            <p className="mt-1 text-muted-foreground">
                                {pagination.total.toLocaleString('fr-FR')} entreprises
                                {viewMode === 'opportunities' && ' avec score M&A'}
                            </p>
                        </div>
                        <div className="flex gap-2">
                            <Button variant="outline" onClick={() => setShowFilters(!showFilters)}>
                                <Filter className="mr-2 h-4 w-4" />
                                {showFilters ? 'Masquer' : 'Afficher'} filtres
                            </Button>
                            <Button onClick={exportCsv}>
                                <Download className="mr-2 h-4 w-4" />
                                Export CSV
                            </Button>
                        </div>
                    </div>

                    {/* Toggle mode */}
                    <div className="inline-flex rounded-lg border bg-muted p-1">
                        <button
                            onClick={() => switchViewMode('all')}
                            className={`inline-flex cursor-pointer items-center gap-2 rounded-md px-4 py-2 text-sm font-medium transition-all ${
                                viewMode === 'all'
                                    ? 'bg-background text-foreground shadow-sm'
                                    : 'text-muted-foreground hover:text-foreground'
                            }`}
                        >
                            <Building2 className="h-4 w-4" />
                            Toutes les entreprises
                        </button>
                        <button
                            onClick={() => switchViewMode('opportunities')}
                            className={`inline-flex cursor-pointer items-center gap-2 rounded-md px-4 py-2 text-sm font-medium transition-all ${
                                viewMode === 'opportunities'
                                    ? 'bg-background text-foreground shadow-sm'
                                    : 'text-muted-foreground hover:text-foreground'
                            }`}
                        >
                            <Target className="h-4 w-4" />
                            Opportunités M&A
                        </button>
                    </div>
                </div>

                {/* Filtres */}
                {showFilters && (
                    <FiltersPanel
                        viewMode={viewMode}
                        filters={filters}
                        setFilters={setFilters}
                        searchInput={searchInput}
                        setSearchInput={setSearchInput}
                        onReset={resetFilters}
                        sectors={sectors}
                        departments={departments}
                    />
                )}

                {/* Erreur fetch liste */}
                {error && (
                    <div className="rounded-md border border-destructive/30 bg-destructive/10 px-4 py-3 text-sm text-destructive">
                        {error}
                    </div>
                )}

                {/* Erreur action favori/note (auto-dismiss 4s) */}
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
            {noteTarget && (
                <FavoriteNoteModal
                    company={noteTarget}
                    onClose={() => setNoteTarget(null)}
                    onSave={saveNote}
                />
            )}
        </AppSidebarLayout>
    );
}

export default Entreprises;
