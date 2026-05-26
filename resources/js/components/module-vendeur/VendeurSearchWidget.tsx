import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { nafLabel } from '@/utils/nafUtils';
import { router } from '@inertiajs/react';
import { useDebounce } from '@/hooks/use-debounce';
import {
    AlertCircle,
    ArrowRight,
    Building2,
    Hash,
    Loader2,
    Search,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { route } from 'ziggy-js';

// ─── Types ────────────────────────────────────────────────────────────────────

interface VendeurResult {
    siren: string;
    raison_sociale: string | null;
    code_naf: string | null;
    nb_signaux: number;
}

// ─── Validation ───────────────────────────────────────────────────────────────

const SIREN_RE = /^\d{9}$/;
const NAME_RE  = /^[a-zA-ZÀ-ÿ0-9\s\-'.&]{2,60}$/;
const ALLOWED  = /^[a-zA-ZÀ-ÿ0-9\s\-'.&\d]*$/;

function detectMode(q: string): 'siren' | 'name' | 'invalid' {
    const clean = q.trim();
    if (SIREN_RE.test(clean))  return 'siren';
    if (/^\d+$/.test(clean))   return clean.length < 9 ? 'siren' : 'invalid';
    if (NAME_RE.test(clean))   return 'name';
    return 'invalid';
}

function validateInput(q: string): string | null {
    const clean = q.trim();
    if (clean.length < 2)  return 'Minimum 2 caractères.';
    if (clean.length > 60) return 'Maximum 60 caractères.';
    if (detectMode(clean) === 'invalid') return "Format invalide. SIREN (9 chiffres) ou nom d'entreprise.";
    return null;
}

// ─── Composant ────────────────────────────────────────────────────────────────

export default function VendeurSearchWidget() {
    const [input, setInput]           = useState('');
    const [inputError, setInputError] = useState<string | null>(null);
    const [apiError, setApiError]     = useState<string | null>(null);

    // Suggestions live (dropdown)
    const [suggestions, setSuggestions]           = useState<VendeurResult[]>([]);
    const [loadingSuggestions, setLoadingSuggestions] = useState(false);
    const [showSuggestions, setShowSuggestions]   = useState(false);

    // Résultats après submit explicite
    const [results, setResults]   = useState<VendeurResult[] | null>(null);
    const [loadingSearch, setLoadingSearch] = useState(false);

    const debouncedInput = useDebounce(input, 300);
    const inputRef       = useRef<HTMLInputElement>(null);
    const containerRef   = useRef<HTMLDivElement>(null);
    const abortSuggest   = useRef<AbortController | null>(null);
    const abortSearch    = useRef<AbortController | null>(null);

    const mode = detectMode(input.trim());

    // ── Fermer dropdown au clic extérieur ──────────────────────────────────────
    useEffect(() => {
        function onClickOutside(e: MouseEvent) {
            if (containerRef.current && !containerRef.current.contains(e.target as Node)) {
                setShowSuggestions(false);
            }
        }
        document.addEventListener('mousedown', onClickOutside);
        return () => document.removeEventListener('mousedown', onClickOutside);
    }, []);

    // ── Suggestions live (debounced) ───────────────────────────────────────────
    useEffect(() => {
        const q = debouncedInput.trim();
        if (q.length < 2 || validateInput(q) !== null) {
            setSuggestions([]);
            setShowSuggestions(false);
            return;
        }

        abortSuggest.current?.abort();
        abortSuggest.current = new AbortController();
        setLoadingSuggestions(true);

        fetch(`/api/module-vendeur/search?q=${encodeURIComponent(q)}`, {
            signal: abortSuggest.current.signal,
            headers: { 'Accept': 'application/json' },
        })
            .then(r => r.json())
            .then(data => {
                setSuggestions(data.results ?? []);
                setShowSuggestions(true);
            })
            .catch(() => {})
            .finally(() => setLoadingSuggestions(false));

        return () => abortSuggest.current?.abort();
    }, [debouncedInput]);

    // ── Gestion input ──────────────────────────────────────────────────────────
    const handleInput = (value: string) => {
        if (value && !ALLOWED.test(value)) return;
        if (value.length > 60) return;
        setInput(value);
        setInputError(null);
        setResults(null);
        if (!value.trim()) {
            setSuggestions([]);
            setShowSuggestions(false);
            setApiError(null);
        }
    };

    // ── Clic sur une suggestion ────────────────────────────────────────────────
    const handleSuggestionClick = (siren: string) => {
        setShowSuggestions(false);
        setInput('');
        setSuggestions([]);
        router.visit(route('module-vendeur.vendeur-detail', { siren }));
    };

    // ── Submit explicite ───────────────────────────────────────────────────────
    const handleSearch = async (e?: React.FormEvent) => {
        e?.preventDefault();
        const q = input.trim();
        if (!q) return;

        const err = validateInput(q);
        if (err) { setInputError(err); return; }

        setShowSuggestions(false);
        abortSearch.current?.abort();
        abortSearch.current = new AbortController();

        setLoadingSearch(true);
        setApiError(null);
        setResults(null);

        try {
            const res = await fetch(`/api/module-vendeur/search?q=${encodeURIComponent(q)}`, {
                signal: abortSearch.current.signal,
                headers: { 'Accept': 'application/json' },
            });

            if (res.status === 429) { setApiError('Trop de recherches. Réessayez dans un instant.'); return; }
            if (!res.ok)            { setApiError('Erreur de recherche.'); return; }

            const data = await res.json();
            setResults(data.results ?? []);
        } catch (err) {
            if ((err as Error).name !== 'AbortError') setApiError('Erreur de connexion. Réessayez.');
        } finally {
            setLoadingSearch(false);
        }
    };

    const clear = () => {
        setInput('');
        setResults(null);
        setSuggestions([]);
        setShowSuggestions(false);
        setApiError(null);
        setInputError(null);
        inputRef.current?.focus();
    };

    const hasResults = results !== null && results.length > 0;
    const loading    = loadingSuggestions || loadingSearch;

    return (
        <Card className="border-primary/20 bg-gradient-to-br from-background to-primary/5">
            <CardHeader className="pb-3">
                <CardTitle className="flex items-center gap-2 text-base">
                    <div className="flex h-7 w-7 items-center justify-center rounded-lg bg-primary/10">
                        <Search className="h-4 w-4 text-primary" />
                    </div>
                    Rechercher un vendeur potentiel
                </CardTitle>
                <p className="text-xs text-muted-foreground">
                    Entrez un SIREN (9 chiffres) ou un nom d'entreprise
                </p>
            </CardHeader>

            <CardContent className="space-y-3">
                {/* ── Formulaire + dropdown suggestions ── */}
                <form onSubmit={handleSearch} className="flex gap-2">
                    <div ref={containerRef} className="relative flex-1">
                        <input
                            ref={inputRef}
                            type="text"
                            value={input}
                            onChange={e => handleInput(e.target.value)}
                            onFocus={() => suggestions.length > 0 && setShowSuggestions(true)}
                            placeholder="Ex : 123456789 ou SAS Dupont…"
                            autoComplete="off"
                            spellCheck={false}
                            className={`w-full rounded-md border px-3 py-2 pr-8 text-sm ring-offset-background transition-colors placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring ${
                                inputError ? 'border-destructive' : 'border-input bg-background'
                            }`}
                        />

                        {/* Indicateur de mode */}
                        {input.trim().length >= 2 && !inputError && (
                            <div className="absolute right-2 top-1/2 -translate-y-1/2">
                                {mode === 'siren' ? (
                                    <Hash className="h-3.5 w-3.5 text-blue-500" />
                                ) : mode === 'name' ? (
                                    <Building2 className="h-3.5 w-3.5 text-violet-500" />
                                ) : null}
                            </div>
                        )}

                        {/* Bouton clear */}
                        {input && (
                            <button
                                type="button"
                                onClick={clear}
                                className="absolute right-8 top-1/2 -translate-y-1/2 cursor-pointer text-muted-foreground hover:text-foreground"
                            >
                                <X className="h-3.5 w-3.5" />
                            </button>
                        )}

                        {/* ── Dropdown suggestions live ── */}
                        {showSuggestions && suggestions.length > 0 && (
                            <div className="absolute left-0 right-0 top-full z-50 mt-1 overflow-hidden rounded-md border bg-popover shadow-lg">
                                {loadingSuggestions && (
                                    <div className="flex items-center gap-2 px-3 py-2 text-xs text-muted-foreground">
                                        <Loader2 className="h-3 w-3 animate-spin" />
                                        Recherche…
                                    </div>
                                )}
                                {suggestions.map(s => (
                                    <button
                                        key={s.siren}
                                        type="button"
                                        className="flex w-full items-center justify-between gap-3 border-b px-3 py-2.5 text-left last:border-0 hover:bg-muted/50 transition-colors"
                                        onMouseDown={e => e.preventDefault()} // évite le blur avant le click
                                        onClick={() => handleSuggestionClick(s.siren)}
                                    >
                                        <div className="min-w-0">
                                            <div className="truncate text-sm font-medium">
                                                {s.raison_sociale ?? s.siren}
                                            </div>
                                            <div className="flex items-center gap-2 mt-0.5">
                                                <span className="font-mono text-xs text-muted-foreground">{s.siren}</span>
                                                {s.code_naf && (
                                                    <span className="text-xs text-muted-foreground">· {nafLabel(s.code_naf)}</span>
                                                )}
                                            </div>
                                        </div>
                                        <span className={`shrink-0 rounded-full border px-2 py-0.5 text-[10px] font-medium ${
                                            s.nb_signaux >= 3
                                                ? 'border-orange-200 bg-orange-50 text-orange-600'
                                                : 'border-gray-200 bg-gray-50 text-gray-500'
                                        }`}>
                                            {s.nb_signaux} signal{s.nb_signaux > 1 ? 'x' : ''}
                                        </span>
                                    </button>
                                ))}
                            </div>
                        )}
                    </div>

                    <Button type="submit" size="sm" disabled={loading || !input.trim()}>
                        {loadingSearch
                            ? <Loader2 className="h-4 w-4 animate-spin" />
                            : <Search className="h-4 w-4" />
                        }
                        <span className="ml-1.5 hidden sm:inline">Rechercher</span>
                    </Button>
                </form>

                {/* ── Erreur validation ── */}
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

                {/* ── Aucun résultat après submit ── */}
                {results !== null && !hasResults && (
                    <div className="flex flex-col items-center gap-1 rounded-lg border border-dashed py-6 text-center">
                        <Building2 className="h-8 w-8 text-muted-foreground/40" />
                        <p className="text-sm text-muted-foreground">Aucun vendeur potentiel trouvé.</p>
                        <p className="text-xs text-muted-foreground">
                            Ce SIREN ou nom ne correspond à aucun vendeur potentiel identifié sur 24 mois.
                        </p>
                    </div>
                )}

                {/* ── Résultats après submit ── */}
                {hasResults && (
                    <div className="space-y-2">
                        {results!.length > 0 && (
                            <p className="text-xs text-muted-foreground">
                                {results!.length} vendeur{results!.length > 1 ? 's' : ''} potentiel{results!.length > 1 ? 's' : ''} trouvé{results!.length > 1 ? 's' : ''}
                            </p>
                        )}
                        {results!.map(v => (
                            <VendeurResultCard key={v.siren} vendeur={v} />
                        ))}
                    </div>
                )}
            </CardContent>
        </Card>
    );
}

// ─── Carte résultat (après submit) ───────────────────────────────────────────

function VendeurResultCard({ vendeur }: { vendeur: VendeurResult }) {
    return (
        <div className="rounded-lg border bg-card p-3 transition-colors hover:bg-muted/30">
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0 flex-1">
                    <div className="flex flex-wrap items-center gap-1.5">
                        <span className="truncate font-semibold leading-tight">
                            {vendeur.raison_sociale ?? vendeur.siren}
                        </span>
                        <span className={`inline-flex items-center rounded-full border px-1.5 py-0.5 text-[10px] font-medium ${
                            vendeur.nb_signaux >= 3
                                ? 'border-orange-200 bg-orange-50 text-orange-600'
                                : 'border-gray-200 bg-gray-50 text-gray-600'
                        }`}>
                            {vendeur.nb_signaux} signal{vendeur.nb_signaux > 1 ? 'x' : ''}
                        </span>
                    </div>
                    <div className="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                        <span className="font-mono">{vendeur.siren}</span>
                        {vendeur.code_naf && <span>{nafLabel(vendeur.code_naf)}</span>}
                    </div>
                </div>
                <button
                    onClick={() => router.visit(route('module-vendeur.vendeur-detail', { siren: vendeur.siren }))}
                    className="flex shrink-0 cursor-pointer items-center gap-1 rounded-md border px-2 py-1 text-xs font-medium text-primary transition-colors hover:bg-primary/10"
                >
                    Voir la fiche
                    <ArrowRight className="h-3 w-3" />
                </button>
            </div>
        </div>
    );
}
