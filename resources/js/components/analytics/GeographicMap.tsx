import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import L from 'leaflet';
import { MapPin, Search, X } from 'lucide-react';
import { forwardRef, useCallback, useEffect, useImperativeHandle, useRef, useState } from 'react';
import { MapContainer, Marker, Popup, TileLayer, CircleMarker, useMapEvents } from 'react-leaflet';
import MarkerClusterGroup from 'react-leaflet-cluster';
import type { Map as LeafletMap } from 'leaflet';

interface GeographicMapProps {
    data: Array<{
        department: string;
        count: number;
        excellent: number;
        good: number;
        avg_score: number;
    }>;
}

interface CompanyMapData {
    siren: string;
    name: string;
    city: string;
    health_status: string;
    effectifs: number | null;
    score: number | null;
    level: string | null;
    latitude: number;
    longitude: number;
}

// Coordonnées approximatives des départements français
const departmentCoordinates: Record<string, { lat: number; lng: number; name: string }> = {
    '01': { lat: 46.2, lng: 5.2, name: 'Ain' },
    '02': { lat: 49.5, lng: 3.4, name: 'Aisne' },
    '03': { lat: 46.3, lng: 3.3, name: 'Allier' },
    '04': { lat: 44.1, lng: 6.2, name: 'Alpes-de-Haute-Provence' },
    '05': { lat: 44.7, lng: 6.2, name: 'Hautes-Alpes' },
    '06': { lat: 43.7, lng: 7.2, name: 'Alpes-Maritimes' },
    '07': { lat: 44.7, lng: 4.4, name: 'Ardèche' },
    '08': { lat: 49.6, lng: 4.6, name: 'Ardennes' },
    '09': { lat: 43.0, lng: 1.5, name: 'Ariège' },
    '10': { lat: 48.3, lng: 4.1, name: 'Aube' },
    '11': { lat: 43.2, lng: 2.4, name: 'Aude' },
    '12': { lat: 44.3, lng: 2.7, name: 'Aveyron' },
    '13': { lat: 43.5, lng: 5.4, name: 'Bouches-du-Rhône' },
    '14': { lat: 49.1, lng: -0.3, name: 'Calvados' },
    '15': { lat: 45.1, lng: 2.6, name: 'Cantal' },
    '16': { lat: 45.7, lng: 0.2, name: 'Charente' },
    '17': { lat: 45.7, lng: -0.6, name: 'Charente-Maritime' },
    '18': { lat: 47.1, lng: 2.4, name: 'Cher' },
    '19': { lat: 45.3, lng: 1.8, name: 'Corrèze' },
    '21': { lat: 47.3, lng: 4.8, name: "Côte-d'Or" },
    '22': { lat: 48.5, lng: -2.8, name: "Côtes-d'Armor" },
    '23': { lat: 46.1, lng: 2.1, name: 'Creuse' },
    '24': { lat: 45.2, lng: 0.7, name: 'Dordogne' },
    '25': { lat: 47.2, lng: 6.4, name: 'Doubs' },
    '26': { lat: 44.7, lng: 5.2, name: 'Drôme' },
    '27': { lat: 49.1, lng: 0.9, name: 'Eure' },
    '28': { lat: 48.4, lng: 1.5, name: 'Eure-et-Loir' },
    '29': { lat: 48.2, lng: -4.1, name: 'Finistère' },
    '30': { lat: 43.9, lng: 4.1, name: 'Gard' },
    '31': { lat: 43.6, lng: 1.4, name: 'Haute-Garonne' },
    '32': { lat: 43.7, lng: 0.6, name: 'Gers' },
    '33': { lat: 44.8, lng: -0.6, name: 'Gironde' },
    '34': { lat: 43.6, lng: 3.5, name: 'Hérault' },
    '35': { lat: 48.1, lng: -1.7, name: 'Ille-et-Vilaine' },
    '36': { lat: 46.8, lng: 1.7, name: 'Indre' },
    '37': { lat: 47.3, lng: 0.7, name: 'Indre-et-Loire' },
    '38': { lat: 45.2, lng: 5.7, name: 'Isère' },
    '39': { lat: 46.7, lng: 5.6, name: 'Jura' },
    '40': { lat: 43.9, lng: -0.5, name: 'Landes' },
    '41': { lat: 47.6, lng: 1.3, name: 'Loir-et-Cher' },
    '42': { lat: 45.4, lng: 4.4, name: 'Loire' },
    '43': { lat: 45.0, lng: 3.9, name: 'Haute-Loire' },
    '44': { lat: 47.2, lng: -1.6, name: 'Loire-Atlantique' },
    '45': { lat: 47.9, lng: 2.3, name: 'Loiret' },
    '46': { lat: 44.6, lng: 1.6, name: 'Lot' },
    '47': { lat: 44.3, lng: 0.6, name: 'Lot-et-Garonne' },
    '48': { lat: 44.5, lng: 3.5, name: 'Lozère' },
    '49': { lat: 47.5, lng: -0.6, name: 'Maine-et-Loire' },
    '50': { lat: 49.1, lng: -1.3, name: 'Manche' },
    '51': { lat: 49.0, lng: 4.0, name: 'Marne' },
    '52': { lat: 48.1, lng: 5.2, name: 'Haute-Marne' },
    '53': { lat: 48.1, lng: -0.8, name: 'Mayenne' },
    '54': { lat: 48.7, lng: 6.2, name: 'Meurthe-et-Moselle' },
    '55': { lat: 49.0, lng: 5.4, name: 'Meuse' },
    '56': { lat: 47.7, lng: -2.8, name: 'Morbihan' },
    '57': { lat: 49.1, lng: 6.2, name: 'Moselle' },
    '58': { lat: 47.0, lng: 3.5, name: 'Nièvre' },
    '59': { lat: 50.6, lng: 3.1, name: 'Nord' },
    '60': { lat: 49.4, lng: 2.5, name: 'Oise' },
    '61': { lat: 48.6, lng: 0.1, name: 'Orne' },
    '62': { lat: 50.5, lng: 2.4, name: 'Pas-de-Calais' },
    '63': { lat: 45.7, lng: 3.1, name: 'Puy-de-Dôme' },
    '64': { lat: 43.3, lng: -0.4, name: 'Pyrénées-Atlantiques' },
    '65': { lat: 43.2, lng: 0.1, name: 'Hautes-Pyrénées' },
    '66': { lat: 42.7, lng: 2.5, name: 'Pyrénées-Orientales' },
    '67': { lat: 48.6, lng: 7.5, name: 'Bas-Rhin' },
    '68': { lat: 47.8, lng: 7.2, name: 'Haut-Rhin' },
    '69': { lat: 45.7, lng: 4.8, name: 'Rhône' },
    '70': { lat: 47.6, lng: 6.2, name: 'Haute-Saône' },
    '71': { lat: 46.6, lng: 4.6, name: 'Saône-et-Loire' },
    '72': { lat: 48.0, lng: 0.2, name: 'Sarthe' },
    '73': { lat: 45.6, lng: 6.4, name: 'Savoie' },
    '74': { lat: 46.1, lng: 6.4, name: 'Haute-Savoie' },
    '75': { lat: 48.856, lng: 2.352, name: 'Paris' },
    '76': { lat: 49.5, lng: 0.9, name: 'Seine-Maritime' },
    '77': { lat: 48.6, lng: 2.9, name: 'Seine-et-Marne' },
    '78': { lat: 48.8, lng: 1.9, name: 'Yvelines' },
    '79': { lat: 46.3, lng: -0.5, name: 'Deux-Sèvres' },
    '80': { lat: 49.9, lng: 2.3, name: 'Somme' },
    '81': { lat: 43.9, lng: 2.1, name: 'Tarn' },
    '82': { lat: 44.0, lng: 1.4, name: 'Tarn-et-Garonne' },
    '83': { lat: 43.4, lng: 6.2, name: 'Var' },
    '84': { lat: 44.0, lng: 5.1, name: 'Vaucluse' },
    '85': { lat: 46.7, lng: -1.4, name: 'Vendée' },
    '86': { lat: 46.6, lng: 0.3, name: 'Vienne' },
    '87': { lat: 45.8, lng: 1.3, name: 'Haute-Vienne' },
    '88': { lat: 48.2, lng: 6.5, name: 'Vosges' },
    '89': { lat: 47.8, lng: 3.6, name: 'Yonne' },
    '90': { lat: 47.6, lng: 6.9, name: 'Territoire de Belfort' },
    '91': { lat: 48.5, lng: 2.3, name: 'Essonne' },
    '92': { lat: 48.9, lng: 2.2, name: 'Hauts-de-Seine' },
    '93': { lat: 48.9, lng: 2.4, name: 'Seine-Saint-Denis' },
    '94': { lat: 48.8, lng: 2.5, name: 'Val-de-Marne' },
    '95': { lat: 49.0, lng: 2.1, name: "Val-d'Oise" },
};

