import { useState, useEffect } from 'react';
import { Link } from '@inertiajs/react';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { getLevelBadgeClass } from '@/lib/utils';
import { useCsrfToken } from '@/hooks/useCsrfToken';
import {
    ArrowRight,
    BookMarked,
    Building2,
    CheckCircle2,
    Clock,
    Database,
    ExternalLink,
    Heart,
    Loader2,
    MapPin,
    Search,
    Trash2,
    TrendingUp,
    Users,
    X,
} from 'lucide-react';

// ─── Types ────────────────────────────────────────────────────────────────────

interface EnrichmentStatus {
    annuaire: boolean;
    pappers: boolean;
    inpi: boolean;
    infogreffe: boolean;
}

interface OpportunityScore {
    score: number;
    level: string;
    confidence: string;
}

interface Valuation {
    valuation_median: number;
    confidence: string;
}

interface SuivieCompany {
    id: number;
    siren: string;
    name: string;
    city: string | null;
    naf_code: string | null;
    ape_label: string | null;
    health_status: string;
    is_target: boolean;
    effectifs: number | null;
    source: string;
    created_at: string | null;
    enrichments: EnrichmentStatus;
    opportunity_score: OpportunityScore | null;
    valuation: Valuation | null;
}

interface FavoriCompany extends SuivieCompany {
    favorite_note: string | null;
    is_favorite: boolean;
}

interface RecentSearch {
    query: string;
    timestamp: number;
    type: 'siren' | 'name';
}

interface Props {
    suivies: SuivieCompany[];
    favoris: FavoriCompany[];
}

// ─── Helpers ──────────────────────────────────────────────────────────────────

const HEALTH_LABELS: Record<string, string> = {
    liquidation: 'Liquidation',
    judicial_recovery: 'Redressement',
    collective_procedure: 'Sauvegarde',
    in_difficulty: 'En difficulté',
    healthy: 'Saine',
    unknown: 'Inconnu',
};

const HEALTH_COLORS: Record<string, string> = {
    liquidation: 'bg-red-50 text-red-700 border-red-200',
    judicial_recovery: 'bg-orange-50 text-orange-700 border-orange-200',
    collective_procedure: 'bg-yellow-50 text-yellow-700 border-yellow-200',
    in_difficulty: 'bg-amber-50 text-amber-700 border-amber-200',
    healthy: 'bg-green-50 text-green-700 border-green-200',
    unknown: 'bg-gray-50 text-gray-600 border-gray-200',
};

function formatEuros(value: number): string {
    if (value >= 1_000_000) return `${(value / 1_000_000).toFixed(1)}M€`;
    if (value >= 1_000) return `${(value / 1_000).toFixed(0)}k€`;
    return `${value}€`;
}

// ─── Composant EnrichmentBadge ─────────────────────────────────────────────

function EnrichmentBadge({ done, label }: { done: boolean; label: string }) {
    return (
        <span
            className={`inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-medium ${
                done
                    ? 'bg-green-50 text-green-700 border border-green-200'
                    : 'bg-gray-50 text-gray-500 border border-gray-200'
            }`}
        >
            {done ? (
                <CheckCircle2 className="h-2.5 w-2.5" />
            ) : (
                <X className="h-2.5 w-2.5" />
            )}
            {label}
        </span>
    );
}

// ─── Composant CompanyRow ──────────────────────────────────────────────────

