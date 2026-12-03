import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { estEstimee, getLevelBadgeClass, NON_ESTIMABLE } from '@/lib/utils';
import {
    AlertCircle,
    ArrowRight,
    Building2,
    CheckCircle2,
    Hash,
    Loader2,
    Plus,
    Search,
    X,
} from 'lucide-react';
import { useRef, useState } from 'react';

// Types

interface LookupCompany {
    id?: number;
    siren: string;
    name: string;
    city?: string | null;
    naf_code?: string | null;
    ape_label?: string | null;
    health_status: string;
    is_target: boolean;
    effectifs?: number | null;
    source: string;
    in_db: boolean;
    opportunity_score?: {
        score: number;
        level: string;
        confidence: string;
    } | null;
    valuation?: { valuation_median: number | null; confidence: string } | null;
}

interface LookupResponse {
    type: 'siren' | 'name';
    source: 'local' | 'annuaire' | 'not_found';
    results: LookupCompany[];
    message?: string;
}

// Validation client-side

const SIREN_RE = /^\d{9}$/;
const SIRET_RE = /^\d{14}$/;
// Nom : lettres (avec accents), chiffres, espaces, tirets, apostrophes, points, &
const NAME_RE = /^[a-zA-ZÀ-ÿ0-9\s\-'.&]{2,60}$/;
// Ce qui est autorisé caractère par caractère (pour filtrage live)
const ALLOWED = /^[a-zA-ZÀ-ÿ0-9\s\-'.&\d]*$/;

function detectMode(q: string): 'siren' | 'siret' | 'name' | 'invalid' {
    const clean = q.trim();
    if (SIREN_RE.test(clean)) return 'siren';
    if (SIRET_RE.test(clean)) return 'siret';
    if (/^\d+$/.test(clean)) return clean.length < 9 ? 'siren' : 'invalid'; // en cours de saisie
    if (NAME_RE.test(clean)) return 'name';
    return 'invalid';
}

function validateInput(q: string): string | null {
    const clean = q.trim();
    if (clean.length < 2) return 'Minimum 2 caractères.';
    if (clean.length > 60) return 'Maximum 60 caractères.';
    const mode = detectMode(clean);
    if (mode === 'invalid')
        return "Format invalide. SIREN (9 chiffres) ou nom d'entreprise uniquement.";
    return null;
}

// Helpers UI

const healthLabels: Record<string, { label: string; color: string }> = {
    liquidation: {
        label: 'Liquidation',
        color: 'text-red-600 bg-red-50 border-red-200',
    },
    judicial_recovery: {
        label: 'Redressement',
        color: 'text-orange-600 bg-orange-50 border-orange-200',
    },
    collective_procedure: {
        label: 'Proc. collective',
        color: 'text-yellow-600 bg-yellow-50 border-yellow-200',
    },
    in_difficulty: {
        label: 'En difficulté',
        color: 'text-amber-600 bg-amber-50 border-amber-200',
    },
    healthy: {
        label: 'Saine',
        color: 'text-green-600 bg-green-50 border-green-200',
    },
    unknown: {
        label: 'Inconnu',
        color: 'text-gray-500 bg-gray-50 border-gray-200',
    },
};

function formatValuation(v: number): string {
    if (v >= 1_000_000) return `${(v / 1_000_000).toFixed(1)}M€`;
    if (v >= 1_000) return `${(v / 1_000).toFixed(0)}k€`;
    return `${v}€`;
}

// Composant

export default function CompanySearchWidget() {
    const [input, setInput] = useState('');
    const [inputError, setInputError] = useState<string | null>(null);
    const [loading, setLoading] = useState(false);
    const [result, setResult] = useState<LookupResponse | null>(null);
    const [apiError, setApiError] = useState<string | null>(null);
    const [addingStates, setAddingStates] = useState<
        Record<string, 'idle' | 'loading' | 'done'>
    >({});
    const inputRef = useRef<HTMLInputElement>(null);
    const abortRef = useRef<AbortController | null>(null);

    const mode = detectMode(input.trim());

    // Gestion input : filtrage live des caractères invalides
    const handleInput = (value: string) => {
        // Autoriser uniquement les caractères valides
        if (value && !ALLOWED.test(value)) return;
        // Limiter à 60 caractères
        if (value.length > 60) return;
        setInput(value);
        setInputError(null);
        // Effacer les résultats si input vidé
        if (!value.trim()) {
            setResult(null);
            setApiError(null);
        }
    };

    // Recherche
    const handleSearch = async (e?: React.FormEvent) => {
        e?.preventDefault();
        const q = input.trim();
        if (!q) return;

        const err = validateInput(q);
        if (err) {
            setInputError(err);
            return;
        }

        // Annuler la requête précédente
        abortRef.current?.abort();
        abortRef.current = new AbortController();

        setLoading(true);
        setApiError(null);
        setResult(null);

        try {
            const params = new URLSearchParams({ q });
            const res = await fetch(`/api/lookup?${params}`, {
                signal: abortRef.current.signal,
            });

            if (res.status === 429) {
                const json = await res.json();
                setApiError(
                    json.message ??
                        'Trop de recherches. Réessayez dans un instant.',
                );
                return;
            }

            if (!res.ok) {
                // Extraire les erreurs de validation Laravel
                const json = await res.json();
                const firstError = Object.values(json.errors ?? {})[0];
                setApiError(
                    Array.isArray(firstError)
                        ? firstError[0]
                        : (json.message ?? 'Erreur de recherche.'),
                );
                return;
            }

            const data: LookupResponse = await res.json();
            setResult(data);

            // Sauvegarder dans l'historique localStorage
            if (data.results.length > 0 || data.source !== 'not_found') {
                try {
                    const type =
                        mode === 'siren' || mode === 'siret' ? 'siren' : 'name';
                    const existing = JSON.parse(
                        localStorage.getItem('ma_recent_searches') ?? '[]',
                    );
                    const filtered = existing.filter(
                        (s: { query: string }) => s.query !== q,
                    );
                    const updated = [
                        { query: q, timestamp: Date.now(), type },
                        ...filtered,
                    ].slice(0, 20);
                    localStorage.setItem(
                        'ma_recent_searches',
                        JSON.stringify(updated),
                    );
                } catch {
                    /* localStorage indisponible */
                }
            }
        } catch (err) {
            if ((err as Error).name !== 'AbortError') {
                setApiError('Erreur de connexion. Réessayez.');
            }
        } finally {
            setLoading(false);
        }
    };

    // Ajout au suivi
    const handleAdd = async (siren: string) => {
        setAddingStates((s) => ({ ...s, [siren]: 'loading' }));
        try {
            const csrfToken =
                document
                    .querySelector('meta[name="csrf-token"]')
                    ?.getAttribute('content') ?? '';
            const res = await fetch('/api/lookup/add', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({ siren }),
            });

            if (res.status === 429) {
                const json = await res.json();
                setApiError(json.message ?? 'Trop de requêtes.');
                setAddingStates((s) => ({ ...s, [siren]: 'idle' }));
                return;
            }

            if (!res.ok) {
                const json = await res.json().catch(() => ({}));
                setApiError(json.message ?? "Erreur lors de l'ajout.");
                setAddingStates((s) => ({ ...s, [siren]: 'idle' }));
                return;
            }

            const data = await res.json();
            setAddingStates((s) => ({ ...s, [siren]: 'done' }));
            // in_db=true seulement si le serveur confirme que l'enregistrement existe
            if (data.in_db) {
                setResult((prev) =>
                    prev
                        ? {
                              ...prev,
                              results: prev.results.map((c) =>
                                  c.siren === siren ? { ...c, in_db: true } : c,
                              ),
                          }
                        : prev,
                );
            }
        } catch {
            setAddingStates((s) => ({ ...s, [siren]: 'idle' }));
            setApiError("Erreur lors de l'ajout. Réessayez.");
        }
    };

    const clear = () => {
        setInput('');
        setResult(null);
        setApiError(null);
        setInputError(null);
        inputRef.current?.focus();
    };

    const hasResults = result && result.results.length > 0;

    return (
        <Card className="border-primary/20 bg-gradient-to-br from-background to-primary/5">
            <CardHeader className="pb-3">
                <CardTitle className="flex items-center gap-2 text-base">
                    <div className="flex h-7 w-7 items-center justify-center rounded-lg bg-primary/10">
                        <Search className="h-4 w-4 text-primary" />
                    </div>
                    Rechercher une entreprise
                </CardTitle>
                <p className="text-xs text-muted-foreground">
                    Entrez un SIREN (9 chiffres), un SIRET (14 chiffres) ou un
                    nom d'entreprise
                </p>
            </CardHeader>

            <CardContent className="space-y-3">
                {/* ── Formulaire ── */}
                <form onSubmit={handleSearch} className="flex gap-2">
                    <div className="relative flex-1">
                        <input
                            ref={inputRef}
                            type="text"
                            value={input}
                            onChange={(e) => handleInput(e.target.value)}
                            placeholder="Ex : 123456789 ou SAS Dupont…"
                            autoComplete="off"
                            spellCheck={false}
                            className={`w-full rounded-md border px-3 py-2 pr-8 text-sm ring-offset-background transition-colors placeholder:text-muted-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${
                                inputError
                                    ? 'border-destructive'
                                    : 'border-input bg-background'
                            }`}
                        />
                        {/* Indicateur de mode */}
                        {input.trim().length >= 2 && !inputError && (
                            <div className="absolute top-1/2 right-2 -translate-y-1/2">
                                {mode === 'siren' || mode === 'siret' ? (
                                    <Hash
                                        className="h-3.5 w-3.5 text-blue-500"
                                        aria-label="SIREN/SIRET"
                                    />
                                ) : mode === 'name' ? (
                                    <Building2
                                        className="h-3.5 w-3.5 text-violet-500"
                                        aria-label="Recherche par nom"
                                    />
                                ) : null}
                            </div>
                        )}
                        {/* Bouton clear */}
                        {input && (
                            <button
                                type="button"
                                onClick={clear}
                                className="absolute top-1/2 right-8 -translate-y-1/2 cursor-pointer text-muted-foreground hover:text-foreground"
                            >
                                <X className="h-3.5 w-3.5" />
                            </button>
                        )}
                    </div>
                    <Button
                        type="submit"
                        size="sm"
                        disabled={loading || !input.trim()}
                    >
                        {loading ? (
                            <Loader2 className="h-4 w-4 animate-spin" />
                        ) : (
                            <Search className="h-4 w-4" />
                        )}
                        <span className="ml-1.5 hidden sm:inline">
                            Rechercher
                        </span>
                    </Button>
                </form>

                {/* ── Erreur de validation ── */}
                {inputError && (
                    <p className="flex items-center gap-1.5 text-xs text-destructive">
                        <AlertCircle className="h-3.5 w-3.5 flex-shrink-0" />
                        {inputError}
                    </p>
                )}

                {/* ── Erreur API ── */}
                {apiError && (
                    <div className="flex items-center gap-2 rounded-md border border-destructive/30 bg-destructive/10 px-3 py-2 text-xs text-destructive">
                        <AlertCircle className="h-3.5 w-3.5 flex-shrink-0" />
                        {apiError}
                    </div>
                )}

                {/* ── Aucun résultat ── */}
                {result && !hasResults && (
                    <div className="flex flex-col items-center gap-1 rounded-lg border border-dashed py-6 text-center">
                        <Building2 className="h-8 w-8 text-muted-foreground/40" />
                        <p className="text-sm text-muted-foreground">
                            {result.message ?? 'Aucune entreprise trouvée.'}
                        </p>
                        {result.type === 'siren' && (
                            <p className="text-xs text-muted-foreground">
                                Ce SIREN n'existe pas dans notre base ni dans
                                l'annuaire public.
                            </p>
                        )}
                    </div>
                )}

                {/* ── Résultats ── */}
                {hasResults && (
                    <div className="space-y-2">
                        {result.source === 'annuaire' && (
                            <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
                                <AlertCircle className="h-3.5 w-3.5" />
                                Entreprise trouvée via l'annuaire public — pas
                                encore dans votre base.
                            </p>
                        )}
                        {result.type === 'name' &&
                            result.results.length > 0 && (
                                <p className="text-xs text-muted-foreground">
                                    {result.results.length} résultat
                                    {result.results.length > 1 ? 's' : ''} dans
                                    votre base
                                </p>
                            )}

                        {result.results.map((company) => (
                            <CompanyResultCard
                                key={company.siren}
                                company={company}
                                addState={addingStates[company.siren] ?? 'idle'}
                                onAdd={handleAdd}
                            />
                        ))}
                    </div>
                )}
            </CardContent>
        </Card>
    );
}

// Carte résultat

function CompanyResultCard({
    company,
    addState,
    onAdd,
}: {
    company: LookupCompany;
    addState: 'idle' | 'loading' | 'done';
    onAdd: (siren: string) => void;
}) {
    const health = healthLabels[company.health_status] ?? healthLabels.unknown;
    const isAdded = addState === 'done';

    return (
        <div className="rounded-lg border bg-card p-3 transition-colors hover:bg-muted/30">
            <div className="flex items-start justify-between gap-3">
                {/* Infos principales */}
                <div className="min-w-0 flex-1">
                    <div className="flex flex-wrap items-center gap-1.5">
                        {company.in_db ? (
                            <a
                                href={`/entreprise/${company.siren}`}
                                className="cursor-pointer truncate leading-tight font-semibold hover:text-primary hover:underline"
                            >
                                {company.name}
                            </a>
                        ) : (
                            <span className="truncate leading-tight font-semibold">
                                {company.name}
                            </span>
                        )}
                        {/* Badge statut santé */}
                        <span
                            className={`inline-flex items-center rounded-full border px-1.5 py-0.5 text-[10px] font-medium ${health.color}`}
                        >
                            {health.label}
                        </span>
                    </div>

                    <div className="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                        <span className="font-mono">{company.siren}</span>
                        {company.city && <span>{company.city}</span>}
                        {company.naf_code && <span>{company.naf_code}</span>}
                        {company.effectifs != null && company.effectifs > 0 && (
                            <span>{company.effectifs} emp.</span>
                        )}
                    </div>

                    {/* Score M&A */}
                    {company.opportunity_score && (
                        <div className="mt-1.5 flex items-center gap-2">
                            <span
                                className={`inline-flex items-center rounded-full border px-2 py-0.5 text-xs font-medium ${getLevelBadgeClass(company.opportunity_score.level)}`}
                            >
                                Score {company.opportunity_score.score}/100
                            </span>
                            {company.valuation && (
                                <span className="text-xs text-muted-foreground">
                                    {estEstimee(company.valuation)
                                        ? `~${formatValuation(company.valuation.valuation_median)}`
                                        : NON_ESTIMABLE}
                                </span>
                            )}
                        </div>
                    )}
                </div>

                {/* Actions */}
                <div className="flex flex-shrink-0 items-center gap-1.5">
                    {company.in_db ? (
                        <a
                            href={`/entreprise/${company.siren}`}
                            className="flex cursor-pointer items-center gap-1 rounded-md border px-2 py-1 text-xs font-medium text-primary transition-colors hover:bg-primary/10"
                        >
                            Voir la fiche
                            <ArrowRight className="h-3 w-3" />
                        </a>
                    ) : isAdded ? (
                        <div className="flex flex-col items-end gap-1">
                            <span className="flex items-center gap-1 text-xs text-green-600">
                                <CheckCircle2 className="h-3.5 w-3.5" />
                                Ajouté au suivi
                            </span>
                            <a
                                href="/mes-donnees"
                                className="cursor-pointer text-[10px] text-muted-foreground hover:text-primary hover:underline"
                            >
                                Voir dans Mes Données →
                            </a>
                        </div>
                    ) : (
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() => onAdd(company.siren)}
                            disabled={addState === 'loading'}
                            className="h-7 gap-1 px-2 text-xs"
                        >
                            {addState === 'loading' ? (
                                <Loader2 className="h-3 w-3 animate-spin" />
                            ) : (
                                <Plus className="h-3 w-3" />
                            )}
                            Ajouter au suivi
                        </Button>
                    )}
                </div>
            </div>
        </div>
    );
}
