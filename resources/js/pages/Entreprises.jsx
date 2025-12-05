import {
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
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
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { Building2, Calendar, Loader2, Users, AlertTriangle, TrendingDown, Shield, HelpCircle, Search, X } from 'lucide-react';
import { useEffect, useState } from 'react';

const getStatusBadge = (healthStatus, isTarget) => {
    const configs = {
        liquidation: {
            label: 'Liquidation',
            className: 'bg-destructive/10 text-destructive border-destructive/20',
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
        <span className={`inline-flex items-center gap-1 rounded-md border px-2 py-1 text-xs font-medium ${config.className}`}>
            <Icon className="h-3 w-3" />
            {config.label}
        </span>
    );
};

// Fonction pour générer les numéros de page à afficher
const generatePageNumbers = (currentPage, lastPage) => {
    const pages = [];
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
    const [companies, setCompanies] = useState([]);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState(null);
    const [searchQuery, setSearchQuery] = useState('');
    const [debouncedSearch, setDebouncedSearch] = useState('');
    const [pagination, setPagination] = useState({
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

    const fetchCompanies = async (page = 1, search = '') => {
        setLoading(true);
        setError(null);

        try {
            const url = new URL('/api/companies', window.location.origin);
            url.searchParams.append('page', page);
            if (search) {
                url.searchParams.append('search', search);
            }

            const response = await fetch(url);

            if (!response.ok) {
                throw new Error('Erreur lors de la récupération des entreprises');
            }

            const data = await response.json();

            setCompanies(data.data || []);
            setPagination({
                currentPage: data.current_page,
                lastPage: data.last_page,
                total: data.total,
                perPage: data.per_page,
            });
        } catch (err) {
            console.error('Erreur:', err);
            setError(err.message);
        } finally {
            setLoading(false);
        }
    };

    // Fetch initial + quand la recherche change
    useEffect(() => {
        fetchCompanies(1, debouncedSearch);
    }, [debouncedSearch]);

    const handleClearSearch = () => {
        setSearchQuery('');
        setDebouncedSearch('');
    };

    const formatDate = (dateString) => {
        if (!dateString) return '-';
        return new Date(dateString).toLocaleDateString('fr-FR');
    };

    const handleRowClick = (siren) => {
        window.location.href = `/entreprise/${siren}`;
    };

    return (
        <AppSidebarLayout>
            <div className="space-y-6">
                <div>
                    <h2 className="text-2xl font-bold">Entreprises</h2>
                    <p className="text-muted-foreground">
                        Liste des entreprises enregistrées dans la base de données
                    </p>
                </div>

                {/* Barre de recherche */}
                <div className="flex items-center gap-4">
                    <div className="relative flex-1 max-w-md">
                        <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            type="text"
                            placeholder="Rechercher par nom, SIREN, activité..."
                            value={searchQuery}
                            onChange={(e) => setSearchQuery(e.target.value)}
                            className="pl-10 pr-10"
                        />
                        {searchQuery && (
                            <button
                                onClick={handleClearSearch}
                                className="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                            >
                                <X className="h-4 w-4" />
                            </button>
                        )}
                    </div>
                    {searchQuery && (
                        <p className="text-sm text-muted-foreground">
                            {pagination.total} résultat{pagination.total > 1 ? 's' : ''} trouvé{pagination.total > 1 ? 's' : ''}
                        </p>
                    )}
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
                                                    handleRowClick(company.siren)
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
                                                    {getStatusBadge(company.health_status, company.is_target)}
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
                                                        {company.annonces?.length ||
                                                            0}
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
                                    Affichage de la page {pagination.currentPage} sur{' '}
                                    {pagination.lastPage} ({pagination.total}{' '}
                                    {searchQuery ? 'résultat' : 'entreprise'}{pagination.total > 1 ? 's' : ''} au total)
                                </p>

                                <Pagination>
                                    <PaginationContent>
                                        <PaginationItem>
                                            <PaginationPrevious
                                                onClick={(e) => {
                                                    e.preventDefault();
                                                    if (pagination.currentPage > 1) {
                                                        fetchCompanies(
                                                            pagination.currentPage - 1,
                                                            debouncedSearch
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
                                            pagination.lastPage
                                        ).map((page, index) => {
                                            if (page === 'ellipsis-start' || page === 'ellipsis-end') {
                                                return (
                                                    <PaginationItem key={`ellipsis-${index}`}>
                                                        <PaginationEllipsis />
                                                    </PaginationItem>
                                                );
                                            }

                                            return (
                                                <PaginationItem key={page}>
                                                    <PaginationLink
                                                        onClick={(e) => {
                                                            e.preventDefault();
                                                            fetchCompanies(page, debouncedSearch);
                                                        }}
                                                        isActive={pagination.currentPage === page}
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
                                                    if (pagination.currentPage < pagination.lastPage) {
                                                        fetchCompanies(
                                                            pagination.currentPage + 1,
                                                            debouncedSearch
                                                        );
                                                    }
                                                }}
                                                className={
                                                    pagination.currentPage === pagination.lastPage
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