function CompanyRow({
    company,
    onEnrich,
    onUntrack,
    enrichingState,
}: {
    company: SuivieCompany;
    onEnrich: (siren: string, type: 'annuaire' | 'pappers' | 'inpi' | 'infogreffe') => void;
    onUntrack: (siren: string) => void;
    enrichingState: Record<string, string | null>;
}) {
    const currentEnriching = enrichingState[company.siren];

    return (
        <div className="rounded-lg border bg-card p-4 transition-colors hover:bg-muted/30">
            <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                {/* Info principale */}
                <div className="flex-1 min-w-0">
                    <div className="flex items-center gap-2 flex-wrap">
                        <Link
                            href={`/entreprise/${company.siren}`}
                            className="font-semibold hover:text-primary hover:underline truncate"
                        >
                            {company.name}
                        </Link>
                        <Badge
                            variant="outline"
                            className={`text-[10px] shrink-0 ${HEALTH_COLORS[company.health_status] ?? HEALTH_COLORS.unknown}`}
                        >
                            {HEALTH_LABELS[company.health_status] ?? company.health_status}
                        </Badge>
                    </div>

                    <div className="mt-1 flex items-center gap-3 text-xs text-muted-foreground flex-wrap">
                        <span className="font-mono">{company.siren}</span>
                        {company.city && (
                            <span className="flex items-center gap-1">
                                <MapPin className="h-3 w-3" />
                                {company.city}
                            </span>
                        )}
                        {company.effectifs != null && company.effectifs > 0 && (
                            <span className="flex items-center gap-1">
                                <Users className="h-3 w-3" />
                                {company.effectifs} emp.
                            </span>
                        )}
                        {company.naf_code && (
                            <span className="text-muted-foreground/70">{company.naf_code}</span>
                        )}
                    </div>

                    {/* Score + valorisation */}
                    <div className="mt-2 flex items-center gap-3 flex-wrap">
                        {company.opportunity_score ? (
                            <div className="flex items-center gap-1.5">
                                <span
                                    className={`rounded-full border px-2 py-0.5 text-[10px] font-medium ${getLevelBadgeClass(company.opportunity_score.level)}`}
                                >
                                    {company.opportunity_score.level}
                                </span>
                                <span className="text-sm font-bold">
                                    {company.opportunity_score.score}
                                    <span className="text-xs font-normal text-muted-foreground">/100</span>
                                </span>
                            </div>
                        ) : (
                            <span className="text-xs text-muted-foreground italic">Non scoré</span>
                        )}
                        {company.valuation && (
                            <span className="text-xs text-muted-foreground">
                                ~{formatEuros(company.valuation.valuation_median)}
                            </span>
                        )}
                    </div>

                    {/* Statut enrichissements */}
                    <div className="mt-2 flex gap-1.5 flex-wrap">
                        <EnrichmentBadge done={company.enrichments.annuaire} label="Annuaire" />
                        <EnrichmentBadge done={company.enrichments.pappers} label="Pappers" />
                        <EnrichmentBadge done={company.enrichments.inpi} label="INPI" />
                        <EnrichmentBadge done={company.enrichments.infogreffe} label="Infogreffe" />
                    </div>
                </div>

                {/* Actions */}
                <div className="flex items-center gap-2 flex-wrap shrink-0">
                    {/* Enrichissement Annuaire */}
                    <button
                        onClick={() => onEnrich(company.siren, 'annuaire')}
                        disabled={!!currentEnriching}
                        title="Enrichir depuis Annuaire Entreprises (gratuit)"
                        className="flex items-center gap-1 rounded-md border px-2.5 py-1.5 text-xs font-medium transition-colors hover:bg-blue-50 hover:text-blue-700 hover:border-blue-200 disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        {currentEnriching === 'annuaire' ? (
                            <Loader2 className="h-3 w-3 animate-spin" />
                        ) : (
                            <Database className="h-3 w-3" />
                        )}
                        Annuaire
                    </button>

                    {/* Enrichissement Pappers */}
                    <button
                        onClick={() => onEnrich(company.siren, 'pappers')}
                        disabled={!!currentEnriching}
                        title="Enrichir depuis Pappers (~0.10€ — financiers + dirigeants)"
                        className="flex items-center gap-1 rounded-md border px-2.5 py-1.5 text-xs font-medium transition-colors hover:bg-violet-50 hover:text-violet-700 hover:border-violet-200 disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        {currentEnriching === 'pappers' ? (
                            <Loader2 className="h-3 w-3 animate-spin" />
                        ) : (
                            <TrendingUp className="h-3 w-3" />
                        )}
                        Pappers
                        <span className="text-[9px] text-muted-foreground">~0.10€</span>
                    </button>

                    {/* Enrichissement INPI */}
                    <button
                        onClick={() => onEnrich(company.siren, 'inpi')}
                        disabled={!!currentEnriching}
                        title="Enrichir depuis INPI (capital social, dirigeant, forme juridique — gratuit)"
                        className="flex items-center gap-1 rounded-md border px-2.5 py-1.5 text-xs font-medium transition-colors hover:bg-emerald-50 hover:text-emerald-700 hover:border-emerald-200 disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        {currentEnriching === 'inpi' ? (
                            <Loader2 className="h-3 w-3 animate-spin" />
                        ) : (
                            <BookMarked className="h-3 w-3" />
                        )}
                        INPI
                    </button>

                    {/* Enrichissement Infogreffe */}
                    <button
                        onClick={() => onEnrich(company.siren, 'infogreffe')}
                        disabled={!!currentEnriching}
                        title="Enrichir depuis Infogreffe (comptes annuels — gratuit)"
                        className="flex items-center gap-1 rounded-md border px-2.5 py-1.5 text-xs font-medium transition-colors hover:bg-cyan-50 hover:text-cyan-700 hover:border-cyan-200 disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        {currentEnriching === 'infogreffe' ? (
                            <Loader2 className="h-3 w-3 animate-spin" />
                        ) : (
                            <Database className="h-3 w-3" />
                        )}
                        Infogreffe
                    </button>

                    {/* Voir fiche */}
                    <Link
                        href={`/entreprise/${company.siren}`}
                        className="flex items-center gap-1 rounded-md border px-2.5 py-1.5 text-xs font-medium transition-colors hover:bg-accent"
                    >
                        <ExternalLink className="h-3 w-3" />
                        Fiche
                    </Link>

                    {/* Supprimer du suivi */}
                    <button
                        onClick={() => onUntrack(company.siren)}
                        title="Retirer du suivi"
                        className="flex items-center justify-center rounded-md border px-2.5 py-1.5 text-xs text-muted-foreground transition-colors hover:bg-red-50 hover:text-red-600 hover:border-red-200"
                    >
                        <Trash2 className="h-3 w-3" />
                    </button>
                </div>
            </div>
        </div>
    );
}

