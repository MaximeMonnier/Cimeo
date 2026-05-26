import ListingsMap, { type DeptPoint, type ListingMapItem } from '@/components/module-vendeur/ListingsMap';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { getLevelBadgeClass } from '@/lib/utils';
import { nafLabel } from '@/utils/nafUtils';
import { router } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { route } from 'ziggy-js';
import {
    AlertCircle,
    ArrowRight,
    Building2,
    Calendar,
    ChevronLeft,
    ChevronRight,
    ExternalLink,
    List,
    Map,
    MapPin,
    Search,
    TrendingUp,
    Users,
} from 'lucide-react';

// ─── Types ────────────────────────────────────────────────────────────────────

interface AnnonceRow {
    id: number;
    date: string | null;
    siren: string | null;
    raison_sociale: string | null;
    code_naf: string | null;
    departement: string | null;
    city: string | null;
    nature: string;
    category: string | null;
    vendeur_score: number | null;
    vendeur_level: string | null;
}

interface ListingRow {
    id: number;
    source: string;
    titre: string;
    secteur_raw: string | null;
    departement: string | null;
    commune: string | null;
    prix_demande: number | null;
    ca_min: number | null;
    ca_max: number | null;
    motif_cession: string | null;
    date_publication: string | null;
    siren: string | null;
    url: string;
    // Enrichissement depuis companies + vendeur_scores + company_valuations (quand SIREN résolu)
    vendeur_score: number | null;
    vendeur_level: string | null;
    effectifs: number | null;
    valuation_median: number | null;
}

type PaginatedResult<T> = {
    data: T[];
    total: number;
    per_page: number;
    current_page: number;
    last_page: number;
};

interface PageProps {
    annonces: PaginatedResult<AnnonceRow>;
    listings: PaginatedResult<ListingRow>;
    listings_map: DeptPoint[];
    listings_map_items: ListingMapItem[];
    filters: {
        search: string;
        departement: string;
        famille: string;
        page: number;
        per_page: number;
        source: string;
        sub_source: string;
    };
    departements: string[];
    familles: string[];
}

// ─── Helpers ──────────────────────────────────────────────────────────────────

function formatDate(date: string | null): string {
    if (!date) return '—';
    const d = new Date(date);
    if (isNaN(d.getTime())) return date;
    return d.toLocaleDateString('fr-FR', { day: '2-digit', month: 'short', year: 'numeric' });
}

function formatEur(val: number | null): string {
    if (val === null || val === 0) return '—';
    if (val >= 1_000_000) return `${(val / 1_000_000).toFixed(1)} M€`;
    if (val >= 1_000)     return `${Math.round(val / 1_000)} k€`;
    return `${val} €`;
}

const CATEGORY_BADGE: Record<string, string> = {
    liquidation:         'bg-red-50 text-red-700 border-red-200',
    judicial_recovery:   'bg-orange-50 text-orange-700 border-orange-200',
    safeguard:           'bg-yellow-50 text-yellow-700 border-yellow-200',
    other:               'bg-gray-50 text-gray-600 border-gray-200',
};

const CATEGORY_LABEL: Record<string, string> = {
    liquidation:         'Liquidation',
    judicial_recovery:   'Redressement',
    safeguard:           'Sauvegarde',
    other:               'Autre',
};

// ─── Composant principal ──────────────────────────────────────────────────────

