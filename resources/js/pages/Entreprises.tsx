import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import {
    Pagination,
    PaginationContent,
    PaginationEllipsis,
    PaginationItem,
    PaginationLink,
    PaginationNext,
    PaginationPrevious,
} from '@/components/ui/pagination';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import {
    AlertTriangle,
    Building2,
    Calendar,
    Filter,
    HelpCircle,
    Loader2,
    Search,
    Shield,
    TrendingDown,
    Users,
    X,
} from 'lucide-react';
import { useEffect, useState } from 'react';

// Types
type HealthStatus =
    | 'liquidation'
    | 'judicial_recovery'
    | 'collective_procedure'
    | 'in_difficulty'
    | 'healthy'
    | 'unknown';

interface Company {
    id: number;
    siren: string;
    name: string;
    activity: string | null;
    category: string | null;
    effectifs: number;
    creation_date: string | null;
    address: string | null;
    status: string | null;
    ape_label: string | null;
    health_status: HealthStatus;
    is_target: boolean;
    annonces?: Array<{
        id: number;
        title: string | null;
        content: string | null;
        date: string | null;
    }>;
}

interface Filters {
    healthStatus: string;
    isTarget: string;
    hasAnnouncements: string;
}

interface PaginationState {
    currentPage: number;
    lastPage: number;
    total: number;
    perPage: number;
}

interface CompaniesResponse {
    data: Company[];
    current_page: number;
    last_page: number;
    total: number;
    per_page: number;
}

interface StatusConfig {
    label: string;
    className: string;
    icon: React.ComponentType<{ className?: string }>;
}

const getStatusBadge = (healthStatus: HealthStatus, isTarget: boolean): JSX.Element => {
    const configs: Record<HealthStatus, StatusConfig> = {
        liquidation: {
            label: 'Liquidation',
            className:
                'bg-destructive/10 text-destructive border-destructive/20',
            icon: TrendingDown,
        },
        judicial_recovery: {
            label: 'Redressement',
            className: 'bg-orange-500/10 text-orange-500 border-orange-500/20',
            icon: AlertTriangle,
        },
        collective_procedure: {
            label: 'Procédure collective',
            className: 'bg-yellow-500/10 text-yellow-500 border-yellow-500/20',
            icon: AlertTriangle,
        },
        in_difficulty: {
            label: 'En difficulté',
            className: 'bg-yellow-500/10 text-yellow-500 border-yellow-500/20',
            icon: AlertTriangle,
        },
        healthy: {
            label: 'Saine',
            className: 'bg-green-500/10 text-green-500 border-green-500/20',
            icon: Shield,
        },
        unknown: {
            label: 'Inconnu',
            className: 'bg-gray-500/10 text-gray-500 border-gray-500/20',
            icon: HelpCircle,
        },
    };

    const config = configs[healthStatus] || configs.unknown;
    const Icon = config.icon;

    return (
        <span
            className={`inline-flex items-center gap-1 rounded-md border px-2 py-1 text-xs font-medium ${config.className}`}
        >
            <Icon className="h-3 w-3" />
            {config.label}
        </span>
    );
};