// ─── Tab: Entreprises suivies ──────────────────────────────────────────────

function TabSuivies({
    companies,
    onEnrich,
    onUntrack,
}: {
    companies: SuivieCompany[];
    onEnrich: (siren: string, type: 'annuaire' | 'pappers' | 'inpi' | 'infogreffe') => void;
    onUntrack: (siren: string) => void;
}) {
    const csrfToken = useCsrfToken();
    const [enrichingState, setEnrichingState] = useState<Record<string, string | null>>({});
    const [feedbacks, setFeedbacks] = useState<Record<string, { ok: boolean; msg: string }>>({});
    const [localCompanies, setLocalCompanies] = useState(companies);

    const handleEnrich = async (siren: string, type: 'annuaire' | 'pappers' | 'inpi' | 'infogreffe') => {
        setEnrichingState((s) => ({ ...s, [siren]: type }));
        setFeedbacks((f) => {
            const next = { ...f };
            delete next[siren];
            return next;
        });

        try {
            const resp = await fetch(`/api/companies/${siren}/enrich/${type}`, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Content-Type': 'application/json',
                },
            });
            const data = await resp.json();

            if (resp.ok) {
                setFeedbacks((f) => ({ ...f, [siren]: { ok: data.success, msg: data.message } }));
                if (data.company) {
                    // annuaire, pappers, infogreffe — retournent un objet company
                    setLocalCompanies((prev) =>
                        prev.map((c) =>
                            c.siren === siren
                                ? { ...c, ...data.company, enrichments: data.company.enrichments ?? c.enrichments }
                                : c,
                        ),
                    );
                } else if (type === 'inpi' && data.success) {
                    // INPI ne retourne pas company — mise à jour manuelle du badge
                    setLocalCompanies((prev) =>
                        prev.map((c) =>
                            c.siren === siren
                                ? { ...c, enrichments: { ...c.enrichments, inpi: true } }
                                : c,
                        ),
                    );
                }
                onEnrich(siren, type);
            } else {
                setFeedbacks((f) => ({ ...f, [siren]: { ok: false, msg: data.message ?? data.error ?? 'Erreur.' } }));
            }
        } catch {
            setFeedbacks((f) => ({ ...f, [siren]: { ok: false, msg: 'Erreur réseau.' } }));
        } finally {
            setEnrichingState((s) => ({ ...s, [siren]: null }));
        }
    };

    const handleUntrack = async (siren: string) => {
        if (!confirm('Retirer cette entreprise de votre suivi ?')) return;
        onUntrack(siren);

        try {
            await fetch(`/api/companies/${siren}/untrack`, {
                method: 'DELETE',
                headers: { 'X-CSRF-TOKEN': csrfToken },
            });
            setLocalCompanies((prev) => prev.filter((c) => c.siren !== siren));
        } catch {
            // silently fail
        }
    };

    if (localCompanies.length === 0) {
        return (
            <div className="flex flex-col items-center justify-center py-16 text-center">
                <Building2 className="h-12 w-12 text-muted-foreground/30 mb-3" />
                <p className="font-medium text-muted-foreground">Aucune entreprise suivie</p>
                <p className="text-sm text-muted-foreground/70 mt-1">
                    Utilisez la barre de recherche sur le Dashboard pour ajouter des entreprises à votre suivi.
                </p>
                <Link
                    href="/"
                    className="mt-4 flex items-center gap-1 text-sm text-primary hover:underline"
                >
                    Aller au Dashboard
                    <ArrowRight className="h-4 w-4" />
                </Link>
            </div>
        );
    }

    return (
        <div className="space-y-3">
            <div className="flex items-center justify-between">
                <p className="text-sm text-muted-foreground">
                    {localCompanies.length} entreprise{localCompanies.length > 1 ? 's' : ''} suivie{localCompanies.length > 1 ? 's' : ''}
                </p>
                <div className="flex items-center gap-2 text-xs text-muted-foreground">
                    <CheckCircle2 className="h-3 w-3 text-green-500" />
                    <span>= données disponibles</span>
                </div>
            </div>

            {localCompanies.map((company) => (
                <div key={company.siren}>
                    <CompanyRow
                        company={company}
                        onEnrich={handleEnrich}
                        onUntrack={handleUntrack}
                        enrichingState={enrichingState}
                    />
                    {feedbacks[company.siren] && (
                        <div
                            className={`mt-1 rounded-md px-3 py-1.5 text-xs ${
                                feedbacks[company.siren].ok
                                    ? 'bg-green-50 text-green-700'
                                    : 'bg-red-50 text-red-700'
                            }`}
                        >
                            {feedbacks[company.siren].msg}
                        </div>
                    )}
                </div>
            ))}
        </div>
    );
}

