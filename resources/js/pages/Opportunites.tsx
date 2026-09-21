import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { Button } from '@/components/ui/button';
import { ExportCsvButton } from '@/components/common/ExportCsvButton';
import { CompanyPagination } from '@/components/entreprises/CompanyPagination';
import { CompanyTable } from '@/components/entreprises/CompanyTable';
import { FiltersPanel, type Filters } from '@/components/entreprises/FiltersPanel';
import { OpportunitiesStatsBar } from '@/components/opportunites/OpportunitiesStatsBar';
import { FavoriteNoteModal } from '@/components/opportunites/FavoriteNoteModal';
import type { Company, OpportunityStats } from '@/types';
import { Filter, Target } from 'lucide-react';
import { useState, useEffect, useMemo } from 'react';
import { useDebounce } from '@/hooks/use-debounce';
import { usePaginatedFetch } from '@/hooks/use-paginated-fetch';
import { useCsrfToken } from '@/hooks/useCsrfToken';

interface Props {
    departments?: string[];
    stats: OpportunityStats;
}

const defaultFilters = (): Filters => ({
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
    sort_by: 'score',
    sort_order: 'desc',
});

export default function Opportunites({ departments = [], stats }: Props) {
    const [filters, setFilters] = useState<Filters>(defaultFilters);
    const [showFilters, setShowFilters] = useState(true);
    const [searchInput, setSearchInput] = useState('');
    const search = useDebounce(searchInput, 300);
    const [noteTarget, setNoteTarget] = useState<Company | null>(null);
    const csrfToken = useCsrfToken();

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
            procedure_freshness: filters.procedure_freshness || undefined,
        };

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

        return p;
    }, [filters, search]);

    const { data: pagedData, loading, error, pagination, setPage } = usePaginatedFetch<Company>(
        '/api/opportunites',
        fetchParams,
        { perPage: 20 },
    );

    const [favoriteOverrides, setFavoriteOverrides] = useState<
        Map<number, { is_favorite: boolean; favorite_note: string | null }>
    >(new Map());
    const [actionError, setActionError] = useState<string | null>(null);

    // Réinitialiser les overrides locaux quand on change de page
    useEffect(() => {
        setFavoriteOverrides(new Map());
    }, [pagination.currentPage]);

    // Fusionner les données paginées avec les mutations optimistes
    const companies = pagedData.map((c) => ({ ...c, ...(favoriteOverrides.get(c.id) ?? {}) }));

    const showActionError = (msg: string) => {
        setActionError(msg);
        setTimeout(() => setActionError(null), 4000);
    };

    const toggleFavorite = async (companyId: number) => {
        try {
            const response = await fetch(`/api/opportunites/${companyId}/favorite`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
            });
            if (!response.ok) {
                showActionError('Impossible de modifier le favori. Réessayez.');
                return;
            }
            const result = await response.json();
            if (result.success) {
                setFavoriteOverrides((prev) => {
                    const next = new Map(prev);
                    next.set(companyId, {
                        is_favorite: result.is_favorite,
                        favorite_note: result.favorite_note,
                    });
                    return next;
                });
            }
        } catch (err) {
            showActionError('Impossible de modifier le favori. Réessayez.');
        }
    };

    const saveNote = async (companyId: number, note: string) => {
        try {
            const response = await fetch(`/api/opportunites/${companyId}/favorite/note`, {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({ notes: note }),
            });
            if (!response.ok) {
                showActionError('Impossible de sauvegarder la note. Réessayez.');
                return;
            }
            const result = await response.json();
            if (result.success) {
                setFavoriteOverrides((prev) => {
                    const next = new Map(prev);
                    const existing = next.get(companyId);
                    next.set(companyId, {
                        is_favorite:
                            existing?.is_favorite ??
                            pagedData.find((c) => c.id === companyId)?.is_favorite ??
                            false,
                        favorite_note: result.favorite_note,
                    });
                    return next;
                });
            }
        } catch (err) {
            showActionError('Impossible de sauvegarder la note. Réessayez.');
        }
    };

    const exportUrl = (() => {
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
    })();

    const resetFilters = () => {
        setSearchInput('');
        setFilters(defaultFilters());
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
                            <Target className="h-6 w-6 text-primary" />
                            <h2 className="text-3xl font-bold">Reprises</h2>
                        </div>
                        <p className="mt-1 text-muted-foreground">
                            {pagination.total.toLocaleString('fr-FR')} reprises scorées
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

                {/* Stats bar */}
                <OpportunitiesStatsBar stats={stats} />

                {/* Filtres */}
                {showFilters && (
                    <FiltersPanel
                        viewMode="opportunities"
                        filters={filters}
                        setFilters={setFilters}
                        searchInput={searchInput}
                        setSearchInput={setSearchInput}
                        onReset={resetFilters}
                        departments={departments}
                    />
                )}

                {/* Erreur chargement */}
                {error && (
                    <div className="rounded-md border border-destructive/30 bg-destructive/10 px-4 py-3 text-sm text-destructive">
                        {error}
                    </div>
                )}

                {/* Erreur action (favori / note) */}
                {actionError && (
                    <div className="rounded-md border border-destructive/30 bg-destructive/10 px-4 py-3 text-sm text-destructive">
                        {actionError}
                    </div>
                )}

                {/* Tableau */}
                <CompanyTable
                    viewMode="opportunities"
                    companies={companies}
                    loading={loading}
                    sortBy={filters.sort_by}
                    sortOrder={filters.sort_order}
                    onSortChange={(sortBy, sortOrder) =>
                        setFilters({ ...filters, sort_by: sortBy, sort_order: sortOrder })
                    }
                    onToggleFavorite={toggleFavorite}
                    onEditNote={setNoteTarget}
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
