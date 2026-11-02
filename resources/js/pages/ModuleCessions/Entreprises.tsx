import { ExportCsvButton } from '@/components/common/ExportCsvButton';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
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
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { getLevelBadgeClass } from '@/lib/utils';
import { router } from '@inertiajs/react';
import {
    ArrowDownUp,
    ArrowUpDown,
    Building2,
    ChevronDown,
    ChevronUp,
    FileText,
    Filter,
    Fingerprint,
    Loader2,
    Search,
    Star,
    X,
} from 'lucide-react';
import { useCallback, useRef, useState } from 'react';

// Types

interface EntrepriseRow {
    siren: string;
    raison_sociale: string | null;
    type_signal: string;
    sous_type: string | null;
    cession_type: 'judiciaire' | 'amiable' | null;
    date_signal: string | null;
    code_naf: string | null;
    tranche_effectif: string | null;
    code_postal: string | null;
    forme_juridique: string | null;
    is_enriched: 0 | 1;
    source: 'BODACC' | 'DataInfogreffe';
    // Données INPI
    capital_social: number | null;
    nom_dirigeant: string | null;
    fonction_dirigeant: string | null;
    date_naissance_dirigeant: string | null;
    nb_etablissements: number | null;
    inpi_has_bilans_pdf: 0 | 1;
    is_inpi_enriched: 0 | 1;
    // Croisement Module Reprise
    company_id: number | null;
    opportunity_score: number | null;
    opportunity_level: string | null;
    // Transaction
    prix_cession: number | null;
    siren_acheteur: string | null;
    nom_acheteur: string | null;
    date_creation_entreprise: string | null;
    // Données financières
    latest_revenue: number | null;
    latest_profit: number | null;
    latest_fiscal_year: number | null;
}

interface Filters {
    scan_year: number;
    search: string;
    type_annonce: string[];
    sous_type: string[];
    cession_type: string;
    date_min: string;
    date_max: string;
    code_postal: string;
    code_naf: string;
    tranche_effectif: string;
    has_inpi: boolean;
    has_opportunity: boolean;
    prix_min: string;
    prix_max: string;
    sort_by: string;
    sort_dir: 'asc' | 'desc';
    per_page: number;
}

// Constantes

const TYPE_OPTIONS = [
    { value: 'cession_fonds', label: 'Cession de fonds' },
    { value: 'modification', label: 'Modification' },
    { value: 'radiation', label: 'Radiation' },
    { value: 'rcs', label: 'Changement RCS' },
];

const SOUS_TYPES_BY_TYPE: Record<string, { value: string; label: string }[]> = {
    cession_fonds: [
        { value: 'vente', label: 'Vente' },
        { value: 'apport', label: 'Apport' },
        { value: 'location_gerance', label: 'Location gérance' },
    ],
    modification: [
        { value: 'dirigeant', label: 'Dirigeant' },
        { value: 'capital', label: 'Capital' },
        { value: 'activite', label: 'Activité' },
        { value: 'siege', label: 'Siège' },
        { value: 'statuts', label: 'Statuts' },
    ],
    radiation: [
        { value: 'dissolution', label: 'Dissolution' },
        { value: 'radiation', label: 'Radiation' },
        { value: 'cessation_activite', label: 'Cessation activité' },
    ],
};

const EFFECTIF_OPTIONS = [
    { value: 'NN', label: '0 salarié' },
    { value: '01', label: '1-2 salariés' },
    { value: '02', label: '3-5 salariés' },
    { value: '03', label: '6-9 salariés' },
    { value: '11', label: '10-19 salariés' },
    { value: '12', label: '20-49 salariés' },
    { value: '21', label: '50-99 salariés' },
    { value: '22', label: '100-199 salariés' },
    { value: '31', label: '200-249 salariés' },
    { value: '32', label: '250-499 salariés' },
];

const DEFAULT_FILTERS: Filters = {
    scan_year: 2025,
    search: '',
    type_annonce: [],
    sous_type: [],
    cession_type: '',
    date_min: '',
    date_max: '',
    code_postal: '',
    code_naf: '',
    tranche_effectif: '',
    has_inpi: false,
    has_opportunity: false,
    prix_min: '',
    prix_max: '',
    sort_by: 'date_signal',
    sort_dir: 'desc',
    per_page: 25,
};

// Helpers

function parseInitialFilters(): Filters {
    const params = new URLSearchParams(window.location.search);
    const year = parseInt(params.get('scan_year') ?? '2025', 10);
    const ct = params.get('cession_type') ?? '';
    return {
        // Borne haute dynamique : l'année courante est alimentée par le cron `bodacc:scan-year`.
        scan_year:
            year === 0 || (year >= 2022 && year <= new Date().getFullYear())
                ? year
                : 2025,
        search: params.get('search') ?? '',
        type_annonce: params.getAll('type_annonce[]'),
        sous_type: params.getAll('sous_type[]'),
        cession_type: ['judiciaire', 'amiable'].includes(ct) ? ct : '',
        date_min: params.get('date_min') ?? '',
        date_max: params.get('date_max') ?? '',
        code_postal: params.get('code_postal') ?? '',
        code_naf: params.get('code_naf') ?? '',
        tranche_effectif: params.get('tranche_effectif') ?? '',
        has_inpi: params.get('has_inpi') === 'true',
        has_opportunity: params.get('has_opportunity') === 'true',
        prix_min: params.get('prix_min') ?? '',
        prix_max: params.get('prix_max') ?? '',
        sort_by: params.get('sort_by') ?? 'date_signal',
        sort_dir: (params.get('sort_dir') as 'asc' | 'desc') ?? 'desc',
        per_page: parseInt(params.get('per_page') ?? '25', 10),
    };
}

