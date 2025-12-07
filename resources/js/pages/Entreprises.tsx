import { Building2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { SearchBar } from '@/components/common/SearchBar';
import { LoadingSpinner } from '@/components/common/LoadingSpinner';
import { FiltersPanel } from '@/components/entreprises/FiltersPanel';
import { CompanyTable } from '@/components/entreprises/CompanyTable';
import { CompanyPagination } from '@/components/entreprises/CompanyPagination';
import type { Company, CompaniesResponse, PaginationData } from '@/types';

interface Filters {
    healthStatus: string;
    isTarget: string;
    hasAnnouncements: string;
}

function Entreprises() {
    const [companies, setCompanies] = useState<Company[]>([]);
    const [loading, setLoading] = useState<boolean>(true);
    const [error, setError] = useState<string | null>(null);
    const [searchQuery, setSearchQuery] = useState<string>('');
    const [debouncedSearch, setDebouncedSearch] = useState<string>('');
    const [filters, setFilters] = useState<Filters>({
        healthStatus: 'all',
        isTarget: 'all',
        hasAnnouncements: 'all',
    });
    const [pagination, setPagination] = useState<PaginationData>({
        currentPage: 1,
        lastPage: 1,
        total: 0,
        perPage: 10,
    });

    // Debounce search query (attendre 500ms après la dernière frappe)
    useEffect(() => {
        const timer = setTimeout(() => {
            setDebouncedSearch(searchQuery);
        }, 500);

        return () => clearTimeout(timer);
    }, [searchQuery]);

    const fetchCompanies = async (
        page: number = 1,
        search: string = '',
        currentFilters: Filters = filters
    ): Promise<void> => {
        setLoading(true);
        setError(null);

        try {
            const url = new URL('/api/companies', window.location.origin);
            url.searchParams.append('page', page.toString());

            if (search) {
                url.searchParams.append('search', search);
            }

            if (
                currentFilters.healthStatus &&
                currentFilters.healthStatus !== 'all'
            ) {
                url.searchParams.append(
                    'health_status',
                    currentFilters.healthStatus
                );
            }
            if (currentFilters.isTarget !== 'all') {
                url.searchParams.append('is_target', currentFilters.isTarget);
            }
            if (currentFilters.hasAnnouncements !== 'all') {
                url.searchParams.append(
                    'has_announcements',
                    currentFilters.hasAnnouncements
                );
            }

            const response = await fetch(url);

            if (!response.ok) {
                throw new Error(
                    'Erreur lors de la récupération des entreprises'
                );
            }

            const data: CompaniesResponse = await response.json();

            setCompanies(data.data || []);
            setPagination({
                currentPage: data.current_page,
                lastPage: data.last_page,
                total: data.total,
                perPage: data.per_page,
            });
        } catch (err) {
            console.error('Erreur:', err);
            setError(
                err instanceof Error
                    ? err.message
                    : 'Une erreur est survenue'
            );
        } finally {
            setLoading(false);
        }
    };

    // Fetch initial + quand la recherche ou les filtres changent
    useEffect(() => {
        fetchCompanies(1, debouncedSearch, filters);
    }, [debouncedSearch, filters]);

    const handleClearSearch = (): void => {
        setSearchQuery('');
        setDebouncedSearch('');
    };

    const handleFilterChange = (key: keyof Filters, value: string): void => {
        setFilters((prev) => ({
            ...prev,
            [key]: value,
        }));
    };

    const handleClearFilters = (): void => {
        setFilters({
            healthStatus: 'all',
            isTarget: 'all',
            hasAnnouncements: 'all',
        });
    };

    const getActiveFiltersCount = (): number => {
        let count = 0;
        if (filters.healthStatus !== 'all') count++;
        if (filters.isTarget !== 'all') count++;
        if (filters.hasAnnouncements !== 'all') count++;
        return count;
    };

    const handleRowClick = (siren: string): void => {
        window.location.href = `/entreprise/${siren}`;
    };

    const handlePageChange = (page: number): void => {
        fetchCompanies(page, debouncedSearch, filters);
    };

    return (
        <AppSidebarLayout>
            <div className="space-y-6">
                {/* Header */}
                <div>
                    <h2 className="text-2xl font-bold">Entreprises</h2>
                    <p className="text-muted-foreground">
                        Liste des entreprises enregistrées dans la base de
                        données
                    </p>
                </div>

                {/* Barre de recherche */}
                <SearchBar
                    value={searchQuery}
                    onChange={setSearchQuery}
                    onClear={handleClearSearch}
                    placeholder="Rechercher par nom, SIREN, activité..."
                    showResultsCount
                    resultsCount={pagination.total}
                />

                {/* Filtres */}
                <FiltersPanel
                    filters={filters}
                    onFilterChange={handleFilterChange}
                    onClearFilters={handleClearFilters}
                    activeFiltersCount={getActiveFiltersCount()}
                />

                {/* Statistiques */}
                <div className="grid gap-4 md:grid-cols-3">
                    <div className="rounded-lg border bg-card p-4 shadow-sm">
                        <div className="flex items-center gap-2">
                            <Building2 className="h-5 w-5 text-primary" />
                            <div>
                                <p className="text-sm font-medium text-muted-foreground">
                                    Total Entreprises
                                </p>
                                <p className="text-2xl font-bold">
                                    {pagination.total}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                {/* Messages d'erreur */}
                {error && (
                    <div className="rounded-lg border border-destructive bg-destructive/10 p-4 text-destructive">
                        <p className="font-medium">{error}</p>
                    </div>
                )}

                {/* Loading state */}
                {loading ? (
                    <LoadingSpinner message="Chargement des entreprises..." />
                ) : (
                    <>
                        {/* Table */}
                        <CompanyTable
                            companies={companies}
                            onRowClick={handleRowClick}
                        />

                        {/* Pagination */}
                        <CompanyPagination
                            pagination={pagination}
                            onPageChange={handlePageChange}
                            searchQuery={searchQuery}
                        />
                    </>
                )}
            </div>
        </AppSidebarLayout>
    );
}

export default Entreprises;
