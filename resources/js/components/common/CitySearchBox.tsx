import { cn } from '@/lib/utils';
import { MapPin, Search, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

interface CitySuggestion {
    label: string;
    lat: number;
    lng: number;
}

interface CitySearchBoxProps {
    /** Appelé quand une ville est sélectionnée (clic, Entrée ou bouton loupe). Coordonnées GeoJSON déjà inversées en lat/lng. */
    onSelect: (lat: number, lng: number, label: string) => void;
    className?: string;
    placeholder?: string;
    /** `lg` : variante « héro » (input plus haut/large) — sinon taille compacte par défaut. */
    size?: 'default' | 'lg';
}

/**
 * Recherche de ville avec autocomplete via l'API Adresse (api-adresse.data.gouv.fr — gratuit, sans clé).
 *
 * Composant autonome réutilisable (extrait de GeographicMap) : il gère son propre état de saisie et de
 * suggestions, et remonte la sélection via `onSelect(lat, lng, label)`. Le parent décide quoi en faire
 * (typiquement `map.flyTo([lat, lng], zoom)`).
 */
export default function CitySearchBox({
    onSelect,
    className,
    placeholder = 'Rechercher une ville…',
    size = 'default',
}: CitySearchBoxProps) {
    const lg = size === 'lg';
    const [query, setQuery] = useState('');
    const [suggestions, setSuggestions] = useState<CitySuggestion[]>([]);
    const [show, setShow] = useState(false);
    const [activeIndex, setActiveIndex] = useState(-1);
    const ref = useRef<HTMLDivElement>(null);
    const timeout = useRef<ReturnType<typeof setTimeout> | null>(null);

    // Fermer le dropdown au clic extérieur
    useEffect(() => {
        function onClickOutside(e: MouseEvent) {
            if (ref.current && !ref.current.contains(e.target as Node))
                setShow(false);
        }
        document.addEventListener('mousedown', onClickOutside);
        return () => document.removeEventListener('mousedown', onClickOutside);
    }, []);

    // Autocomplete (debounce 300 ms)
    useEffect(() => {
        const q = query.trim();
        if (q.length < 2) {
            setSuggestions([]);
            return;
        }
        if (timeout.current) clearTimeout(timeout.current);
        timeout.current = setTimeout(async () => {
            try {
                const url = `https://api-adresse.data.gouv.fr/search/?q=${encodeURIComponent(q)}&type=municipality&limit=6&autocomplete=1`;
                const res = await fetch(url);
                if (!res.ok) return;
                const json = await res.json();
                const items: CitySuggestion[] = (json.features ?? []).map(
                    (f: {
                        properties: { label: string };
                        geometry: { coordinates: [number, number] };
                    }) => ({
                        label: f.properties.label,
                        lat: f.geometry.coordinates[1], // GeoJSON : [lng, lat]
                        lng: f.geometry.coordinates[0],
                    }),
                );
                setSuggestions(items);
                setShow(items.length > 0);
            } catch {
                // Erreurs réseau ignorées silencieusement
            }
        }, 300);
        return () => {
            if (timeout.current) clearTimeout(timeout.current);
        };
    }, [query]);

    function select(s: CitySuggestion) {
        setQuery(s.label);
        setSuggestions([]);
        setShow(false);
        setActiveIndex(-1);
        onSelect(s.lat, s.lng, s.label);
    }

    return (
        <div ref={ref} className={cn('relative', className)}>
            <div className="flex items-center gap-1">
                <div className="relative flex-1">
                    <Search
                        className={cn(
                            'pointer-events-none absolute top-1/2 -translate-y-1/2 text-muted-foreground',
                            lg ? 'left-3.5 h-5 w-5' : 'left-2.5 h-3.5 w-3.5',
                        )}
                    />
                    <input
                        type="text"
                        value={query}
                        onChange={(e) => {
                            setQuery(e.target.value);
                            setActiveIndex(-1);
                        }}
                        onFocus={() => {
                            if (suggestions.length > 0) setShow(true);
                        }}
                        onKeyDown={(e) => {
                            if (e.key === 'ArrowDown') {
                                e.preventDefault();
                                setActiveIndex((i) =>
                                    Math.min(i + 1, suggestions.length - 1),
                                );
                            } else if (e.key === 'ArrowUp') {
                                e.preventDefault();
                                setActiveIndex((i) => Math.max(i - 1, -1));
                            } else if (e.key === 'Enter') {
                                e.preventDefault();
                                const target =
                                    activeIndex >= 0
                                        ? suggestions[activeIndex]
                                        : suggestions[0];
                                if (target) select(target);
                            } else if (e.key === 'Escape') {
                                setShow(false);
                                setActiveIndex(-1);
                            }
                        }}
                        placeholder={placeholder}
                        className={cn(
                            'w-full rounded-md border bg-background placeholder:text-muted-foreground focus:ring-1 focus:ring-ring focus:outline-none',
                            lg
                                ? 'h-11 rounded-lg pr-9 pl-11 text-base shadow-sm'
                                : 'h-8 pr-7 pl-8 text-sm',
                        )}
                    />
                    {query && (
                        <button
                            type="button"
                            onClick={() => {
                                setQuery('');
                                setShow(false);
                            }}
                            className={cn(
                                'absolute top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground',
                                lg ? 'right-3' : 'right-2',
                            )}
                        >
                            <X className={cn(lg ? 'h-4 w-4' : 'h-3.5 w-3.5')} />
                        </button>
                    )}
                </div>
                <button
                    type="button"
                    onClick={() => {
                        const target = suggestions[0];
                        if (target) select(target);
                    }}
                    disabled={suggestions.length === 0}
                    className={cn(
                        'flex shrink-0 items-center justify-center rounded-md border bg-background text-muted-foreground transition-colors hover:bg-accent hover:text-accent-foreground disabled:opacity-40',
                        lg ? 'h-11 w-11 rounded-lg shadow-sm' : 'h-8 w-8',
                    )}
                    title="Aller à la ville"
                >
                    <Search className={cn(lg ? 'h-4 w-4' : 'h-3.5 w-3.5')} />
                </button>
            </div>

            {show && suggestions.length > 0 && (
                <ul
                    className={cn(
                        'absolute left-0 z-[9999] w-full overflow-hidden rounded-md border bg-popover shadow-md',
                        lg ? 'top-12' : 'top-9',
                    )}
                >
                    {suggestions.map((s, i) => (
                        <li key={s.label}>
                            <button
                                type="button"
                                onMouseDown={(e) => {
                                    e.preventDefault();
                                    select(s);
                                }}
                                className={cn(
                                    'flex w-full items-center px-3 py-1.5 text-left text-sm transition-colors',
                                    i === activeIndex
                                        ? 'bg-accent text-accent-foreground'
                                        : 'hover:bg-accent hover:text-accent-foreground',
                                )}
                            >
                                <span className="flex items-center gap-1.5">
                                    <MapPin className="h-3 w-3 shrink-0 text-muted-foreground" />
                                    {s.label}
                                </span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