function filtersToParams(filters: Filters, page: number): URLSearchParams {
    const params = new URLSearchParams();
    params.set('scan_year', String(filters.scan_year));
    if (filters.search) params.set('search', filters.search);
    filters.type_annonce.forEach((t) => params.append('type_annonce[]', t));
    filters.sous_type.forEach((s) => params.append('sous_type[]', s));
    if (filters.cession_type) params.set('cession_type', filters.cession_type);
    if (filters.date_min) params.set('date_min', filters.date_min);
    if (filters.date_max) params.set('date_max', filters.date_max);
    if (filters.code_postal) params.set('code_postal', filters.code_postal);
    if (filters.code_naf) params.set('code_naf', filters.code_naf);
    if (filters.tranche_effectif)
        params.set('tranche_effectif', filters.tranche_effectif);
    if (filters.has_inpi) params.set('has_inpi', 'true');
    if (filters.has_opportunity) params.set('has_opportunity', 'true');
    if (filters.prix_min) params.set('prix_min', filters.prix_min);
    if (filters.prix_max) params.set('prix_max', filters.prix_max);
    params.set('sort_by', filters.sort_by);
    params.set('sort_dir', filters.sort_dir);
    params.set('per_page', String(filters.per_page));
    params.set('page', String(page));
    return params;
}

function formatDate(date: string | null): string {
    if (!date) return '—';
    const d = new Date(date);
    if (isNaN(d.getTime())) return date;
    return d.toLocaleDateString('fr-FR');
}

function formatCapital(capital: number | null): string {
    if (capital == null) return '—';
    if (capital >= 1_000_000)
        return (
            (capital / 1_000_000).toLocaleString('fr-FR', {
                maximumFractionDigits: 1,
            }) + ' M€'
        );
    if (capital >= 1_000)
        return (
            (capital / 1_000).toLocaleString('fr-FR', {
                maximumFractionDigits: 0,
            }) + ' k€'
        );
    return capital.toLocaleString('fr-FR') + ' €';
}

function calcAge(dateStr: string | null): number | null {
    if (!dateStr) return null;
    const parts = dateStr.split('-').map(Number);
    if (!parts[0]) return null;
    const now = new Date();
    let age = now.getFullYear() - parts[0];
    if (parts[1] && now.getMonth() + 1 < parts[1]) age--;
    return age >= 18 && age <= 110 ? age : null;
}

function EnrichmentBadge({
    sireneEnriched,
    inpiEnriched,
    hasBilans,
    nbEtablissements,
}: {
    sireneEnriched: 0 | 1;
    inpiEnriched: 0 | 1;
    hasBilans: 0 | 1;
    nbEtablissements: number | null;
}) {
    if (!sireneEnriched && !inpiEnriched) {
        return <span className="text-xs text-muted-foreground/50">—</span>;
    }
    return (
        <div className="flex flex-col gap-0.5">
            <div className="flex flex-wrap items-center gap-1">
                {!!sireneEnriched && (
                    <span className="inline-flex items-center rounded-full border border-emerald-200 bg-emerald-50 px-1.5 py-0.5 text-[10px] font-medium text-emerald-700">
                        SIR
                    </span>
                )}
                {!!inpiEnriched && (
                    <span className="inline-flex items-center gap-0.5 rounded-full border border-purple-200 bg-purple-50 px-1.5 py-0.5 text-[10px] font-medium text-purple-700">
                        <Fingerprint className="h-2.5 w-2.5" />
                        RNE
                    </span>
                )}
                {!!hasBilans && (
                    <span className="inline-flex items-center gap-0.5 rounded-full border border-blue-200 bg-blue-50 px-1.5 py-0.5 text-[10px] font-medium text-blue-700">
                        <FileText className="h-2.5 w-2.5" />
                        PDF
                    </span>
                )}
            </div>
            {nbEtablissements != null && nbEtablissements > 1 && (
                <span className="text-[10px] text-muted-foreground">
                    {nbEtablissements} ét.
                </span>
            )}
        </div>
    );
}

function TypeBadge({ type, source }: { type: string; source: string }) {
    if (source === 'DataInfogreffe') {
        return (
            <Badge className="border-blue-200 bg-blue-100 text-blue-800 hover:bg-blue-100">
                RCS
            </Badge>
        );
    }
    const map: Record<string, { cls: string; label: string }> = {
        cession_fonds: {
            cls: 'bg-green-100 text-green-800 border-green-200 hover:bg-green-100',
            label: 'Cession fonds',
        },
        modification: {
            cls: 'bg-orange-100 text-orange-800 border-orange-200 hover:bg-orange-100',
            label: 'Modification',
        },
        radiation: {
            cls: 'bg-red-100 text-red-800 border-red-200 hover:bg-red-100',
            label: 'Radiation',
        },
    };
    const cfg = map[type] ?? {
        cls: 'bg-gray-100 text-gray-800 border-gray-200',
        label: type,
    };
    return <Badge className={cfg.cls}>{cfg.label}</Badge>;
}

