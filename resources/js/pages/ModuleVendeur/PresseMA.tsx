import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { router } from '@inertiajs/react';
import {
    ArrowUpRight,
    Building2,
    ChevronLeft,
    ChevronRight,
    Euro,
    Newspaper,
    Search,
    TrendingUp,
} from 'lucide-react';
import { useState } from 'react';

// ─── Types ───────────────────────────────────────────────────────────────────

interface MaNewsRow {
    id: number;
    source: string;
    titre: string;
    url: string;
    date_publication: string;
    type_operation: string | null;
    montant_euros: number | null;
    acheteur: string | null;
    cible: string | null;
    ville: string | null;
    is_relevant: boolean;
    siren: string | null;
    // Phase B 3.2 — enrichissement Claude
    secteur: string | null;
    is_pme: boolean | null;
    pays_acheteur: string | null;
}

interface PaginatedMaNews {
    data: MaNewsRow[];
    total: number;
    per_page: number;
    current_page: number;
    last_page: number;
}

interface PageProps {
    ma_news: PaginatedMaNews;
    filters: {
        source: string;
        type_operation: string;
        search: string;
        page: number;
        per_page: number;
        secteur: string;
        is_pme: boolean | null;
    };
    stats: {
        total: number;
        resolves: number;
        today: number;
        pending: number;
    };
    secteurs: string[];  // valeurs distinctes depuis DB (is_relevant=true, non null)
}

// ─── Constantes ──────────────────────────────────────────────────────────────

const SOURCE_LABELS: Record<string, string> = {
    latribune:            'La Tribune',
    google_news_ma:       'Google News M&A',
    google_news_opa:      'Google News OPA/OPE',
    google_news_pme:      'Google News PME',
    maddyness:            'Maddyness',
};

const SOURCE_COLORS: Record<string, string> = {
    latribune:            'bg-indigo-100 text-indigo-700 border-indigo-200',
    google_news_ma:       'bg-amber-100 text-amber-700 border-amber-200',
    google_news_opa:      'bg-orange-100 text-orange-700 border-orange-200',
    google_news_pme:      'bg-lime-100 text-lime-700 border-lime-200',
    maddyness:            'bg-fuchsia-100 text-fuchsia-700 border-fuchsia-200',
};

const SOURCE_BAR_COLORS: Record<string, string> = {
    latribune:            'bg-indigo-500',
    google_news_ma:       'bg-amber-500',
    google_news_opa:      'bg-orange-500',
    google_news_pme:      'bg-lime-500',
    maddyness:            'bg-fuchsia-500',
};

const TYPE_LABELS: Record<string, string> = {
    acquisition:         'Acquisition',
    fusion:              'Fusion',
    cession:             'Cession',
    rachat:              'Rachat',
    prise_participation: 'Prise de participation',
    reprise:             'Reprise',
    levee_fonds:         'Levée de fonds',
};

const TYPE_COLORS: Record<string, string> = {
    acquisition:         'bg-green-100 text-green-700 border-green-200',
    fusion:              'bg-teal-100 text-teal-700 border-teal-200',
    cession:             'bg-amber-100 text-amber-700 border-amber-200',
    rachat:              'bg-blue-100 text-blue-700 border-blue-200',
    prise_participation: 'bg-violet-100 text-violet-700 border-violet-200',
    reprise:             'bg-orange-100 text-orange-700 border-orange-200',
    levee_fonds:         'bg-pink-100 text-pink-700 border-pink-200',
};

// ─── Utilitaires ─────────────────────────────────────────────────────────────

function formatMontant(montant: number | null): string | null {
    if (!montant) return null;
    if (montant >= 1_000_000_000) return `${(montant / 1_000_000_000).toFixed(1)} Md€`;
    if (montant >= 1_000_000)     return `${(montant / 1_000_000).toFixed(0)} M€`;
    if (montant >= 1_000)         return `${(montant / 1_000).toFixed(0)} k€`;
    return `${montant} €`;
}

function formatDate(dateStr: string): string {
    return new Date(dateStr).toLocaleDateString('fr-FR', {
        day: '2-digit', month: 'short', year: 'numeric',
    });
}

// ─── Composant carte article ─────────────────────────────────────────────────