// ─── Helpers ───────────────────────────────────────────────────────────────

function getScoreColor(score: number | null, level: string | null): string {
    if (level === 'excellent' || (score !== null && score >= 75)) return '#16a34a';
    if (level === 'good'      || (score !== null && score >= 60)) return '#2563eb';
    if (level === 'medium'    || (score !== null && score >= 40)) return '#eab308';
    return '#dc2626';
}

function getDeptColor(avgScore: number): string {
    if (avgScore >= 75) return '#16a34a';
    if (avgScore >= 60) return '#2563eb';
    if (avgScore >= 40) return '#eab308';
    return '#dc2626';
}

function getScoreBadge(score: number | null): { label: string; className: string } {
    if (score === null) return { label: '—', className: 'bg-gray-100 text-gray-500' };
    if (score >= 75) return { label: 'Excellent', className: 'bg-green-100 text-green-700' };
    if (score >= 60) return { label: 'Bon',       className: 'bg-blue-100 text-blue-700' };
    if (score >= 40) return { label: 'Moyen',     className: 'bg-yellow-100 text-yellow-700' };
    return { label: 'Faible', className: 'bg-red-100 text-red-700' };
}

/** DivIcon leaflet coloré selon le score pour les markers individuels */
function createCompanyIcon(score: number | null, level: string | null): L.DivIcon {
    const color = getScoreColor(score, level);
    return L.divIcon({
        className: '',
        html: `<div style="width:12px;height:12px;border-radius:50%;background:${color};border:2px solid white;box-shadow:0 1px 3px rgba(0,0,0,.4);"></div>`,
        iconSize:   [12, 12],
        iconAnchor: [6, 6],
        popupAnchor: [0, -8],
    });
}

