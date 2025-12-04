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
import { Building2, Calendar, Loader2, Users, AlertTriangle, TrendingDown, Shield, HelpCircle } from 'lucide-react';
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

function Entreprises() {
    const [companies, setCompanies] = useState([]);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState(null);
    const [pagination, setPagination] = useState({
        currentPage: 1,
        lastPage: 1,
        total: 0,
        perPage: 10,
    });

    const fetchCompanies = async (page = 1) => {
        setLoading(true);
        setError(null);

        try {
            const response = await fetch(`/api/companies?page=${page}`);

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

    useEffect(() => {
        fetchCompanies();
    }, []);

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
                            <div className="flex items-center justify-between">
                                <p className="text-sm text-muted-foreground">
                                    Page {pagination.currentPage} sur{' '}
                                    {pagination.lastPage} ({pagination.total}{' '}
                                    entreprises au total)
                                </p>
                                <div className="flex gap-2">
                                    <button
                                        onClick={() =>
                                            fetchCompanies(
                                                pagination.currentPage - 1,
                                            )
                                        }
                                        disabled={pagination.currentPage === 1}
                                        className="rounded-md border bg-background px-4 py-2 text-sm font-medium hover:bg-accent disabled:pointer-events-none disabled:opacity-50"
                                    >
                                        Précédent
                                    </button>
                                    <button
                                        onClick={() =>
                                            fetchCompanies(
                                                pagination.currentPage + 1,
                                            )
                                        }
                                        disabled={
                                            pagination.currentPage ===
                                            pagination.lastPage
                                        }
                                        className="rounded-md border bg-background px-4 py-2 text-sm font-medium hover:bg-accent disabled:pointer-events-none disabled:opacity-50"
                                    >
                                        Suivant
                                    </button>
                                </div>
                            </div>
                        )}
                    </>
                )}
            </div>
        </AppSidebarLayout>
    );
}

export default Entreprises;
