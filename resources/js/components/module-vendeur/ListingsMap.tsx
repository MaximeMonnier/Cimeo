import { useEffect, useMemo, useRef, useState } from 'react';
import { CircleMarker, MapContainer, Popup, TileLayer, useMap } from 'react-leaflet';
import 'leaflet/dist/leaflet.css';

// ─── Types ────────────────────────────────────────────────────────────────────

export interface DeptPoint {
    dept: string;
    total: number;
    jal: number;
    greffe: number;
    transentreprise: number;
}

export interface ListingMapItem {
    id: number;
    siren: string | null;
    titre: string;
    source: string;
    commune: string | null;
    departement: string | null;
    url: string;
}

interface Props {
    data: DeptPoint[];
    items: ListingMapItem[];
    subSource: 'all' | 'jal' | 'greffe' | 'transentreprise';
    searchActive?: boolean;
}

// ─── Coordonnées préfectures ──────────────────────────────────────────────────

const DEPT_COORDS: Record<string, { lat: number; lng: number; name: string }> = {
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
    '971': { lat: 16.265,  lng: -61.551, name: 'Guadeloupe' },
    '972': { lat: 14.641,  lng: -61.024, name: 'Martinique' },
    '973': { lat:  3.933,  lng: -53.126, name: 'Guyane' },
    '974': { lat: -21.115, lng:  55.536, name: 'La Réunion' },
    '976': { lat: -12.827, lng:  45.166, name: 'Mayotte' },
};

// ─── Couleurs sources ─────────────────────────────────────────────────────────

const SOURCE_COLORS = {
    jal:             '#2563eb',
    greffe:          '#7c3aed',
    transentreprise: '#059669',
} as const;

const SOURCE_LABELS: Record<string, string> = {
    jal:            'JAL',
    greffe:         'Greffe',
    transentreprise:'Transentreprise',
};

function dominantColor(p: DeptPoint): string {
    if (p.greffe >= p.jal && p.greffe >= p.transentreprise) return SOURCE_COLORS.greffe;
    if (p.jal    >= p.greffe && p.jal >= p.transentreprise) return SOURCE_COLORS.jal;
    return SOURCE_COLORS.transentreprise;
}

function circleRadius(total: number): number {
    return Math.max(8, Math.min(30, 6 + total * 0.8));
}

// ─── FlyToController — enfant qui accède à l'instance Leaflet ─────────────────

interface FlyTarget { lat: number; lng: number; zoom: number }

function FlyToController({ target }: { target: FlyTarget | null }) {
    const map = useMap();
    useEffect(() => {
        if (target) {
            map.flyTo([target.lat, target.lng], target.zoom, { duration: 0.8 });
        }
    }, [target, map]);
    return null;
}

// ─── Composant principal ──────────────────────────────────────────────────────

