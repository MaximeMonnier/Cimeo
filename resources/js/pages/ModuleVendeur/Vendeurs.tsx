import { router } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { useRef, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import {
    Pagination,
    PaginationContent,
    PaginationEllipsis,
    PaginationItem,
    PaginationLink,
    PaginationNext,
    PaginationPrevious,
} from '@/components/ui/pagination';
import SortIcon from '@/components/common/SortIcon';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { getAgeZone, getLevelBadgeClass, getLevelLabel } from '@/lib/utils';
import { familleLabel, nafLabel } from '@/utils/nafUtils';
import { route } from 'ziggy-js';

// Types

interface VendeurRow {
    siren: string;
    raison_sociale: string | null;
    code_naf: string | null;
    date_naissance_dirigeant: string | null;
    nom_dirigeant: string | null;
    fonction_dirigeant: string | null;
    code_postal: string | null;
    nb_signaux: number;
    dernier_signal: string | null;
    types_signaux: string | null;
    opportunity_score: number | null;
    opportunity_level: string | null;
    company_id: number | null;
    health_status: string | null;
    effectifs: number | null;
    valuation_median: number | null;
    vendeur_score: number | null;
    vendeur_level: string | null;
    vendeur_confidence: string | null;
    has_active_listing: boolean;
}

interface Filters {
    famille: string;
    departement: string;
    age_min: number | null;
    age_max: number | null;
    nb_signaux_min: number | null;
    has_score: boolean;
    has_listing: boolean;
    include_patrimonial: boolean;
    search: string;
    page: number;
    sort_by: string;
    sort_dir: 'asc' | 'desc';
    per_page: number;
}

interface PageProps {
    vendeurs: {
        data: VendeurRow[];
        total: number;
        per_page: number;
        current_page: number;
        last_page: number;
    };
    filters: Filters;
    familles: string[];
    departements: string[];
    listing_count: number;
    /** Lignes écartées par défaut — affiché en permanence, cf. la case « sociétés de détention ». */
    patrimonial_count: number;
}

// Helpers

const SIGNAL_BADGE: Record<string, string> = {
    direction: 'bg-blue-100 text-blue-700 border-blue-200',
    capital:   'bg-yellow-100 text-yellow-700 border-yellow-200',
    siege:     'bg-orange-100 text-orange-700 border-orange-200',
    activite:  'bg-purple-100 text-purple-700 border-purple-200',
    autre:     'bg-gray-100 text-gray-600 border-gray-200',
};

const SIGNAL_LABEL: Record<string, string> = {
    direction: 'Direction',
    capital:   'Capital',
    siege:     'Siège',
    activite:  'Activité',
    autre:     'Autre',
};

const HEALTH_BADGE: Record<string, string> = {
    liquidation:          'bg-red-100 text-red-700 border-red-200',
    judicial_recovery:    'bg-orange-100 text-orange-700 border-orange-200',
    collective_procedure: 'bg-yellow-100 text-yellow-700 border-yellow-200',
    in_difficulty:        'bg-amber-100 text-amber-700 border-amber-200',
    healthy:              'bg-green-100 text-green-700 border-green-200',
    unknown:              'bg-gray-100 text-gray-600 border-gray-200',
};

const HEALTH_LABEL: Record<string, string> = {
    liquidation:          'Liquidation',
    judicial_recovery:    'Redressement',
    collective_procedure: 'Procédure',
    in_difficulty:        'Difficulté',
    healthy:              'Saine',
    unknown:              'Inconnu',
};

const VENDEUR_LEVEL_BADGE: Record<string, string> = {
    tres_probable: 'bg-green-100 text-green-700 border-green-300',
    probable:      'bg-blue-100 text-blue-700 border-blue-200',
    possible:      'bg-yellow-100 text-yellow-700 border-yellow-200',
    faible:        'bg-gray-100 text-gray-600 border-gray-200',
};

function calcAge(dateStr: string | null): number | null {
    if (!dateStr) return null;
    try {
        const parts = dateStr.substring(0, 7).split('-');
        if (parts.length < 2) return null;
        const birth = new Date(parseInt(parts[0]), parseInt(parts[1]) - 1, 1);
        const now   = new Date();
        const age   = now.getFullYear() - birth.getFullYear()
                    - (now < new Date(now.getFullYear(), birth.getMonth(), birth.getDate()) ? 1 : 0);
        return age < 18 || age > 110 ? null : age;
    } catch {
        return null;
    }
}

function uniqueSignals(typesStr: string | null): string[] {
    if (!typesStr) return [];
    return [...new Set(typesStr.split(',').filter(Boolean))];
}

function formatValuation(v: number | null): string | null {
    if (v === null || v === undefined) return null;
    if (v >= 1_000_000) return `${(v / 1_000_000).toFixed(1)} M€`;
    if (v >= 1_000) return `${Math.round(v / 1_000)} k€`;
    return `${v} €`;
}

// Composant SortIcon

// Page

export default function Vendeurs({ vendeurs, filters: initialFilters, familles, departements, listing_count, patrimonial_count }: PageProps) {
    const [famille,     setFamille]     = useState(initialFilters.famille ?? '');
    const [departement, setDepartement] = useState(initialFilters.departement ?? '');
    const [ageMin,      setAgeMin]      = useState<string>(initialFilters.age_min?.toString() ?? '');
    const [ageMax,      setAgeMax]      = useState<string>(initialFilters.age_max?.toString() ?? '');
    const [nbSignaux,   setNbSignaux]   = useState<string>(initialFilters.nb_signaux_min?.toString() ?? '');
    const [hasScore,    setHasScore]    = useState(initialFilters.has_score ?? false);
    const [hasListing,  setHasListing]  = useState(initialFilters.has_listing ?? false);
    const [inclPatrimonial, setInclPatrimonial] = useState(initialFilters.include_patrimonial ?? false);
    const [searchInput, setSearchInput] = useState(initialFilters.search ?? '');
    const [isLoading,   setIsLoading]   = useState(false);
    const searchTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

    const currentSortBy  = initialFilters.sort_by ?? 'nb_signaux';
    const currentSortDir = initialFilters.sort_dir ?? 'desc';
    const currentPerPage = initialFilters.per_page ?? 25;

    const doVisit = (updates: Partial<{
        famille: string; departement: string; age_min: string; age_max: string;
        nb_signaux_min: string; has_score: boolean; has_listing: boolean;
        include_patrimonial: boolean; search: string; page: number;
        sort_by: string; sort_dir: 'asc' | 'desc'; per_page: number;
    }> = {}) => {
        const params: Record<string, string | number | boolean> = {};
        const f   = updates.famille        !== undefined ? updates.famille        : famille;
        const d   = updates.departement    !== undefined ? updates.departement    : departement;
        const am  = updates.age_min        !== undefined ? updates.age_min        : ageMin;
        const ax  = updates.age_max        !== undefined ? updates.age_max        : ageMax;
        const ns  = updates.nb_signaux_min !== undefined ? updates.nb_signaux_min : nbSignaux;
        const hs  = updates.has_score      !== undefined ? updates.has_score      : hasScore;
        const hl  = updates.has_listing    !== undefined ? updates.has_listing    : hasListing;
        const ip  = updates.include_patrimonial !== undefined ? updates.include_patrimonial : inclPatrimonial;
        const s   = updates.search         !== undefined ? updates.search         : searchInput;
        const pg  = updates.page           !== undefined ? updates.page           : 1;
        const sb  = updates.sort_by        !== undefined ? updates.sort_by        : currentSortBy;
        const sd  = updates.sort_dir       !== undefined ? updates.sort_dir       : currentSortDir;
        const pp  = updates.per_page       !== undefined ? updates.per_page       : currentPerPage;

        if (f)      params.famille        = f;
        if (d)      params.departement    = d;
        if (am)     params.age_min        = am;
        if (ax)     params.age_max        = ax;
        if (ns)     params.nb_signaux_min = ns;
        if (hs)     params.has_score      = '1';
        if (hl)     params.has_listing    = '1';
        if (ip)     params.include_patrimonial = '1';
        if (s)      params.search         = s;
        if (pg > 1) params.page           = pg;
        params.sort_by  = sb;
        params.sort_dir = sd;
        params.per_page = pp;

        router.visit(route('module-vendeur.vendeurs'), {
            data: params,
            only: ['vendeurs', 'filters'],
            preserveState: true,
            preserveScroll: true,
            onStart:  () => setIsLoading(true),
            onFinish: () => setIsLoading(false),
        });
    };

    const handleSearchChange = (value: string) => {
        setSearchInput(value);
        if (searchTimer.current) clearTimeout(searchTimer.current);
        searchTimer.current = setTimeout(() => doVisit({ search: value }), 400);
    };

    const toggleSort = (col: string) => {
        const newDir = currentSortBy === col && currentSortDir === 'desc' ? 'asc' : 'desc';
        doVisit({ sort_by: col, sort_dir: newDir, page: 1 });
    };

    const hasActiveFilters = famille || departement || ageMin || ageMax || nbSignaux || hasScore || hasListing || inclPatrimonial || searchInput;

    const SortTh = ({ col, label, className = '' }: { col: string; label: string; className?: string }) => {
        const ariaSort = currentSortBy === col ? (currentSortDir === 'asc' ? 'ascending' : 'descending') : 'none';

        return (
            <th className={`py-3 px-4 font-medium text-muted-foreground ${className}`} aria-sort={ariaSort}>
                <button
                    type="button"
                    className="inline-flex items-center hover:text-foreground transition-colors"
                    onClick={() => toggleSort(col)}
                >
                    {label}
                    <SortIcon col={col} sortBy={currentSortBy} sortDir={currentSortDir} />
                </button>
            </th>
        );
    };

    const renderPageLinks = (cur: number, last: number, goTo: (p: number) => void) => {
        const pages: (number | 'ellipsis')[] = [];
        if (last <= 7) {
            for (let i = 1; i <= last; i++) pages.push(i);
        } else if (cur <= 4) {
            pages.push(1, 2, 3, 4, 5, 'ellipsis', last);
        } else if (cur >= last - 3) {
            pages.push(1, 'ellipsis', last - 4, last - 3, last - 2, last - 1, last);
        } else {
            pages.push(1, 'ellipsis', cur - 1, cur, cur + 1, 'ellipsis', last);
        }
        return pages.map((p, i) =>
            p === 'ellipsis' ? (
                <PaginationItem key={`e${i}`}><PaginationEllipsis /></PaginationItem>
            ) : (
                <PaginationItem key={p}>
                    <PaginationLink isActive={p === cur} onClick={() => goTo(p)} className="cursor-pointer">
                        {p}
                    </PaginationLink>
                </PaginationItem>
            )
        );
    };

    return (
        <AppSidebarLayout>
            <div className="space-y-6 p-6">

                {/* ── En-tête ── */}
                <div className="flex items-start justify-between flex-wrap gap-4">
                    <div>
                        <h1 className="text-3xl font-bold mb-1">Vendeurs potentiels</h1>
                        <p className="text-muted-foreground">
                            Entreprises avec des signaux de cession imminente — modifications BODACC sans cession enregistrée (24 mois)
                        </p>
                    </div>
                    <span className="text-sm text-muted-foreground self-end">
                        {vendeurs.total.toLocaleString('fr-FR')} entreprises
                    </span>
                </div>

                {/* ── Filtres ── */}
                <div className="rounded-lg border bg-card p-4 shadow-sm">
                    <div className="flex flex-wrap gap-3 items-end">

                        {/* Recherche */}
                        <div className="flex flex-col gap-1">
                            <label className="text-xs font-medium text-muted-foreground">Recherche</label>
                            <input
                                type="text"
                                value={searchInput}
                                onChange={e => handleSearchChange(e.target.value)}
                                placeholder="Nom ou SIREN…"
                                className="text-sm border rounded-md px-3 py-1.5 bg-background h-9 w-48"
                            />
                        </div>

                        {/* Secteur */}
                        <div className="flex flex-col gap-1">
                            <label className="text-xs font-medium text-muted-foreground">Secteur</label>
                            <select
                                value={famille}
                                onChange={e => { setFamille(e.target.value); doVisit({ famille: e.target.value }); }}
                                className="text-sm border rounded-md px-3 py-1.5 bg-background h-9"
                            >
                                <option value="">Tous les secteurs</option>
                                {familles.map(f => <option key={f} value={f}>{familleLabel(f)}</option>)}
                            </select>
                        </div>

                        {/* Département */}
                        <div className="flex flex-col gap-1">
                            <label className="text-xs font-medium text-muted-foreground">Département</label>
                            <select
                                value={departement}
                                onChange={e => { setDepartement(e.target.value); doVisit({ departement: e.target.value }); }}
                                className="text-sm border rounded-md px-3 py-1.5 bg-background h-9"
                            >
                                <option value="">Tous les dép.</option>
                                {departements.map(d => <option key={d} value={d}>Dép. {d}</option>)}
                            </select>
                        </div>

                        {/* Âge dirigeant */}
                        <div className="flex flex-col gap-1">
                            <label className="text-xs font-medium text-muted-foreground">Âge dirigeant</label>
                            <div className="flex items-center gap-1.5">
                                <input
                                    type="number"
                                    value={ageMin}
                                    onChange={e => setAgeMin(e.target.value)}
                                    onBlur={() => doVisit({ age_min: ageMin })}
                                    placeholder="Min"
                                    min={18} max={110}
                                    className="text-sm border rounded-md px-2 py-1.5 bg-background h-9 w-16"
                                />
                                <span className="text-muted-foreground text-xs">–</span>
                                <input
                                    type="number"
                                    value={ageMax}
                                    onChange={e => setAgeMax(e.target.value)}
                                    onBlur={() => doVisit({ age_max: ageMax })}
                                    placeholder="Max"
                                    min={18} max={110}
                                    className="text-sm border rounded-md px-2 py-1.5 bg-background h-9 w-16"
                                />
                            </div>
                        </div>

                        {/* Signaux min */}
                        <div className="flex flex-col gap-1">
                            <label className="text-xs font-medium text-muted-foreground">Signaux min.</label>
                            <select
                                value={nbSignaux}
                                onChange={e => { setNbSignaux(e.target.value); doVisit({ nb_signaux_min: e.target.value }); }}
                                className="text-sm border rounded-md px-3 py-1.5 bg-background h-9"
                            >
                                <option value="">Tous</option>
                                <option value="2">2+</option>
                                <option value="3">3+</option>
                                <option value="5">5+</option>
                            </select>
                        </div>

                        {/* Croisé Module Reprise */}
                        <label className="flex items-center gap-2 text-sm cursor-pointer h-9 pb-0.5">
                            <input
                                type="checkbox"
                                checked={hasScore}
                                onChange={e => { setHasScore(e.target.checked); doVisit({ has_score: e.target.checked }); }}
                                className="rounded"
                            />
                            Croisé Module Reprise
                        </label>

                        {/* Annonces officielles uniquement */}
                        <label className="flex items-center gap-2 text-sm cursor-pointer h-9 pb-0.5">
                            <input
                                type="checkbox"
                                checked={hasListing}
                                onChange={e => { setHasListing(e.target.checked); doVisit({ has_listing: e.target.checked }); }}
                                className="rounded"
                            />
                            Annonces officielles
                            {listing_count > 0 && (
                                <span className="text-xs text-muted-foreground">({listing_count})</span>
                            )}
                        </label>

                        {/* Sociétés de détention (SCI, holdings) — écartées par défaut, rappelables.
                            Le nombre est affiché en permanence : c'est ce que la liste NE montre pas,
                            et l'ignorer fait conclure que la plateforme n'a pas la société cherchée. */}
                        <label className="flex items-center gap-2 text-sm cursor-pointer h-9 pb-0.5">
                            <input
                                type="checkbox"
                                checked={inclPatrimonial}
                                onChange={e => { setInclPatrimonial(e.target.checked); doVisit({ include_patrimonial: e.target.checked }); }}
                                className="rounded"
                            />
                            <span title="SCI, sociétés foncières et holdings sans salarié ni chiffre d'affaires : un patrimoine détenu, pas une entreprise à céder.">
                                Inclure les sociétés de détention
                            </span>
                            {patrimonial_count > 0 && (
                                <span className="text-xs text-muted-foreground">
                                    ({patrimonial_count.toLocaleString('fr-FR')})
                                </span>
                            )}
                        </label>

                        {hasActiveFilters && (
                            <button
                                onClick={() => {
                                    setFamille(''); setDepartement(''); setAgeMin(''); setAgeMax('');
                                    setNbSignaux(''); setHasScore(false); setHasListing(false); setSearchInput('');
                                    setInclPatrimonial(false);
                                    doVisit({ famille: '', departement: '', age_min: '', age_max: '', nb_signaux_min: '', has_score: false, has_listing: false, include_patrimonial: false, search: '' });
                                }}
                                className="text-xs text-muted-foreground hover:text-foreground underline h-9 flex items-center"
                            >
                                Réinitialiser
                            </button>
                        )}
                    </div>
                </div>

                {/* ── Table ── */}
                <div className="rounded-lg border bg-card shadow-sm overflow-hidden">

                    {/* Toolbar : résultats + per_page */}
                    <div className="flex items-center justify-between px-4 py-3 border-b bg-muted/20">
                        <span className="text-sm text-muted-foreground">
                            {vendeurs.total.toLocaleString('fr-FR')} résultats
                            {vendeurs.last_page > 1 && ` — page ${vendeurs.current_page}/${vendeurs.last_page}`}
                        </span>
                        <div className="flex items-center gap-2">
                            <span className="text-xs text-muted-foreground">Par page</span>
                            <select
                                value={currentPerPage}
                                onChange={e => doVisit({ per_page: parseInt(e.target.value), page: 1 })}
                                className="text-xs border rounded px-2 py-1 bg-background"
                            >
                                <option value={25}>25</option>
                                <option value={50}>50</option>
                                <option value={100}>100</option>
                            </select>
                        </div>
                    </div>

                    {isLoading ? (
                        <div className="flex items-center justify-center py-16">
                            <Loader2 className="h-6 w-6 animate-spin text-muted-foreground" />
                        </div>
                    ) : vendeurs.data.length === 0 ? (
                        <div className="py-12 text-center text-sm text-muted-foreground">Aucun résultat</div>
                    ) : (
                        <>
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead className="border-b bg-muted/30">
                                        <tr>
                                            <SortTh col="raison_sociale" label="Entreprise" className="text-left" />
                                            <th className="py-3 px-4 text-left font-medium text-muted-foreground">Statut</th>
                                            <th className="py-3 px-4 text-left font-medium text-muted-foreground">Secteur</th>
                                            <SortTh col="age_dirigeant" label="Dirigeant" className="text-left" />
                                            <th className="py-3 px-4 text-right font-medium text-muted-foreground">Dép.</th>
                                            <th className="py-3 px-4 text-right font-medium text-muted-foreground">Effectifs</th>
                                            <SortTh col="nb_signaux" label="Signaux" className="text-left" />
                                            <SortTh col="dernier_signal" label="Dernier signal" className="text-right" />
                                            <th className="py-3 px-4 text-right font-medium text-muted-foreground">Valorisation</th>
                                            <SortTh col="vendeur_score" label="Prob. cession" className="text-right" />
                                            <SortTh col="score" label="Score M&A" className="text-right" />
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {vendeurs.data.map(row => {
                                            const age     = calcAge(row.date_naissance_dirigeant);
                                            const signals = uniqueSignals(row.types_signaux);
                                            const valStr  = formatValuation(row.valuation_median);
                                            return (
                                                <tr
                                                    key={row.siren}
                                                    role="link"
                                                    tabIndex={0}
                                                    className="border-b last:border-0 hover:bg-muted/30 transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                                                    onClick={() => router.visit(route('module-vendeur.vendeur-detail', { siren: row.siren }))}
                                                    onKeyDown={(event) => {
                                                        if (event.key === 'Enter' || event.key === ' ') {
                                                            event.preventDefault();
                                                            router.visit(route('module-vendeur.vendeur-detail', { siren: row.siren }));
                                                        }
                                                    }}
                                                >
                                                    {/* Entreprise */}
                                                    <td className="py-3 px-4">
                                                        <div className="font-medium">{row.raison_sociale ?? row.siren}</div>
                                                        {row.has_active_listing && (
                                                            <span className="inline-flex items-center gap-1 rounded px-1.5 py-0.5 text-[10px] font-semibold bg-red-100 text-red-700 border border-red-200">
                                                                En vente
                                                            </span>
                                                        )}
                                                        <div className="text-xs text-muted-foreground font-mono">{row.siren}</div>
                                                    </td>

                                                    {/* Statut */}
                                                    <td className="py-3 px-4">
                                                        {row.health_status ? (
                                                            <Badge
                                                                variant="outline"
                                                                className={`text-xs px-1.5 py-0 ${HEALTH_BADGE[row.health_status] ?? HEALTH_BADGE.unknown}`}
                                                            >
                                                                {HEALTH_LABEL[row.health_status] ?? row.health_status}
                                                            </Badge>
                                                        ) : (
                                                            <span className="text-muted-foreground text-xs">—</span>
                                                        )}
                                                    </td>

                                                    {/* Secteur */}
                                                    <td className="py-3 px-4">
                                                        {row.code_naf ? (
                                                            <div>
                                                                <div className="text-xs">{nafLabel(row.code_naf)}</div>
                                                                <div className="text-xs text-muted-foreground font-mono">{row.code_naf}</div>
                                                            </div>
                                                        ) : (
                                                            <span className="text-muted-foreground text-xs">—</span>
                                                        )}
                                                    </td>

                                                    {/* Dirigeant */}
                                                    <td className="py-3 px-4">
                                                        {row.nom_dirigeant ? (
                                                            <div>
                                                                <div className="text-xs">{row.nom_dirigeant}</div>
                                                                {row.fonction_dirigeant && (
                                                                    <div className="text-xs text-muted-foreground">{row.fonction_dirigeant}</div>
                                                                )}
                                                                {age !== null && (
                                                                    <span
                                                                        title={getAgeZone(age)?.label || undefined}
                                                                        className={`inline-block text-xs tabular-nums px-1.5 py-0.5 rounded border mt-0.5 ${getAgeZone(age)?.className}`}
                                                                    >
                                                                        {age} ans
                                                                    </span>
                                                                )}
                                                            </div>
                                                        ) : (
                                                            <span className="text-muted-foreground text-xs">—</span>
                                                        )}
                                                    </td>

                                                    {/* Département */}
                                                    <td className="py-3 px-4 text-right text-xs text-muted-foreground tabular-nums">
                                                        {row.code_postal ?? '—'}
                                                    </td>

                                                    {/* Effectifs */}
                                                    <td className="py-3 px-4 text-right text-xs tabular-nums">
                                                        {row.effectifs !== null && row.effectifs !== undefined
                                                            ? row.effectifs.toLocaleString('fr-FR')
                                                            : <span className="text-muted-foreground">—</span>
                                                        }
                                                    </td>

                                                    {/* Signaux */}
                                                    <td className="py-3 px-4">
                                                        <div className="flex flex-wrap gap-1 items-center">
                                                            <span className={`text-xs font-semibold tabular-nums mr-1 ${row.nb_signaux >= 3 ? 'text-orange-600' : 'text-foreground'}`}>
                                                                {row.nb_signaux}×
                                                            </span>
                                                            {signals.slice(0, 3).map(type => (
                                                                <Badge
                                                                    key={type}
                                                                    variant="outline"
                                                                    className={`text-xs px-1.5 py-0 ${SIGNAL_BADGE[type] ?? SIGNAL_BADGE.autre}`}
                                                                >
                                                                    {SIGNAL_LABEL[type] ?? type}
                                                                </Badge>
                                                            ))}
                                                        </div>
                                                    </td>

                                                    {/* Dernier signal */}
                                                    <td className="py-3 px-4 text-right text-xs text-muted-foreground whitespace-nowrap">
                                                        {row.dernier_signal
                                                            ? new Date(row.dernier_signal).toLocaleDateString('fr-FR', { month: 'short', year: 'numeric' })
                                                            : '—'
                                                        }
                                                    </td>

                                                    {/* Valorisation */}
                                                    <td className="py-3 px-4 text-right">
                                                        {valStr ? (
                                                            <span className="text-xs tabular-nums text-muted-foreground">{valStr}</span>
                                                        ) : (
                                                            <span className="text-muted-foreground text-xs">—</span>
                                                        )}
                                                    </td>

                                                    {/* Prob. cession */}
                                                    <td className="py-3 px-4 text-right">
                                                        {row.vendeur_score !== null && row.vendeur_level ? (
                                                            <div className="flex flex-col items-end gap-0.5">
                                                                <Badge
                                                                    variant="outline"
                                                                    className={`text-xs px-1.5 py-0 ${VENDEUR_LEVEL_BADGE[row.vendeur_level] ?? VENDEUR_LEVEL_BADGE.faible}`}
                                                                >
                                                                    {getLevelLabel(row.vendeur_level)}
                                                                </Badge>
                                                                <span className="text-[10px] tabular-nums text-muted-foreground">{row.vendeur_score}/100</span>
                                                            </div>
                                                        ) : (
                                                            <span className="text-muted-foreground text-xs">—</span>
                                                        )}
                                                    </td>

                                                    {/* Score M&A */}
                                                    <td className="py-3 px-4 text-right">
                                                        {row.opportunity_score !== null ? (
                                                            <a
                                                                href={`/entreprise/${row.siren}`}
                                                                onClick={e => e.stopPropagation()}
                                                            >
                                                                <Badge className={getLevelBadgeClass(row.opportunity_level ?? 'low')}>
                                                                    {row.opportunity_score}/100
                                                                </Badge>
                                                            </a>
                                                        ) : (
                                                            <span className="text-muted-foreground text-xs">—</span>
                                                        )}
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>

                            {/* Pagination */}
                            {vendeurs.last_page > 1 && (
                                <div className="flex items-center justify-between px-4 py-3 border-t bg-muted/20">
                                    <span className="text-xs text-muted-foreground">
                                        Page {vendeurs.current_page} / {vendeurs.last_page}
                                        {' '}({vendeurs.total.toLocaleString('fr-FR')} résultats)
                                    </span>
                                    <Pagination>
                                        <PaginationContent>
                                            <PaginationItem>
                                                <PaginationPrevious
                                                    onClick={() => doVisit({ page: vendeurs.current_page - 1 })}
                                                    className={vendeurs.current_page === 1 ? 'pointer-events-none opacity-50' : 'cursor-pointer'}
                                                />
                                            </PaginationItem>
                                            {renderPageLinks(
                                                vendeurs.current_page,
                                                vendeurs.last_page,
                                                (p) => doVisit({ page: p }),
                                            )}
                                            <PaginationItem>
                                                <PaginationNext
                                                    onClick={() => doVisit({ page: vendeurs.current_page + 1 })}
                                                    className={vendeurs.current_page === vendeurs.last_page ? 'pointer-events-none opacity-50' : 'cursor-pointer'}
                                                />
                                            </PaginationItem>
                                        </PaginationContent>
                                    </Pagination>
                                </div>
                            )}
                        </>
                    )}
                </div>

            </div>
        </AppSidebarLayout>
    );
}