/** DivIcon personnalisé pour les clusters MarkerClusterGroup */
// eslint-disable-next-line @typescript-eslint/no-explicit-any
function createClusterIcon(cluster: any): L.DivIcon {
    const count = cluster.getChildCount();
    // Couleur selon le volume : petits clusters = vert, grands = rouge
    const color = count < 10 ? '#16a34a' : count < 50 ? '#eab308' : '#dc2626';
    const size  = count < 10 ? 32 : count < 50 ? 38 : 44;
    return L.divIcon({
        className: '',
        html: `<div style="
            width:${size}px;height:${size}px;border-radius:50%;
            background:${color};color:white;font-weight:700;font-size:12px;
            display:flex;align-items:center;justify-content:center;
            border:3px solid white;box-shadow:0 2px 6px rgba(0,0,0,.35);"
        >${count}</div>`,
        iconSize:   [size, size],
        iconAnchor: [size / 2, size / 2],
    });
}

// ─── MapEvents ─────────────────────────────────────────────────────────────

interface MapEventsProps {
    onZoomChange: (zoom: number) => void;
    onBoundsChange: (bounds: { north: number; south: number; east: number; west: number }) => void;
    mapRef: React.RefObject<LeafletMap | null>;
}

function MapEvents({ onZoomChange, onBoundsChange, mapRef }: MapEventsProps) {
    const map = useMapEvents({
        zoomend() {
            mapRef.current = map;
            onZoomChange(map.getZoom());
            const b = map.getBounds();
            onBoundsChange({ north: b.getNorth(), south: b.getSouth(), east: b.getEast(), west: b.getWest() });
        },
        moveend() {
            mapRef.current = map;
            const b = map.getBounds();
            onBoundsChange({ north: b.getNorth(), south: b.getSouth(), east: b.getEast(), west: b.getWest() });
        },
        load() {
            mapRef.current = map;
        },
    });
    return null;
}