// ─── Tab: Favoris ──────────────────────────────────────────────────────────

function TabFavoris({ favoris }: { favoris: FavoriCompany[] }) {
    const csrfToken = useCsrfToken();
    const [localFavoris, setLocalFavoris] = useState(favoris);
    const [removing, setRemoving] = useState<Record<number, boolean>>({});

    const removeFavorite = async (company: FavoriCompany) => {
        setRemoving(p => ({ ...p, [company.id]: true }));
        try {
            const res = await fetch(`/api/opportunites/${company.id}/favorite`, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken },
            });
            if (res.ok) {
                setLocalFavoris(prev => prev.filter(c => c.id !== company.id));
            }
        } finally {
            setRemoving(p => ({ ...p, [company.id]: false }));
        }
    };

    if (localFavoris.length === 0) {
        return (
            <div className="flex flex-col items-center justify-center py-16 text-center">
                <Heart className="h-12 w-12 text-muted-foreground/30 mb-3" />
                <p className="font-medium text-muted-foreground">Aucun favori</p>
                <p className="text-sm text-muted-foreground/70 mt-1">
                    Marquez des opportunités en favori depuis la page Opportunités M&A.
                </p>
                <Link
                    href="/opportunites"
                    className="mt-4 flex items-center gap-1 text-sm text-primary hover:underline"
                >
                    Voir les opportunités
                    <ArrowRight className="h-4 w-4" />
                </Link>
            </div>
        );
    }

    return (
        <div className="space-y-3">
            <p className="text-sm text-muted-foreground">
                {localFavoris.length} favori{localFavoris.length > 1 ? 's' : ''}
            </p>
            {localFavoris.map((company) => (
                <div
                    key={company.siren}
                    className="rounded-lg border bg-card p-4 transition-colors hover:bg-muted/30"
                >
                    <div className="flex items-start justify-between gap-3">
                        <div className="flex-1 min-w-0">
                            <div className="flex items-center gap-2 flex-wrap">
                                <Link
                                    href={`/entreprise/${company.siren}`}
                                    className="font-semibold hover:text-primary hover:underline"
                                >
                                    {company.name}
                                </Link>
                                <Badge
                                    variant="outline"
                                    className={`text-[10px] ${HEALTH_COLORS[company.health_status] ?? HEALTH_COLORS.unknown}`}
                                >
                                    {HEALTH_LABELS[company.health_status] ?? company.health_status}
                                </Badge>
                                <Heart className="h-3.5 w-3.5 text-red-400 fill-red-400" />
                            </div>

                            <div className="mt-1 flex items-center gap-3 text-xs text-muted-foreground flex-wrap">
                                <span className="font-mono">{company.siren}</span>
                                {company.city && (
                                    <span className="flex items-center gap-1">
                                        <MapPin className="h-3 w-3" />
                                        {company.city}
                                    </span>
                                )}
                                {company.effectifs != null && company.effectifs > 0 && (
                                    <span className="flex items-center gap-1">
                                        <Users className="h-3 w-3" />
                                        {company.effectifs} emp.
                                    </span>
                                )}
                            </div>

                            {company.favorite_note && (
                                <p className="mt-2 rounded-md bg-muted/50 px-3 py-2 text-xs text-muted-foreground italic">
                                    "{company.favorite_note}"
                                </p>
                            )}

                            <div className="mt-2 flex items-center gap-3">
                                {company.opportunity_score ? (
                                    <div className="flex items-center gap-1.5">
                                        <span
                                            className={`rounded-full border px-2 py-0.5 text-[10px] font-medium ${getLevelBadgeClass(company.opportunity_score.level)}`}
                                        >
                                            {company.opportunity_score.level}
                                        </span>
                                        <span className="text-sm font-bold">
                                            {company.opportunity_score.score}
                                            <span className="text-xs font-normal text-muted-foreground">/100</span>
                                        </span>
                                    </div>
                                ) : null}
                                {company.valuation && (
                                    <span className="text-xs text-muted-foreground">
                                        ~{formatEuros(company.valuation.valuation_median)}
                                    </span>
                                )}
                            </div>
                        </div>

                        <div className="flex items-center gap-2 shrink-0">
                            <Link
                                href={`/entreprise/${company.siren}`}
                                className="flex items-center gap-1 rounded-md border px-2.5 py-1.5 text-xs font-medium transition-colors hover:bg-accent"
                            >
                                <ExternalLink className="h-3 w-3" />
                                Voir la fiche
                            </Link>
                            <button
                                onClick={() => removeFavorite(company)}
                                disabled={removing[company.id]}
                                title="Retirer des favoris"
                                className="flex items-center justify-center rounded-md border px-2.5 py-1.5 text-xs text-muted-foreground transition-colors hover:bg-red-50 hover:text-red-600 hover:border-red-200 disabled:opacity-50"
                            >
                                <Trash2 className="h-3 w-3" />
                            </button>
                        </div>
                    </div>
                </div>
            ))}
        </div>
    );
}

