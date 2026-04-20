<<<<<<< HEAD
import { Link, router } from '@inertiajs/react';
=======
import { router } from '@inertiajs/react';
import { ArrowUpDown, ChevronDown, ChevronUp, Loader2 } from 'lucide-react';
>>>>>>> 7ff25b6 (ajout de pagination pour filtre et tableaux)
import { useState } from 'react';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { route } from 'ziggy-js';

// ─── Types ────────────────────────────────────────────────────────────────────

interface AcquereurRow {
    nom: string;
    siren: string;
    type_personne: 'pm' | 'pi' | 'pp' | string;
    count: number;
    top_departement: string | null;
    nb_departements: number;
    in_db: boolean;
    premiere_acquisition: string | null;
    derniere_acquisition: string | null;
}

interface Filters {
    year: number;
    famille: string | null;
    type_personne: string;
    departement: string;
    min_count: number;
    sort_by: string;
    sort_dir: 'asc' | 'desc';
    per_page: number;
    page: number;
}

interface PageProps {
    acquereurs: {
        data: AcquereurRow[];
        total: number;
        per_page: number;
        current_page: number;
        last_page: number;
    };
    filters: Filters;
    familles: string[];
    year: number;
}

// ─── Helpers ──────────────────────────────────────────────────────────────────

function formatDate(d: string | null): string {
    if (!d) return '—';
    return new Date(d).toLocaleDateString('fr-FR', { month: 'short', year: 'numeric' });
}

function SortIcon({ col, sortBy, sortDir }: { col: string; sortBy: string; sortDir: string }) {
    if (sortBy !== col) return <ArrowUpDown className="h-3.5 w-3.5 opacity-40 ml-1 inline-block" />;
    return sortDir === 'asc'
        ? <ChevronUp className="h-3.5 w-3.5 ml-1 inline-block text-primary" />
        : <ChevronDown className="h-3.5 w-3.5 ml-1 inline-block text-primary" />;
}

// ─── Page ─────────────────────────────────────────────────────────────────────

