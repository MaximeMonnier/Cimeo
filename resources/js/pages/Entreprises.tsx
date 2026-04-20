import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { Button } from '@/components/ui/button';
import { CompanyPagination } from '@/components/entreprises/CompanyPagination';
import { CompanyTable } from '@/components/entreprises/CompanyTable';
import { FiltersPanel, type Filters } from '@/components/entreprises/FiltersPanel';
import type { Company } from '@/types';
import { Building2, Download, Filter, X } from 'lucide-react';
import { useState, useEffect, useRef, useMemo } from 'react';
import { useDebounce } from '@/hooks/use-debounce';
import { usePaginatedFetch } from '@/hooks/use-paginated-fetch';
import { useCsrfToken } from '@/hooks/useCsrfToken';

interface EntreprisesProps {
    sectors?: Array<{ value: string; label: string }>;
    departments?: string[];
}

const defaultFilters = (): Filters => ({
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
    sort_by: 'name',
    sort_order: 'asc',
});

function Entreprises({ sectors = [], departments = [] }: EntreprisesProps) {
    const [filters, setFilters] = useState<Filters>(defaultFilters);
    const [showFilters, setShowFilters] = useState(true);
    const [searchInput, setSearchInput] = useState('');
    const search = useDebounce(searchInput, 300);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);
    const errorTimeoutRef = useRef<ReturnType<typeof setTimeout> | null>(null);
    const csrf = useCsrfToken();

    const fetchParams = useMemo(() => ({
        sort_by: filters.sort_by,
        sort_order: filters.sort_order,
        search: search || undefined,
        'sectors[]': filters.sectors.length > 0 ? filters.sectors : undefined,
        'departments[]': filters.departments.length > 0 ? filters.departments : undefined,
        effectifs_min: filters.effectifs_min || undefined,
        effectifs_max: filters.effectifs_max || undefined,
        health_status: filters.health_status || undefined,
    }), [filters, search]);

    const { data: pagedData, loading, error, pagination, setPage } = usePaginatedFetch<Company>(
        '/api/companies',
        fetchParams,
        { perPage: 20 },
    );

    const [companies, setCompanies] = useState<Company[]>([]);
    useEffect(() => {
        setCompanies(pagedData);
    }, [pagedData]);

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
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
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

    const exportCsv = () => {
        const params = new URLSearchParams();
        if (search) params.append('search', search);
        window.location.href = `/api/companies/export?${params}`;
    };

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
                <div className="flex items-center justify-between">
                    <div>
                        <div className="flex items-center gap-2">
                            <Building2 className="h-6 w-6 text-primary" />
                            <h2 className="text-3xl font-bold">Entreprises</h2>
                        </div>
                        <p className="mt-1 text-muted-foreground">
                            {pagination.total.toLocaleString('fr-FR')} entreprises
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

                {/* Filtres */}
                {showFilters && (
                    <FiltersPanel
                        viewMode="all"
                        filters={filters}
                        setFilters={setFilters}
                        searchInput={searchInput}
                        setSearchInput={setSearchInput}
                        onReset={resetFilters}
                        sectors={sectors}
                        departments={departments}
                    />
                )}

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

                <CompanyTable
                    viewMode="all"
                    companies={companies}
                    loading={loading}
                    sortBy={filters.sort_by}
                    sortOrder={filters.sort_order}
                    onSortChange={(sortBy, sortOrder) =>
                        setFilters({ ...filters, sort_by: sortBy, sort_order: sortOrder })
                    }
                    onToggleFavorite={toggleFavorite}
                />

                {pagination.lastPage > 1 && !loading && (
                    <CompanyPagination
                        pagination={pagination}
                        onPageChange={changePage}
                        searchQuery={searchInput}
                    />
                )}
            </div>
        </AppSidebarLayout>
    );
}

export default Entreprises;