// ─── Tab: Recherches récentes ──────────────────────────────────────────────

function TabRecherches() {
    const [searches, setSearches] = useState<RecentSearch[]>([]);

    useEffect(() => {
        try {
            const stored = localStorage.getItem('ma_recent_searches');
            if (stored) {
                const parsed = JSON.parse(stored) as RecentSearch[];
                setSearches(parsed.slice(0, 20));
            }
        } catch {
            // localStorage indisponible
        }
    }, []);

    const clearAll = () => {
        try {
            localStorage.removeItem('ma_recent_searches');
        } catch {
            // silently fail
        }
        setSearches([]);
    };

    const removeOne = (index: number) => {
        const updated = searches.filter((_, i) => i !== index);
        setSearches(updated);
        try {
            localStorage.setItem('ma_recent_searches', JSON.stringify(updated));
        } catch {
            // silently fail
        }
    };

    if (searches.length === 0) {
        return (
            <div className="flex flex-col items-center justify-center py-16 text-center">
                <Search className="h-12 w-12 text-muted-foreground/30 mb-3" />
                <p className="font-medium text-muted-foreground">Aucune recherche récente</p>
                <p className="text-sm text-muted-foreground/70 mt-1">
                    Vos recherches effectuées sur le Dashboard apparaîtront ici.
                </p>
                <Link
                    href="/"
                    className="mt-4 flex items-center gap-1 text-sm text-primary hover:underline"
                >
                    Rechercher une entreprise
                    <ArrowRight className="h-4 w-4" />
                </Link>
            </div>
        );
    }

    return (
        <div className="space-y-3">
            <div className="flex items-center justify-between">
                <p className="text-sm text-muted-foreground">
                    {searches.length} recherche{searches.length > 1 ? 's' : ''} récente{searches.length > 1 ? 's' : ''}
                </p>
                <button
                    onClick={clearAll}
                    className="text-xs text-muted-foreground hover:text-destructive transition-colors"
                >
                    Tout effacer
                </button>
            </div>

            <div className="divide-y rounded-lg border">
                {searches.map((search, index) => (
                    <div
                        key={index}
                        className="flex items-center gap-3 px-4 py-3 hover:bg-muted/30 transition-colors"
                    >
                        <div className="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-muted">
                            {search.type === 'siren' ? (
                                <span className="text-[10px] font-bold text-muted-foreground">#</span>
                            ) : (
                                <Search className="h-3 w-3 text-muted-foreground" />
                            )}
                        </div>

                        <div className="flex-1 min-w-0">
                            <p className="text-sm font-medium truncate">{search.query}</p>
                            <p className="text-xs text-muted-foreground flex items-center gap-1">
                                <Clock className="h-3 w-3" />
                                {new Date(search.timestamp).toLocaleDateString('fr-FR', {
                                    day: 'numeric',
                                    month: 'short',
                                    year: 'numeric',
                                    hour: '2-digit',
                                    minute: '2-digit',
                                })}
                                {' · '}
                                {search.type === 'siren' ? 'SIREN/SIRET' : 'Nom'}
                            </p>
                        </div>

                        <div className="flex items-center gap-1.5 shrink-0">
                            <Link
                                href={`/?q=${encodeURIComponent(search.query)}`}
                                className="flex items-center gap-1 rounded-md border px-2 py-1 text-xs transition-colors hover:bg-accent"
                            >
                                <Search className="h-3 w-3" />
                                Chercher
                            </Link>
                            <button
                                onClick={() => removeOne(index)}
                                className="flex items-center justify-center rounded-md border px-2 py-1 text-xs text-muted-foreground transition-colors hover:bg-red-50 hover:text-red-600 hover:border-red-200"
                            >
                                <X className="h-3 w-3" />
                            </button>
                        </div>
                    </div>
                ))}
            </div>
        </div>
    );
}

