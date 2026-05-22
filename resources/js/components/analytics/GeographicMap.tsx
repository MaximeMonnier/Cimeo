import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import L from 'leaflet';
import { MapPin, Search, X } from 'lucide-react';
import { forwardRef, useCallback, useEffect, useImperativeHandle, useRef, useState } from 'react';
import { MapContainer, Marker, Popup, TileLayer, CircleMarker, useMapEvents } from 'react-leaflet';
import MarkerClusterGroup from 'react-leaflet-cluster';
import type { Map as LeafletMap } from 'leaflet';
import type { GeographicDataPoint } from '@/types';

interface GeographicMapProps {
    data: GeographicDataPoint[];
    apiEndpoint?: string;
    title?: string;
    entityLabel?: string;
    detailUrlPrefix?: string;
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

// Coordonnées des préfectures de département (ville principale, pas centroïde géographique)
const departmentCoordinates: Record<string, { lat: number; lng: number; name: string }> = {
    '01': { lat: 46.205, lng: 5.225,  name: 'Ain' },
    '02': { lat: 49.564, lng: 3.625,  name: 'Aisne' },
    '03': { lat: 46.340, lng: 3.410,  name: 'Allier' },
    '04': { lat: 43.955, lng: 6.073,  name: 'Alpes-de-Haute-Provence' },
    '05': { lat: 44.563, lng: 6.083,  name: 'Hautes-Alpes' },
    '06': { lat: 43.710, lng: 7.262,  name: 'Alpes-Maritimes' },
    '07': { lat: 44.735, lng: 4.600,  name: 'Ardèche' },
    '08': { lat: 49.773, lng: 4.720,  name: 'Ardennes' },
    '09': { lat: 43.051, lng: 1.607,  name: 'Ariège' },
    '10': { lat: 48.297, lng: 4.074,  name: 'Aube' },
    '11': { lat: 43.212, lng: 2.353,  name: 'Aude' },
    '12': { lat: 44.350, lng: 2.575,  name: 'Aveyron' },
    '13': { lat: 43.296, lng: 5.381,  name: 'Bouches-du-Rhône' },
    '14': { lat: 49.182, lng: -0.371, name: 'Calvados' },
    '15': { lat: 44.922, lng: 2.441,  name: 'Cantal' },
    '16': { lat: 45.648, lng: 0.156,  name: 'Charente' },
    '17': { lat: 45.748, lng: -0.631, name: 'Charente-Maritime' },
    '18': { lat: 47.081, lng: 2.398,  name: 'Cher' },
    '19': { lat: 45.270, lng: 1.775,  name: 'Corrèze' },
    '21': { lat: 47.321, lng: 5.042,  name: "Côte-d'Or" },
    '22': { lat: 48.514, lng: -2.765, name: "Côtes-d'Armor" },
    '23': { lat: 46.166, lng: 1.871,  name: 'Creuse' },
    '24': { lat: 45.185, lng: 0.721,  name: 'Dordogne' },
    '25': { lat: 47.239, lng: 6.022,  name: 'Doubs' },
    '26': { lat: 44.933, lng: 4.892,  name: 'Drôme' },
    '27': { lat: 49.024, lng: 1.151,  name: 'Eure' },
    '28': { lat: 48.447, lng: 1.490,  name: 'Eure-et-Loir' },
    '29': { lat: 48.390, lng: -4.486, name: 'Finistère' },
    '30': { lat: 43.836, lng: 4.360,  name: 'Gard' },
    '31': { lat: 43.604, lng: 1.444,  name: 'Haute-Garonne' },
    '32': { lat: 43.646, lng: 0.589,  name: 'Gers' },
    '33': { lat: 44.837, lng: -0.580, name: 'Gironde' },
    '34': { lat: 43.610, lng: 3.877,  name: 'Hérault' },
    '35': { lat: 48.114, lng: -1.680, name: 'Ille-et-Vilaine' },
    '36': { lat: 46.811, lng: 1.691,  name: 'Indre' },
    '37': { lat: 47.394, lng: 0.689,  name: 'Indre-et-Loire' },
    '38': { lat: 45.188, lng: 5.724,  name: 'Isère' },
    '39': { lat: 46.668, lng: 5.556,  name: 'Jura' },
    '40': { lat: 43.893, lng: -0.499, name: 'Landes' },
    '41': { lat: 47.590, lng: 1.335,  name: 'Loir-et-Cher' },
    '42': { lat: 45.439, lng: 4.387,  name: 'Loire' },
    '43': { lat: 45.044, lng: 3.884,  name: 'Haute-Loire' },
    '44': { lat: 47.218, lng: -1.554, name: 'Loire-Atlantique' },
    '45': { lat: 47.903, lng: 1.909,  name: 'Loiret' },
    '46': { lat: 44.449, lng: 1.441,  name: 'Lot' },
    '47': { lat: 44.209, lng: 0.622,  name: 'Lot-et-Garonne' },
    '48': { lat: 44.519, lng: 3.500,  name: 'Lozère' },
    '49': { lat: 47.478, lng: -0.563, name: 'Maine-et-Loire' },
    '50': { lat: 49.117, lng: -1.076, name: 'Manche' },
    '51': { lat: 49.044, lng: 4.023,  name: 'Marne' },
    '52': { lat: 48.111, lng: 5.139,  name: 'Haute-Marne' },
    '53': { lat: 48.074, lng: -0.771, name: 'Mayenne' },
    '54': { lat: 48.693, lng: 6.184,  name: 'Meurthe-et-Moselle' },
    '55': { lat: 49.160, lng: 5.384,  name: 'Meuse' },
    '56': { lat: 47.658, lng: -2.760, name: 'Morbihan' },
    '57': { lat: 49.119, lng: 6.177,  name: 'Moselle' },
    '58': { lat: 46.989, lng: 3.159,  name: 'Nièvre' },
    '59': { lat: 50.629, lng: 3.057,  name: 'Nord' },
    '60': { lat: 49.415, lng: 2.083,  name: 'Oise' },
    '61': { lat: 48.431, lng: 0.093,  name: 'Orne' },
    '62': { lat: 50.291, lng: 2.781,  name: 'Pas-de-Calais' },
    '63': { lat: 45.777, lng: 3.087,  name: 'Puy-de-Dôme' },
    '64': { lat: 43.296, lng: -0.371, name: 'Pyrénées-Atlantiques' },
    '65': { lat: 43.233, lng: 0.078,  name: 'Hautes-Pyrénées' },
    '66': { lat: 42.699, lng: 2.895,  name: 'Pyrénées-Orientales' },
    '67': { lat: 48.573, lng: 7.752,  name: 'Bas-Rhin' },
    '68': { lat: 47.750, lng: 7.335,  name: 'Haut-Rhin' },
    '69': { lat: 45.750, lng: 4.850,  name: 'Rhône' },
    '70': { lat: 47.623, lng: 6.154,  name: 'Haute-Saône' },
    '71': { lat: 46.307, lng: 4.833,  name: 'Saône-et-Loire' },
    '72': { lat: 48.003, lng: 0.199,  name: 'Sarthe' },
    '73': { lat: 45.564, lng: 5.921,  name: 'Savoie' },
    '74': { lat: 45.900, lng: 6.118,  name: 'Haute-Savoie' },
    '75': { lat: 48.856, lng: 2.352,  name: 'Paris' },
    '76': { lat: 49.443, lng: 1.099,  name: 'Seine-Maritime' },
    '77': { lat: 48.540, lng: 2.660,  name: 'Seine-et-Marne' },
    '78': { lat: 48.801, lng: 2.130,  name: 'Yvelines' },
    '79': { lat: 46.323, lng: -0.459, name: 'Deux-Sèvres' },
    '80': { lat: 49.894, lng: 2.296,  name: 'Somme' },
    '81': { lat: 43.929, lng: 2.148,  name: 'Tarn' },
    '82': { lat: 44.016, lng: 1.355,  name: 'Tarn-et-Garonne' },
    '83': { lat: 43.124, lng: 5.928,  name: 'Var' },
    '84': { lat: 43.950, lng: 4.806,  name: 'Vaucluse' },
    '85': { lat: 46.670, lng: -1.426, name: 'Vendée' },
    '86': { lat: 46.580, lng: 0.340,  name: 'Vienne' },
    '87': { lat: 45.834, lng: 1.261,  name: 'Haute-Vienne' },
    '88': { lat: 48.194, lng: 6.450,  name: 'Vosges' },
    '89': { lat: 47.798, lng: 3.568,  name: 'Yonne' },
    '90': { lat: 47.638, lng: 6.863,  name: 'Territoire de Belfort' },
    '91': { lat: 48.626, lng: 2.443,  name: 'Essonne' },
    '92': { lat: 48.892, lng: 2.239,  name: 'Hauts-de-Seine' },
    '93': { lat: 48.936, lng: 2.357,  name: 'Seine-Saint-Denis' },
    '94': { lat: 48.794, lng: 2.456,  name: 'Val-de-Marne' },
    '95': { lat: 49.051, lng: 2.114,  name: "Val-d'Oise" },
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
    });

    // Capture bounds et zoom dès que la carte est prête (pas de 'load' fiable en react-leaflet)
    useEffect(() => {
        mapRef.current = map;
        onZoomChange(map.getZoom());
        const b = map.getBounds();
        onBoundsChange({ north: b.getNorth(), south: b.getSouth(), east: b.getEast(), west: b.getWest() });
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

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

const GeographicMap = forwardRef<GeographicMapHandle, GeographicMapProps>(function GeographicMap(
    {
        data,
        apiEndpoint    = '/api/analytics/companies-map',
        title          = 'Carte Géographique des Opportunités',
        entityLabel    = 'opportunités',
        detailUrlPrefix = '/entreprise/',
    },
    ref
) {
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
                visibleDepts.forEach(d => params.append('departments[]', d));
                const res = await fetch(`${apiEndpoint}?${params}`);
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
                        {title}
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
                            {title}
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

                        {/* ── Zoom < 8 ou aucun marqueur individuel encore chargé : cercles département ── */}
                        {/* companies.length === 0 permet de garder les cercles visibles pendant
                            le premier fetch au passage zoom 7→8, sans les faire réapparaître
                            lors des re-fetches au déplacement (où on a déjà des marqueurs) */}
                        {(zoom < 8 || companies.length === 0) && data.map((dept) => {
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
                                    eventHandlers={{
                                        click: () => {
                                            mapRef.current?.flyTo([coords.lat, coords.lng], 9, { duration: 0.8 });
                                        },
                                    }}
                                >
                                    <Popup>
                                        <div className="p-2">
                                            <h4 className="font-semibold">
                                                {dept.department} — {departmentCoordinates[dept.department]?.name}
                                            </h4>
                                            <p className="mt-1 text-sm">
                                                <strong>{dept.count} {entityLabel}</strong>
                                            </p>
                                            <p className="text-sm">
                                                Score moyen : <strong>{dept.avg_score}/100</strong>
                                            </p>
                                            <div className="mt-2 space-y-1 text-xs">
                                                <div className="text-green-600">Excellentes : {dept.excellent}</div>
                                                <div className="text-blue-600">Bonnes : {dept.good}</div>
                                            </div>
                                            <p className="mt-2 text-xs text-gray-500 italic">Cliquez pour zoomer sur ce département</p>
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
                                            <CompanyPopup company={company} detailUrlPrefix={detailUrlPrefix} />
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

function CompanyPopup({ company, detailUrlPrefix = '/entreprise/' }: { company: CompanyMapData; detailUrlPrefix?: string }) {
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
                    href={`${detailUrlPrefix}${company.siren}`}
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
