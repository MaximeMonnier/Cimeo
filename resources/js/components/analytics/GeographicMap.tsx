import CitySearchBox from '@/components/common/CitySearchBox';
import { ScoreLevelLegend } from '@/components/common/ScoreLevelLegend';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { departmentCoordinates } from '@/lib/departmentCoordinates';
import {
    LEVEL_HEX,
    SCORE_LEVELS,
    getLevelBadgeClass,
    getLevelFromScore,
    getLevelLabel,
} from '@/lib/utils';
import type { GeographicDataPoint, ScoreLevel } from '@/types';
import type { Map as LeafletMap } from 'leaflet';
import L from 'leaflet';
import { MapPin } from 'lucide-react';
import {
    forwardRef,
    useCallback,
    useEffect,
    useImperativeHandle,
    useRef,
    useState,
} from 'react';
import {
    CircleMarker,
    MapContainer,
    Marker,
    Popup,
    TileLayer,
    useMapEvents,
} from 'react-leaflet';
import MarkerClusterGroup from 'react-leaflet-cluster';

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

// Helpers

/**
 * Résolution UNIQUE du niveau : le serveur prime, le score sert de repli.
 *
 * ⚠️ La couleur et le badge d'un même popup doivent en sortir — l'un lisant `level` et l'autre
 * `score`, ils se contredisaient sur toute ligne dont le niveau stocké précédait un changement
 * de bornes.
 *
 * ⚠️ Cette carte sert DEUX échelles : le score M&A (`excellent`…`low`) et la probabilité de
 * cession du Module Vendeur (`tres_probable`…`faible`). Un niveau hors de l'échelle M&A est
 * IGNORÉ au profit du score — sans ce test, les quatre niveaux vendeur retombent sur le même
 * jaune (`LEVEL_COLORS.medium`) et `LEVEL_HEX` rend `undefined`.
 */
function resolveLevel(
    score: number | null,
    level: string | null,
): ScoreLevel | null {
    if (level !== null && (SCORE_LEVELS as readonly string[]).includes(level)) {
        return level as ScoreLevel;
    }

    return getLevelFromScore(score);
}

function getScoreColor(score: number | null, level: string | null): string {
    return LEVEL_HEX[resolveLevel(score, level) ?? 'low'];
}

function getDeptColor(avgScore: number): string {
    return LEVEL_HEX[getLevelFromScore(avgScore) ?? 'low'];
}

function getScoreBadge(
    score: number | null,
    level: string | null,
): { label: string; className: string } {
    const lvl = resolveLevel(score, level);
    if (lvl === null)
        return { label: '—', className: 'bg-gray-100 text-gray-500' };
    return {
        label: getLevelLabel(lvl) ?? '—',
        className: getLevelBadgeClass(lvl),
    };
}

