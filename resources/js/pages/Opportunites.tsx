import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Search,
    Download,
    Star,
    ArrowUpDown,
    ChevronLeft,
    ChevronRight,
    Filter,
    X,
} from 'lucide-react';
import { useState, useEffect } from 'react';
import type { OpportunityScore } from '@/types';

interface OpportunitesProps {
    sectors: Array<{ value: string; label: string }>;
    departments: string[];
}

interface Company {
    id: number;
    siren: string;
    name: string;
    city: string;
    postal_code: string;
    naf_code: string;
    ape_label: string;
    effectifs: number;
    health_status: string;
    opportunity_score: OpportunityScore;
    is_favorite: boolean;
}

interface PaginatedResponse {
    data: Company[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
}

function Opportunites({ sectors, departments }: OpportunitesProps) {
    const [companies, setCompanies] = useState<Company[]>([]);
    const [loading, setLoading] = useState(true);
    const [pagination, setPagination] = useState({
        currentPage: 1,
        lastPage: 1,
        total: 0,
        perPage: 20,
    });

    // Filtres
    const [filters, setFilters] = useState({
        search: '',
        score_min: '',
        score_max: '',
        level: [] as string[],
        sectors: [] as string[],
        departments: [] as string[],
        effectifs_min: '',
        effectifs_max: '',
        health_status: [] as string[],
        favorites_only: false,
        sort_by: 'score',
        sort_order: 'desc',
    });

    const [showFilters, setShowFilters] = useState(true);

    const fetchOpportunities = async (page = 1) => {
        setLoading(true);
        try {
            const params = new URLSearchParams({
                page: page.toString(),
                per_page: pagination.perPage.toString(),
                ...Object.entries(filters).reduce((acc, [key, value]) => {
                    if (Array.isArray(value) && value.length > 0) {
                        value.forEach((v) => acc.append(key + '[]', v));
                    } else if (value !== '' && value !== false) {
                        acc.append(key, value.toString());
                    }
                    return acc;
                }, new URLSearchParams()),
            });

            const response = await fetch(`/api/opportunites?${params}`);
            const data: PaginatedResponse = await response.json();

            setCompanies(data.data);
            setPagination({
                currentPage: data.current_page,
                lastPage: data.last_page,
                total: data.total,
                perPage: data.per_page,
            });
        } catch (error) {
            console.error('Erreur lors du chargement:', error);
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        fetchOpportunities(1);
    }, [filters]);

    const toggleFavorite = async (companyId: number) => {
        try {
            const csrfToken = document
                .querySelector('meta[name="csrf-token"]')
                ?.getAttribute('content');

            const response = await fetch(
                `/api/opportunites/${companyId}/favorite`,
                {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken || '',
                    },
                }
            );

            const result = await response.json();

            if (result.success) {
                setCompanies(
                    companies.map((c) =>
                        c.id === companyId
                            ? { ...c, is_favorite: result.is_favorite }
                            : c
                    )
                );
            }
        } catch (error) {
            console.error('Erreur toggle favori:', error);
        }
    };

    const exportCsv = () => {
        const params = new URLSearchParams({
            ...Object.entries(filters).reduce((acc, [key, value]) => {
                if (Array.isArray(value) && value.length > 0) {
                    value.forEach((v) => acc.append(key + '[]', v));
                } else if (value !== '' && value !== false) {
                    acc.append(key, value.toString());
                }
                return acc;
            }, new URLSearchParams()),
        });

        window.location.href = `/api/opportunites/export?${params}`;
    };

    const getLevelBadge = (level: string) => {
        const colors = {
            excellent: 'bg-green-100 text-green-800 border-green-200',
            good: 'bg-blue-100 text-blue-800 border-blue-200',
            medium: 'bg-yellow-100 text-yellow-800 border-yellow-200',
            low: 'bg-red-100 text-red-800 border-red-200',
        };
        return colors[level as keyof typeof colors] || colors.medium;
    };

    const resetFilters = () => {
        setFilters({
            search: '',
            score_min: '',
            score_max: '',
            level: [],
            sectors: [],
            departments: [],
            effectifs_min: '',
            effectifs_max: '',
            health_status: [],
            favorites_only: false,
            sort_by: 'score',
            sort_order: 'desc',
        });
    };