export default function Acquereurs({ acquereurs, filters: initialFilters, familles, year: initialYear }: PageProps) {
    const [isLoading, setIsLoading] = useState(false);

    const currentYear        = initialFilters.year ?? initialYear;
    const currentFamille     = initialFilters.famille ?? '';
    const currentTypePersonne= initialFilters.type_personne ?? '';
    const currentDepartement = initialFilters.departement ?? '';
    const currentMinCount    = initialFilters.min_count ?? 1;
    const currentSortBy      = initialFilters.sort_by ?? 'count';
    const currentSortDir     = initialFilters.sort_dir ?? 'desc';
    const currentPerPage     = initialFilters.per_page ?? 25;

    const doVisit = (updates: Partial<Filters> = {}) => {
        const params: Record<string, string | number> = {};

        const y  = updates.year          !== undefined ? updates.year          : currentYear;
        const f  = updates.famille       !== undefined ? updates.famille       : currentFamille;
        const tp = updates.type_personne !== undefined ? updates.type_personne : currentTypePersonne;
        const dp = updates.departement   !== undefined ? updates.departement   : currentDepartement;
        const mc = updates.min_count     !== undefined ? updates.min_count     : currentMinCount;
        const sb = updates.sort_by       !== undefined ? updates.sort_by       : currentSortBy;
        const sd = updates.sort_dir      !== undefined ? updates.sort_dir      : currentSortDir;
        const pp = updates.per_page      !== undefined ? updates.per_page      : currentPerPage;
        const pg = updates.page          !== undefined ? updates.page          : 1;

        params.year     = y;
        params.sort_by  = sb;
        params.sort_dir = sd;
        params.per_page = pp;
        if (pg > 1) params.page = pg;
        if (f)      params.famille        = f;
        if (tp)     params.type_personne  = tp;
        if (dp)     params.departement    = dp;
        if (mc > 1) params.min_count      = mc;

        router.visit(route('module-vendeur.acquereurs'), {
            data: params,
            only: ['acquereurs', 'filters', 'year'],
            preserveState: true,
            preserveScroll: true,
            onStart:  () => setIsLoading(true),
            onFinish: () => setIsLoading(false),
        });
    };

    const toggleSort = (col: string) => {
        const newDir = currentSortBy === col && currentSortDir === 'desc' ? 'asc' : 'desc';
        doVisit({ sort_by: col, sort_dir: newDir, page: 1 });
    };

    const hasActiveFilters = currentFamille || currentTypePersonne || currentDepartement || currentMinCount > 1;

    const SortTh = ({ col, label, className = '' }: { col: string; label: string; className?: string }) => (
        <th
            className={`py-3 px-4 font-medium text-muted-foreground cursor-pointer select-none hover:text-foreground transition-colors ${className}`}
            onClick={() => toggleSort(col)}
        >
            {label}
            <SortIcon col={col} sortBy={currentSortBy} sortDir={currentSortDir} />
        </th>
    );

    return (
        <AppSidebarLayout>
            <div className="space-y-6 p-6">

                {/* ── En-tête ── */}
                <div className="flex items-start justify-between flex-wrap gap-4">
                    <div>
                        <h1 className="text-3xl font-bold mb-1">Acheteurs actifs</h1>
                        <p className="text-muted-foreground">
                            Entreprises et personnes ayant acquis plusieurs fonds de commerce — extraits du BODACC
                        </p>
                    </div>
                </div>

                {/* ── Filtres ── */}
                <div className="rounded-lg border bg-card p-4 shadow-sm">
                    <div className="flex flex-wrap gap-3 items-end">

                        {/* Année */}
                        <div className="flex flex-col gap-1">
                            <label className="text-xs font-medium text-muted-foreground">Année</label>
                            <div className="flex items-center gap-1 rounded-lg border bg-muted p-1">
                                {([2025, 2024] as const).map(y => (
                                    <button
                                        key={y}
                                        onClick={() => doVisit({ year: y })}
                                        className={`rounded-md px-4 py-1 text-sm font-medium transition-colors ${
                                            currentYear === y
                                                ? 'bg-background text-foreground shadow-sm'
                                                : 'text-muted-foreground hover:text-foreground'
                                        }`}
                                    >
                                        {y}
                                    </button>
                                ))}
                            </div>
                        </div>

                        {/* Secteur */}
                        <div className="flex flex-col gap-1">
                            <label className="text-xs font-medium text-muted-foreground">Secteur</label>
                            <select
                                value={currentFamille}
                                onChange={e => doVisit({ famille: e.target.value })}
                                className="text-sm border rounded-md px-3 py-1.5 bg-background h-9"
                            >
                                <option value="">Tous les secteurs</option>
                                {familles.map(f => <option key={f} value={f}>{f}</option>)}
                            </select>
                        </div>

                        {/* Type acheteur */}
                        <div className="flex flex-col gap-1">
                            <label className="text-xs font-medium text-muted-foreground">Type</label>
                            <div className="flex items-center gap-1 rounded-lg border bg-muted p-1">
                                {[
                                    { val: '',   label: 'Tous' },
                                    { val: 'pm', label: 'Entreprise' },
                                    { val: 'pi', label: 'Particulier' },
                                ].map(({ val, label }) => (
                                    <button
                                        key={val}
                                        onClick={() => doVisit({ type_personne: val })}
                                        className={`rounded-md px-3 py-1 text-sm font-medium transition-colors ${
                                            currentTypePersonne === val
                                                ? 'bg-background text-foreground shadow-sm'
                                                : 'text-muted-foreground hover:text-foreground'
                                        }`}
                                    >
                                        {label}
                                    </button>
                                ))}
                            </div>
                        </div>

                        {/* Département */}
                        <div className="flex flex-col gap-1">
                            <label className="text-xs font-medium text-muted-foreground">Dép. principal</label>
                            <input
                                type="text"
                                value={currentDepartement}
                                onChange={e => {
                                    const v = e.target.value.replace(/\D/g, '').slice(0, 2);
                                    if (v.length === 0 || v.length === 2) doVisit({ departement: v });
                                }}
                                placeholder="ex: 75"
                                maxLength={2}
                                className="text-sm border rounded-md px-3 py-1.5 bg-background h-9 w-24"
                            />
                        </div>

                        {/* Acquisitions min */}
                        <div className="flex flex-col gap-1">
                            <label className="text-xs font-medium text-muted-foreground">Acquisitions min.</label>
                            <select
                                value={currentMinCount}
                                onChange={e => doVisit({ min_count: parseInt(e.target.value) })}
                                className="text-sm border rounded-md px-3 py-1.5 bg-background h-9"
                            >
                                <option value={1}>Toutes</option>
                                <option value={2}>2+</option>
                                <option value={3}>3+</option>
                                <option value={5}>5+</option>
                            </select>
                        </div>

                        {hasActiveFilters && (
                            <button
                                onClick={() => doVisit({ famille: '', type_personne: '', departement: '', min_count: 1 })}
                                className="text-xs text-muted-foreground hover:text-foreground underline h-9 flex items-center"
                            >
                                Réinitialiser
                            </button>
                        )}
                    </div>
                </div>

                {/* ── Table ── */}
                <div className="rounded-lg border bg-card shadow-sm overflow-hidden">

                    {/* Toolbar */}
                    <div className="flex items-center justify-between px-4 py-3 border-b bg-muted/20">
                        <span className="text-sm font-medium">
                            Acheteurs — {currentYear}
                            {currentFamille && <span className="text-muted-foreground font-normal"> · {currentFamille}</span>}
                            {currentTypePersonne === 'pm' && <span className="text-muted-foreground font-normal"> · Entreprises</span>}
                            {(currentTypePersonne === 'pi' || currentTypePersonne === 'pp') && <span className="text-muted-foreground font-normal"> · Particuliers</span>}
                        </span>
                        <div className="flex items-center gap-3">
                            <span className="text-xs text-muted-foreground">
                                {acquereurs.total.toLocaleString('fr-FR')} acheteurs
                                {acquereurs.last_page > 1 && ` — page ${acquereurs.current_page}/${acquereurs.last_page}`}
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
                    </div>

                    {isLoading ? (
                        <div className="flex items-center justify-center py-16">
                            <Loader2 className="h-6 w-6 animate-spin text-muted-foreground" />
                        </div>
                    ) : acquereurs.data.length === 0 ? (
                        <div className="py-12 text-center text-sm text-muted-foreground">Aucune donnée</div>
                    ) : (
<<<<<<< HEAD
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead className="border-b bg-muted/10">
                                    <tr>
                                        <th className="py-3 px-4 text-left font-medium text-muted-foreground">Acquéreur</th>
                                        <th className="py-3 px-4 text-left font-medium text-muted-foreground">SIREN</th>
                                        <th className="py-3 px-4 text-right font-medium text-muted-foreground">Acquisitions</th>
                                        <th className="py-3 px-4 text-right font-medium text-muted-foreground">Dép. principal</th>
                                        <th className="py-3 px-4 text-right font-medium text-muted-foreground">Présence</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {acquereurs.data.map((row, idx) => (
                                        <tr
                                            key={row.siren || row.nom}
                                            className={`border-b last:border-0 transition-colors ${row.siren ? 'cursor-pointer hover:bg-muted/30 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2' : ''}`}
                                            role={row.siren ? 'link' : undefined}
                                            tabIndex={row.siren ? 0 : undefined}
                                            onClick={() => row.siren && router.visit(`/entreprise/${row.siren}`)}
                                            onKeyDown={(event) => {
                                                if (!row.siren) return;
                                                if (event.key === 'Enter' || event.key === ' ') {
                                                    event.preventDefault();
                                                    router.visit(`/entreprise/${row.siren}`);
                                                }
                                            }}
                                        >
                                            <td className="py-3 px-4">
                                                <div className="flex items-center gap-2">
                                                    <span className="text-xs text-muted-foreground w-5 text-right tabular-nums shrink-0">{idx + 1}</span>
                                                    <span className="font-medium">{row.nom}</span>
                                                    {row.type_personne === 'pp' && (
                                                        <span className="text-xs text-muted-foreground bg-muted px-1.5 py-0.5 rounded">
                                                            Pers. physique
                                                        </span>
                                                    )}
                                                </div>
                                            </td>
                                            <td className="py-3 px-4">
                                                {row.siren ? (
                                                    <Link
                                                        href={`/entreprise/${row.siren}`}
                                                        className="text-xs font-mono text-primary hover:underline"
                                                        onClick={event => {
                                                            event.stopPropagation();
                                                        }}
                                                    >
                                                        {row.siren}
                                                    </Link>
                                                ) : (
                                                    <span className="text-xs text-muted-foreground">—</span>
                                                )}
                                            </td>
                                            <td className="py-3 px-4 text-right">
                                                <span className={`font-semibold tabular-nums ${
                                                    row.count >= 5 ? 'text-blue-600' :
                                                    row.count >= 3 ? 'text-green-600' : 'text-foreground'
                                                }`}>
                                                    {row.count}
                                                </span>
                                            </td>
                                            <td className="py-3 px-4 text-right text-xs text-muted-foreground tabular-nums">
                                                {row.top_departement ? `Dép. ${row.top_departement}` : '—'}
                                            </td>
                                            <td className="py-3 px-4 text-right">
                                                <span className="text-xs text-muted-foreground">
                                                    {row.nb_departements > 1 ? `${row.nb_departements} dép.` : 'local'}
                                                </span>
                                            </td>
=======
                        <>
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead className="border-b bg-muted/10">
                                        <tr>
                                            <SortTh col="nom" label="Acquéreur" className="text-left" />
                                            <th className="py-3 px-4 text-left font-medium text-muted-foreground">SIREN</th>
                                            <SortTh col="count" label="Acquisitions" className="text-right" />
                                            <th className="py-3 px-4 text-right font-medium text-muted-foreground">Dép. principal</th>
                                            <th className="py-3 px-4 text-right font-medium text-muted-foreground">Présence</th>
                                            <SortTh col="derniere_acquisition" label="Première acq." className="text-right" />
                                            <th className="py-3 px-4 text-right font-medium text-muted-foreground">Dernière acq.</th>
>>>>>>> 7ff25b6 (ajout de pagination pour filtre et tableaux)
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {acquereurs.data.map((row, idx) => {
                                            const rank = (acquereurs.current_page - 1) * acquereurs.per_page + idx + 1;
                                            const isIndividual = row.type_personne === 'pi' || row.type_personne === 'pp';
                                            return (
                                                <tr
                                                    key={row.siren || row.nom + idx}
                                                    className={`border-b last:border-0 hover:bg-muted/30 transition-colors ${row.in_db ? 'cursor-pointer' : ''}`}
                                                    onClick={() => row.in_db && window.location.assign(`/entreprise/${row.siren}`)}
                                                >
                                                    {/* Acquéreur */}
                                                    <td className="py-3 px-4">
                                                        <div className="flex items-center gap-2">
                                                            <span className="text-xs text-muted-foreground w-5 text-right tabular-nums shrink-0">{rank}</span>
                                                            <div>
                                                                <span className="font-medium">{row.nom}</span>
                                                                {isIndividual && (
                                                                    <span className="ml-1.5 text-xs text-muted-foreground bg-muted px-1.5 py-0.5 rounded">
                                                                        Particulier
                                                                    </span>
                                                                )}
                                                            </div>
                                                        </div>
                                                    </td>

                                                    {/* SIREN */}
                                                    <td className="py-3 px-4">
                                                        {row.siren ? (
                                                            <a
                                                                href={`/entreprise/${row.siren}`}
                                                                className="text-xs font-mono text-primary hover:underline"
                                                                onClick={e => e.stopPropagation()}
                                                            >
                                                                {row.siren}
                                                            </a>
                                                        ) : (
                                                            <span className="text-xs text-muted-foreground">—</span>
                                                        )}
                                                    </td>

                                                    {/* Acquisitions */}
                                                    <td className="py-3 px-4 text-right">
                                                        <span className={`font-semibold tabular-nums ${
                                                            row.count >= 5 ? 'text-blue-600' :
                                                            row.count >= 3 ? 'text-green-600' : 'text-foreground'
                                                        }`}>
                                                            {row.count}
                                                        </span>
                                                    </td>

                                                    {/* Dép. principal */}
                                                    <td className="py-3 px-4 text-right text-xs text-muted-foreground tabular-nums">
                                                        {row.top_departement ? `Dép. ${row.top_departement}` : '—'}
                                                    </td>

                                                    {/* Présence géo */}
                                                    <td className="py-3 px-4 text-right">
                                                        <span className="text-xs text-muted-foreground">
                                                            {row.nb_departements > 1 ? `${row.nb_departements} dép.` : 'local'}
                                                        </span>
                                                    </td>

                                                    {/* Première acquisition */}
                                                    <td className="py-3 px-4 text-right text-xs text-muted-foreground whitespace-nowrap">
                                                        {formatDate(row.premiere_acquisition)}
                                                    </td>

                                                    {/* Dernière acquisition */}
                                                    <td className="py-3 px-4 text-right text-xs text-muted-foreground whitespace-nowrap">
                                                        {formatDate(row.derniere_acquisition)}
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>

                            {/* Pagination */}
                            {acquereurs.last_page > 1 && (
                                <div className="flex items-center justify-between px-4 py-3 border-t bg-muted/20">
                                    <button
                                        onClick={() => doVisit({ page: acquereurs.current_page - 1 })}
                                        disabled={acquereurs.current_page <= 1}
                                        className="text-sm text-primary hover:underline disabled:opacity-40 disabled:pointer-events-none"
                                    >
                                        ← Précédent
                                    </button>
                                    <span className="text-xs text-muted-foreground">
                                        Page {acquereurs.current_page} sur {acquereurs.last_page}
                                        {' '}({acquereurs.total.toLocaleString('fr-FR')} résultats)
                                    </span>
                                    <button
                                        onClick={() => doVisit({ page: acquereurs.current_page + 1 })}
                                        disabled={acquereurs.current_page >= acquereurs.last_page}
                                        className="text-sm text-primary hover:underline disabled:opacity-40 disabled:pointer-events-none"
                                    >
                                        Suivant →
                                    </button>
                                </div>
                            )}
                        </>
                    )}
                </div>

            </div>
        </AppSidebarLayout>
    );
}