function SourceBadge({ source }: { source: string }) {
    return source === 'BODACC' ? (
        <span className="text-xs font-medium text-violet-600">BODACC</span>
    ) : (
        <span className="text-xs font-medium text-sky-600">DataInfogreffe</span>
    );
}

function OpportunityBadge({
    score,
    level,
    siren,
}: {
    score: number | null;
    level: string | null;
    siren: string;
}) {
    if (score === null || level === null) return null;
    return (
        <a
            href={`/entreprise?siren=${siren}`}
            target="_blank"
            rel="noreferrer"
            onClick={(e) => e.stopPropagation()}
            className={`inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[11px] font-semibold transition-opacity hover:opacity-80 ${getLevelBadgeClass(level)}`}
        >
            <Star className="h-2.5 w-2.5" />
            {score}/100
        </a>
    );
}

function SortIcon({
    col,
    sortBy,
    sortDir,
}: {
    col: string;
    sortBy: string;
    sortDir: string;
}) {
    if (sortBy !== col)
        return (
            <ArrowUpDown className="ml-1 h-3.5 w-3.5 text-muted-foreground/50" />
        );
    return sortDir === 'asc' ? (
        <ArrowDownUp className="ml-1 h-3.5 w-3.5 text-primary" />
    ) : (
        <ArrowUpDown className="ml-1 h-3.5 w-3.5 text-primary" />
    );
}

// Types page

interface EntreprisesPageProps {
    entreprises: {
        data: EntrepriseRow[];
        total: number;
        per_page: number;
        current_page: number;
        last_page: number;
    };
}

// Composant principal