export default function Annonces({ annonces, listings, listings_map, listings_map_items, filters, departements, familles }: PageProps) {
    const [search, setSearch]    = useState(filters.search);
    const [departement, setDept] = useState(filters.departement);
    const [famille, setFamille]  = useState(filters.famille);
    const [view, setView]        = useState<'liste' | 'carte'>('liste');
    const source    = filters.source === 'annonces-legales' ? 'annonces-legales' : 'bodacc';
    const subSource = filters.sub_source ?? 'all';

    // ── Filtrage carte côté client (pas d'appel serveur) ──────────────────────
    const filteredMapItems = useMemo<ListingMapItem[]>(() => {
        const q = search.trim().toLowerCase();
        if (!q) return listings_map_items;
        return listings_map_items.filter(item =>
            item.titre.toLowerCase().includes(q) ||
            (item.commune?.toLowerCase().includes(q) ?? false)
        );
    }, [listings_map_items, search]);

    const filteredMapData = useMemo<DeptPoint[]>(() => {
        if (!search.trim()) return listings_map;
        // Recalcul des agrégats département depuis les items filtrés
        const acc: Record<string, DeptPoint> = {};
        for (const item of filteredMapItems) {
            if (!item.departement) continue;
            if (!acc[item.departement]) {
                acc[item.departement] = { dept: item.departement, total: 0, jal: 0, greffe: 0, transentreprise: 0 };
            }
            acc[item.departement].total++;
            if (item.source === 'jal')             acc[item.departement].jal++;
            else if (item.source === 'greffe')     acc[item.departement].greffe++;
            else if (item.source === 'transentreprise') acc[item.departement].transentreprise++;
        }
        return Object.values(acc);
    }, [filteredMapItems, search, listings_map]);

    function switchSource(src: 'bodacc' | 'annonces-legales') {
        setSearch(''); setDept(''); setFamille(''); setView('liste');
        router.visit(route('module-vendeur.annonces'), {
            data: { source: src, sub_source: 'all', search: '', departement: '', famille: '', page: 1, per_page: filters.per_page },
            only: ['annonces', 'listings', 'listings_map', 'listings_map_items', 'departements', 'filters'],
            preserveState: false,
            preserveScroll: false,
        });
    }

    function switchSubSource(ss: 'all' | 'jal' | 'transentreprise' | 'greffe') {
        router.visit(route('module-vendeur.annonces'), {
            data: { source, sub_source: ss, search: filters.search, departement: filters.departement, famille: filters.famille, page: 1, per_page: filters.per_page },
            only: ['listings', 'departements', 'filters'],
            preserveState: true,
            preserveScroll: true,
        });
    }

    function applyFilters(overrides: Partial<typeof filters> = {}) {
        router.visit(route('module-vendeur.annonces'), {
            data: { source, sub_source: subSource, search, departement, famille, page: 1, per_page: filters.per_page, ...overrides },
            only: ['annonces', 'listings', 'departements', 'filters'],
            preserveState: true,
            preserveScroll: true,
        });
    }

    function goToPage(page: number) {
        router.visit(route('module-vendeur.annonces'), {
            data: { ...filters, page },
            only: ['annonces', 'listings', 'filters'],
            preserveState: true,
            preserveScroll: false,
        });
    }

    const active     = source === 'bodacc' ? annonces : listings;
    const { data, total, per_page, current_page, last_page } = active;
    const from = (current_page - 1) * per_page + 1;
    const to   = Math.min(current_page * per_page, total);

    return (
        <AppSidebarLayout title="Annonces officielles">
            <div className="space-y-6">

                {/* En-tête */}
                <div className="flex items-start justify-between gap-4">
                    <div>
                        <h2 className="text-2xl font-bold tracking-tight">Annonces officielles</h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {source === 'bodacc'
                                ? 'Plans de cession BODACC — mandataires judiciaires cherchant un repreneur'
                                : 'Annonces légales — JAL + Transentreprise — cédants actifs publiés'}
                        </p>
                    </div>
                    <div className="flex items-center gap-2 rounded-lg border bg-card px-4 py-2">
                        <AlertCircle className="h-4 w-4 text-primary" />
                        <span className="text-sm font-semibold">{total.toLocaleString('fr-FR')}</span>
                        <span className="text-xs text-muted-foreground">annonces</span>
                    </div>
                </div>

                {/* Toggle source principale */}
                <div className="flex gap-1 rounded-lg border bg-muted p-1 w-fit">
                    <button
                        onClick={() => source !== 'bodacc' && switchSource('bodacc')}
                        className={`rounded-md px-4 py-1.5 text-sm font-medium transition-colors ${
                            source === 'bodacc'
                                ? 'bg-background shadow-sm text-foreground'
                                : 'text-muted-foreground hover:text-foreground'
                        }`}
                    >
                        BODACC — Plans de cession
                    </button>
                    <button
                        onClick={() => source !== 'annonces-legales' && switchSource('annonces-legales')}
                        className={`rounded-md px-4 py-1.5 text-sm font-medium transition-colors ${
                            source === 'annonces-legales'
                                ? 'bg-background shadow-sm text-foreground'
                                : 'text-muted-foreground hover:text-foreground'
                        }`}
                    >
                        Annonces légales
                    </button>
                </div>

                {/* Filtre sous-source + toggle Vue (JAL / Greffe / Transentreprise) — visible uniquement sur l'onglet Annonces légales */}
                {source === 'annonces-legales' && (
                    <div className="flex items-center gap-2 flex-wrap">
                        <span className="text-xs text-muted-foreground">Source :</span>
                        {(['all', 'jal', 'greffe', 'transentreprise'] as const).map(ss => (
                            <button
                                key={ss}
                                onClick={() => subSource !== ss && switchSubSource(ss)}
                                className={`rounded-full border px-3 py-1 text-xs font-medium transition-colors ${
                                    subSource === ss
                                        ? ss === 'jal'
                                            ? 'bg-blue-100 border-blue-200 text-blue-700'
                                            : ss === 'greffe'
                                                ? 'bg-violet-100 border-violet-200 text-violet-700'
                                                : ss === 'transentreprise'
                                                    ? 'bg-emerald-100 border-emerald-200 text-emerald-700'
                                                    : 'bg-primary text-primary-foreground border-primary'
                                        : 'border-border text-muted-foreground hover:bg-accent'
                                }`}
                            >
                                {ss === 'all' ? 'Toutes' : ss === 'jal' ? 'JAL' : ss === 'greffe' ? 'Greffe' : 'Transentreprise'}
                            </button>
                        ))}

                        {/* Toggle liste / carte */}
                        <div className="ml-auto flex gap-1 rounded-lg border bg-muted p-1">
                            <button
                                onClick={() => setView('liste')}
                                title="Vue liste"
                                className={`flex h-7 w-7 items-center justify-center rounded-md transition-colors ${
                                    view === 'liste' ? 'bg-background shadow-sm text-foreground' : 'text-muted-foreground hover:text-foreground'
                                }`}
                            >
                                <List className="h-3.5 w-3.5" />
                            </button>
                            <button
                                onClick={() => setView('carte')}
                                title="Vue carte"
                                className={`flex h-7 w-7 items-center justify-center rounded-md transition-colors ${
                                    view === 'carte' ? 'bg-background shadow-sm text-foreground' : 'text-muted-foreground hover:text-foreground'
                                }`}
                            >
                                <Map className="h-3.5 w-3.5" />
                            </button>
                        </div>
                    </div>
                )}

                {/* Bandeau d'information source */}
                {source === 'bodacc' ? (
                    <div className="rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-800">
                        <strong>Source :</strong> BODACC (Bulletin Officiel des Annonces Civiles et Commerciales) —
                        annonces publiées par les mandataires judiciaires lors d'une procédure collective.
                        Ces entreprises cherchent activement un repreneur.
                    </div>
                ) : (
                    <div className="rounded-lg border border-purple-200 bg-purple-50 px-4 py-3 text-sm text-purple-800">
                        <strong>Sources combinées :</strong>{' '}
                        <span className="inline-flex items-center rounded-full border border-blue-200 bg-blue-100 px-2 py-0.5 text-xs font-medium text-blue-700 mx-1">JAL</span>
                        Journaux d'Annonces Légales (~70 JAL via annonces-legales.fr) — nom réel + commune + SIREN extrait directement.{' '}
                        <span className="inline-flex items-center rounded-full border border-violet-200 bg-violet-100 px-2 py-0.5 text-xs font-medium text-violet-700 mx-1">Greffe</span>
                        Actes officiels des greffes des tribunaux de commerce (lelegaliste.fr) — SIREN cédant direct (~90% résolution).{' '}
                        <span className="inline-flex items-center rounded-full border border-emerald-200 bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-700 mx-1">Transentreprise</span>
                        Portail CCI/CMA — flux RSS mis à jour à 07h.{' '}
                        <strong>Usage strictement personnel et privé</strong> — ne pas redistribuer.
                    </div>
                )}

                {/* Filtres */}
                <div className="rounded-lg border bg-card p-4">
                    <div className="flex flex-wrap gap-3">
                        <div className="relative flex-1 min-w-48">
                            <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
                            <input
                                type="text"
                                placeholder={source === 'bodacc' ? 'Rechercher une entreprise...' : 'Rechercher par nom, commune...'}
                                value={search}
                                onChange={e => setSearch(e.target.value)}
                                onKeyDown={e => e.key === 'Enter' && applyFilters({ search })}
                                className="h-9 w-full rounded-md border bg-background pl-9 pr-3 text-sm focus:outline-none focus:ring-2 focus:ring-ring"
                            />
                        </div>

                        <select
                            value={departement}
                            onChange={e => { setDept(e.target.value); applyFilters({ departement: e.target.value }); }}
                            className="h-9 rounded-md border bg-background px-3 text-sm focus:outline-none focus:ring-2 focus:ring-ring"
                        >
                            <option value="">Tous les départements</option>
                            {departements.map(d => (
                                <option key={d} value={d}>{d}</option>
                            ))}
                        </select>

                        {source === 'bodacc' && (
                            <select
                                value={famille}
                                onChange={e => { setFamille(e.target.value); applyFilters({ famille: e.target.value }); }}
                                className="h-9 rounded-md border bg-background px-3 text-sm focus:outline-none focus:ring-2 focus:ring-ring"
                            >
                                <option value="">Tous les secteurs</option>
                                {familles.map(f => (
                                    <option key={f} value={f}>{f}</option>
                                ))}
                            </select>
                        )}

                        <button
                            onClick={() => applyFilters({ search })}
                            className="h-9 rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground hover:bg-primary/90"
                        >
                            Rechercher
                        </button>

                        {(filters.search || filters.departement || filters.famille) && (
                            <button
                                onClick={() => {
                                    setSearch(''); setDept(''); setFamille('');
                                    applyFilters({ search: '', departement: '', famille: '' });
                                }}
                                className="h-9 rounded-md border px-4 text-sm text-muted-foreground hover:bg-accent"
                            >
                                Réinitialiser
                            </button>
                        )}
                    </div>
                </div>

                {/* Vue carte (annonces légales uniquement) */}
                {source === 'annonces-legales' && view === 'carte' ? (
                    listings_map.length === 0 ? (
                        <div className="flex flex-col items-center justify-center gap-3 rounded-lg border bg-card py-16 text-center">
                            <Map className="h-10 w-10 text-muted-foreground/40" />
                            <p className="text-sm text-muted-foreground">Aucune donnée cartographique disponible</p>
                        </div>
                    ) : (
                        <ListingsMap
                            data={filteredMapData}
                            items={filteredMapItems}
                            subSource={subSource as 'all' | 'jal' | 'greffe' | 'transentreprise'}
                            searchActive={search.trim().length > 0}
                        />
                    )
                ) : (
                    <>
                        {/* Liste */}
                        {data.length === 0 ? (
                            <div className="flex flex-col items-center justify-center gap-3 rounded-lg border bg-card py-16 text-center">
                                <Building2 className="h-10 w-10 text-muted-foreground/40" />
                                <p className="text-sm text-muted-foreground">Aucune annonce trouvée avec ces filtres</p>
                            </div>
                        ) : source === 'bodacc' ? (
                            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                {(data as AnnonceRow[]).map(row => (
                                    <AnnonceCard key={row.id} row={row} />
                                ))}
                            </div>
                        ) : (
                            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                {(data as ListingRow[]).map(row => (
                                    <ListingCard key={row.id} row={row} />
                                ))}
                            </div>
                        )}

                        {/* Pagination */}
                        {last_page > 1 && (
                            <div className="flex items-center justify-between border-t pt-4">
                                <p className="text-sm text-muted-foreground">
                                    {from.toLocaleString('fr-FR')}–{to.toLocaleString('fr-FR')} sur {total.toLocaleString('fr-FR')} annonces
                                </p>
                                <div className="flex items-center gap-1">
                                    <button
                                        onClick={() => goToPage(current_page - 1)}
                                        disabled={current_page <= 1}
                                        className="flex h-8 w-8 items-center justify-center rounded-md border text-sm disabled:opacity-40 hover:bg-accent"
                                    >
                                        <ChevronLeft className="h-4 w-4" />
                                    </button>
                                    <span className="px-3 text-sm">
                                        Page {current_page} / {last_page}
                                    </span>
                                    <button
                                        onClick={() => goToPage(current_page + 1)}
                                        disabled={current_page >= last_page}
                                        className="flex h-8 w-8 items-center justify-center rounded-md border text-sm disabled:opacity-40 hover:bg-accent"
                                    >
                                        <ChevronRight className="h-4 w-4" />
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

// ─── Carte BODACC ─────────────────────────────────────────────────────────────

const CATEGORY_ACCENT: Record<string, string> = {
    liquidation:         'bg-red-500',
    judicial_recovery:   'bg-orange-400',
    safeguard:           'bg-yellow-400',
    other:               'bg-gray-300',
};

function AnnonceCard({ row }: { row: AnnonceRow }) {
    const naf        = row.code_naf ? nafLabel(row.code_naf) : null;
    const catBadge   = row.category ? CATEGORY_BADGE[row.category]  : CATEGORY_BADGE['other'];
    const catLabel   = row.category ? CATEGORY_LABEL[row.category]  : 'Autre';
    const catAccent  = row.category ? CATEGORY_ACCENT[row.category] : CATEGORY_ACCENT['other'];
    const hasVendeur = row.siren !== null;

    return (
        <div className="flex flex-col overflow-hidden rounded-xl border bg-card shadow-sm transition-shadow hover:shadow-md">
            <div className={`h-1.5 w-full ${catAccent}`} />

            <div className="flex flex-1 flex-col gap-3 p-4">
                <div className="flex items-center justify-between gap-2">
                    <span className={`inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium ${catBadge}`}>
                        {catLabel}
                    </span>
                    <span className="flex items-center gap-1 text-xs text-muted-foreground">
                        <Calendar className="h-3.5 w-3.5" />
                        {formatDate(row.date)}
                    </span>
                </div>

                <div>
                    <p className="font-semibold leading-tight text-foreground line-clamp-2">
                        {row.raison_sociale ?? 'Entreprise non identifiée'}
                    </p>
                    <p className="mt-1 text-xs text-muted-foreground italic line-clamp-2">{row.nature}</p>
                </div>

                <div className="flex flex-wrap gap-1.5">
                    {(row.departement || row.city) && (
                        <span className="inline-flex items-center gap-1 rounded-full border border-border bg-muted/50 px-2 py-0.5 text-[11px] text-muted-foreground">
                            <MapPin className="h-3 w-3" />
                            {row.city ? row.city : `Dép. ${row.departement}`}
                            {row.departement && row.city ? ` (${row.departement})` : ''}
                        </span>
                    )}
                    {naf && (
                        <span className="inline-flex items-center rounded-full border border-border bg-muted/50 px-2 py-0.5 text-[11px] text-muted-foreground">
                            {naf}
                        </span>
                    )}
                </div>

                {row.vendeur_score !== null && row.vendeur_level && (
                    <div className={`flex items-center gap-2 rounded-lg border px-3 py-2 ${getLevelBadgeClass(row.vendeur_level)}`}>
                        <TrendingUp className="h-3.5 w-3.5 flex-shrink-0" />
                        <span className="text-xs font-medium">
                            Probabilité cession : {row.vendeur_score}/100
                        </span>
                    </div>
                )}
            </div>

            <div className="border-t px-4 py-3">
                {hasVendeur ? (
                    <a
                        href={`/module-vendeur/vendeurs/${row.siren}`}
                        className="flex w-full items-center justify-center gap-1.5 rounded-md bg-primary px-3 py-1.5 text-xs font-medium text-primary-foreground transition-colors hover:bg-primary/90"
                    >
                        Voir la fiche vendeur
                        <ArrowRight className="h-3.5 w-3.5" />
                    </a>
                ) : (
                    <p className="text-center text-xs text-muted-foreground">SIREN non identifié</p>
                )}
            </div>
        </div>
    );
}

// ─── Carte Annonces légales (JAL + Transentreprise) ──────────────────────────

const SOURCE_BADGE: Record<string, { bar: string; border: string; bg: string; text: string; label: string }> = {
    jal:              { bar: 'bg-blue-500',    border: 'border-blue-200',    bg: 'bg-blue-50',    text: 'text-blue-700',    label: 'JAL' },
    greffe:           { bar: 'bg-violet-500',  border: 'border-violet-200',  bg: 'bg-violet-50',  text: 'text-violet-700',  label: 'Greffe' },
    transentreprise:  { bar: 'bg-emerald-500', border: 'border-emerald-200', bg: 'bg-emerald-50', text: 'text-emerald-700', label: 'Transentreprise' },
};

function ListingCard({ row }: { row: ListingRow }) {
    const badge = SOURCE_BADGE[row.source] ?? SOURCE_BADGE['transentreprise'];

    return (
        <div className="flex flex-col overflow-hidden rounded-xl border bg-card shadow-sm transition-shadow hover:shadow-md">
            <div className={`h-1.5 w-full ${badge.bar}`} />

            <div className="flex flex-1 flex-col gap-3 p-4">
                <div className="flex items-center justify-between gap-2">
                    <span className={`inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium ${badge.border} ${badge.bg} ${badge.text}`}>
                        {badge.label}
                    </span>
                    <div className="flex items-center gap-2">
                        {row.siren && row.vendeur_score != null && (
                            <span className={`inline-flex items-center rounded border px-1.5 py-0.5 text-[11px] font-semibold ${getLevelBadgeClass(row.vendeur_level ?? '')}`}>
                                {row.vendeur_score}
                            </span>
                        )}
                        <span className="flex items-center gap-1 text-xs text-muted-foreground">
                            <Calendar className="h-3.5 w-3.5" />
                            {formatDate(row.date_publication)}
                        </span>
                    </div>
                </div>

                <div>
                    <p className="font-semibold leading-tight text-foreground line-clamp-2">
                        {(['jal', 'greffe'] as string[]).includes(row.source)
                            ? row.titre
                            : (row.secteur_raw ?? row.titre)}
                    </p>
                    {row.motif_cession && (
                        <p className="mt-1 text-xs text-muted-foreground italic line-clamp-2">
                            {row.motif_cession}
                        </p>
                    )}
                </div>

                <div className="flex flex-wrap gap-1.5">
                    {(row.commune || row.departement) && (
                        <span className="inline-flex items-center gap-1 rounded-full border border-border bg-muted/50 px-2 py-0.5 text-[11px] text-muted-foreground">
                            <MapPin className="h-3 w-3" />
                            {row.commune ? row.commune : `Dép. ${row.departement}`}
                            {row.commune && row.departement ? ` (${row.departement})` : ''}
                        </span>
                    )}
                </div>

                {/* Prix / CA */}
                <div className="flex flex-wrap gap-2 text-xs">
                    {row.prix_demande !== null && row.prix_demande > 0 && (
                        <span className="rounded-md border border-blue-200 bg-blue-50 px-2 py-0.5 text-blue-700 font-medium">
                            Prix : {formatEur(row.prix_demande)}
                        </span>
                    )}
                    {(row.ca_min !== null || row.ca_max !== null) && (
                        <span className="rounded-md border border-purple-200 bg-purple-50 px-2 py-0.5 text-purple-700">
                            CA : {formatEur(row.ca_min)}{row.ca_max && row.ca_max !== row.ca_min ? ` – ${formatEur(row.ca_max)}` : ''}
                        </span>
                    )}
                </div>

                {row.siren && (
                    <div className="flex items-center gap-2 rounded-lg border border-green-200 bg-green-50 px-3 py-2">
                        <TrendingUp className="h-3.5 w-3.5 flex-shrink-0 text-green-600" />
                        <span className="text-xs font-medium text-green-700">
                            SIREN identifié : {row.siren}
                        </span>
                    </div>
                )}

                {row.siren && (row.effectifs != null || row.valuation_median != null) && (
                    <div className="flex flex-wrap gap-2 text-xs">
                        {row.effectifs != null && (
                            <span className="inline-flex items-center gap-1 rounded-md border border-gray-200 bg-gray-50 px-2 py-0.5 text-gray-600">
                                <Users className="h-3 w-3" />
                                {row.effectifs.toLocaleString('fr-FR')} sal.
                            </span>
                        )}
                        {row.valuation_median != null && (
                            <span className="inline-flex items-center gap-1 rounded-md border border-gray-200 bg-gray-50 px-2 py-0.5 text-gray-600">
                                Val. ~{formatEur(row.valuation_median)}
                            </span>
                        )}
                    </div>
                )}
            </div>

            <div className="border-t px-4 py-3">
                {row.siren ? (
                    <a
                        href={`/module-vendeur/vendeurs/${row.siren}`}
                        className="flex w-full items-center justify-center gap-1.5 rounded-md bg-primary px-3 py-1.5 text-xs font-medium text-primary-foreground transition-colors hover:bg-primary/90"
                    >
                        Voir la fiche vendeur
                        <ArrowRight className="h-3.5 w-3.5" />
                    </a>
                ) : (
                    <a
                        href={row.url}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="flex w-full items-center justify-center gap-1.5 rounded-md border px-3 py-1.5 text-xs font-medium text-muted-foreground transition-colors hover:bg-accent"
                    >
                        Voir l'annonce originale
                        <ExternalLink className="h-3.5 w-3.5" />
                    </a>
                )}
            </div>
        </div>
    );
}
