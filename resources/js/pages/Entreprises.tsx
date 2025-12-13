import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Search,
    Download,
    Star,
    ArrowUpDown,
    ChevronLeft,
    ChevronRight,
    Filter,
    X,
    ChevronsLeft,
    ChevronsRight,
    Building2,
    Target,
} from 'lucide-react';
import { useState, useEffect } from 'react';
import type { OpportunityScore } from '@/types';
import Select from 'react-select';
import Slider from 'rc-slider';
import 'rc-slider/assets/index.css';

interface EntreprisesProps {
    sectors?: Array<{ value: string; label: string }>;
    departments?: string[];
}

interface Valuation {
    valuation_min: number;
    valuation_median: number;
    valuation_max: number;
    confidence: string;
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
    opportunity_score?: OpportunityScore | null;
    valuation?: Valuation;
    is_favorite?: boolean;
}

interface PaginatedResponse {
    data: Company[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
}

type ViewMode = 'all' | 'opportunities';

function Entreprises({ sectors = [], departments = [] }: EntreprisesProps) {
    // State pour le mode d'affichage
    const [viewMode, setViewMode] = useState<ViewMode>(() => {
        const urlParams = new URLSearchParams(window.location.search);
        return (urlParams.get('view') as ViewMode) || 'all';
    });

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
        score_range: [0, 100] as [number, number],
        level: '',
        sectors: [] as string[],
        departments: [] as string[],
        effectifs_min: '',
        effectifs_max: '',
        valuation_min: '',
        valuation_max: '',
        has_valuation: false,
        favorites_only: false,
        health_status: '',
        sort_by: viewMode === 'opportunities' ? 'score' : 'name',
        sort_order: viewMode === 'opportunities' ? 'desc' : 'asc',
    });

    const [showFilters, setShowFilters] = useState(true);

    // Changer de mode
    const switchViewMode = (mode: ViewMode) => {
        setViewMode(mode);
        const url = new URL(window.location.href);
        url.searchParams.set('view', mode);
        window.history.pushState({}, '', url);

        // Réinitialiser le tri selon le mode
        setFilters({
            ...filters,
            sort_by: mode === 'opportunities' ? 'score' : 'name',
            sort_order: mode === 'opportunities' ? 'desc' : 'asc',
        });
    };

    const fetchCompanies = async (page = 1) => {
        setLoading(true);
        try {
            const params = new URLSearchParams({
                page: page.toString(),
                per_page: pagination.perPage.toString(),
            });

            // Endpoint différent selon le mode
            const endpoint = viewMode === 'opportunities'
                ? '/api/opportunites'
                : '/api/companies';

            // Ajouter les filtres de base
            if (filters.search) params.append('search', filters.search);
            if (filters.sort_by) params.append('sort_by', filters.sort_by);
            if (filters.sort_order) params.append('sort_order', filters.sort_order);

            // Filtres communs
            if (filters.sectors.length > 0) {
                filters.sectors.forEach(sector => params.append('sectors[]', sector));
            }
            if (filters.departments.length > 0) {
                filters.departments.forEach(dept => params.append('departments[]', dept));
            }
            if (filters.effectifs_min) params.append('effectifs_min', filters.effectifs_min);
            if (filters.effectifs_max) params.append('effectifs_max', filters.effectifs_max);
            if (filters.health_status) params.append('health_status', filters.health_status);

            // Filtres spécifiques aux opportunités
            if (viewMode === 'opportunities') {
                if (filters.score_range[0] > 0) params.append('score_min', filters.score_range[0].toString());
                if (filters.score_range[1] < 100) params.append('score_max', filters.score_range[1].toString());
                if (filters.level) params.append('level[]', filters.level);
                if (filters.valuation_min) params.append('valuation_min', filters.valuation_min);
                if (filters.valuation_max) params.append('valuation_max', filters.valuation_max);
                if (filters.has_valuation) params.append('has_valuation', 'true');
                if (filters.favorites_only) params.append('favorites_only', 'true');
            }

            const response = await fetch(`${endpoint}?${params}`);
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
        fetchCompanies(1);
    }, [filters, viewMode]);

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
        const params = new URLSearchParams();
        if (filters.search) params.append('search', filters.search);
        if (viewMode === 'opportunities') {
            if (filters.score_range[0] > 0) params.append('score_min', filters.score_range[0].toString());
            if (filters.score_range[1] < 100) params.append('score_max', filters.score_range[1].toString());
            if (filters.level) params.append('level[]', filters.level);
            if (filters.favorites_only) params.append('favorites_only', 'true');
        }

        const endpoint = viewMode === 'opportunities'
            ? '/api/opportunites/export'
            : '/api/companies/export';

        window.location.href = `${endpoint}?${params}`;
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

    const getHealthStatusBadge = (status: string) => {
        const colors = {
            liquidation: 'bg-red-100 text-red-800',
            judicial_recovery: 'bg-orange-100 text-orange-800',
            collective_procedure: 'bg-yellow-100 text-yellow-800',
            in_difficulty: 'bg-amber-100 text-amber-800',
            healthy: 'bg-green-100 text-green-800',
            unknown: 'bg-gray-100 text-gray-800',
        };
        return colors[status as keyof typeof colors] || colors.unknown;
    };

    const resetFilters = () => {
        setFilters({
            search: '',
            score_range: [0, 100],
            level: '',
            sectors: [],
            departments: [],
            effectifs_min: '',
            effectifs_max: '',
            valuation_min: '',
            valuation_max: '',
            has_valuation: false,
            favorites_only: false,
            health_status: '',
            sort_by: viewMode === 'opportunities' ? 'score' : 'name',
            sort_order: viewMode === 'opportunities' ? 'desc' : 'asc',
        });
    };

    const changePage = (newPage: number) => {
        if (newPage >= 1 && newPage <= pagination.lastPage) {
            fetchCompanies(newPage);
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    };

    return (
        <AppSidebarLayout>
            <div className="space-y-6">
                {/* Header avec toggle */}
                <div>
                    <div className="flex items-center justify-between mb-4">
                        <div>
                            <h2 className="text-3xl font-bold">Entreprises</h2>
                            <p className="text-muted-foreground mt-1">
                                {pagination.total.toLocaleString()} entreprises
                                {viewMode === 'opportunities' && ' avec score M&A'}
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

                    {/* Toggle View Mode */}
                    <div className="inline-flex rounded-lg border bg-muted p-1">
                        <button
                            onClick={() => switchViewMode('all')}
                            className={`inline-flex items-center gap-2 rounded-md px-4 py-2 text-sm font-medium transition-all ${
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
                            className={`inline-flex items-center gap-2 rounded-md px-4 py-2 text-sm font-medium transition-all ${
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

                                {/* Score range slider - Seulement en mode opportunités */}
                                {viewMode === 'opportunities' && (
                                    <div className="lg:col-span-2">
                                        <label className="text-sm font-medium">
                                            Plage de score : {filters.score_range[0]} - {filters.score_range[1]}
                                        </label>
                                        <div className="mt-3 px-2">
                                            <Slider
                                                range
                                                min={0}
                                                max={100}
                                                value={filters.score_range}
                                                onChange={(value) =>
                                                    setFilters({
                                                        ...filters,
                                                        score_range: value as [number, number],
                                                    })
                                                }
                                                trackStyle={[{ backgroundColor: 'hsl(var(--primary))' }]}
                                                handleStyle={[
                                                    { borderColor: 'hsl(var(--primary))' },
                                                    { borderColor: 'hsl(var(--primary))' }
                                                ]}
                                            />
                                        </div>
                                    </div>
                                )}

                                {/* Niveau - Seulement en mode opportunités */}
                                {viewMode === 'opportunities' && (
                                    <div>
                                        <label className="text-sm font-medium">
                                            Niveau
                                        </label>
                                        <select
                                            value={filters.level}
                                            onChange={(e) =>
                                                setFilters({
                                                    ...filters,
                                                    level: e.target.value,
                                                })
                                            }
                                            className="mt-1 flex h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                        >
                                            <option value="">Tous les niveaux</option>
                                            <option value="excellent">Excellent (75-100)</option>
                                            <option value="good">Good (60-74)</option>
                                            <option value="medium">Medium (40-59)</option>
                                            <option value="low">Low (0-39)</option>
                                        </select>
                                    </div>
                                )}

                                {/* Statut santé - Seulement en mode toutes */}
                                {viewMode === 'all' && (
                                    <div>
                                        <label className="text-sm font-medium">
                                            Statut de santé
                                        </label>
                                        <select
                                            value={filters.health_status}
                                            onChange={(e) =>
                                                setFilters({
                                                    ...filters,
                                                    health_status: e.target.value,
                                                })
                                            }
                                            className="mt-1 flex h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                        >
                                            <option value="">Tous les statuts</option>
                                            <option value="liquidation">Liquidation</option>
                                            <option value="judicial_recovery">Redressement judiciaire</option>
                                            <option value="collective_procedure">Procédure collective</option>
                                            <option value="in_difficulty">En difficulté</option>
                                            <option value="healthy">Saine</option>
                                        </select>
                                    </div>
                                )}

                                {/* Secteurs */}
                                {sectors.length > 0 && (
                                    <div className="lg:col-span-2">
                                        <label className="text-sm font-medium">
                                            Secteurs d'activité (NAF)
                                        </label>
                                        <Select
                                            isMulti
                                            options={sectors}
                                            value={sectors.filter(s => filters.sectors.includes(s.value))}
                                            onChange={(selected) =>
                                                setFilters({
                                                    ...filters,
                                                    sectors: selected.map(s => s.value)
                                                })
                                            }
                                            placeholder="Sélectionner des secteurs..."
                                            className="mt-1"
                                            classNamePrefix="react-select"
                                            styles={{
                                                control: (base) => ({
                                                    ...base,
                                                    minHeight: '40px',
                                                    borderColor: 'hsl(var(--input))',
                                                    '&:hover': {
                                                        borderColor: 'hsl(var(--input))'
                                                    }
                                                }),
                                                menu: (base) => ({
                                                    ...base,
                                                    zIndex: 100
                                                })
                                            }}
                                        />
                                    </div>
                                )}

                                {/* Départements */}
                                {departments.length > 0 && (
                                    <div>
                                        <label className="text-sm font-medium">
                                            Départements
                                        </label>
                                        <Select
                                            isMulti
                                            options={departments.map(d => ({ value: d, label: d }))}
                                            value={departments.filter(d => filters.departments.includes(d)).map(d => ({ value: d, label: d }))}
                                            onChange={(selected) =>
                                                setFilters({
                                                    ...filters,
                                                    departments: selected.map(s => s.value)
                                                })
                                            }
                                            placeholder="Départements..."
                                            className="mt-1"
                                            classNamePrefix="react-select"
                                            styles={{
                                                control: (base) => ({
                                                    ...base,
                                                    minHeight: '40px',
                                                    borderColor: 'hsl(var(--input))',
                                                    '&:hover': {
                                                        borderColor: 'hsl(var(--input))'
                                                    }
                                                }),
                                                menu: (base) => ({
                                                    ...base,
                                                    zIndex: 100
                                                })
                                            }}
                                        />
                                    </div>
                                )}

                                {/* Effectifs min */}
                                <div>
                                    <label className="text-sm font-medium">
                                        Effectifs min
                                    </label>
                                    <Input
                                        type="number"
                                        placeholder="0"
                                        min="0"
                                        value={filters.effectifs_min}
                                        onChange={(e) =>
                                            setFilters({
                                                ...filters,
                                                effectifs_min: e.target.value,
                                            })
                                        }
                                        className="mt-1"
                                    />
                                </div>

                                {/* Effectifs max */}
                                <div>
                                    <label className="text-sm font-medium">
                                        Effectifs max
                                    </label>
                                    <Input
                                        type="number"
                                        placeholder="1000"
                                        min="0"
                                        value={filters.effectifs_max}
                                        onChange={(e) =>
                                            setFilters({
                                                ...filters,
                                                effectifs_max: e.target.value,
                                            })
                                        }
                                        className="mt-1"
                                    />
                                </div>

                                {/* Valorisation - Seulement en mode opportunités */}
                                {viewMode === 'opportunities' && (
                                    <>
                                        <div>
                                            <label className="text-sm font-medium">
                                                Valorisation min (€)
                                            </label>
                                            <Input
                                                type="number"
                                                placeholder="100000"
                                                min="0"
                                                step="10000"
                                                value={filters.valuation_min}
                                                onChange={(e) =>
                                                    setFilters({
                                                        ...filters,
                                                        valuation_min: e.target.value,
                                                    })
                                                }
                                                className="mt-1"
                                            />
                                        </div>

                                        <div>
                                            <label className="text-sm font-medium">
                                                Valorisation max (€)
                                            </label>
                                            <Input
                                                type="number"
                                                placeholder="1000000"
                                                min="0"
                                                step="10000"
                                                value={filters.valuation_max}
                                                onChange={(e) =>
                                                    setFilters({
                                                        ...filters,
                                                        valuation_max: e.target.value,
                                                    })
                                                }
                                                className="mt-1"
                                            />
                                        </div>

                                        <div className="flex items-end">
                                            <label className="flex items-center gap-2 cursor-pointer">
                                                <input
                                                    type="checkbox"
                                                    checked={filters.has_valuation}
                                                    onChange={(e) =>
                                                        setFilters({
                                                            ...filters,
                                                            has_valuation: e.target.checked,
                                                        })
                                                    }
                                                    className="h-4 w-4 rounded border-gray-300"
                                                />
                                                <span className="text-sm font-medium">
                                                    Valorisées uniquement
                                                </span>
                                            </label>
                                        </div>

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
                                                    className="h-4 w-4 rounded border-gray-300"
                                                />
                                                <span className="text-sm font-medium">
                                                    Favoris uniquement
                                                </span>
                                            </label>
                                        </div>
                                    </>
                                )}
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
                                        {/* Score - Seulement en mode opportunités */}
                                        {viewMode === 'opportunities' && (
                                            <th className="p-3 text-left text-sm font-medium">
                                                <button
                                                    onClick={() =>
                                                        setFilters({
                                                            ...filters,
                                                            sort_by: 'score',
                                                            sort_order:
                                                                filters.sort_by === 'score' && filters.sort_order === 'desc'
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
                                        )}

                                        <th className="p-3 text-left text-sm font-medium">
                                            <button
                                                onClick={() =>
                                                    setFilters({
                                                        ...filters,
                                                        sort_by: 'name',
                                                        sort_order:
                                                            filters.sort_by === 'name' && filters.sort_order === 'desc'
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
                                                            filters.sort_by === 'city' && filters.sort_order === 'desc'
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
                                                            filters.sort_by === 'effectifs' && filters.sort_order === 'desc'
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

                                        {/* Statut - Seulement en mode toutes */}
                                        {viewMode === 'all' && (
                                            <th className="p-3 text-left text-sm font-medium">
                                                Statut
                                            </th>
                                        )}

                                        {/* Valorisation - Seulement en mode opportunités */}
                                        {viewMode === 'opportunities' && (
                                            <th className="p-3 text-left text-sm font-medium">
                                                <button
                                                    onClick={() =>
                                                        setFilters({
                                                            ...filters,
                                                            sort_by: 'valuation',
                                                            sort_order:
                                                                filters.sort_by ===
                                                                    'valuation' &&
                                                                filters.sort_order ===
                                                                    'desc'
                                                                    ? 'asc'
                                                                    : 'desc',
                                                        })
                                                    }
                                                    className="flex items-center gap-1 hover:text-primary"
                                                >
                                                    Valorisation
                                                    <ArrowUpDown className="h-3 w-3" />
                                                </button>
                                            </th>
                                        )}

                                        <th className="p-3 text-left text-sm font-medium">
                                            Actions
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {loading ? (
                                        <tr>
                                            <td
                                                colSpan={viewMode === 'opportunities' ? 7 : 6}
                                                className="p-8 text-center text-muted-foreground"
                                            >
                                                Chargement...
                                            </td>
                                        </tr>
                                    ) : companies.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={viewMode === 'opportunities' ? 7 : 6}
                                                className="p-8 text-center text-muted-foreground"
                                            >
                                                Aucune entreprise trouvée
                                            </td>
                                        </tr>
                                    ) : (
                                        companies.map((company) => (
                                            <tr
                                                key={company.id}
                                                className="border-b transition-colors hover:bg-muted/50"
                                            >
                                                {/* Score */}
                                                {viewMode === 'opportunities' && company.opportunity_score && (
                                                    <td className="p-3">
                                                        <div className="flex items-center gap-2">
                                                            <div className="text-2xl font-bold">
                                                                {company.opportunity_score.score}
                                                            </div>
                                                            <div>
                                                                <div
                                                                    className={`rounded-full border px-2 py-0.5 text-xs font-medium ${getLevelBadge(company.opportunity_score.level)}`}
                                                                >
                                                                    {company.opportunity_score.level}
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </td>
                                                )}

                                                {/* Entreprise */}
                                                <td className="p-3">
                                                    <div>
                                                        <a
                                                            href={`/entreprise/${company.siren}`}
                                                            className="font-semibold hover:text-primary hover:underline"
                                                        >
                                                            {company.name}
                                                        </a>
                                                        <div className="text-xs text-muted-foreground">
                                                            SIREN: {company.siren}
                                                        </div>
                                                    </div>
                                                </td>

                                                {/* Secteur */}
                                                <td className="p-3">
                                                    <div className="text-sm">
                                                        {company.naf_code}
                                                    </div>
                                                    <div className="text-xs text-muted-foreground">
                                                        {company.ape_label &&
                                                            company.ape_label.substring(0, 30)}
                                                        {company.ape_label &&
                                                        company.ape_label.length > 30
                                                            ? '...'
                                                            : ''}
                                                    </div>
                                                </td>

                                                {/* Localisation */}
                                                <td className="p-3">
                                                    <div className="text-sm">
                                                        {company.city}
                                                    </div>
                                                    <div className="text-xs text-muted-foreground">
                                                        Dép. {company.postal_code?.substring(0, 2)}
                                                    </div>
                                                </td>

                                                {/* Effectifs */}
                                                <td className="p-3 text-sm">
                                                    {company.effectifs} employés
                                                </td>

                                                {/* Statut */}
                                                {viewMode === 'all' && (
                                                    <td className="p-3">
                                                        <span className={`rounded-full border px-2 py-0.5 text-xs font-medium ${getHealthStatusBadge(company.health_status)}`}>
                                                            {company.health_status}
                                                        </span>
                                                    </td>
                                                )}

                                                {/* Valorisation */}
                                                {viewMode === 'opportunities' && (
                                                    <td className="p-3">
                                                        {company.valuation ? (
                                                            <div>
                                                                <div className="text-sm font-semibold">
                                                                    {new Intl.NumberFormat('fr-FR', {
                                                                        style: 'currency',
                                                                        currency: 'EUR',
                                                                        minimumFractionDigits: 0,
                                                                        maximumFractionDigits: 0,
                                                                    }).format(company.valuation.valuation_median)}
                                                                </div>
                                                                <div className="text-xs text-muted-foreground">
                                                                    {new Intl.NumberFormat('fr-FR', {
                                                                        minimumFractionDigits: 0,
                                                                        maximumFractionDigits: 0,
                                                                    }).format(company.valuation.valuation_min)} - {new Intl.NumberFormat('fr-FR', {
                                                                        minimumFractionDigits: 0,
                                                                        maximumFractionDigits: 0,
                                                                    }).format(company.valuation.valuation_max)} €
                                                                </div>
                                                            </div>
                                                        ) : (
                                                            <div className="text-xs text-muted-foreground">
                                                                Non valorisée
                                                            </div>
                                                        )}
                                                    </td>
                                                )}

                                                {/* Actions */}
                                                <td className="p-3">
                                                    <div className="flex gap-2">
                                                        {viewMode === 'opportunities' && (
                                                            <Button
                                                                variant="ghost"
                                                                size="sm"
                                                                onClick={() =>
                                                                    toggleFavorite(company.id)
                                                                }
                                                            >
                                                                <Star
                                                                    className={`h-4 w-4 ${company.is_favorite ? 'fill-yellow-400 text-yellow-400' : ''}`}
                                                                />
                                                            </Button>
                                                        )}
                                                    </div>
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>

                        {/* Pagination */}
                        {pagination.lastPage > 1 && !loading && (
                            <div className="border-t bg-muted/20 p-4">
                                <div className="flex items-center justify-between">
                                    <div className="text-sm text-muted-foreground">
                                        Page {pagination.currentPage} sur{' '}
                                        {pagination.lastPage}
                                        <span className="ml-2">
                                            ({pagination.total.toLocaleString()}{' '}
                                            résultats au total)
                                        </span>
                                    </div>

                                    <div className="flex items-center gap-2">
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() => changePage(1)}
                                            disabled={pagination.currentPage === 1}
                                        >
                                            <ChevronsLeft className="h-4 w-4" />
                                        </Button>

                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                changePage(pagination.currentPage - 1)
                                            }
                                            disabled={pagination.currentPage === 1}
                                        >
                                            <ChevronLeft className="h-4 w-4" />
                                            Précédent
                                        </Button>

                                        <div className="flex gap-1">
                                            {Array.from(
                                                {
                                                    length: Math.min(
                                                        5,
                                                        pagination.lastPage
                                                    ),
                                                },
                                                (_, i) => {
                                                    let pageNum;
                                                    if (pagination.lastPage <= 5) {
                                                        pageNum = i + 1;
                                                    } else if (
                                                        pagination.currentPage <= 3
                                                    ) {
                                                        pageNum = i + 1;
                                                    } else if (
                                                        pagination.currentPage >=
                                                        pagination.lastPage - 2
                                                    ) {
                                                        pageNum =
                                                            pagination.lastPage - 4 + i;
                                                    } else {
                                                        pageNum =
                                                            pagination.currentPage - 2 + i;
                                                    }
                                                    return (
                                                        <Button
                                                            key={pageNum}
                                                            variant={
                                                                pageNum ===
                                                                pagination.currentPage
                                                                    ? 'default'
                                                                    : 'outline'
                                                            }
                                                            size="sm"
                                                            onClick={() =>
                                                                changePage(pageNum)
                                                            }
                                                            className="w-10"
                                                        >
                                                            {pageNum}
                                                        </Button>
                                                    );
                                                }
                                            )}
                                        </div>

                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                changePage(pagination.currentPage + 1)
                                            }
                                            disabled={
                                                pagination.currentPage ===
                                                pagination.lastPage
                                            }
                                        >
                                            Suivant
                                            <ChevronRight className="h-4 w-4" />
                                        </Button>

                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                changePage(pagination.lastPage)
                                            }
                                            disabled={
                                                pagination.currentPage ===
                                                pagination.lastPage
                                            }
                                        >
                                            <ChevronsRight className="h-4 w-4" />
                                        </Button>
                                    </div>
                                </div>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppSidebarLayout>
    );
}

export default Entreprises;