// Fonction pour générer les numéros de page à afficher
const generatePageNumbers = (currentPage: number, lastPage: number): Array<number | string> => {
    const pages: Array<number | string> = [];
    const delta = 2; // Nombre de pages à afficher autour de la page courante

    // Toujours afficher la première page
    pages.push(1);

    // Calculer les pages à afficher autour de la page courante
    let start = Math.max(2, currentPage - delta);
    let end = Math.min(lastPage - 1, currentPage + delta);

    // Ajuster si on est près du début
    if (currentPage <= delta + 2) {
        end = Math.min(lastPage - 1, delta * 2 + 2);
    }

    // Ajuster si on est près de la fin
    if (currentPage >= lastPage - delta - 1) {
        start = Math.max(2, lastPage - delta * 2 - 1);
    }

    // Ajouter ellipse après la première page si nécessaire
    if (start > 2) {
        pages.push('ellipsis-start');
    }

    // Ajouter les pages du milieu
    for (let i = start; i <= end; i++) {
        pages.push(i);
    }

    // Ajouter ellipse avant la dernière page si nécessaire
    if (end < lastPage - 1) {
        pages.push('ellipsis-end');
    }

    // Toujours afficher la dernière page si elle existe et est différente de la première
    if (lastPage > 1) {
        pages.push(lastPage);
    }

    return pages;
};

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
    const [pagination, setPagination] = useState<PaginationState>({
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
        currentFilters: Filters = filters,
    ): Promise<void> => {
        setLoading(true);
        setError(null);

        try {
            const url = new URL('/api/companies', window.location.origin);
            url.searchParams.append('page', page.toString());

            if (search) {
                url.searchParams.append('search', search);
            }

            // Ajouter les filtres à l'URL
            if (
                currentFilters.healthStatus &&
                currentFilters.healthStatus !== 'all'
            ) {
                url.searchParams.append(
                    'health_status',
                    currentFilters.healthStatus,
                );
            }
            if (currentFilters.isTarget !== 'all') {
                url.searchParams.append('is_target', currentFilters.isTarget);
            }

            if (currentFilters.hasAnnouncements !== 'all') {
                url.searchParams.append(
                    'has_announcements',
                    currentFilters.hasAnnouncements,
                );
            }

            const response = await fetch(url);

            if (!response.ok) {
                throw new Error(
                    'Erreur lors de la récupération des entreprises',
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
            setError(err instanceof Error ? err.message : 'Une erreur est survenue');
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

    const formatDate = (dateString: string | null): string => {
        if (!dateString) return '-';
        return new Date(dateString).toLocaleDateString('fr-FR');
    };

    const handleRowClick = (siren: string): void => {
        window.location.href = `/entreprise/${siren}`;
    };

    return (
        <AppSidebarLayout>
            <div className="space-y-6">
                <div>
                    <h2 className="text-2xl font-bold">Entreprises</h2>
                    <p className="text-muted-foreground">
                        Liste des entreprises enregistrées dans la base de
                        données
                    </p>
                </div>

                {/* Barre de recherche */}
                <div className="flex items-center gap-4">
                    <div className="relative max-w-md flex-1">
                        <Search className="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            type="text"
                            placeholder="Rechercher par nom, SIREN, activité..."
                            value={searchQuery}
                            onChange={(e) => setSearchQuery(e.target.value)}
                            className="pr-10 pl-10"
                        />
                        {searchQuery && (
                            <button
                                onClick={handleClearSearch}
                                className="absolute top-1/2 right-3 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                            >
                                <X className="h-4 w-4" />
                            </button>
                        )}
                    </div>
                    {searchQuery && (
                        <p className="text-sm text-muted-foreground">
                            {pagination.total} résultat
                            {pagination.total > 1 ? 's' : ''} trouvé
                            {pagination.total > 1 ? 's' : ''}
                        </p>
                    )}
                </div>

                {/* Filtres */}
                <div className="rounded-lg border bg-card p-4 shadow-sm">
                    <div className="mb-4 flex items-center justify-between">
                        <div className="flex items-center gap-2">
                            <Filter className="h-4 w-4 text-muted-foreground" />
                            <h3 className="font-semibold">Filtres</h3>
                            {getActiveFiltersCount() > 0 && (
                                <Badge variant="secondary">
                                    {getActiveFiltersCount()}
                                </Badge>
                            )}
                        </div>
                        {getActiveFiltersCount() > 0 && (
                            <button
                                onClick={handleClearFilters}
                                className="text-sm text-muted-foreground hover:text-foreground"
                            >
                                Réinitialiser
                            </button>
                        )}
                    </div>

                    <div className="grid gap-4 md:grid-cols-3">
                        {/* Filtre par statut de santé */}
                        <div className="space-y-2">
                            <label className="text-sm font-medium">
                                Statut de santé
                            </label>
                            <Select
                                value={filters.healthStatus}
                                onValueChange={(value) =>
                                    handleFilterChange('healthStatus', value)
                                }
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Tous les statuts" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        Tous les statuts
                                    </SelectItem>
                                    <SelectItem value="liquidation">
                                        <div className="flex items-center gap-2">
                                            <TrendingDown className="h-3 w-3 text-destructive" />
                                            Liquidation
                                        </div>
                                    </SelectItem>
                                    <SelectItem value="judicial_recovery">
                                        <div className="flex items-center gap-2">
                                            <AlertTriangle className="h-3 w-3 text-orange-500" />
                                            Redressement judiciaire
                                        </div>
                                    </SelectItem>
                                    <SelectItem value="collective_procedure">
                                        <div className="flex items-center gap-2">
                                            <AlertTriangle className="h-3 w-3 text-yellow-500" />
                                            Procédure collective
                                        </div>
                                    </SelectItem>
                                    <SelectItem value="in_difficulty">
                                        <div className="flex items-center gap-2">
                                            <AlertTriangle className="h-3 w-3 text-yellow-500" />
                                            En difficulté
                                        </div>
                                    </SelectItem>
                                    <SelectItem value="healthy">
                                        <div className="flex items-center gap-2">
                                            <Shield className="h-3 w-3 text-green-500" />
                                            Saine
                                        </div>
                                    </SelectItem>
                                    <SelectItem value="unknown">
                                        <div className="flex items-center gap-2">
                                            <HelpCircle className="h-3 w-3 text-gray-500" />
                                            Inconnu
                                        </div>
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        {/* Filtre par cible */}
                        <div className="space-y-2">
                            <label className="text-sm font-medium">
                                Type d'entreprise
                            </label>
                            <Select
                                value={filters.isTarget}
                                onValueChange={(value) =>
                                    handleFilterChange('isTarget', value)
                                }
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Toutes" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Toutes</SelectItem>
                                    <SelectItem value="true">
                                        Cibles identifiées
                                    </SelectItem>
                                    <SelectItem value="false">
                                        Non-cibles
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        {/* Filtre par annonces */}
                        <div className="space-y-2">
                            <label className="text-sm font-medium">
                                Annonces BODACC
                            </label>
                            <Select
                                value={filters.hasAnnouncements}
                                onValueChange={(value) =>
                                    handleFilterChange(
                                        'hasAnnouncements',
                                        value,
                                    )
                                }
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Toutes" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Toutes</SelectItem>
                                    <SelectItem value="true">
                                        Avec annonces
                                    </SelectItem>
                                    <SelectItem value="false">
                                        Sans annonces
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                </div>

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
                    <div className="flex items-center justify-center py-8">
                        <Loader2 className="h-8 w-8 animate-spin text-primary" />
                    </div>
                ) : (
                    <>
                        {/* Table */}
                        <div className="rounded-lg border bg-card shadow-sm">
                            <Table>
                                <TableCaption>
                                    Liste des entreprises enregistrées
                                </TableCaption>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>SIREN</TableHead>
                                        <TableHead>Nom</TableHead>
                                        <TableHead>Statut</TableHead>
                                        <TableHead>Activité</TableHead>
                                        <TableHead className="text-right">
                                            Effectifs
                                        </TableHead>
                                        <TableHead>Date création</TableHead>
                                        <TableHead className="text-right">
                                            Annonces
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {companies.length === 0 ? (
                                        <TableRow>
                                            <TableCell
                                                colSpan={7}
                                                className="text-center text-muted-foreground"
                                            >
                                                Aucune entreprise trouvée
                                            </TableCell>
                                        </TableRow>
                                    ) : (
                                        companies.map((company) => (
                                            <TableRow
                                                key={company.id}
                                                onClick={() =>
                                                    handleRowClick(
                                                        company.siren,
                                                    )
                                                }
                                                className="cursor-pointer transition-colors hover:bg-muted/50"
                                            >
                                                <TableCell className="font-mono text-sm">
                                                    {company.siren}
                                                </TableCell>
                                                <TableCell className="font-medium">
                                                    {company.name}
                                                </TableCell>
                                                <TableCell>
                                                    {getStatusBadge(
                                                        company.health_status,
                                                        company.is_target,
                                                    )}
                                                </TableCell>
                                                <TableCell>
                                                    <div className="max-w-xs truncate">
                                                        {company.activity ||
                                                            company.ape_label ||
                                                            '-'}
                                                    </div>
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    <div className="inline-flex items-center gap-1">
                                                        <Users className="h-3 w-3" />
                                                        {company.effectifs || 0}
                                                    </div>
                                                </TableCell>
                                                <TableCell>
                                                    <div className="inline-flex items-center gap-1 text-sm">
                                                        <Calendar className="h-3 w-3" />
                                                        {formatDate(
                                                            company.creation_date,
                                                        )}
                                                    </div>
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    <span className="inline-flex items-center rounded-full bg-primary/10 px-2 py-1 text-xs font-medium text-primary">
                                                        {company.annonces
                                                            ?.length || 0}
                                                    </span>
                                                </TableCell>
                                            </TableRow>
                                        ))
                                    )}
                                </TableBody>
                            </Table>
                        </div>

                        {/* Pagination */}
                        {pagination.lastPage > 1 && (
                            <div className="flex flex-col items-center gap-4 sm:flex-row sm:justify-between">
                                <p className="text-sm text-muted-foreground">
                                    Affichage de la page{' '}
                                    {pagination.currentPage} sur{' '}
                                    {pagination.lastPage} ({pagination.total}{' '}
                                    {searchQuery ? 'résultat' : 'entreprise'}
                                    {pagination.total > 1 ? 's' : ''} au total)
                                </p>

                                <Pagination>
                                    <PaginationContent>
                                        <PaginationItem>
                                            <PaginationPrevious
                                                onClick={(e) => {
                                                    e.preventDefault();
                                                    if (
                                                        pagination.currentPage >
                                                        1
                                                    ) {
                                                        fetchCompanies(
                                                            pagination.currentPage -
                                                                1,
                                                            debouncedSearch,
                                                            filters,
                                                        );
                                                    }
                                                }}
                                                className={
                                                    pagination.currentPage === 1
                                                        ? 'pointer-events-none opacity-50'
                                                        : 'cursor-pointer'
                                                }
                                            />
                                        </PaginationItem>

                                        {generatePageNumbers(
                                            pagination.currentPage,
                                            pagination.lastPage,
                                        ).map((page, index) => {
                                            if (
                                                page === 'ellipsis-start' ||
                                                page === 'ellipsis-end'
                                            ) {
                                                return (
                                                    <PaginationItem
                                                        key={`ellipsis-${index}`}
                                                    >
                                                        <PaginationEllipsis />
                                                    </PaginationItem>
                                                );
                                            }

                                            return (
                                                <PaginationItem key={page}>
                                                    <PaginationLink
                                                        onClick={(e) => {
                                                            e.preventDefault();
                                                            fetchCompanies(
                                                                page as number,
                                                                debouncedSearch,
                                                                filters,
                                                            );
                                                        }}
                                                        isActive={
                                                            pagination.currentPage ===
                                                            page
                                                        }
                                                        className="cursor-pointer"
                                                    >
                                                        {page}
                                                    </PaginationLink>
                                                </PaginationItem>
                                            );
                                        })}

                                        <PaginationItem>
                                            <PaginationNext
                                                onClick={(e) => {
                                                    e.preventDefault();
                                                    if (
                                                        pagination.currentPage <
                                                        pagination.lastPage
                                                    ) {
                                                        fetchCompanies(
                                                            pagination.currentPage +
                                                                1,
                                                            debouncedSearch,
                                                            filters,
                                                        );
                                                    }
                                                }}
                                                className={
                                                    pagination.currentPage ===
                                                    pagination.lastPage
                                                        ? 'pointer-events-none opacity-50'
                                                        : 'cursor-pointer'
                                                }
                                            />
                                        </PaginationItem>
                                    </PaginationContent>
                                </Pagination>
                            </div>
                        )}
                    </>
                )}
            </div>
        </AppSidebarLayout>
    );
}

export default Entreprises;