/** DivIcon leaflet coloré selon le score pour les markers individuels */
function createCompanyIcon(
    score: number | null,
    level: string | null,
): L.DivIcon {
    const color = getScoreColor(score, level);
    return L.divIcon({
        className: '',
        html: `<div style="width:12px;height:12px;border-radius:50%;background:${color};border:2px solid white;box-shadow:0 1px 3px rgba(0,0,0,.4);"></div>`,
        iconSize: [12, 12],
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
    const size = count < 10 ? 32 : count < 50 ? 38 : 44;
    return L.divIcon({
        className: '',
        html: `<div style="
            width:${size}px;height:${size}px;border-radius:50%;
            background:${color};color:white;font-weight:700;font-size:12px;
            display:flex;align-items:center;justify-content:center;
            border:3px solid white;box-shadow:0 2px 6px rgba(0,0,0,.35);"
        >${count}</div>`,
        iconSize: [size, size],
        iconAnchor: [size / 2, size / 2],
    });
}

// MapEvents

interface MapEventsProps {
    onZoomChange: (zoom: number) => void;
    onBoundsChange: (bounds: {
        north: number;
        south: number;
        east: number;
        west: number;
    }) => void;
    mapRef: React.RefObject<LeafletMap | null>;
}

function MapEvents({ onZoomChange, onBoundsChange, mapRef }: MapEventsProps) {
    const map = useMapEvents({
        zoomend() {
            mapRef.current = map;
            onZoomChange(map.getZoom());
            const b = map.getBounds();
            onBoundsChange({
                north: b.getNorth(),
                south: b.getSouth(),
                east: b.getEast(),
                west: b.getWest(),
            });
        },
        moveend() {
            mapRef.current = map;
            const b = map.getBounds();
            onBoundsChange({
                north: b.getNorth(),
                south: b.getSouth(),
                east: b.getEast(),
                west: b.getWest(),
            });
        },
    });

    // Capture bounds et zoom dès que la carte est prête (pas de 'load' fiable en react-leaflet)
    useEffect(() => {
        mapRef.current = map;
        onZoomChange(map.getZoom());
        const b = map.getBounds();
        onBoundsChange({
            north: b.getNorth(),
            south: b.getSouth(),
            east: b.getEast(),
            west: b.getWest(),
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    return null;
}

// Handle exposé au parent

export interface GeographicMapHandle {
    flyToDepartment: (dept: string, zoom?: number) => void;
}

// Composant principal

const GeographicMap = forwardRef<GeographicMapHandle, GeographicMapProps>(
    function GeographicMap(
        {
            data,
            apiEndpoint = '/api/analytics/companies-map',
            title = 'Carte Géographique des Reprises',
            entityLabel = 'reprises',
            detailUrlPrefix = '/entreprise/',
        },
        ref,
    ) {
        const [mounted, setMounted] = useState(false);
        const [zoom, setZoom] = useState(6);
        const [bounds, setBounds] = useState<{
            north: number;
            south: number;
            east: number;
            west: number;
        } | null>(null);
        const [companies, setCompanies] = useState<CompanyMapData[]>([]);
        const [loadingCompanies, setLoadingCompanies] = useState(false);
        const mapRef = useRef<LeafletMap | null>(null);
        const fetchTimeout = useRef<ReturnType<typeof setTimeout> | null>(null);

        useImperativeHandle(ref, () => ({
            flyToDepartment(dept: string, zoom = 9) {
                const coords = departmentCoordinates[dept];
                if (!coords || !mapRef.current) return;
                mapRef.current.flyTo([coords.lat, coords.lng], zoom, {
                    duration: 1,
                });
            },
        }));

        useEffect(() => {
            setMounted(true);
        }, []);

        const getVisibleDepartments = useCallback(
            (b: {
                north: number;
                south: number;
                east: number;
                west: number;
            }) => {
                // Expand bounds by 1.5° so dept centers slightly off-screen are still included
                // (avoids points disappearing when zoomed deep inside a dept)
                const pad = 1.5;
                return Object.entries(departmentCoordinates)
                    .filter(
                        ([, coords]) =>
                            coords.lat <= b.north + pad &&
                            coords.lat >= b.south - pad &&
                            coords.lng <= b.east + pad &&
                            coords.lng >= b.west - pad,
                    )
                    .map(([dept]) => dept);
            },
            [],
        );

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
                    visibleDepts.forEach((d) =>
                        params.append('departments[]', d),
                    );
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
        }, [zoom, bounds, mounted, getVisibleDepartments, apiEndpoint]);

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
                            <p className="text-muted-foreground">
                                Chargement de la carte...
                            </p>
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
                            <p className="mt-1 text-sm text-muted-foreground">
                                {zoom < 8
                                    ? 'Répartition par département. Zoomez pour voir les entreprises individuelles.'
                                    : `Vue détaillée${loadingCompanies ? ' — chargement…' : ` — ${companies.length} entreprises géolocalisées`}. Cliquez sur un marqueur pour accéder à la fiche.`}
                            </p>
                        </div>

                        <CitySearchBox
                            className="w-56 shrink-0"
                            placeholder="Rechercher une ville…"
                            onSelect={(lat, lng) => {
                                mapRef.current?.flyTo([lat, lng], 12, {
                                    duration: 1,
                                });
                            }}
                        />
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
                            {(zoom < 8 || companies.length === 0) &&
                                data.map((dept) => {
                                    const coords =
                                        departmentCoordinates[dept.department];
                                    if (!coords) return null;
                                    return (
                                        <CircleMarker
                                            key={dept.department}
                                            center={[coords.lat, coords.lng]}
                                            radius={Math.min(
                                                Math.max(dept.count * 0.8, 5),
                                                25,
                                            )}
                                            fillColor={getDeptColor(
                                                dept.avg_score,
                                            )}
                                            color="#fff"
                                            weight={1}
                                            opacity={1}
                                            fillOpacity={0.6}
                                            eventHandlers={{
                                                click: () => {
                                                    mapRef.current?.flyTo(
                                                        [
                                                            coords.lat,
                                                            coords.lng,
                                                        ],
                                                        9,
                                                        { duration: 0.8 },
                                                    );
                                                },
                                            }}
                                        >
                                            <Popup>
                                                <div className="p-2">
                                                    <h4 className="font-semibold">
                                                        {dept.department} —{' '}
                                                        {
                                                            departmentCoordinates[
                                                                dept.department
                                                            ]?.name
                                                        }
                                                    </h4>
                                                    <p className="mt-1 text-sm">
                                                        <strong>
                                                            {dept.count}{' '}
                                                            {entityLabel}
                                                        </strong>
                                                    </p>
                                                    <p className="text-sm">
                                                        Score moyen :{' '}
                                                        <strong>
                                                            {dept.avg_score}/100
                                                        </strong>
                                                    </p>
                                                    <div className="mt-2 space-y-1 text-xs">
                                                        <div className="text-green-600">
                                                            Excellentes :{' '}
                                                            {dept.excellent}
                                                        </div>
                                                        <div className="text-blue-600">
                                                            Bonnes : {dept.good}
                                                        </div>
                                                    </div>
                                                    <p className="mt-2 text-xs text-gray-500 italic">
                                                        Cliquez pour zoomer sur
                                                        ce département
                                                    </p>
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
                                            position={[
                                                company.latitude,
                                                company.longitude,
                                            ]}
                                            icon={createCompanyIcon(
                                                company.score,
                                                company.level,
                                            )}
                                        >
                                            <Popup>
                                                <CompanyPopup
                                                    company={company}
                                                    detailUrlPrefix={
                                                        detailUrlPrefix
                                                    }
                                                />
                                            </Popup>
                                        </Marker>
                                    ))}
                                </MarkerClusterGroup>
                            )}
                        </MapContainer>
                    </div>

                    <ScoreLevelLegend className="mt-4" />
                </CardContent>
            </Card>
        );
    },
);

export default GeographicMap;

// Popup entreprise

const healthLabel: Record<string, string> = {
    liquidation: 'Liquidation',
    judicial_recovery: 'Redressement',
    collective_procedure: 'Procédure collective',
    in_difficulty: 'En difficulté',
    healthy: 'Saine',
    unknown: 'Inconnu',
};

const healthColor: Record<string, string> = {
    liquidation: '#dc2626',
    judicial_recovery: '#ea580c',
    collective_procedure: '#ca8a04',
    in_difficulty: '#d97706',
    healthy: '#16a34a',
    unknown: '#6b7280',
};

const GOOGLE_MAPS_KEY = import.meta.env.VITE_GOOGLE_MAPS_API_KEY;

function getCompanyPhotoUrl(
    company: CompanyMapData,
    useFallback: boolean,
): string {
    if (!useFallback && GOOGLE_MAPS_KEY) {
        // Street View : photo réelle de l'adresse de l'entreprise
        // return_error_code=true → retourne 404 si aucune image dispo (déclenche onError → fallback)
        return `https://maps.googleapis.com/maps/api/streetview?size=320x110&location=${company.latitude},${company.longitude}&source=outdoor&return_error_code=true&key=${GOOGLE_MAPS_KEY}`;
    }
    // Fallback : image générique cohérente par entreprise (seed = SIREN)
    return `https://picsum.photos/seed/${company.siren}/320/110`;
}

function CompanyPopup({
    company,
    detailUrlPrefix = '/entreprise/',
}: {
    company: CompanyMapData;
    detailUrlPrefix?: string;
}) {
    const badge = getScoreBadge(company.score, company.level);
    const [useFallback, setUseFallback] = useState(false);

    const photoUrl = getCompanyPhotoUrl(company, useFallback);
    const scoreColor = getScoreColor(company.score, company.level);

    return (
        <div
            style={{
                width: '260px',
                margin: '-8px -12px -8px -12px',
                borderRadius: '6px',
                overflow: 'hidden',
                fontFamily: 'inherit',
            }}
        >
            {/* ── Header photo ── */}
            <div
                style={{
                    position: 'relative',
                    height: '110px',
                    overflow: 'hidden',
                    background: '#1e293b',
                }}
            >
                <img
                    src={photoUrl}
                    alt=""
                    onError={() => setUseFallback(true)}
                    style={{
                        width: '100%',
                        height: '100%',
                        objectFit: 'cover',
                        display: 'block',
                        opacity: 0.75,
                    }}
                />
                {/* Gradient overlay */}
                <div
                    style={{
                        position: 'absolute',
                        inset: 0,
                        background:
                            'linear-gradient(to top, rgba(0,0,0,0.85) 0%, rgba(0,0,0,0.3) 50%, transparent 100%)',
                    }}
                />

                {/* Score badge en haut à droite */}
                {company.score !== null && (
                    <div
                        style={{
                            position: 'absolute',
                            top: '8px',
                            right: '8px',
                            background: scoreColor,
                            color: 'white',
                            borderRadius: '4px',
                            padding: '2px 6px',
                            fontSize: '11px',
                            fontWeight: 700,
                            boxShadow: '0 1px 3px rgba(0,0,0,.4)',
                        }}
                    >
                        {company.score}/100
                    </div>
                )}

                {/* Nom + ville en bas */}
                <div
                    style={{
                        position: 'absolute',
                        bottom: '8px',
                        left: '10px',
                        right: '8px',
                    }}
                >
                    <p
                        style={{
                            color: 'white',
                            fontSize: '13px',
                            fontWeight: 700,
                            lineHeight: '1.3',
                            margin: 0,
                            textShadow: '0 1px 2px rgba(0,0,0,.8)',
                        }}
                    >
                        {company.name}
                    </p>
                    {company.city && (
                        <p
                            style={{
                                color: 'rgba(255,255,255,0.75)',
                                fontSize: '11px',
                                margin: '2px 0 0 0',
                            }}
                        >
                            📍 {company.city}
                        </p>
                    )}
                </div>
            </div>

            {/* ── Body infos ── */}
            <div style={{ padding: '10px 12px 12px', background: 'white' }}>
                <div
                    style={{
                        display: 'flex',
                        alignItems: 'center',
                        gap: '6px',
                        flexWrap: 'wrap',
                        marginBottom: '6px',
                    }}
                >
                    {/* Niveau */}
                    <span
                        style={{
                            background: badge.className.includes('green')
                                ? '#dcfce7'
                                : badge.className.includes('blue')
                                  ? '#dbeafe'
                                  : badge.className.includes('yellow')
                                    ? '#fef9c3'
                                    : '#fee2e2',
                            color: badge.className.includes('green')
                                ? '#15803d'
                                : badge.className.includes('blue')
                                  ? '#1d4ed8'
                                  : badge.className.includes('yellow')
                                    ? '#854d0e'
                                    : '#b91c1c',
                            borderRadius: '4px',
                            padding: '2px 7px',
                            fontSize: '11px',
                            fontWeight: 600,
                        }}
                    >
                        {badge.label}
                    </span>

                    {/* Statut santé */}
                    {company.health_status && (
                        <span
                            style={{
                                color:
                                    healthColor[company.health_status] ??
                                    '#6b7280',
                                fontSize: '11px',
                                fontWeight: 600,
                            }}
                        >
                            ·{' '}
                            {healthLabel[company.health_status] ??
                                company.health_status}
                        </span>
                    )}
                </div>

                {/* Effectifs */}
                {company.effectifs != null && company.effectifs > 0 && (
                    <p
                        style={{
                            fontSize: '11px',
                            color: '#6b7280',
                            margin: '0 0 8px',
                        }}
                    >
                        👥 {company.effectifs} employé
                        {company.effectifs > 1 ? 's' : ''}
                    </p>
                )}

                <a
                    href={`${detailUrlPrefix}${company.siren}`}
                    style={{
                        display: 'block',
                        textAlign: 'center',
                        background: '#2563eb',
                        color: 'white',
                        borderRadius: '5px',
                        padding: '6px 0',
                        fontSize: '12px',
                        fontWeight: 600,
                        textDecoration: 'none',
                    }}
                >
                    Voir la fiche →
                </a>
            </div>
        </div>
    );
}
