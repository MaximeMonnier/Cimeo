import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { getLevelBadgeClass } from '@/lib/utils';
import { nafLabel } from '@/utils/nafUtils';
import { route } from 'ziggy-js';

// ─── Types ────────────────────────────────────────────────────────────────────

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
}

interface Filters {
    famille: string;
    departement: string;
    age_min: number | null;
    age_max: number | null;
    nb_signaux_min: number | null;
    has_score: boolean;
    search: string;
    page: number;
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
}

// ─── Helpers ──────────────────────────────────────────────────────────────────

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

// ─── Page ─────────────────────────────────────────────────────────────────────

export default function Vendeurs({ vendeurs, filters: initialFilters, familles, departements }: PageProps) {
    const [famille,     setFamille]     = useState(initialFilters.famille ?? '');
    const [departement, setDepartement] = useState(initialFilters.departement ?? '');
    const [ageMin,      setAgeMin]      = useState<string>(initialFilters.age_min?.toString() ?? '');
    const [ageMax,      setAgeMax]      = useState<string>(initialFilters.age_max?.toString() ?? '');
    const [nbSignaux,   setNbSignaux]   = useState<string>(initialFilters.nb_signaux_min?.toString() ?? '');
    const [hasScore,    setHasScore]    = useState(initialFilters.has_score ?? false);
    const [search,      setSearch]      = useState(initialFilters.search ?? '');

    const doVisit = (updates: Partial<{
        famille: string; departement: string; age_min: string; age_max: string;
        nb_signaux_min: string; has_score: boolean; search: string; page: number;
    }> = {}) => {
        const params: Record<string, string | number | boolean> = {};
        const f  = updates.famille       !== undefined ? updates.famille       : famille;
        const d  = updates.departement   !== undefined ? updates.departement   : departement;
        const am = updates.age_min       !== undefined ? updates.age_min       : ageMin;
        const ax = updates.age_max       !== undefined ? updates.age_max       : ageMax;
        const ns = updates.nb_signaux_min !== undefined ? updates.nb_signaux_min : nbSignaux;
        const hs = updates.has_score     !== undefined ? updates.has_score     : hasScore;
        const s  = updates.search        !== undefined ? updates.search        : search;
        const pg = updates.page          !== undefined ? updates.page          : 1;

        if (f)       params.famille        = f;
        if (d)       params.departement    = d;
        if (am)      params.age_min        = am;
        if (ax)      params.age_max        = ax;
        if (ns)      params.nb_signaux_min = ns;
        if (hs)      params.has_score      = '1';
        if (s)       params.search         = s;
        if (pg > 1)  params.page           = pg;

        router.visit(route('module-vendeur.vendeurs'), {
            data: params,
            only: ['vendeurs', 'filters'],
            preserveState: true,
            preserveScroll: true,
        });
    };

    const hasActiveFilters = famille || departement || ageMin || ageMax || nbSignaux || hasScore || search;

    return (
        <AppSidebarLayout>
            <div className="space-y-6">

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
                                value={search}
                                onChange={e => setSearch(e.target.value)}
                                onKeyDown={e => e.key === 'Enter' && doVisit({ search })}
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
                                {familles.map(f => <option key={f} value={f}>{f}</option>)}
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

                        {hasActiveFilters && (
                            <button
                                onClick={() => {
                                    setFamille(''); setDepartement(''); setAgeMin(''); setAgeMax('');
                                    setNbSignaux(''); setHasScore(false); setSearch('');
                                    doVisit({ famille: '', departement: '', age_min: '', age_max: '', nb_signaux_min: '', has_score: false, search: '' });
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
                    {vendeurs.data.length === 0 ? (
                        <div className="py-12 text-center text-sm text-muted-foreground">Aucun résultat</div>
                    ) : (
                        <>
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead className="border-b bg-muted/30">
                                        <tr>
                                            <th className="py-3 px-4 text-left font-medium text-muted-foreground">Entreprise</th>
                                            <th className="py-3 px-4 text-left font-medium text-muted-foreground">Secteur</th>
                                            <th className="py-3 px-4 text-left font-medium text-muted-foreground">Dirigeant</th>
                                            <th className="py-3 px-4 text-right font-medium text-muted-foreground">Dép.</th>
                                            <th className="py-3 px-4 text-left font-medium text-muted-foreground">Signaux</th>
                                            <th className="py-3 px-4 text-right font-medium text-muted-foreground">Score M&A</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {vendeurs.data.map(row => {
                                            const age     = calcAge(row.date_naissance_dirigeant);
                                            const signals = uniqueSignals(row.types_signaux);
                                            return (
                                                <tr
                                                    key={row.siren}
                                                    role="link"
                                                    tabIndex={0}
                                                    className="border-b last:border-0 hover:bg-muted/30 transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                                                    onClick={() => router.visit(`/module-cessions/cessions/${row.siren}`)}
                                                    onKeyDown={(event) => {
                                                        if (event.key === 'Enter' || event.key === ' ') {
                                                            event.preventDefault();
                                                            router.visit(`/module-cessions/cessions/${row.siren}`);
                                                        }
                                                    }}
                                                >
                                                    <td className="py-3 px-4">
                                                        <div className="font-medium">{row.raison_sociale ?? row.siren}</div>
                                                        <div className="text-xs text-muted-foreground font-mono">{row.siren}</div>
                                                    </td>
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
                                                    <td className="py-3 px-4">
                                                        {row.nom_dirigeant ? (
                                                            <div>
                                                                <div className="text-xs">{row.nom_dirigeant}</div>
                                                                {row.fonction_dirigeant && (
                                                                    <div className="text-xs text-muted-foreground">{row.fonction_dirigeant}</div>
                                                                )}
                                                                {age !== null && (
                                                                    <span className={`inline-block text-xs tabular-nums px-1.5 py-0.5 rounded border mt-0.5 ${age >= 55 ? 'text-orange-600 bg-orange-50 border-orange-200' : 'text-muted-foreground border-transparent'}`}>
                                                                        {age} ans
                                                                    </span>
                                                                )}
                                                            </div>
                                                        ) : (
                                                            <span className="text-muted-foreground text-xs">—</span>
                                                        )}
                                                    </td>
                                                    <td className="py-3 px-4 text-right text-xs text-muted-foreground tabular-nums">
                                                        {row.code_postal ?? '—'}
                                                    </td>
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
                                                        {row.dernier_signal && (
                                                            <div className="text-xs text-muted-foreground mt-0.5">
                                                                {new Date(row.dernier_signal).toLocaleDateString('fr-FR', { month: 'short', year: 'numeric' })}
                                                            </div>
                                                        )}
                                                    </td>
                                                    <td className="py-3 px-4 text-right">
                                                        {row.opportunity_score !== null ? (
                                                            <Badge className={getLevelBadgeClass(row.opportunity_level ?? 'low')}>
                                                                {row.opportunity_score}/100
                                                            </Badge>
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
                                    <button
                                        onClick={() => doVisit({ page: vendeurs.current_page - 1 })}
                                        disabled={vendeurs.current_page <= 1}
                                        className="text-sm text-primary hover:underline disabled:opacity-40 disabled:pointer-events-none"
                                    >
                                        ← Précédent
                                    </button>
                                    <span className="text-xs text-muted-foreground">
                                        Page {vendeurs.current_page} sur {vendeurs.last_page}
                                    </span>
                                    <button
                                        onClick={() => doVisit({ page: vendeurs.current_page + 1 })}
                                        disabled={vendeurs.current_page >= vendeurs.last_page}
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
