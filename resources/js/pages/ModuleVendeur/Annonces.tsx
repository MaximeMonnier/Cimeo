import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { Badge } from '@/components/ui/badge';
import { getLevelBadgeClass } from '@/lib/utils';
import { nafLabel } from '@/utils/nafUtils';
import { router } from '@inertiajs/react';
import { useState } from 'react';
import { route } from 'ziggy-js';
import {
    AlertCircle,
    ArrowRight,
    Building2,
    Calendar,
    ChevronLeft,
    ChevronRight,
    MapPin,
    Search,
    TrendingUp,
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

interface PageProps {
    annonces: {
        data: AnnonceRow[];
        total: number;
        per_page: number;
        current_page: number;
        last_page: number;
    };
    filters: {
        search: string;
        departement: string;
        famille: string;
        page: number;
        per_page: number;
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

export default function Annonces({ annonces, filters, departements, familles }: PageProps) {
    const [search, setSearch]       = useState(filters.search);
    const [departement, setDept]    = useState(filters.departement);
    const [famille, setFamille]     = useState(filters.famille);

    function applyFilters(overrides: Partial<typeof filters> = {}) {
        router.visit(route('module-vendeur.annonces'), {
            data: { search, departement, famille, page: 1, per_page: filters.per_page, ...overrides },
            only: ['annonces', 'filters'],
            preserveState: true,
            preserveScroll: true,
        });
    }

    function goToPage(page: number) {
        router.visit(route('module-vendeur.annonces'), {
            data: { ...filters, page },
            only: ['annonces', 'filters'],
            preserveState: true,
            preserveScroll: false,
        });
    }

    const { data, total, per_page, current_page, last_page } = annonces;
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
                            Plans de cession BODACC — mandataires judiciaires cherchant un repreneur
                        </p>
                    </div>
                    <div className="flex items-center gap-2 rounded-lg border bg-card px-4 py-2">
                        <AlertCircle className="h-4 w-4 text-primary" />
                        <span className="text-sm font-semibold">{total.toLocaleString('fr-FR')}</span>
                        <span className="text-xs text-muted-foreground">annonces</span>
                    </div>
                </div>

                {/* Bandeau d'information source */}
                <div className="rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-800">
                    <strong>Source :</strong> BODACC (Bulletin Officiel des Annonces Civiles et Commerciales) —
                    annonces publiées par les mandataires judiciaires lors d'une procédure collective.
                    Ces entreprises cherchent activement un repreneur.
                </div>

                {/* Filtres */}
                <div className="rounded-lg border bg-card p-4">
                    <div className="flex flex-wrap gap-3">
                        <div className="relative flex-1 min-w-48">
                            <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
                            <input
                                type="text"
                                placeholder="Rechercher une entreprise..."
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

                {/* Liste */}
                {data.length === 0 ? (
                    <div className="flex flex-col items-center justify-center gap-3 rounded-lg border bg-card py-16 text-center">
                        <Building2 className="h-10 w-10 text-muted-foreground/40" />
                        <p className="text-sm text-muted-foreground">Aucune annonce trouvée avec ces filtres</p>
                    </div>
                ) : (
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {data.map(row => (
                            <AnnonceCard key={row.id} row={row} />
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
            </div>
        </AppSidebarLayout>
    );
}

// ─── Carte annonce ────────────────────────────────────────────────────────────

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
            {/* Bandeau couleur procédure */}
            <div className={`h-1.5 w-full ${catAccent}`} />

            {/* Corps */}
            <div className="flex flex-1 flex-col gap-3 p-4">

                {/* En-tête : badge procédure + date */}
                <div className="flex items-center justify-between gap-2">
                    <span className={`inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium ${catBadge}`}>
                        {catLabel}
                    </span>
                    <span className="flex items-center gap-1 text-xs text-muted-foreground">
                        <Calendar className="h-3.5 w-3.5" />
                        {formatDate(row.date)}
                    </span>
                </div>

                {/* Nom entreprise */}
                <div>
                    <p className="font-semibold leading-tight text-foreground line-clamp-2">
                        {row.raison_sociale ?? 'Entreprise non identifiée'}
                    </p>
                    <p className="mt-1 text-xs text-muted-foreground italic line-clamp-2">{row.nature}</p>
                </div>

                {/* Infos géo + secteur */}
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

                {/* Score cession si connu */}
                {row.vendeur_score !== null && row.vendeur_level && (
                    <div className={`flex items-center gap-2 rounded-lg border px-3 py-2 ${getLevelBadgeClass(row.vendeur_level)}`}>
                        <TrendingUp className="h-3.5 w-3.5 flex-shrink-0" />
                        <span className="text-xs font-medium">
                            Probabilité cession : {row.vendeur_score}/100
                        </span>
                    </div>
                )}
            </div>

            {/* Footer CTA */}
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
                    <p className="text-center text-xs text-muted-foreground">
                        SIREN non identifié
                    </p>
                )}
            </div>
        </div>
    );
}