export default function ListingsMap({ data, items, subSource, searchActive = false }: Props) {
    const [mounted, setMounted]     = useState(false);
    const [flyTarget, setFlyTarget] = useState<FlyTarget | null>(null);

    useEffect(() => { setMounted(true); }, []);

    // Index items par département pour les popups
    const itemsByDept = useMemo(() => {
        const grouped: Record<string, ListingMapItem[]> = {};
        for (const item of items) {
            if (!item.departement) continue;
            if (!grouped[item.departement]) grouped[item.departement] = [];
            grouped[item.departement].push(item);
        }
        return grouped;
    }, [items]);

    if (!mounted) {
        return (
            <div className="h-[560px] rounded-xl border bg-muted animate-pulse flex items-center justify-center">
                <span className="text-sm text-muted-foreground">Chargement de la carte…</span>
            </div>
        );
    }

    const visible = data.filter(p => subSource === 'all' || p[subSource] > 0);
    const filteredItemsCount = items.filter(i => subSource === 'all' || i.source === subSource).length;

    return (
        <div className="relative rounded-xl border overflow-hidden" style={{ height: 560 }}>
            <MapContainer
                center={[46.6, 2.3]}
                zoom={5}
                style={{ height: '100%', width: '100%' }}
                scrollWheelZoom={true}
            >
                <TileLayer
                    url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
                    attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
                />

                <FlyToController target={flyTarget} />

                {visible.map(point => {
                    const coords = DEPT_COORDS[point.dept];
                    if (!coords) return null;

                    const dimmed  = subSource !== 'all' && point[subSource] === 0;
                    const color   = dimmed ? '#94a3b8' : dominantColor(point);
                    const count   = subSource !== 'all' ? point[subSource] : point.total;

                    // Items visibles dans ce département selon le filtre sous-source
                    const deptItems = (itemsByDept[point.dept] ?? []).filter(
                        it => subSource === 'all' || it.source === subSource
                    );
                    const preview   = deptItems.slice(0, 4);
                    const remaining = deptItems.length - preview.length;

                    return (
                        <CircleMarker
                            key={point.dept}
                            center={[coords.lat, coords.lng]}
                            radius={dimmed ? 5 : circleRadius(count)}
                            pathOptions={{
                                color,
                                fillColor: color,
                                fillOpacity: dimmed ? 0.15 : 0.55,
                                weight: dimmed ? 1 : 2,
                            }}
                            eventHandlers={{
                                click: () => {
                                    setFlyTarget({ lat: coords.lat, lng: coords.lng, zoom: 9 });
                                },
                            }}
                        >
                            <Popup minWidth={240} maxWidth={300}>
                                <div className="text-sm">
                                    {/* En-tête département */}
                                    <div className="flex items-center justify-between mb-2">
                                        <p className="font-semibold">
                                            {coords.name}
                                            <span className="ml-1 text-xs font-normal text-gray-500">({point.dept})</span>
                                        </p>
                                        <span className="text-base font-bold">{count}</span>
                                    </div>

                                    {/* Répartition sources */}
                                    <div className="flex flex-wrap gap-1 mb-3">
                                        {point.jal > 0 && (
                                            <span className="inline-flex items-center gap-1 rounded-full border border-blue-200 bg-blue-50 px-2 py-0.5 text-[11px] font-medium text-blue-700">
                                                JAL · {point.jal}
                                            </span>
                                        )}
                                        {point.greffe > 0 && (
                                            <span className="inline-flex items-center gap-1 rounded-full border border-violet-200 bg-violet-50 px-2 py-0.5 text-[11px] font-medium text-violet-700">
                                                Greffe · {point.greffe}
                                            </span>
                                        )}
                                        {point.transentreprise > 0 && (
                                            <span className="inline-flex items-center gap-1 rounded-full border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-[11px] font-medium text-emerald-700">
                                                Transentreprise · {point.transentreprise}
                                            </span>
                                        )}
                                    </div>

                                    {/* Liste des annonces */}
                                    {preview.length > 0 && (
                                        <div className="space-y-1.5 border-t pt-2">
                                            {preview.map(item => (
                                                <a
                                                    key={item.id}
                                                    href={item.siren
                                                        ? `/module-vendeur/vendeurs/${item.siren}`
                                                        : item.url}
                                                    target={item.siren ? '_self' : '_blank'}
                                                    rel="noopener noreferrer"
                                                    className="flex items-start gap-2 rounded-md p-1.5 hover:bg-gray-50 transition-colors group"
                                                >
                                                    {/* Pastille source */}
                                                    <span
                                                        className="mt-0.5 h-2 w-2 rounded-full flex-shrink-0"
                                                        style={{ backgroundColor: SOURCE_COLORS[item.source as keyof typeof SOURCE_COLORS] ?? '#94a3b8' }}
                                                    />
                                                    <div className="min-w-0">
                                                        <p className="text-xs font-medium leading-snug text-gray-800 group-hover:text-blue-700 line-clamp-2">
                                                            {item.titre}
                                                        </p>
                                                        {item.commune && (
                                                            <p className="text-[11px] text-gray-400 mt-0.5">{item.commune}</p>
                                                        )}
                                                    </div>
                                                    {item.siren && (
                                                        <span className="ml-auto flex-shrink-0 text-[10px] font-semibold text-emerald-600 bg-emerald-50 border border-emerald-200 rounded px-1">
                                                            Fiche
                                                        </span>
                                                    )}
                                                </a>
                                            ))}
                                            {remaining > 0 && (
                                                <p className="text-center text-[11px] text-gray-400 pt-1">
                                                    + {remaining} autre{remaining > 1 ? 's' : ''} annonce{remaining > 1 ? 's' : ''}
                                                </p>
                                            )}
                                        </div>
                                    )}
                                </div>
                            </Popup>
                        </CircleMarker>
                    );
                })}
            </MapContainer>

            {/* Légende */}
            <div className="absolute bottom-6 left-3 z-[1000] rounded-lg border bg-white/95 backdrop-blur-sm px-3 py-2 shadow-sm text-xs space-y-1">
                {(['jal', 'greffe', 'transentreprise'] as const).map(src => (
                    <div key={src} className="flex items-center gap-2">
                        <span
                            className="inline-block h-2.5 w-2.5 rounded-full flex-shrink-0"
                            style={{ backgroundColor: SOURCE_COLORS[src] }}
                        />
                        <span className="text-gray-500">{SOURCE_LABELS[src]}</span>
                    </div>
                ))}
                <p className="text-[10px] text-gray-400 pt-0.5 border-t">Source dominante par dép.</p>
            </div>

            {/* Compteur + indicateur filtre actif */}
            <div className="absolute top-3 right-3 z-[1000] flex flex-col items-end gap-1.5">
                <div className="rounded-lg border bg-white/95 backdrop-blur-sm px-3 py-1.5 shadow-sm text-xs text-gray-500">
                    {visible.length} département{visible.length > 1 ? 's' : ''} · {filteredItemsCount} annonce{filteredItemsCount > 1 ? 's' : ''}
                </div>
                {searchActive && (
                    <div className="rounded-lg border border-blue-200 bg-blue-50/95 backdrop-blur-sm px-3 py-1.5 shadow-sm text-xs text-blue-700 font-medium">
                        Filtre actif
                    </div>
                )}
            </div>
        </div>
    );
}