// ─── Page principale ───────────────────────────────────────────────────────

type Tab = 'suivies' | 'favoris' | 'recherches';

export default function MesDonnees({ suivies, favoris }: Props) {
    const [activeTab, setActiveTab] = useState<Tab>('suivies');

    const tabs: { id: Tab; label: string; icon: typeof Building2; count?: number }[] = [
        { id: 'suivies', label: 'Entreprises suivies', icon: Building2, count: suivies.length },
        { id: 'favoris', label: 'Favoris', icon: Heart, count: favoris.length },
        { id: 'recherches', label: 'Recherches récentes', icon: Search },
    ];

    return (
        <AppSidebarLayout>
            <div className="space-y-6">
                {/* En-tête */}
                <div>
                    <h1 className="text-3xl font-bold mb-1">Mes Données</h1>
                    <p className="text-muted-foreground">
                        Entreprises suivies, favoris et historique de recherches
                    </p>
                </div>

                {/* Statistiques rapides */}
                <div className="grid gap-4 sm:grid-cols-3">
                    <Card>
                        <CardContent className="flex items-center gap-3 pt-5 pb-4">
                            <div className="flex h-10 w-10 items-center justify-center rounded-full bg-blue-100 text-blue-600">
                                <Building2 className="h-5 w-5" />
                            </div>
                            <div>
                                <p className="text-2xl font-bold">{suivies.length}</p>
                                <p className="text-xs text-muted-foreground">Entreprises suivies</p>
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="flex items-center gap-3 pt-5 pb-4">
                            <div className="flex h-10 w-10 items-center justify-center rounded-full bg-red-100 text-red-500">
                                <Heart className="h-5 w-5" />
                            </div>
                            <div>
                                <p className="text-2xl font-bold">{favoris.length}</p>
                                <p className="text-xs text-muted-foreground">Favoris</p>
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="flex items-center gap-3 pt-5 pb-4">
                            <div className="flex h-10 w-10 items-center justify-center rounded-full bg-violet-100 text-violet-600">
                                <TrendingUp className="h-5 w-5" />
                            </div>
                            <div>
                                <p className="text-2xl font-bold">
                                    {suivies.filter((c) => c.enrichments.pappers).length}
                                </p>
                                <p className="text-xs text-muted-foreground">Enrichies Pappers</p>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {/* Onglets */}
                <Card>
                    <CardHeader className="pb-0">
                        <div className="flex gap-1 border-b -mx-6 px-6">
                            {tabs.map((tab) => (
                                <button
                                    key={tab.id}
                                    onClick={() => setActiveTab(tab.id)}
                                    className={`flex items-center gap-2 px-4 py-2.5 text-sm font-medium border-b-2 transition-colors ${
                                        activeTab === tab.id
                                            ? 'border-primary text-primary'
                                            : 'border-transparent text-muted-foreground hover:text-foreground'
                                    }`}
                                >
                                    <tab.icon className="h-4 w-4" />
                                    {tab.label}
                                    {tab.count !== undefined && (
                                        <span
                                            className={`rounded-full px-1.5 py-0.5 text-[10px] font-medium ${
                                                activeTab === tab.id
                                                    ? 'bg-primary/10 text-primary'
                                                    : 'bg-muted text-muted-foreground'
                                            }`}
                                        >
                                            {tab.count}
                                        </span>
                                    )}
                                </button>
                            ))}
                        </div>
                    </CardHeader>

                    <CardContent className="pt-5">
                        {activeTab === 'suivies' && (
                            <TabSuivies
                                companies={suivies}
                                onEnrich={() => { /* géré en interne par TabSuivies */ }}
                                onUntrack={() => { /* géré en interne par TabSuivies */ }}
                            />
                        )}
                        {activeTab === 'favoris' && <TabFavoris favoris={favoris} />}
                        {activeTab === 'recherches' && <TabRecherches />}
                    </CardContent>
                </Card>
            </div>
        </AppSidebarLayout>
    );
}