interface CitySuggestion {
    label: string;
    lat: number;
    lng: number;
}

// ─── Handle exposé au parent ────────────────────────────────────────────────

export interface GeographicMapHandle {
    flyToDepartment: (dept: string, zoom?: number) => void;
}

// ─── Composant principal ────────────────────────────────────────────────────

const GeographicMap = forwardRef<GeographicMapHandle, GeographicMapProps>(function GeographicMap({ data }, ref) {
    const [mounted, setMounted]                   = useState(false);
    const [zoom, setZoom]                         = useState(6);
    const [bounds, setBounds]                     = useState<{ north: number; south: number; east: number; west: number } | null>(null);
    const [companies, setCompanies]               = useState<CompanyMapData[]>([]);
    const [loadingCompanies, setLoadingCompanies] = useState(false);
    const [citySearch, setCitySearch]           = useState('');
    const [suggestions, setSuggestions]         = useState<CitySuggestion[]>([]);
    const [showSuggestions, setShowSuggestions] = useState(false);
    const [activeIndex, setActiveIndex]         = useState(-1);
    const mapRef          = useRef<LeafletMap | null>(null);
    const fetchTimeout    = useRef<ReturnType<typeof setTimeout> | null>(null);
    const suggestTimeout  = useRef<ReturnType<typeof setTimeout> | null>(null);
    const searchRef       = useRef<HTMLDivElement>(null);

    useImperativeHandle(ref, () => ({
        flyToDepartment(dept: string, zoom = 9) {
            const coords = departmentCoordinates[dept];
            if (!coords || !mapRef.current) return;
            mapRef.current.flyTo([coords.lat, coords.lng], zoom, { duration: 1 });
        },
    }));

    // Fermer le dropdown au clic extérieur
    useEffect(() => {
        function onClickOutside(e: MouseEvent) {
            if (searchRef.current && !searchRef.current.contains(e.target as Node)) {
                setShowSuggestions(false);
            }
        }
        document.addEventListener('mousedown', onClickOutside);
        return () => document.removeEventListener('mousedown', onClickOutside);
    }, []);

    // Autocomplete via API Adresse (data.gouv.fr) — gratuit, sans clé
    useEffect(() => {
        const q = citySearch.trim();
        if (q.length < 2) { setSuggestions([]); return; }

        if (suggestTimeout.current) clearTimeout(suggestTimeout.current);
        suggestTimeout.current = setTimeout(async () => {
            try {
                const url = `https://api-adresse.data.gouv.fr/search/?q=${encodeURIComponent(q)}&type=municipality&limit=6&autocomplete=1`;
                const res = await fetch(url);
                if (!res.ok) return;
                const json = await res.json();
                const items: CitySuggestion[] = (json.features ?? []).map((f: {
                    properties: { label: string };
                    geometry: { coordinates: [number, number] };
                }) => ({
                    label: f.properties.label,
                    // GeoJSON : [lng, lat]
                    lat: f.geometry.coordinates[1],
                    lng: f.geometry.coordinates[0],
                }));
                setSuggestions(items);
                setShowSuggestions(items.length > 0);
            } catch {
                // Silently ignore network errors
            }
        }, 300);

        return () => { if (suggestTimeout.current) clearTimeout(suggestTimeout.current); };
    }, [citySearch]);

    // Naviguer vers une ville — sans filtrer les marqueurs existants
    const flyToCity = useCallback((lat: number, lng: number, label: string) => {
        setCitySearch(label);
        setSuggestions([]);
        setShowSuggestions(false);
        setActiveIndex(-1);
        mapRef.current?.flyTo([lat, lng], 12, { duration: 1 });
    }, []);

    useEffect(() => { setMounted(true); }, []);

    const getVisibleDepartments = useCallback((b: { north: number; south: number; east: number; west: number }) => {
        // Expand bounds by 1.5° so dept centers slightly off-screen are still included
        // (avoids points disappearing when zoomed deep inside a dept)
        const pad = 1.5;
        return Object.entries(departmentCoordinates)
            .filter(([, coords]) =>
                coords.lat <= b.north + pad &&
                coords.lat >= b.south - pad &&
                coords.lng <= b.east  + pad &&
                coords.lng >= b.west  - pad
            )
            .map(([dept]) => dept);
    }, []);

    // Fetch des entreprises géocodées quand zoom >= 8
    useEffect(() => {
        if (!mounted || zoom < 8 || !bounds) {
            setCompanies([]);
            return;
        }

        const visibleDepts = getVisibleDepartments(bounds);
        if (visibleDepts.length === 0) {
            setCompanies([]);
            return;
        }

        if (fetchTimeout.current) clearTimeout(fetchTimeout.current);
        fetchTimeout.current = setTimeout(async () => {
            setLoadingCompanies(true);
            try {
                const params = new URLSearchParams();
                visibleDepts.slice(0, 10).forEach(d => params.append('departments[]', d));
                const res = await fetch(`/api/analytics/companies-map?${params}`);
                if (res.ok) {
                    const json = await res.json();
                    setCompanies(json.data ?? []);
                }
            } catch {
                // silently ignore fetch errors
            } finally {
                setLoadingCompanies(false);
            }
        }, 400);

        return () => {
            if (fetchTimeout.current) clearTimeout(fetchTimeout.current);
        };
    }, [zoom, bounds, mounted, getVisibleDepartments]);

    if (!mounted) {
        return (
            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        <MapPin className="h-5 w-5" />
                        Carte Géographique des Opportunités
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <div className="flex h-[500px] items-center justify-center rounded-lg bg-muted">
                        <p className="text-muted-foreground">Chargement de la carte...</p>
                    </div>
                </CardContent>
            </Card>
        );
    }

    return (
        <Card>
            <CardHeader>
                <div className="flex items-start justify-between gap-4">
                    <div>
                        <CardTitle className="flex items-center gap-2">
                            <MapPin className="h-5 w-5" />
                            Carte Géographique des Opportunités
                        </CardTitle>
                        <p className="text-sm text-muted-foreground mt-1">
                            {zoom < 8
                                ? 'Répartition par département. Zoomez pour voir les entreprises individuelles.'
                                : `Vue détaillée${loadingCompanies ? ' — chargement…' : ` — ${companies.length} entreprises géolocalisées`}. Cliquez sur un marqueur pour accéder à la fiche.`}
                        </p>
                    </div>

                    {/* Barre de recherche par ville avec suggestions */}
                    <div ref={searchRef} className="relative w-56 shrink-0">
                        <div className="flex items-center gap-1">
                            <div className="relative flex-1">
                                <Search className="absolute left-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-muted-foreground pointer-events-none" />
                                <input
                                    type="text"
                                    value={citySearch}
                                    onChange={(e) => {
                                        setCitySearch(e.target.value);
                                        setActiveIndex(-1);
                                    }}
                                    onFocus={() => { if (suggestions.length > 0) setShowSuggestions(true); }}
                                    onKeyDown={(e) => {
                                        if (e.key === 'ArrowDown') {
                                            e.preventDefault();
                                            setActiveIndex((i) => Math.min(i + 1, suggestions.length - 1));
                                        } else if (e.key === 'ArrowUp') {
                                            e.preventDefault();
                                            setActiveIndex((i) => Math.max(i - 1, -1));
                                        } else if (e.key === 'Enter') {
                                            e.preventDefault();
                                            const target = activeIndex >= 0 ? suggestions[activeIndex] : suggestions[0];
                                            if (target) flyToCity(target.lat, target.lng, target.label);
                                        } else if (e.key === 'Escape') {
                                            setShowSuggestions(false);
                                            setActiveIndex(-1);
                                        }
                                    }}
                                    placeholder="Rechercher une ville…"
                                    className="h-8 w-full rounded-md border bg-background pl-8 pr-7 text-sm placeholder:text-muted-foreground focus:outline-none focus:ring-1 focus:ring-ring"
                                />
                                {citySearch && (
                                    <button
                                        onClick={() => { setCitySearch(''); setShowSuggestions(false); }}
                                        className="absolute right-2 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                                    >
                                        <X className="h-3.5 w-3.5" />
                                    </button>
                                )}
                            </div>
                            {/* Bouton loupe */}
                            <button
                                onClick={() => {
                                    const target = suggestions[0];
                                    if (target) flyToCity(target.lat, target.lng, target.label);
                                }}
                                disabled={suggestions.length === 0}
                                className="flex h-8 w-8 shrink-0 items-center justify-center rounded-md border bg-background text-muted-foreground transition-colors hover:bg-accent hover:text-accent-foreground disabled:opacity-40"
                                title="Aller à la ville"
                            >
                                <Search className="h-3.5 w-3.5" />
                            </button>
                        </div>

                        {/* Dropdown suggestions */}
                        {showSuggestions && suggestions.length > 0 && (
                            <ul className="absolute top-9 left-0 z-[9999] w-full rounded-md border bg-popover shadow-md overflow-hidden">
                                {suggestions.map((s, i) => (
                                    <li key={s.label}>
                                        <button
                                            onMouseDown={(e) => { e.preventDefault(); flyToCity(s.lat, s.lng, s.label); }}
                                            className={`flex w-full items-center px-3 py-1.5 text-sm text-left transition-colors ${
                                                i === activeIndex
                                                    ? 'bg-accent text-accent-foreground'
                                                    : 'hover:bg-accent hover:text-accent-foreground'
                                            }`}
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
                </div>
            </CardHeader>
            <CardContent>
                <div className="h-[500px] overflow-hidden rounded-lg border">
                    <MapContainer
                        ref={mapRef}
                        center={[46.603354, 1.888334]}
                        zoom={6}
                        style={{ height: '100%', width: '100%' }}
                    >
                        <TileLayer
                            attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
                            url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
                        />
                        <MapEvents
                            onZoomChange={setZoom}
                            onBoundsChange={setBounds}
                            mapRef={mapRef}
                        />

                        {/* ── Zoom < 8 : clusters par département ── */}
                        {zoom < 8 && data.map((dept) => {
                            const coords = departmentCoordinates[dept.department];
                            if (!coords) return null;
                            return (
                                <CircleMarker
                                    key={dept.department}
                                    center={[coords.lat, coords.lng]}
                                    radius={Math.min(Math.max(dept.count * 0.8, 5), 25)}
                                    fillColor={getDeptColor(dept.avg_score)}
                                    color="#fff"
                                    weight={1}
                                    opacity={1}
                                    fillOpacity={0.6}
                                >
                                    <Popup>
                                        <div className="p-2">
                                            <h4 className="font-semibold">
                                                {dept.department} — {departmentCoordinates[dept.department]?.name}
                                            </h4>
                                            <p className="mt-1 text-sm">
                                                <strong>{dept.count} opportunités</strong>
                                            </p>
                                            <p className="text-sm">
                                                Score moyen : <strong>{dept.avg_score}/100</strong>
                                            </p>
                                            <div className="mt-2 space-y-1 text-xs">
                                                <div className="text-green-600">Excellentes : {dept.excellent}</div>
                                                <div className="text-blue-600">Bonnes : {dept.good}</div>
                                            </div>
                                            <p className="mt-2 text-xs text-gray-500 italic">Zoomez pour voir les entreprises</p>
                                        </div>
                                    </Popup>
                                </CircleMarker>
                            );
                        })}

                        {/* ── Zoom ≥ 8 : markers individuels groupés ── */}
                        {zoom >= 8 && (
                            <MarkerClusterGroup
                                chunkedLoading
                                iconCreateFunction={createClusterIcon}
                            >
                                {companies.map((company) => (
                                    <Marker
                                        key={company.siren}
                                        position={[company.latitude, company.longitude]}
                                        icon={createCompanyIcon(company.score, company.level)}
                                    >
                                        <Popup>
                                            <CompanyPopup company={company} />
                                        </Popup>
                                    </Marker>
                                ))}
                            </MarkerClusterGroup>
                        )}
                    </MapContainer>
                </div>

                {/* Légende */}
                <div className="mt-4 flex items-center justify-center gap-6 text-sm">
                    <div className="flex items-center gap-2">
                        <div className="h-4 w-4 rounded-full bg-green-500" />
                        <span>Excellent (75+)</span>
                    </div>
                    <div className="flex items-center gap-2">
                        <div className="h-4 w-4 rounded-full bg-blue-500" />
                        <span>Bon (60-74)</span>
                    </div>
                    <div className="flex items-center gap-2">
                        <div className="h-4 w-4 rounded-full bg-yellow-500" />
                        <span>Moyen (40-59)</span>
                    </div>
                    <div className="flex items-center gap-2">
                        <div className="h-4 w-4 rounded-full bg-red-500" />
                        <span>Faible (0-39)</span>
                    </div>
                </div>
            </CardContent>
        </Card>
    );
});

export default GeographicMap;

// ─── Popup entreprise ───────────────────────────────────────────────────────

const healthLabel: Record<string, string> = {
    liquidation:          'Liquidation',
    judicial_recovery:    'Redressement',
    collective_procedure: 'Procédure collective',
    in_difficulty:        'En difficulté',
    healthy:              'Saine',
    unknown:              'Inconnu',
};

const healthColor: Record<string, string> = {
    liquidation:          '#dc2626',
    judicial_recovery:    '#ea580c',
    collective_procedure: '#ca8a04',
    in_difficulty:        '#d97706',
    healthy:              '#16a34a',
    unknown:              '#6b7280',
};

const GOOGLE_MAPS_KEY = import.meta.env.VITE_GOOGLE_MAPS_API_KEY;

function getCompanyPhotoUrl(company: CompanyMapData, useFallback: boolean): string {
    if (!useFallback && GOOGLE_MAPS_KEY) {
        // Street View : photo réelle de l'adresse de l'entreprise
        // return_error_code=true → retourne 404 si aucune image dispo (déclenche onError → fallback)
        return `https://maps.googleapis.com/maps/api/streetview?size=320x110&location=${company.latitude},${company.longitude}&source=outdoor&return_error_code=true&key=${GOOGLE_MAPS_KEY}`;
    }
    // Fallback : image générique cohérente par entreprise (seed = SIREN)
    return `https://picsum.photos/seed/${company.siren}/320/110`;
}

function CompanyPopup({ company }: { company: CompanyMapData }) {
    const badge = getScoreBadge(company.score);
    const [useFallback, setUseFallback] = useState(false);

    const photoUrl = getCompanyPhotoUrl(company, useFallback);
    const scoreColor = getScoreColor(company.score, company.level);

    return (
        <div style={{ width: '260px', margin: '-8px -12px -8px -12px', borderRadius: '6px', overflow: 'hidden', fontFamily: 'inherit' }}>

            {/* ── Header photo ── */}
            <div style={{ position: 'relative', height: '110px', overflow: 'hidden', background: '#1e293b' }}>
                <img
                    src={photoUrl}
                    alt=""
                    onError={() => setUseFallback(true)}
                    style={{ width: '100%', height: '100%', objectFit: 'cover', display: 'block', opacity: 0.75 }}
                />
                {/* Gradient overlay */}
                <div style={{
                    position: 'absolute', inset: 0,
                    background: 'linear-gradient(to top, rgba(0,0,0,0.85) 0%, rgba(0,0,0,0.3) 50%, transparent 100%)',
                }} />

                {/* Score badge en haut à droite */}
                {company.score !== null && (
                    <div style={{
                        position: 'absolute', top: '8px', right: '8px',
                        background: scoreColor, color: 'white',
                        borderRadius: '4px', padding: '2px 6px',
                        fontSize: '11px', fontWeight: 700,
                        boxShadow: '0 1px 3px rgba(0,0,0,.4)',
                    }}>
                        {company.score}/100
                    </div>
                )}

                {/* Nom + ville en bas */}
                <div style={{ position: 'absolute', bottom: '8px', left: '10px', right: '8px' }}>
                    <p style={{ color: 'white', fontSize: '13px', fontWeight: 700, lineHeight: '1.3', margin: 0, textShadow: '0 1px 2px rgba(0,0,0,.8)' }}>
                        {company.name}
                    </p>
                    {company.city && (
                        <p style={{ color: 'rgba(255,255,255,0.75)', fontSize: '11px', margin: '2px 0 0 0' }}>
                            📍 {company.city}
                        </p>
                    )}
                </div>
            </div>

            {/* ── Body infos ── */}
            <div style={{ padding: '10px 12px 12px', background: 'white' }}>

                <div style={{ display: 'flex', alignItems: 'center', gap: '6px', flexWrap: 'wrap', marginBottom: '6px' }}>
                    {/* Niveau */}
                    <span style={{
                        background: badge.className.includes('green') ? '#dcfce7' :
                                    badge.className.includes('blue')  ? '#dbeafe' :
                                    badge.className.includes('yellow')? '#fef9c3' : '#fee2e2',
                        color: badge.className.includes('green') ? '#15803d' :
                               badge.className.includes('blue')  ? '#1d4ed8' :
                               badge.className.includes('yellow')? '#854d0e' : '#b91c1c',
                        borderRadius: '4px', padding: '2px 7px',
                        fontSize: '11px', fontWeight: 600,
                    }}>
                        {badge.label}
                    </span>

                    {/* Statut santé */}
                    {company.health_status && (
                        <span style={{
                            color: healthColor[company.health_status] ?? '#6b7280',
                            fontSize: '11px', fontWeight: 600,
                        }}>
                            · {healthLabel[company.health_status] ?? company.health_status}
                        </span>
                    )}
                </div>

                {/* Effectifs */}
                {company.effectifs != null && company.effectifs > 0 && (
                    <p style={{ fontSize: '11px', color: '#6b7280', margin: '0 0 8px' }}>
                        👥 {company.effectifs} employé{company.effectifs > 1 ? 's' : ''}
                    </p>
                )}

                <a
                    href={`/entreprise/${company.siren}`}
                    style={{
                        display: 'block', textAlign: 'center',
                        background: '#2563eb', color: 'white',
                        borderRadius: '5px', padding: '6px 0',
                        fontSize: '12px', fontWeight: 600,
                        textDecoration: 'none',
                    }}
                >
                    Voir la fiche →
                </a>
            </div>
        </div>
    );
}