export default function EntreprisesDetectees({
    entreprises,
}: EntreprisesPageProps) {
    const [filters, setFilters] = useState<Filters>(parseInitialFilters);
    const [page, setPage] = useState<number>(() => {
        const p = parseInt(
            new URLSearchParams(window.location.search).get('page') ?? '1',
            10,
        );
        return isNaN(p) ? 1 : p;
    });
    const [isLoading, setIsLoading] = useState(false);
    const [filtersOpen, setFiltersOpen] = useState(true);
    const [searchInput, setSearchInput] = useState(filters.search);

    const searchTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

    const doVisit = useCallback((f: Filters, p: number) => {
        const params = filtersToParams(f, p);
        router.visit('/module-cessions/entreprises?' + params.toString(), {
            only: ['entreprises'],
            preserveState: true,
            preserveScroll: true,
            onStart: () => setIsLoading(true),
            onFinish: () => setIsLoading(false),
        });
    }, []);

    // Helpers de mise à jour des filtres
    const setFilter = <K extends keyof Filters>(key: K, value: Filters[K]) => {
        const newFilters = { ...filters, [key]: value };
        setFilters(newFilters);
        setPage(1);
        doVisit(newFilters, 1);
    };

    const toggleMulti = (key: 'type_annonce' | 'sous_type', value: string) => {
        const arr = filters[key] as string[];
        const newFilters = {
            ...filters,
            [key]: arr.includes(value)
                ? arr.filter((v) => v !== value)
                : [...arr, value],
        };
        setFilters(newFilters);
        setPage(1);
        doVisit(newFilters, 1);
    };

    const toggleSort = (col: string) => {
        const newFilters = {
            ...filters,
            sort_by: col,
            sort_dir: (filters.sort_by === col && filters.sort_dir === 'desc'
                ? 'asc'
                : 'desc') as 'asc' | 'desc',
        };
        setFilters(newFilters);
        setPage(1);
        doVisit(newFilters, 1);
    };

    const resetFilters = () => {
        setFilters(DEFAULT_FILTERS);
        setSearchInput('');
        setPage(1);
        doVisit(DEFAULT_FILTERS, 1);
    };

    const hasActiveFilters: boolean = !!(
        filters.scan_year !== 0 ||
        filters.search ||
        filters.type_annonce.length > 0 ||
        filters.sous_type.length > 0 ||
        filters.cession_type ||
        filters.date_min ||
        filters.date_max ||
        filters.code_postal ||
        filters.code_naf ||
        filters.tranche_effectif ||
        filters.has_inpi ||
        filters.has_opportunity ||
        filters.prix_min ||
        filters.prix_max
    );

    const handleSearchChange = (value: string) => {
        setSearchInput(value);
        if (searchTimer.current) clearTimeout(searchTimer.current);
        searchTimer.current = setTimeout(() => {
            setFilters((prev) => {
                const newFilters = { ...prev, search: value };
                setPage(1);
                doVisit(newFilters, 1);
                return newFilters;
            });
        }, 400);
    };

    const goToPage = (p: number) => {
        setPage(p);
        doVisit(filters, p);
    };

    const exportUrl =
        '/api/module-cessions/entreprises/export?' +
        filtersToParams(filters, 1).toString();

    // Sous-types disponibles selon les types sélectionnés
    const availableSousTypes = filters.type_annonce
        .flatMap((t) => SOUS_TYPES_BY_TYPE[t] ?? [])
        .filter((v, i, arr) => arr.findIndex((x) => x.value === v.value) === i);

    // Pages à afficher dans la pagination
    const renderPageLinks = () => {
        const { current_page: cur, last_page: last } = entreprises;
        const pages: (number | 'ellipsis')[] = [];
        if (last <= 7) {
            for (let i = 1; i <= last; i++) pages.push(i);
        } else {
            pages.push(1);
            if (cur > 3) pages.push('ellipsis');
            for (
                let i = Math.max(2, cur - 1);
                i <= Math.min(last - 1, cur + 1);
                i++
            )
                pages.push(i);
            if (cur < last - 2) pages.push('ellipsis');
            pages.push(last);
        }
        return pages.map((p, i) =>
            p === 'ellipsis' ? (
                <PaginationItem key={`e${i}`}>
                    <PaginationEllipsis />
                </PaginationItem>
            ) : (
                <PaginationItem key={p}>
                    <PaginationLink
                        isActive={p === cur}
                        onClick={() => goToPage(p)}
                        className="cursor-pointer"
                    >
                        {p}
                    </PaginationLink>
                </PaginationItem>
            ),
        );
    };

    // Render
    return (
        <AppSidebarLayout>
            <div className="flex flex-col gap-4 p-6">
                {/* En-tête */}
                <div className="flex items-start justify-between">
                    <div>
                        <p className="mb-1 text-xs text-muted-foreground">
                            Module Cessions &rsaquo; Entreprises détectées
                        </p>
                        <h1 className="flex items-center gap-2 text-2xl font-bold">
                            <Building2 className="h-6 w-6 text-primary" />
                            Entreprises détectées
                            {filters.scan_year === 0
                                ? ' — Toutes années'
                                : ` — ${filters.scan_year}`}
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {entreprises.total.toLocaleString('fr-FR')}{' '}
                            entreprise{entreprises.total > 1 ? 's' : ''} trouvée
                            {entreprises.total > 1 ? 's' : ''}
                        </p>
                    </div>
                    <div className="flex gap-2">
                        <ExportCsvButton
                            href={exportUrl}
                            label="Exporter CSV"
                        />
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => setFiltersOpen((v) => !v)}
                        >
                            <Filter className="mr-1.5 h-4 w-4" />
                            Filtres
                            {hasActiveFilters && (
                                <span className="ml-1.5 flex h-4 w-4 items-center justify-center rounded-full bg-primary text-[10px] text-primary-foreground">
                                    !
                                </span>
                            )}
                            {filtersOpen ? (
                                <ChevronUp className="ml-1 h-3.5 w-3.5" />
                            ) : (
                                <ChevronDown className="ml-1 h-3.5 w-3.5" />
                            )}
                        </Button>
                    </div>
                </div>

                {/* Panneau filtres */}
                {filtersOpen && (
                    <Card>
                        <CardContent className="pt-4 pb-4">
                            <div className="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                                {/* Année de scan */}
                                <div>
                                    <label className="mb-1.5 block text-xs font-medium text-muted-foreground">
                                        Année de scan
                                    </label>
                                    <div className="flex flex-wrap items-center gap-1 rounded-lg border bg-muted p-1">
                                        {[0, 2025, 2024, 2023, 2022].map(
                                            (y) => (
                                                <button
                                                    key={y}
                                                    onClick={() =>
                                                        setFilter(
                                                            'scan_year',
                                                            y,
                                                        )
                                                    }
                                                    className={`rounded-md px-3 py-1 text-sm font-medium transition-colors ${
                                                        filters.scan_year === y
                                                            ? 'bg-background text-foreground shadow-sm'
                                                            : 'text-muted-foreground hover:text-foreground'
                                                    }`}
                                                >
                                                    {y === 0 ? 'Toutes' : y}
                                                </button>
                                            ),
                                        )}
                                    </div>
                                </div>

                                {/* Recherche */}
                                <div className="col-span-full lg:col-span-2">
                                    <label className="mb-1.5 block text-xs font-medium text-muted-foreground">
                                        Recherche (raison sociale, SIREN)
                                    </label>
                                    <div className="relative">
                                        <Search className="absolute top-2.5 left-2.5 h-4 w-4 text-muted-foreground" />
                                        <input
                                            type="text"
                                            value={searchInput}
                                            onChange={(e) =>
                                                handleSearchChange(
                                                    e.target.value,
                                                )
                                            }
                                            placeholder="Nom ou SIREN..."
                                            className="w-full rounded-md border bg-background py-2 pr-8 pl-8 text-sm focus:ring-2 focus:ring-ring focus:outline-none"
                                        />
                                        {searchInput && (
                                            <button
                                                onClick={() => {
                                                    setSearchInput('');
                                                    setFilter('search', '');
                                                }}
                                                className="absolute top-2.5 right-2.5 text-muted-foreground hover:text-foreground"
                                            >
                                                <X className="h-4 w-4" />
                                            </button>
                                        )}
                                    </div>
                                </div>

                                {/* Type de signal */}
                                <div>
                                    <label className="mb-1.5 block text-xs font-medium text-muted-foreground">
                                        Type de signal
                                    </label>
                                    <div className="flex flex-wrap gap-1.5">
                                        {TYPE_OPTIONS.filter(
                                            (opt) =>
                                                opt.value !== 'rcs' ||
                                                filters.scan_year === 0 ||
                                                filters.scan_year === 2025,
                                        ).map((opt) => (
                                            <button
                                                key={opt.value}
                                                onClick={() =>
                                                    toggleMulti(
                                                        'type_annonce',
                                                        opt.value,
                                                    )
                                                }
                                                className={`rounded-md border px-2 py-1 text-xs transition-colors ${
                                                    filters.type_annonce.includes(
                                                        opt.value,
                                                    )
                                                        ? 'border-primary bg-primary text-primary-foreground'
                                                        : 'border-border bg-background hover:bg-muted'
                                                }`}
                                            >
                                                {opt.label}
                                            </button>
                                        ))}
                                    </div>
                                </div>

                                {/* Sous-type (dynamique) */}
                                {availableSousTypes.length > 0 && (
                                    <div>
                                        <label className="mb-1.5 block text-xs font-medium text-muted-foreground">
                                            Sous-type
                                        </label>
                                        <div className="flex flex-wrap gap-1.5">
                                            {availableSousTypes.map((opt) => (
                                                <button
                                                    key={opt.value}
                                                    onClick={() =>
                                                        toggleMulti(
                                                            'sous_type',
                                                            opt.value,
                                                        )
                                                    }
                                                    className={`rounded-md border px-2 py-1 text-xs transition-colors ${
                                                        filters.sous_type.includes(
                                                            opt.value,
                                                        )
                                                            ? 'border-primary bg-primary text-primary-foreground'
                                                            : 'border-border bg-background hover:bg-muted'
                                                    }`}
                                                >
                                                    {opt.label}
                                                </button>
                                            ))}
                                        </div>
                                    </div>
                                )}

                                {/* Type de cession */}
                                <div>
                                    <label className="mb-1.5 block text-xs font-medium text-muted-foreground">
                                        Type de cession
                                    </label>
                                    <div className="flex gap-1.5">
                                        {[
                                            { value: '', label: 'Tous' },
                                            {
                                                value: 'judiciaire',
                                                label: 'Judiciaire',
                                            },
                                            {
                                                value: 'amiable',
                                                label: 'Amiable',
                                            },
                                        ].map((opt) => (
                                            <button
                                                key={opt.value}
                                                onClick={() =>
                                                    setFilter(
                                                        'cession_type',
                                                        opt.value,
                                                    )
                                                }
                                                className={`rounded-md border px-2 py-1 text-xs transition-colors ${
                                                    filters.cession_type ===
                                                    opt.value
                                                        ? 'border-primary bg-primary text-primary-foreground'
                                                        : 'border-border bg-background hover:bg-muted'
                                                }`}
                                            >
                                                {opt.label}
                                            </button>
                                        ))}
                                    </div>
                                </div>

                                {/* Période */}
                                <div>
                                    <label className="mb-1.5 block text-xs font-medium text-muted-foreground">
                                        Période (de)
                                    </label>
                                    <input
                                        type="month"
                                        value={filters.date_min}
                                        onChange={(e) =>
                                            setFilter(
                                                'date_min',
                                                e.target.value,
                                            )
                                        }
                                        className="w-full rounded-md border bg-background px-2.5 py-2 text-sm focus:ring-2 focus:ring-ring focus:outline-none"
                                    />
                                </div>
                                <div>
                                    <label className="mb-1.5 block text-xs font-medium text-muted-foreground">
                                        Période (à)
                                    </label>
                                    <input
                                        type="month"
                                        value={filters.date_max}
                                        onChange={(e) =>
                                            setFilter(
                                                'date_max',
                                                e.target.value,
                                            )
                                        }
                                        className="w-full rounded-md border bg-background px-2.5 py-2 text-sm focus:ring-2 focus:ring-ring focus:outline-none"
                                    />
                                </div>

                                {/* Département */}
                                <div>
                                    <label className="mb-1.5 block text-xs font-medium text-muted-foreground">
                                        Département (2 chiffres)
                                    </label>
                                    <input
                                        type="text"
                                        value={filters.code_postal}
                                        onChange={(e) =>
                                            setFilter(
                                                'code_postal',
                                                e.target.value.slice(0, 2),
                                            )
                                        }
                                        placeholder="ex: 75"
                                        maxLength={2}
                                        className="w-full rounded-md border bg-background px-2.5 py-2 text-sm focus:ring-2 focus:ring-ring focus:outline-none"
                                    />
                                </div>

                                {/* Code NAF */}
                                <div>
                                    <label className="mb-1.5 block text-xs font-medium text-muted-foreground">
                                        Code NAF
                                    </label>
                                    <input
                                        type="text"
                                        value={filters.code_naf}
                                        onChange={(e) =>
                                            setFilter(
                                                'code_naf',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="ex: 6201"
                                        className="w-full rounded-md border bg-background px-2.5 py-2 text-sm focus:ring-2 focus:ring-ring focus:outline-none"
                                    />
                                </div>

                                {/* Tranche effectif */}
                                <div>
                                    <label className="mb-1.5 block text-xs font-medium text-muted-foreground">
                                        Tranche effectif
                                    </label>
                                    <Select
                                        value={
                                            filters.tranche_effectif ||
                                            '__all__'
                                        }
                                        onValueChange={(v) =>
                                            setFilter(
                                                'tranche_effectif',
                                                v === '__all__' ? '' : v,
                                            )
                                        }
                                    >
                                        <SelectTrigger className="text-sm">
                                            <SelectValue placeholder="Tous" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="__all__">
                                                Tous
                                            </SelectItem>
                                            {EFFECTIF_OPTIONS.map((o) => (
                                                <SelectItem
                                                    key={o.value}
                                                    value={o.value}
                                                >
                                                    {o.label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>

                                {/* Prix de cession min */}
                                <div>
                                    <label className="mb-1.5 block text-xs font-medium text-muted-foreground">
                                        Prix min (€)
                                    </label>
                                    <input
                                        type="number"
                                        value={filters.prix_min}
                                        onChange={(e) =>
                                            setFilter(
                                                'prix_min',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="ex: 100000"
                                        min={0}
                                        className="w-full rounded-md border bg-background px-2.5 py-2 text-sm focus:ring-2 focus:ring-ring focus:outline-none"
                                    />
                                </div>

                                {/* Prix de cession max */}
                                <div>
                                    <label className="mb-1.5 block text-xs font-medium text-muted-foreground">
                                        Prix max (€)
                                    </label>
                                    <input
                                        type="number"
                                        value={filters.prix_max}
                                        onChange={(e) =>
                                            setFilter(
                                                'prix_max',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="ex: 2000000"
                                        min={0}
                                        className="w-full rounded-md border bg-background px-2.5 py-2 text-sm focus:ring-2 focus:ring-ring focus:outline-none"
                                    />
                                </div>

                                {/* Filtre INPI */}
                                <div>
                                    <label className="mb-1.5 block text-xs font-medium text-muted-foreground">
                                        Enrichissement INPI
                                    </label>
                                    <button
                                        onClick={() =>
                                            setFilter(
                                                'has_inpi',
                                                !filters.has_inpi,
                                            )
                                        }
                                        className={`flex w-full items-center gap-2 rounded-md border px-3 py-2 text-sm transition-colors ${
                                            filters.has_inpi
                                                ? 'border-purple-300 bg-purple-50 font-medium text-purple-700'
                                                : 'border-border bg-background text-muted-foreground hover:bg-muted'
                                        }`}
                                    >
                                        <Fingerprint className="h-4 w-4" />
                                        INPI enrichi seulement
                                    </button>
                                </div>

                                {/* Filtre reprise M&A */}
                                <div>
                                    <label className="mb-1.5 block text-xs font-medium text-muted-foreground">
                                        Reprise M&amp;A
                                    </label>
                                    <button
                                        onClick={() =>
                                            setFilter(
                                                'has_opportunity',
                                                !filters.has_opportunity,
                                            )
                                        }
                                        className={`flex w-full items-center gap-2 rounded-md border px-3 py-2 text-sm transition-colors ${
                                            filters.has_opportunity
                                                ? 'border-amber-300 bg-amber-50 font-medium text-amber-700'
                                                : 'border-border bg-background text-muted-foreground hover:bg-muted'
                                        }`}
                                    >
                                        <Star className="h-4 w-4" />
                                        Avec score M&amp;A seulement
                                    </button>
                                </div>

                                {/* Résultats par page */}
                                <div>
                                    <label className="mb-1.5 block text-xs font-medium text-muted-foreground">
                                        Résultats / page
                                    </label>
                                    <Select
                                        value={String(filters.per_page)}
                                        onValueChange={(v) => {
                                            setFilter(
                                                'per_page',
                                                parseInt(v, 10),
                                            );
                                            setPage(1);
                                        }}
                                    >
                                        <SelectTrigger className="text-sm">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="25">
                                                25
                                            </SelectItem>
                                            <SelectItem value="50">
                                                50
                                            </SelectItem>
                                            <SelectItem value="100">
                                                100
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                            </div>

                            {hasActiveFilters && (
                                <div className="mt-3 flex justify-end border-t pt-3">
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={resetFilters}
                                        className="text-xs text-muted-foreground"
                                    >
                                        <X className="mr-1 h-3.5 w-3.5" />
                                        Réinitialiser les filtres
                                    </Button>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                )}

                {/* Tableau */}
                <div className="overflow-hidden rounded-lg border bg-card">
                    <Table>
                        <TableHeader>
                            <TableRow className="bg-muted/40 hover:bg-muted/40">
                                <TableHead>Raison sociale</TableHead>
                                <TableHead className="w-[100px]">
                                    SIREN
                                </TableHead>
                                <TableHead>
                                    <button
                                        onClick={() =>
                                            toggleSort('type_signal')
                                        }
                                        className="flex items-center hover:text-foreground"
                                    >
                                        Type signal
                                        <SortIcon
                                            col="type_signal"
                                            sortBy={filters.sort_by}
                                            sortDir={filters.sort_dir}
                                        />
                                    </button>
                                </TableHead>
                                <TableHead>Sous-type</TableHead>
                                <TableHead>
                                    <button
                                        onClick={() =>
                                            toggleSort('date_signal')
                                        }
                                        className="flex items-center hover:text-foreground"
                                    >
                                        Date
                                        <SortIcon
                                            col="date_signal"
                                            sortBy={filters.sort_by}
                                            sortDir={filters.sort_dir}
                                        />
                                    </button>
                                </TableHead>
                                <TableHead>NAF</TableHead>
                                <TableHead>Effectif</TableHead>
                                <TableHead>Dpt</TableHead>
                                <TableHead>
                                    <button
                                        onClick={() =>
                                            toggleSort('capital_social')
                                        }
                                        className="flex items-center whitespace-nowrap hover:text-foreground"
                                    >
                                        Capital
                                        <SortIcon
                                            col="capital_social"
                                            sortBy={filters.sort_by}
                                            sortDir={filters.sort_dir}
                                        />
                                    </button>
                                </TableHead>
                                <TableHead>Prix</TableHead>
                                <TableHead>CA</TableHead>
                                <TableHead>Dirigeant</TableHead>
                                <TableHead>Enrichissement</TableHead>
                                <TableHead>Reprise M&A</TableHead>
                                <TableHead>Source</TableHead>
                            </TableRow>
                        </TableHeader>

                        <TableBody>
                            {isLoading ? (
                                <TableRow>
                                    <TableCell
                                        colSpan={15}
                                        className="h-48 text-center"
                                    >
                                        <div className="flex flex-col items-center gap-2 text-muted-foreground">
                                            <Loader2 className="h-6 w-6 animate-spin" />
                                            <span className="text-sm">
                                                Chargement...
                                            </span>
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ) : entreprises.data.length === 0 ? (
                                <TableRow>
                                    <TableCell
                                        colSpan={15}
                                        className="h-48 text-center"
                                    >
                                        <div className="flex flex-col items-center gap-2 text-muted-foreground">
                                            <Building2 className="h-8 w-8 opacity-30" />
                                            <p className="text-sm font-medium">
                                                Aucune entreprise trouvée
                                            </p>
                                            {hasActiveFilters && (
                                                <button
                                                    onClick={resetFilters}
                                                    className="text-xs text-primary hover:underline"
                                                >
                                                    Réinitialiser les filtres
                                                </button>
                                            )}
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ) : (
                                entreprises.data.map((row, idx) => (
                                    <TableRow
                                        key={`${row.siren}-${row.type_signal}-${idx}`}
                                        className="cursor-pointer hover:bg-muted/30 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                                        role="link"
                                        tabIndex={0}
                                        onClick={() => {
                                            router.visit(
                                                `/module-cessions/cessions/${row.siren}`,
                                            );
                                        }}
                                        onKeyDown={(event) => {
                                            if (
                                                event.target !==
                                                event.currentTarget
                                            ) {
                                                return;
                                            }
                                            if (
                                                event.key === 'Enter' ||
                                                event.key === ' '
                                            ) {
                                                event.preventDefault();
                                                router.visit(
                                                    `/module-cessions/cessions/${row.siren}`,
                                                );
                                            }
                                        }}
                                    >
                                        {/* Raison sociale */}
                                        <TableCell>
                                            <div className="flex flex-col gap-0.5">
                                                <span className="text-sm font-medium">
                                                    {row.raison_sociale ?? '—'}
                                                </span>
                                                {row.forme_juridique && (
                                                    <span className="text-[10px] text-muted-foreground">
                                                        {row.forme_juridique}
                                                    </span>
                                                )}
                                            </div>
                                        </TableCell>

                                        {/* SIREN */}
                                        <TableCell className="font-mono text-xs text-muted-foreground">
                                            {row.siren}
                                        </TableCell>

                                        {/* Type signal */}
                                        <TableCell>
                                            <div className="flex flex-col gap-0.5">
                                                <TypeBadge
                                                    type={row.type_signal}
                                                    source={row.source}
                                                />
                                                {row.cession_type ===
                                                    'judiciaire' && (
                                                    <span className="text-[10px] font-medium text-red-600">
                                                        Judiciaire
                                                    </span>
                                                )}
                                                {row.cession_type ===
                                                    'amiable' && (
                                                    <span className="text-[10px] font-medium text-green-600">
                                                        Amiable
                                                    </span>
                                                )}
                                            </div>
                                        </TableCell>

                                        {/* Sous-type */}
                                        <TableCell>
                                            <span className="text-xs text-muted-foreground">
                                                {row.sous_type ?? '—'}
                                            </span>
                                        </TableCell>

                                        {/* Date */}
                                        <TableCell className="text-sm whitespace-nowrap text-muted-foreground">
                                            {formatDate(row.date_signal)}
                                        </TableCell>

                                        {/* NAF */}
                                        <TableCell className="font-mono text-xs text-muted-foreground">
                                            {row.code_naf ?? '—'}
                                        </TableCell>

                                        {/* Effectif */}
                                        <TableCell className="text-xs text-muted-foreground">
                                            {row.tranche_effectif ?? '—'}
                                        </TableCell>

                                        {/* Département */}
                                        <TableCell className="text-xs font-medium">
                                            {row.code_postal
                                                ? row.code_postal.slice(0, 2)
                                                : '—'}
                                        </TableCell>

                                        {/* Capital social */}
                                        <TableCell className="text-xs whitespace-nowrap text-muted-foreground tabular-nums">
                                            {formatCapital(row.capital_social)}
                                        </TableCell>

                                        {/* Prix de cession */}
                                        <TableCell className="text-xs whitespace-nowrap tabular-nums">
                                            {row.prix_cession ? (
                                                <span className="font-medium text-green-700 dark:text-green-400">
                                                    {new Intl.NumberFormat(
                                                        'fr-FR',
                                                        {
                                                            style: 'currency',
                                                            currency: 'EUR',
                                                            maximumFractionDigits: 0,
                                                        },
                                                    ).format(row.prix_cession)}
                                                </span>
                                            ) : (
                                                <span className="text-muted-foreground/40">
                                                    —
                                                </span>
                                            )}
                                        </TableCell>

                                        {/* CA dernier exercice */}
                                        <TableCell className="text-xs whitespace-nowrap tabular-nums">
                                            {row.latest_revenue != null ? (
                                                <div className="flex flex-col gap-0">
                                                    <span className="font-medium">
                                                        {formatCapital(
                                                            row.latest_revenue,
                                                        )}
                                                    </span>
                                                    {row.latest_fiscal_year && (
                                                        <span className="text-[10px] text-muted-foreground">
                                                            {
                                                                row.latest_fiscal_year
                                                            }
                                                        </span>
                                                    )}
                                                </div>
                                            ) : (
                                                <span className="text-muted-foreground/40">
                                                    —
                                                </span>
                                            )}
                                        </TableCell>

                                        {/* Dirigeant */}
                                        <TableCell>
                                            {row.nom_dirigeant ? (
                                                <div className="flex flex-col gap-0">
                                                    <span className="text-xs font-medium">
                                                        {row.nom_dirigeant}
                                                    </span>
                                                    {row.fonction_dirigeant && (
                                                        <span className="text-[10px] text-muted-foreground">
                                                            {
                                                                row.fonction_dirigeant
                                                            }
                                                        </span>
                                                    )}
                                                    {(() => {
                                                        const age = calcAge(
                                                            row.date_naissance_dirigeant,
                                                        );
                                                        return age ? (
                                                            <span className="text-[10px] text-muted-foreground/70">
                                                                {age} ans
                                                            </span>
                                                        ) : null;
                                                    })()}
                                                </div>
                                            ) : (
                                                <span className="text-xs text-muted-foreground/50">
                                                    —
                                                </span>
                                            )}
                                        </TableCell>

                                        {/* Enrichissement */}
                                        <TableCell>
                                            <EnrichmentBadge
                                                sireneEnriched={row.is_enriched}
                                                inpiEnriched={
                                                    row.is_inpi_enriched
                                                }
                                                hasBilans={
                                                    row.inpi_has_bilans_pdf
                                                }
                                                nbEtablissements={
                                                    row.nb_etablissements
                                                }
                                            />
                                        </TableCell>

                                        {/* Reprise M&A */}
                                        <TableCell>
                                            <OpportunityBadge
                                                score={row.opportunity_score}
                                                level={row.opportunity_level}
                                                siren={row.siren}
                                            />
                                        </TableCell>

                                        {/* Source */}
                                        <TableCell>
                                            <SourceBadge source={row.source} />
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </div>

                {/* Pagination */}
                {entreprises.last_page > 1 && (
                    <div className="flex items-center justify-between">
                        <span className="text-xs text-muted-foreground">
                            Page {entreprises.current_page} /{' '}
                            {entreprises.last_page} (
                            {entreprises.total.toLocaleString('fr-FR')}{' '}
                            résultats)
                        </span>
                        <Pagination>
                            <PaginationContent>
                                <PaginationItem>
                                    <PaginationPrevious
                                        onClick={() =>
                                            goToPage(
                                                Math.max(
                                                    1,
                                                    entreprises.current_page -
                                                        1,
                                                ),
                                            )
                                        }
                                        className={
                                            entreprises.current_page === 1
                                                ? 'pointer-events-none opacity-50'
                                                : 'cursor-pointer'
                                        }
                                    />
                                </PaginationItem>
                                {renderPageLinks()}
                                <PaginationItem>
                                    <PaginationNext
                                        onClick={() =>
                                            goToPage(
                                                Math.min(
                                                    entreprises.last_page,
                                                    entreprises.current_page +
                                                        1,
                                                ),
                                            )
                                        }
                                        className={
                                            entreprises.current_page ===
                                            entreprises.last_page
                                                ? 'pointer-events-none opacity-50'
                                                : 'cursor-pointer'
                                        }
                                    />
                                </PaginationItem>
                            </PaginationContent>
                        </Pagination>
                    </div>
                )}
            </div>
        </AppSidebarLayout>
    );
}