    return (
        <AppSidebarLayout>
            <div className="space-y-6">
                {/* Header */}
                <div className="flex items-center justify-between">
                    <div>
                        <h2 className="text-3xl font-bold">
                            Opportunités M&A
                        </h2>
                        <p className="text-muted-foreground mt-1">
                            {pagination.total.toLocaleString()} entreprises
                            scorées
                        </p>
                    </div>
                    <div className="flex gap-2">
                        <Button
                            variant="outline"
                            onClick={() => setShowFilters(!showFilters)}
                        >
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
                    <Card>
                        <CardHeader>
                            <div className="flex items-center justify-between">
                                <CardTitle>Filtres</CardTitle>
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={resetFilters}
                                >
                                    <X className="mr-2 h-4 w-4" />
                                    Réinitialiser
                                </Button>
                            </div>
                        </CardHeader>
                        <CardContent>
                            <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                                {/* Recherche */}
                                <div className="lg:col-span-3">
                                    <label className="text-sm font-medium">
                                        Recherche
                                    </label>
                                    <div className="relative mt-1">
                                        <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                                        <Input
                                            placeholder="Nom, SIREN, ville..."
                                            value={filters.search}
                                            onChange={(e) =>
                                                setFilters({
                                                    ...filters,
                                                    search: e.target.value,
                                                })
                                            }
                                            className="pl-10"
                                        />
                                    </div>
                                </div>

                                {/* Score min/max */}
                                <div>
                                    <label className="text-sm font-medium">
                                        Score minimum
                                    </label>
                                    <Input
                                        type="number"
                                        placeholder="0"
                                        min="0"
                                        max="100"
                                        value={filters.score_min}
                                        onChange={(e) =>
                                            setFilters({
                                                ...filters,
                                                score_min: e.target.value,
                                            })
                                        }
                                        className="mt-1"
                                    />
                                </div>

                                <div>
                                    <label className="text-sm font-medium">
                                        Score maximum
                                    </label>
                                    <Input
                                        type="number"
                                        placeholder="100"
                                        min="0"
                                        max="100"
                                        value={filters.score_max}
                                        onChange={(e) =>
                                            setFilters({
                                                ...filters,
                                                score_max: e.target.value,
                                            })
                                        }
                                        className="mt-1"
                                    />
                                </div>

                                {/* Favoris uniquement */}
                                <div className="flex items-end">
                                    <label className="flex items-center gap-2 cursor-pointer">
                                        <input
                                            type="checkbox"
                                            checked={filters.favorites_only}
                                            onChange={(e) =>
                                                setFilters({
                                                    ...filters,
                                                    favorites_only:
                                                        e.target.checked,
                                                })
                                            }
                                            className="h-4 w-4"
                                        />
                                        <span className="text-sm font-medium">
                                            Favoris uniquement
                                        </span>
                                    </label>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {/* Tableau */}
                <Card>
                    <CardContent className="p-0">
                        <div className="overflow-x-auto">
                            <table className="w-full">
                                <thead className="border-b bg-muted/50">
                                    <tr>
                                        <th className="p-3 text-left text-sm font-medium">
                                            <button
                                                onClick={() =>
                                                    setFilters({
                                                        ...filters,
                                                        sort_by: 'score',
                                                        sort_order:
                                                            filters.sort_order ===
                                                            'desc'
                                                                ? 'asc'
                                                                : 'desc',
                                                    })
                                                }
                                                className="flex items-center gap-1 hover:text-primary"
                                            >
                                                Score
                                                <ArrowUpDown className="h-3 w-3" />
                                            </button>
                                        </th>
                                        <th className="p-3 text-left text-sm font-medium">
                                            <button
                                                onClick={() =>
                                                    setFilters({
                                                        ...filters,
                                                        sort_by: 'name',
                                                        sort_order:
                                                            filters.sort_order ===
                                                            'desc'
                                                                ? 'asc'
                                                                : 'desc',
                                                    })
                                                }
                                                className="flex items-center gap-1 hover:text-primary"
                                            >
                                                Entreprise
                                                <ArrowUpDown className="h-3 w-3" />
                                            </button>
                                        </th>
                                        <th className="p-3 text-left text-sm font-medium">
                                            Secteur
                                        </th>
                                        <th className="p-3 text-left text-sm font-medium">
                                            <button
                                                onClick={() =>
                                                    setFilters({
                                                        ...filters,
                                                        sort_by: 'city',
                                                        sort_order:
                                                            filters.sort_order ===
                                                            'desc'
                                                                ? 'asc'
                                                                : 'desc',
                                                    })
                                                }
                                                className="flex items-center gap-1 hover:text-primary"
                                            >
                                                Localisation
                                                <ArrowUpDown className="h-3 w-3" />
                                            </button>
                                        </th>
                                        <th className="p-3 text-left text-sm font-medium">
                                            <button
                                                onClick={() =>
                                                    setFilters({
                                                        ...filters,
                                                        sort_by: 'effectifs',
                                                        sort_order:
                                                            filters.sort_order ===
                                                            'desc'
                                                                ? 'asc'
                                                                : 'desc',
                                                    })
                                                }
                                                className="flex items-center gap-1 hover:text-primary"
                                            >
                                                Effectifs
                                                <ArrowUpDown className="h-3 w-3" />
                                            </button>
                                        </th>
                                        <th className="p-3 text-left text-sm font-medium">
                                            Actions
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {loading ? (
                                        <tr>
                                            <td
                                                colSpan={6}
                                                className="p-8 text-center text-muted-foreground"
                                            >
                                                Chargement...
                                            </td>
                                        </tr>
                                    ) : companies.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={6}
                                                className="p-8 text-center text-muted-foreground"
                                            >
                                                Aucune opportunité trouvée
                                            </td>
                                        </tr>
                                    ) : (
                                        companies.map((company) => (
                                            <tr
                                                key={company.id}
                                                className="border-b transition-colors hover:bg-muted/50"
                                            >
                                                <td className="p-3">
                                                    <div className="flex items-center gap-2">
                                                        <div className="text-2xl font-bold">
                                                            {
                                                                company
                                                                    .opportunity_score
                                                                    .score
                                                            }
                                                        </div>
                                                        <div>
                                                            <div
                                                                className={`rounded-full border px-2 py-0.5 text-xs font-medium ${getLevelBadge(company.opportunity_score.level)}`}
                                                            >
                                                                {
                                                                    company
                                                                        .opportunity_score
                                                                        .level
                                                                }
                                                            </div>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td className="p-3">
                                                    <div>
                                                        <a
                                                            href={`/entreprise/${company.siren}`}
                                                            className="font-semibold hover:text-primary hover:underline"
                                                        >
                                                            {company.name}
                                                        </a>
                                                        <div className="text-xs text-muted-foreground">
                                                            SIREN:{' '}
                                                            {company.siren}
                                                        </div>
                                                    </div>
                                                </td>
                                                <td className="p-3">
                                                    <div className="text-sm">
                                                        {company.naf_code}
                                                    </div>
                                                    <div className="text-xs text-muted-foreground">
                                                        {company.ape_label &&
                                                            company.ape_label.substring(
                                                                0,
                                                                30
                                                            )}
                                                        {company.ape_label &&
                                                        company.ape_label
                                                            .length > 30
                                                            ? '...'
                                                            : ''}
                                                    </div>
                                                </td>
                                                <td className="p-3">
                                                    <div className="text-sm">
                                                        {company.city}
                                                    </div>
                                                    <div className="text-xs text-muted-foreground">
                                                        {company.postal_code?.substring(
                                                            0,
                                                            2
                                                        )}
                                                    </div>
                                                </td>
                                                <td className="p-3 text-sm">
                                                    {company.effectifs}{' '}
                                                    employés
                                                </td>
                                                <td className="p-3">
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                        onClick={() =>
                                                            toggleFavorite(
                                                                company.id
                                                            )
                                                        }
                                                    >
                                                        <Star
                                                            className={`h-4 w-4 ${company.is_favorite ? 'fill-yellow-400 text-yellow-400' : ''}`}
                                                        />
                                                    </Button>
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>

                        {/* Pagination */}
                        {pagination.lastPage > 1 && (
                            <div className="flex items-center justify-between border-t p-4">
                                <div className="text-sm text-muted-foreground">
                                    Page {pagination.currentPage} sur{' '}
                                    {pagination.lastPage} ({pagination.total}{' '}
                                    résultats)
                                </div>
                                <div className="flex gap-2">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() =>
                                            fetchOpportunities(
                                                pagination.currentPage - 1
                                            )
                                        }
                                        disabled={
                                            pagination.currentPage === 1
                                        }
                                    >
                                        <ChevronLeft className="h-4 w-4" />
                                        Précédent
                                    </Button>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() =>
                                            fetchOpportunities(
                                                pagination.currentPage + 1
                                            )
                                        }
                                        disabled={
                                            pagination.currentPage ===
                                            pagination.lastPage
                                        }
                                    >
                                        Suivant
                                        <ChevronRight className="h-4 w-4" />
                                    </Button>
                                </div>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppSidebarLayout>
    );
}

export default Opportunites;