function MaNewsCard({ row }: { row: MaNewsRow }) {
    const sourceBadge = SOURCE_COLORS[row.source] ?? 'bg-gray-100 text-gray-600 border-gray-200';
    const sourceBar   = SOURCE_BAR_COLORS[row.source] ?? 'bg-gray-400';
    const typeColor   = row.type_operation ? TYPE_COLORS[row.type_operation] : null;

    const montantStr  = formatMontant(row.montant_euros);

    return (
        <div className="flex flex-col overflow-hidden rounded-xl border border-border bg-card shadow-sm transition-shadow hover:shadow-md">
            {/* Barre colorée source */}
            <div className={`h-1.5 w-full ${sourceBar}`} />

            <div className="flex flex-1 flex-col gap-3 p-4">
                {/* En-tête : badges */}
                <div className="flex flex-wrap items-center gap-1.5">
                    <span className={`inline-flex items-center gap-1 rounded border px-2 py-0.5 text-xs font-medium ${sourceBadge}`}>
                        {SOURCE_LABELS[row.source] ?? row.source}
                    </span>
                    {row.type_operation && typeColor && (
                        <span className={`inline-flex items-center gap-1 rounded border px-2 py-0.5 text-xs font-medium ${typeColor}`}>
                            <TrendingUp className="h-3 w-3" />
                            {TYPE_LABELS[row.type_operation] ?? row.type_operation}
                        </span>
                    )}
                    {montantStr && (
                        <span className="inline-flex items-center gap-1 rounded border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700">
                            <Euro className="h-3 w-3" />
                            {montantStr}
                        </span>
                    )}
                    {row.is_pme === true && (
                        <span className="inline-flex items-center rounded border border-green-200 bg-green-50 px-2 py-0.5 text-xs font-medium text-green-700">
                            PME
                        </span>
                    )}
                    {row.secteur && (
                        <span className="inline-flex items-center rounded border border-slate-200 bg-slate-50 px-2 py-0.5 text-xs text-slate-600">
                            {row.secteur}
                        </span>
                    )}
                </div>

                {/* Titre — lien vers l'article original */}
                <a
                    href={row.url}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="group flex items-start gap-1 text-sm font-semibold leading-snug text-foreground hover:text-primary"
                >
                    <span className="line-clamp-3 flex-1">{row.titre}</span>
                    <ArrowUpRight className="mt-0.5 h-3.5 w-3.5 shrink-0 opacity-0 transition-opacity group-hover:opacity-100" />
                </a>

                {/* Entités extraites */}
                {(row.cible || row.acheteur) && (
                    <div className="space-y-1 rounded-md border border-border bg-muted/40 px-3 py-2">
                        {row.cible && (
                            <div className="flex items-center gap-1.5 text-xs">
                                <Building2 className="h-3 w-3 shrink-0 text-muted-foreground" />
                                <span className="font-medium text-muted-foreground">Cible :</span>
                                <span className="font-semibold text-foreground">{row.cible}</span>
                            </div>
                        )}
                        {row.acheteur && (
                            <div className="flex items-center gap-1.5 text-xs">
                                <TrendingUp className="h-3 w-3 shrink-0 text-muted-foreground" />
                                <span className="font-medium text-muted-foreground">Acheteur :</span>
                                <span className="text-foreground">{row.acheteur}</span>
                            </div>
                        )}
                        {row.ville && (
                            <div className="text-xs text-muted-foreground">📍 {row.ville}</div>
                        )}
                        {row.pays_acheteur && row.pays_acheteur !== 'France' && (
                            <div className="text-xs text-muted-foreground">
                                🌍 Achat étranger · {row.pays_acheteur}
                            </div>
                        )}
                    </div>
                )}

                {/* Pied : date + lien fiche vendeur */}
                <div className="mt-auto flex items-center justify-between border-t border-border pt-2">
                    <span className="text-xs text-muted-foreground">{formatDate(row.date_publication)}</span>
                    {row.siren ? (
                        <a
                            href={`/module-vendeur/vendeurs/${row.siren}`}
                            className="inline-flex items-center gap-1 rounded-md bg-primary/10 px-2 py-1 text-xs font-medium text-primary hover:bg-primary/20"
                            onClick={e => e.stopPropagation()}
                        >
                            <Building2 className="h-3 w-3" />
                            Voir fiche vendeur
                        </a>
                    ) : (
                        <span className="text-xs text-muted-foreground">SIREN non résolu</span>
                    )}
                </div>
            </div>
        </div>
    );
}

// ─── Page principale ──────────────────────────────────────────────────────────

export default function PresseMA({ ma_news, filters, stats, secteurs }: PageProps) {
    const [search, setSearch]                   = useState(filters.search);
    const [selectedSource, setSelectedSource]   = useState(filters.source);
    const [selectedType, setSelectedType]       = useState(filters.type_operation);
    const [selectedSecteur, setSelectedSecteur] = useState(filters.secteur ?? '');
    const [selectedIsPme, setSelectedIsPme]     = useState(!!filters.is_pme);

    // ── Navigation ──────────────────────────────────────────────────────────

    const applyFilters = (overrides: Record<string, unknown> = {}) => {
        router.visit(route('module-vendeur.presse-ma'), {
            data: {
                source:         selectedSource,
                type_operation: selectedType,
                search:         search.trim(),
                page:           1,
                per_page:       filters.per_page,
                secteur:        selectedSecteur,
                is_pme:         selectedIsPme ? '1' : '',
                ...overrides,
            },
            only: ['ma_news', 'filters', 'secteurs'],
            preserveState: true,
            preserveScroll: true,
        });
    };

    const goToPage = (page: number) => {
        router.visit(route('module-vendeur.presse-ma'), {
            data: {
                source:         filters.source,
                type_operation: filters.type_operation,
                search:         filters.search,
                page,
                per_page:       filters.per_page,
                secteur:        filters.secteur,
                is_pme:         filters.is_pme ? '1' : '',
            },
            only: ['ma_news', 'filters'],
            preserveState: true,
            preserveScroll: true,
        });
    };

    const handleSourceChange = (source: string) => {
        setSelectedSource(source);
        router.visit(route('module-vendeur.presse-ma'), {
            data: {
                source,
                type_operation: selectedType,
                search:         search.trim(),
                page:           1,
                secteur:        selectedSecteur,
                is_pme:         selectedIsPme ? '1' : '',
            },
            only: ['ma_news', 'filters'],
            preserveState: true,
        });
    };

    const handleTypeChange = (type: string) => {
        setSelectedType(type);
        router.visit(route('module-vendeur.presse-ma'), {
            data: {
                source:         selectedSource,
                type_operation: type,
                search:         search.trim(),
                page:           1,
                secteur:        selectedSecteur,
                is_pme:         selectedIsPme ? '1' : '',
            },
            only: ['ma_news', 'filters'],
            preserveState: true,
        });
    };

    // ── Render ───────────────────────────────────────────────────────────────

    const { data: articles, total, current_page, last_page, per_page } = ma_news;
    const from = total === 0 ? 0 : (current_page - 1) * per_page + 1;
    const to   = Math.min(current_page * per_page, total);

    const hasActiveFilter = filters.search || filters.source !== 'all'
        || filters.type_operation !== 'all' || filters.secteur || filters.is_pme;

    return (
        <AppSidebarLayout title="Presse M&A">
            <div className="space-y-6">

                {/* En-tête */}
                <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <h2 className="text-2xl font-bold tracking-tight">Presse M&A</h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Veille des grandes opérations via {Object.keys(SOURCE_LABELS).length} flux RSS presse économique — extraction NLP par Claude Haiku
                        </p>
                    </div>

                    {/* KPI badges */}
                    <div className="flex flex-wrap gap-2">
                        <div className="flex items-center gap-1.5 rounded-lg border border-border bg-card px-3 py-1.5 text-sm">
                            <TrendingUp className="h-4 w-4 text-green-500" />
                            <span className="font-semibold">{stats.total.toLocaleString('fr-FR')}</span>
                            <span className="text-muted-foreground">opérations</span>
                        </div>
                        <div className="flex items-center gap-1.5 rounded-lg border border-border bg-card px-3 py-1.5 text-sm">
                            <Building2 className="h-4 w-4 text-blue-500" />
                            <span className="font-semibold">{stats.resolves.toLocaleString('fr-FR')}</span>
                            <span className="text-muted-foreground">SIRENs résolus</span>
                        </div>
                        {stats.today > 0 && (
                            <div className="flex items-center gap-1.5 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-sm">
                                <Newspaper className="h-4 w-4 text-emerald-600" />
                                <span className="font-semibold text-emerald-700">{stats.today}</span>
                                <span className="text-emerald-600">aujourd'hui</span>
                            </div>
                        )}
                    </div>
                </div>

                {/* Filtres */}
                <div className="space-y-3">
                    {/* Ligne 1 : Recherche + Secteur + PME toggle */}
                    <div className="flex flex-wrap items-center gap-3">
                        <div className="relative">
                            <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                            <input
                                type="text"
                                value={search}
                                onChange={e => setSearch(e.target.value)}
                                onKeyDown={e => e.key === 'Enter' && applyFilters()}
                                placeholder="Rechercher titre, acheteur, cible…"
                                className="h-9 w-64 rounded-md border border-input bg-background pl-9 pr-3 text-sm placeholder:text-muted-foreground focus:outline-none focus:ring-2 focus:ring-ring"
                            />
                        </div>

                        {/* Dropdown secteur */}
                        {secteurs.length > 0 && (
                            <select
                                value={selectedSecteur}
                                onChange={e => {
                                    setSelectedSecteur(e.target.value);
                                    applyFilters({ secteur: e.target.value, page: 1 });
                                }}
                                className="h-9 rounded-md border border-input bg-background px-2 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-ring"
                            >
                                <option value="">Tous les secteurs</option>
                                {secteurs.map(s => (
                                    <option key={s} value={s}>{s}</option>
                                ))}
                            </select>
                        )}

                        {/* Toggle PME/ETI */}
                        <label className="flex cursor-pointer items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={selectedIsPme}
                                onChange={e => {
                                    setSelectedIsPme(e.target.checked);
                                    applyFilters({ is_pme: e.target.checked ? '1' : '', page: 1 });
                                }}
                                className="h-4 w-4 rounded border-gray-300 text-primary focus:ring-primary"
                            />
                            <span className="text-muted-foreground">PME/ETI uniquement</span>
                        </label>
                    </div>

                    {/* Pills sources */}
                    <div className="flex flex-wrap gap-1.5">
                        <span className="mr-1 self-center text-xs text-muted-foreground">Source :</span>
                        {['all', ...Object.keys(SOURCE_LABELS)].map(src => (
                            <button
                                key={src}
                                onClick={() => handleSourceChange(src)}
                                className={`rounded-full border px-3 py-1 text-xs font-medium transition-colors ${
                                    filters.source === src
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'border-border bg-background text-muted-foreground hover:border-primary/50 hover:text-foreground'
                                }`}
                            >
                                {src === 'all' ? 'Toutes' : SOURCE_LABELS[src]}
                            </button>
                        ))}
                    </div>

                    {/* Pills types */}
                    <div className="flex flex-wrap gap-1.5">
                        <span className="mr-1 self-center text-xs text-muted-foreground">Type :</span>
                        {['all', ...Object.keys(TYPE_LABELS)].map(type => (
                            <button
                                key={type}
                                onClick={() => handleTypeChange(type)}
                                className={`rounded-full border px-3 py-1 text-xs font-medium transition-colors ${
                                    filters.type_operation === type
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'border-border bg-background text-muted-foreground hover:border-primary/50 hover:text-foreground'
                                }`}
                            >
                                {type === 'all' ? 'Toutes' : TYPE_LABELS[type]}
                            </button>
                        ))}
                    </div>
                </div>

                {/* Grille articles ou état vide */}
                {total === 0 ? (
                    <div className="flex min-h-64 flex-col items-center justify-center gap-4 rounded-xl border-2 border-dashed border-border bg-card/50 px-8 py-12 text-center">
                        <div className="flex h-12 w-12 items-center justify-center rounded-xl bg-muted">
                            <Newspaper className="h-6 w-6 text-muted-foreground" />
                        </div>
                        <div className="space-y-1">
                            <p className="font-medium">
                                {hasActiveFilter
                                    ? 'Aucun résultat pour ces filtres'
                                    : 'Aucune opération M&A détectée'}
                            </p>
                            <p className="text-sm text-muted-foreground">
                                {stats.pending > 0
                                    ? `${stats.pending} article(s) en attente de traitement Claude (cron à 06h30)`
                                    : 'Le cron tourne quotidiennement à 06h30 — première exécution à venir'}
                            </p>
                        </div>
                    </div>
                ) : (
                    <>
                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            {articles.map(row => (
                                <MaNewsCard key={row.id} row={row} />
                            ))}
                        </div>

                        {/* Pagination */}
                        <div className="flex items-center justify-between border-t border-border pt-4">
                            <p className="text-sm text-muted-foreground">
                                {from.toLocaleString('fr-FR')}–{to.toLocaleString('fr-FR')} sur{' '}
                                {total.toLocaleString('fr-FR')} opérations
                            </p>
                            <div className="flex items-center gap-1">
                                <button
                                    onClick={() => goToPage(current_page - 1)}
                                    disabled={current_page <= 1}
                                    className="inline-flex h-8 w-8 items-center justify-center rounded-md border border-border bg-background text-sm hover:bg-accent disabled:cursor-not-allowed disabled:opacity-40"
                                >
                                    <ChevronLeft className="h-4 w-4" />
                                </button>
                                <span className="px-3 text-sm">
                                    Page {current_page} / {last_page}
                                </span>
                                <button
                                    onClick={() => goToPage(current_page + 1)}
                                    disabled={current_page >= last_page}
                                    className="inline-flex h-8 w-8 items-center justify-center rounded-md border border-border bg-background text-sm hover:bg-accent disabled:cursor-not-allowed disabled:opacity-40"
                                >
                                    <ChevronRight className="h-4 w-4" />
                                </button>
                            </div>
                        </div>
                    </>
                )}

                {/* Note info */}
                <div className="rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-700">
                    <strong>Note :</strong> Les articles sont extraits des flux RSS (titre + résumé uniquement, pas les articles complets).
                    L'extraction NLP est assurée par Claude Haiku 4.5 (~0,001 €/article).
                    La résolution SIREN est indicative (40–50% sur les cibles de grandes opérations).
                </div>
            </div>
        </AppSidebarLayout>
    );
}
