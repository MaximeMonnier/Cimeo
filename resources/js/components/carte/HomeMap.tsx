import { departmentCoordinates } from '@/lib/departmentCoordinates';
import {
    cleanText,
    deptFromPostalCode,
    formatDateShort,
    formatEuro,
    isDeptLevelLocation,
    rowCity,
    rowLocation,
} from '@/lib/utils';
import type {
    CarteLayer,
    CarteListingItem,
    CarteTableRow,
    CompanyMapItem,
} from '@/types';
import L, { type Map as LeafletMap } from 'leaflet';
import { ExternalLink, Gavel } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import {
    CircleMarker,
    MapContainer,
    Marker,
    Popup,
    TileLayer,
    useMapEvents,
} from 'react-leaflet';
import MarkerClusterGroup from 'react-leaflet-cluster';

const GOOGLE_MAPS_KEY = import.meta.env.VITE_GOOGLE_MAPS_API_KEY;

/** URL de la photo d'en-tête : Street View (si clé + géocodage précis) sinon image générique (seed SIREN). */
function cardPhotoUrl(
    row: CarteTableRow,
    lat: number,
    lng: number,
    fallback: boolean,
): string {
    if (!fallback && GOOGLE_MAPS_KEY && row.lat != null && row.lng != null) {
        return `https://maps.googleapis.com/maps/api/streetview?size=300x120&location=${lat},${lng}&source=outdoor&return_error_code=true&key=${GOOGLE_MAPS_KEY}`;
    }
    return `https://picsum.photos/seed/${row.siren ?? row.url}/300/120`;
}

/**
 * Carte entreprise affichée dans le popup au clic « localiser » — photo (Street View ou générique),
 * nom, localisation, score, et lien vers la fiche détaillée.
 */
function LocatedCard({
    row,
    lat,
    lng,
}: {
    row: CarteTableRow;
    lat: number;
    lng: number;
}) {
    const [fallback, setFallback] = useState(false);
    const photo = cardPhotoUrl(row, lat, lng, fallback);

    return (
        <div style={{ width: 240, margin: '-8px -12px' }}>
            <div
                style={{
                    position: 'relative',
                    height: 110,
                    overflow: 'hidden',
                    background: '#1e293b',
                }}
            >
                <img
                    src={photo}
                    alt=""
                    onError={() => setFallback(true)}
                    style={{
                        width: '100%',
                        height: '100%',
                        objectFit: 'cover',
                        display: 'block',
                        opacity: 0.8,
                    }}
                />
                <div
                    style={{
                        position: 'absolute',
                        inset: 0,
                        background:
                            'linear-gradient(to top, rgba(0,0,0,.85), rgba(0,0,0,.15) 55%, transparent)',
                    }}
                />
                {row.score != null && (
                    <span
                        style={{
                            position: 'absolute',
                            top: 8,
                            right: 8,
                            background: '#111827',
                            color: '#fff',
                            borderRadius: 4,
                            padding: '2px 6px',
                            fontSize: 11,
                            fontWeight: 700,
                        }}
                    >
                        {row.score}
                        {!row.external && '/100'}
                    </span>
                )}
                <div
                    style={{
                        position: 'absolute',
                        bottom: 8,
                        left: 10,
                        right: 8,
                    }}
                >
                    <p
                        style={{
                            color: '#fff',
                            fontSize: 13,
                            fontWeight: 700,
                            lineHeight: 1.3,
                            margin: 0,
                            textShadow: '0 1px 2px rgba(0,0,0,.8)',
                        }}
                    >
                        {cleanText(row.name) ?? '—'}
                    </p>
                    {rowLocation(row) && (
                        <p
                            style={{
                                color: 'rgba(255,255,255,.8)',
                                fontSize: 11,
                                margin: '2px 0 0',
                            }}
                        >
                            📍 {rowLocation(row)}
                            {/* Position valable pour tout le département : la commune n'est pas
                                publiée (annonces JAL). Sans ce repère, le marqueur se lirait comme
                                une adresse exacte. */}
                            {isDeptLevelLocation(row) && (
                                <span title="Localisation au niveau du département — la commune exacte n’est pas publiée.">
                                    {' '}
                                    ~
                                </span>
                            )}
                            {row.badge ? ` · ${row.badge}` : ''}
                        </p>
                    )}
                </div>
            </div>
            <div style={{ padding: '8px 10px 4px', background: '#fff' }}>
                {(() => {
                    const money = formatEuro(row.valuation ?? row.price);
                    if (!money) return null;
                    const label =
                        row.price != null ? 'Prix demandé' : 'Valorisation';
                    return (
                        <p
                            style={{
                                margin: '0 0 6px',
                                fontSize: 12,
                                color: '#334155',
                            }}
                        >
                            <span style={{ color: '#64748b' }}>{label} : </span>
                            <strong>{money}</strong>
                        </p>
                    );
                })()}
                <a
                    href={row.url}
                    target={row.external ? '_blank' : undefined}
                    rel={row.external ? 'noopener noreferrer' : undefined}
                    className="flex items-center justify-center gap-1.5 rounded-md bg-primary px-3 py-1.5 text-xs font-semibold !text-primary-foreground no-underline transition-opacity hover:opacity-90"
                >
                    {row.external
                        ? "Ouvrir l'annonce"
                        : 'Voir la fiche détaillée'}
                    <ExternalLink className="h-3 w-3" />
                </a>
            </div>
        </div>
    );
}

/** Un point agrégé par département pour une couche (count déjà filtré/sommé par la page). */
export interface LayerDeptPoint {
    department: string;
    count: number;
}

interface HomeMapProps {
    /** Données par couche, déjà filtrées (famille/département) et sommées par département. */
    layers: Record<CarteLayer, LayerDeptPoint[]>;
    /** Couches actuellement affichées (ordre = ordre de rendu). */
    activeLayers: CarteLayer[];
    /** Ville sélectionnée dans la barre de filtres → recentrage carte. `nonce` change à chaque sélection. */
    focusCoords?: { lat: number; lng: number; nonce: number } | null;
    /** Un secteur (famille) est filtré → la couche Annonces (sans NAF) n'est pas filtrée : on la grise + on prévient. */
    sectorFilterActive?: boolean;
    /** Drill-down : couche + département du cercle actuellement ouvert (popup détaillé). */
    drill?: { layer: CarteLayer; dept: string } | null;
    /** Entités détaillées du drill courant (fournies par la page via `tableData`). */
    drillRows?: CarteTableRow[];
    /** Total d'entités pour le drill courant (peut dépasser le nombre de lignes chargées). */
    drillTotal?: number;
    /** Chargement en cours du drill. */
    drillLoading?: boolean;
    /** Clic sur un cercle → demande le chargement des entités de ce (couche, département). */
    onDrill?: (layer: CarteLayer, dept: string) => void;
    /** « Voir tout » → bascule sur la vue Tableau filtrée par ce (couche, département). */
    onOpenInTable?: (layer: CarteLayer, dept: string) => void;
    /** Items d'annonces (déjà filtrés dept/fraîcheur par la page) → markers individuels au zoom ≥ 8. */
    annonceItems?: CarteListingItem[];
    /** Remonte le zoom courant au parent (déclenche le lazy-load des items d'annonces). */
    onZoomChange?: (zoom: number) => void;
    /** Plans de cession ouverts par département (popup couche Reprises « dont X plan de cession »). */
    planCessionByDept?: Record<string, number>;
}

/** Métadonnées d'affichage par couche. L'offset sépare visuellement les cercles superposés d'un même département. */
const LAYER_META: Record<
    CarteLayer,
    { label: string; color: string; offset: [number, number] }
> = {
    opportunites: { label: 'Reprises', color: '#e11d48', offset: [0, 0] },
    vendeurs: { label: 'Vendeurs', color: '#2563eb', offset: [0.14, 0.1] },
    annonces: { label: 'Annonces', color: '#059669', offset: [-0.1, 0.14] },
};

/** Rayon normalisé PAR COUCHE (chaque couche est mise à l'échelle de son propre max → pas d'écrasement
 *  des petites couches comme les annonces par les grosses comme les vendeurs). */
function radiusFor(count: number, max: number): number {
    if (max <= 0 || count <= 0) return 0;
    return 5 + Math.sqrt(count / max) * 22; // 5 → 27 px
}

/**
 * Ligne d'entité dans le popup drill-down — rendue comme un lien `<a>` (curseur pointer natif) :
 * - clic normal → zoom sur l'emplacement précis de l'entité sur la carte (si géocodée),
 *   sinon ouverture de la fiche (navigation SPA, fallback) ;
 * - Ctrl/Cmd/clic-milieu → ouvre la fiche dans un nouvel onglet (comportement natif du navigateur).
 * Les annonces sans SIREN (`external`) pointent vers une URL externe → toujours nouvel onglet.
 */
function DrillRow({
    row,
    color,
    layer,
    onLocate,
}: {
    row: CarteTableRow;
    color: string;
    layer: CarteLayer;
    onLocate: (row: CarteTableRow) => void;
}) {
    const rowClass =
        'flex w-full cursor-pointer items-center gap-2 rounded px-2 py-1.5 text-left transition-colors hover:bg-accent';

    // Ligne de détail compacte : valeur monétaire + 1 métrique pertinente selon la couche.
    const value = formatEuro(layer === 'annonces' ? row.price : row.valuation);
    const metric =
        layer === 'vendeurs'
            ? row.signals != null
                ? `${row.signals} signaux`
                : null
            : layer === 'annonces'
              ? formatDateShort(row.date)
              : // effectifs = 0 signifie « non renseigné » sur la majorité du stock.
                row.effectifs
                ? `${row.effectifs} sal.`
                : null;
    const detail = [value, metric].filter(Boolean).join(' · ');

    const inner = (
        <>
            <span className="min-w-0 flex-1">
                <span className="block truncate font-medium">
                    {cleanText(row.name) ?? '—'}
                </span>
                {rowLocation(row) && (
                    <span className="block truncate text-[11px] text-muted-foreground">
                        {rowLocation(row)}
                        {/* Département, pas commune — cf. LocatedCard. */}
                        {isDeptLevelLocation(row) && (
                            <span title="Localisation au niveau du département — la commune exacte n’est pas publiée.">
                                {' '}
                                ~
                            </span>
                        )}
                    </span>
                )}
                {detail && (
                    <span className="block truncate text-[11px] text-muted-foreground">
                        {detail}
                    </span>
                )}
            </span>
            {row.score != null && (
                <span
                    className="shrink-0 text-xs font-semibold"
                    style={{ color }}
                >
                    {row.score}
                </span>
            )}
            {layer === 'opportunites' && row.has_plan_cession && (
                <span
                    className="shrink-0 rounded bg-amber-100 px-1 text-[10px] font-medium text-amber-700"
                    title="Plan de cession judiciaire ouvert"
                >
                    Plan de cession
                </span>
            )}
            {row.badge && (
                <span className="shrink-0 rounded bg-muted px-1 text-[10px] text-muted-foreground">
                    {row.badge}
                </span>
            )}
            <ExternalLink className="h-3 w-3 shrink-0 text-muted-foreground" />
        </>
    );

    return (
        <div
            role="button"
            tabIndex={0}
            onClick={(e) => {
                // Annonce externe (pas de fiche) → ouvre l'annonce dans un nouvel onglet.
                if (row.external) {
                    window.open(row.url, '_blank', 'noopener,noreferrer');
                    return;
                }
                // Ctrl/Cmd+clic → ouvre la fiche dans un nouvel onglet.
                if (e.ctrlKey || e.metaKey) {
                    window.open(row.url, '_blank', 'noopener,noreferrer');
                    return;
                }
                // Clic simple → localise l'entité sur la carte.
                onLocate(row);
            }}
            onKeyDown={(e) => {
                if (e.key !== 'Enter' && e.key !== ' ') return;
                e.preventDefault();
                if (row.external) {
                    window.open(row.url, '_blank', 'noopener,noreferrer');
                    return;
                }
                onLocate(row);
            }}
            className={rowClass}
            title={
                row.external
                    ? "Ouvrir l'annonce"
                    : 'Clic : localiser sur la carte · Ctrl/Cmd+clic : ouvrir la fiche'
            }
        >
            {inner}
        </div>
    );
}

/** Icône d'un point individuel (zoom ≥ 8) — couleur = couleur de la couche (réutilisée par les 3 couches). */
const LAYER_MARKER_ICONS: Record<string, L.DivIcon> = {};

function layerMarkerIcon(color: string): L.DivIcon {
    if (!LAYER_MARKER_ICONS[color]) {
        LAYER_MARKER_ICONS[color] = L.divIcon({
            className: '',
            html: `<div style="width:12px;height:12px;border-radius:50%;background:${color};border:2px solid white;box-shadow:0 1px 3px rgba(0,0,0,.4);"></div>`,
            iconSize: [12, 12],
            iconAnchor: [6, 6],
            popupAnchor: [0, -8],
        });
    }

    return LAYER_MARKER_ICONS[color];
}

/**
 * Palette des annonces par source — trois teintes franchement distinctes (vert / violet / orange,
 * ~120° d'écart) pour les différencier au premier coup d'œil. Seule contrainte : éviter le rouge
 * des Reprises (#e11d48) et le bleu des Vendeurs (#2563eb) pour ne pas confondre les couches.
 * Le vert JAL conserve l'ancrage « annonces » (couleur de base de la couche).
 */
const ANNONCE_SOURCE_META: Record<string, { color: string; label: string }> = {
    jal: { color: '#059669', label: 'JAL' }, // emerald
    greffe: { color: '#7c3aed', label: 'Greffe' }, // violet
    transentreprise: { color: '#ea580c', label: 'Transentreprise' }, // orange
};
const ANNONCE_SOURCE_FALLBACK = '#64748b'; // slate — source inconnue (neutre, distinct des 3 sources)

/** Construit l'icône d'un marker d'annonce. Le champ custom `source` est conservé sur les options
 *  de l'icône (Leaflet `setOptions`) → relu par `annonceClusterIcon` pour la source dominante. */
function buildAnnonceIcon(color: string, source: string): L.DivIcon {
    return L.divIcon({
        className: '',
        html: `<div style="width:12px;height:12px;border-radius:50%;background:${color};border:2px solid white;box-shadow:0 1px 3px rgba(0,0,0,.4);"></div>`,
        iconSize: [12, 12],
        iconAnchor: [6, 6],
        popupAnchor: [0, -8],
        source,
    } as L.DivIconOptions & { source: string });
}

/** Icônes pré-construites par source (+ fallback) — évite de recréer un divIcon par marker au rendu. */
const ANNONCE_ICONS: Record<string, L.DivIcon> = {
    jal: buildAnnonceIcon(ANNONCE_SOURCE_META.jal.color, 'jal'),
    greffe: buildAnnonceIcon(ANNONCE_SOURCE_META.greffe.color, 'greffe'),
    transentreprise: buildAnnonceIcon(
        ANNONCE_SOURCE_META.transentreprise.color,
        'transentreprise',
    ),
    _fallback: buildAnnonceIcon(ANNONCE_SOURCE_FALLBACK, '_fallback'),
};

/** Icône d'un marker d'annonce (zoom ≥ 8) — colorée par source, fallback vert neutre. */
function annonceIconFor(source: string | null | undefined): L.DivIcon {
    return (source && ANNONCE_ICONS[source]) || ANNONCE_ICONS._fallback;
}

/** Icône d'un cluster d'annonces (MarkerClusterGroup) — colorée par la source DOMINANTE de ses enfants. */
// eslint-disable-next-line @typescript-eslint/no-explicit-any
function annonceClusterIcon(cluster: any): L.DivIcon {
    const count = cluster.getChildCount();

    // Tally des sources des markers enfants (source stockée sur les options de leur icône).
    const tally: Record<string, number> = {};
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    for (const m of cluster.getAllChildMarkers() as any[]) {
        const src = m.options?.icon?.options?.source as string | undefined;
        if (src && src !== '_fallback') tally[src] = (tally[src] ?? 0) + 1;
    }
    let color = ANNONCE_SOURCE_FALLBACK;
    let best = -1;
    for (const [src, n] of Object.entries(tally)) {
        if (n > best) {
            best = n;
            color = ANNONCE_SOURCE_META[src]?.color ?? ANNONCE_SOURCE_FALLBACK;
        }
    }

    const size = count < 10 ? 32 : count < 50 ? 38 : 44;
    return L.divIcon({
        className: '',
        html: `<div style="width:${size}px;height:${size}px;border-radius:50%;background:${color};color:#fff;font-weight:700;font-size:12px;display:flex;align-items:center;justify-content:center;border:3px solid white;box-shadow:0 2px 6px rgba(0,0,0,.35);">${count}</div>`,
        iconSize: [size, size],
        iconAnchor: [size / 2, size / 2],
    });
}

/** Fabrique d'icône de cluster (MarkerClusterGroup) colorée selon la couche. */
function layerClusterIcon(color: string) {
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    return (cluster: any): L.DivIcon => {
        const count = cluster.getChildCount();
        const size = count < 10 ? 32 : count < 50 ? 38 : 44;
        return L.divIcon({
            className: '',
            html: `<div style="width:${size}px;height:${size}px;border-radius:50%;background:${color};color:#fff;font-weight:700;font-size:12px;display:flex;align-items:center;justify-content:center;border:3px solid white;box-shadow:0 2px 6px rgba(0,0,0,.35);">${count}</div>`,
            iconSize: [size, size],
            iconAnchor: [size / 2, size / 2],
        });
    };
}

/**
 * Position d'une annonce : coordonnées précises (entreprise géocodée via SIREN) si dispo,
 * sinon préfecture du département + léger décalage déterministe (par id) pour éviter
 * l'empilement exact des annonces d'un même département.
 */
function annonceLatLng(item: CarteListingItem): [number, number] | null {
    if (item.lat != null && item.lng != null) return [item.lat, item.lng];
    const c = item.departement ? departmentCoordinates[item.departement] : null;
    if (!c) return null;
    const jitter = (salt: number) =>
        (((item.id * 9301 + salt * 49297) % 233280) / 233280 - 0.5) * 0.16;
    return [c.lat + jitter(1), c.lng + jitter(7)];
}

/** Convertit une annonce en ligne normalisée pour réutiliser le popup `LocatedCard`. */
function listingToRow(item: CarteListingItem): CarteTableRow {
    return {
        siren: item.siren,
        name: item.titre,
        location: item.commune,
        score: null,
        level: null,
        url: item.siren ? `/entreprise/${item.siren}` : item.url,
        external: item.siren === null,
        badge: item.source,
        lat: item.lat,
        lng: item.lng,
        dept: item.departement,
        price: item.prix_demande,
        date: item.date_publication,
        motif: item.motif_cession,
    };
}

/** Convertit un point companies-map (Reprises/Vendeurs) en ligne normalisée pour réutiliser `LocatedCard`. */
function companyToRow(item: CompanyMapItem, layer: CarteLayer): CarteTableRow {
    return {
        siren: item.siren,
        name: item.name,
        location: item.city,
        score: item.score,
        level: item.level,
        url:
            layer === 'vendeurs'
                ? `/module-vendeur/vendeurs/${item.siren}`
                : `/entreprise/${item.siren}`,
        external: false,
        lat: item.latitude,
        lng: item.longitude,
        // Repli de localisation quand `city` est absente — `rowLocation()` affiche alors le nom
        // du département (aligné sur `listingToRow`, qui renseigne déjà `dept`).
        dept: deptFromPostalCode(item.postal_code),
        effectifs: item.effectifs,
    };
}

interface MapBounds {
    north: number;
    south: number;
    east: number;
    west: number;
}

/** Départements dont la préfecture est dans le cadre courant (+1,5° de marge) — pour le fetch par viewport. */
function visibleDepartments(b: MapBounds): string[] {
    const pad = 1.5;
    return Object.entries(departmentCoordinates)
        .filter(
            ([, c]) =>
                c.lat <= b.north + pad &&
                c.lat >= b.south - pad &&
                c.lng <= b.east + pad &&
                c.lng >= b.west - pad,
        )
        .map(([dept]) => dept);
}

/** Suit le zoom ET les bounds de la carte, et les remonte au parent (lazy-load + fetch par viewport au zoom ≥ 8). */
function MapWatcher({
    onZoom,
    onBounds,
}: {
    onZoom: (zoom: number) => void;
    onBounds: (bounds: MapBounds) => void;
}) {
    const emit = (map: LeafletMap) => {
        onZoom(map.getZoom());
        const b = map.getBounds();
        onBounds({
            north: b.getNorth(),
            south: b.getSouth(),
            east: b.getEast(),
            west: b.getWest(),
        });
    };
    const map = useMapEvents({
        zoomend() {
            emit(map);
        },
        moveend() {
            emit(map);
        },
    });
    useEffect(() => {
        emit(map);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);
    return null;
}

/**
 * Carte d'accueil multi-couches — cercles par département pour les 3 couches superposées.
 *
 * Les données arrivent déjà agrégées/filtrées par la page (CarteController + filtrage client-side).
 * Recherche de ville : pilotée par la barre de filtres de la page via la prop `focusCoords` (flyTo).
 * Pas de drill-down points individuels en v1 : la liste exacte des entités est fournie par le toggle
 * « Tableau » (lignes cliquables → fiches).
 */
export default function HomeMap({
    layers,
    activeLayers,
    focusCoords,
    sectorFilterActive = false,
    drill,
    drillRows = [],
    drillTotal = 0,
    drillLoading = false,
    onDrill,
    onOpenInTable,
    annonceItems = [],
    onZoomChange,
    planCessionByDept = {},
}: HomeMapProps) {
    const [mounted, setMounted] = useState(false);
    const [zoom, setZoom] = useState(6);
    // Entité localisée au clic d'une ligne → marqueur + carte entreprise affichés sur la carte.
    const [located, setLocated] = useState<{
        row: CarteTableRow;
        lat: number;
        lng: number;
    } | null>(null);
    const mapRef = useRef<LeafletMap | null>(null);

    // Bounds courants + points individuels (zoom ≥ 8) des couches Reprises / Vendeurs.
    const [bounds, setBounds] = useState<MapBounds | null>(null);
    const [companyMarkers, setCompanyMarkers] = useState<{
        opportunites: CompanyMapItem[];
        vendeurs: CompanyMapItem[];
    }>({ opportunites: [], vendeurs: [] });
    const fetchTimeout = useRef<ReturnType<typeof setTimeout> | null>(null);

    const reprisesActive = activeLayers.includes('opportunites');
    const vendeursActive = activeLayers.includes('vendeurs');

    // react-leaflet ne monte qu'après hydratation client (SSR guard).
    useEffect(() => {
        setMounted(true);
    }, []);

    // Zoom ≥ 8 : charge les points individuels des couches Reprises / Vendeurs pour les départements
    // visibles, en réutilisant /api/analytics/companies-map et /api/module-vendeur/companies-map.
    // Fetch dépendant du viewport, non transposable en prop Inertia (précédent : GeographicMap). Debounce 400 ms.
    useEffect(() => {
        if (!mounted) return;

        const wanted: ('opportunites' | 'vendeurs')[] = [];
        if (reprisesActive) wanted.push('opportunites');
        if (vendeursActive) wanted.push('vendeurs');

        const clearAll = () =>
            setCompanyMarkers((prev) =>
                prev.opportunites.length === 0 && prev.vendeurs.length === 0
                    ? prev
                    : { opportunites: [], vendeurs: [] },
            );

        if (zoom < 8 || !bounds || wanted.length === 0) {
            clearAll();
            return;
        }

        const depts = visibleDepartments(bounds);
        if (depts.length === 0) {
            clearAll();
            return;
        }

        let cancelled = false;
        if (fetchTimeout.current) clearTimeout(fetchTimeout.current);
        fetchTimeout.current = setTimeout(() => {
            // Vide les couches désactivées (sans toucher aux autres).
            (['opportunites', 'vendeurs'] as const).forEach((layer) => {
                if (!wanted.includes(layer)) {
                    setCompanyMarkers((prev) =>
                        prev[layer].length === 0
                            ? prev
                            : { ...prev, [layer]: [] },
                    );
                }
            });

            wanted.forEach(async (layer) => {
                const params = new URLSearchParams();
                depts.forEach((d) => params.append('departments[]', d));
                // Cadre visible → le backend ne renvoie que les points réellement en vue
                // (couverture locale complète, le plafond ne tronque plus les points au zoom).
                params.append('north', String(bounds.north));
                params.append('south', String(bounds.south));
                params.append('east', String(bounds.east));
                params.append('west', String(bounds.west));
                // Couche Reprises exhaustive (is_target scorées OU non) — cohérent avec les cercles.
                if (layer === 'opportunites')
                    params.append('include_unscored', '1');
                const endpoint =
                    layer === 'opportunites'
                        ? '/api/analytics/companies-map'
                        : '/api/module-vendeur/companies-map';
                try {
                    const res = await fetch(`${endpoint}?${params}`);
                    if (!res.ok) return;
                    const json = await res.json();
                    if (!cancelled)
                        setCompanyMarkers((prev) => ({
                            ...prev,
                            [layer]: (json.data ?? []) as CompanyMapItem[],
                        }));
                } catch {
                    /* erreurs réseau ignorées (cohérent avec GeographicMap) */
                }
            });
        }, 400);

        return () => {
            cancelled = true;
            if (fetchTimeout.current) clearTimeout(fetchTimeout.current);
        };
    }, [zoom, bounds, reprisesActive, vendeursActive, mounted]);

    // Recentrage piloté par la barre de filtres (CitySearchBox remontée dans la page).
    useEffect(() => {
        if (focusCoords && mapRef.current) {
            mapRef.current.flyTo([focusCoords.lat, focusCoords.lng], 11, {
                duration: 1,
            });
        }
    }, [focusCoords]);

    /**
     * Zoom sur le département cliqué SANS couper le popup : on décale le centre vers le nord
     * pour que le marqueur se retrouve dans le bas du cadre (~72 %), laissant la place au popup
     * qui s'ouvre vers le haut. Évite le conflit flyTo ↔ auto-pan (qui coupait l'en-tête).
     */
    const zoomToDept = (lat: number, lng: number) => {
        const map = mapRef.current;
        if (!map) return;
        const targetZoom = Math.max(map.getZoom(), 9);
        const size = map.getSize();
        const markerPt = map.project([lat, lng], targetZoom);
        // Centre placé au-dessus du marqueur → le marqueur descend dans le cadre.
        const center = map.unproject(
            markerPt.subtract([0, size.y * 0.22]),
            targetZoom,
        );
        map.flyTo(center, targetZoom, { duration: 0.8 });
    };

    /** Pose le marqueur + la carte entreprise, et zoom sur le point. */
    const flyToLocated = (
        row: CarteTableRow,
        lat: number,
        lng: number,
        zoom: number,
    ) => {
        setLocated({ row, lat, lng });
        mapRef.current?.flyTo([lat, lng], zoom, { duration: 0.8 });
    };

    /**
     * Localise une entité au clic d'une ligne, du plus précis au plus approximatif :
     * 1. entreprise géocodée (lat/lng) → zoom précis (16) ;
     * 2. sinon géocodage de la commune / code postal via l'API Adresse (BAN) → zoom (14) ;
     * 3. fallback fiable pour TOUTES les entités → préfecture du département (zoom 11).
     */
    const localizeRow = (row: CarteTableRow) => {
        if (row.lat != null && row.lng != null) {
            flyToLocated(row, row.lat, row.lng, 16);
            return;
        }

        const deptFallback = () => {
            const c = row.dept ? departmentCoordinates[row.dept] : null;
            if (c) flyToLocated(row, c.lat, c.lng, 11);
        };

        // `rowCity` écarte les valeurs non géocodables (non diffusibles, code département de la
        // couche Vendeurs) — les envoyer à la BAN renverrait un point arbitraire.
        const city = rowCity(row);

        if (!city) {
            deptFallback();
            return;
        }

        fetch(
            `https://api-adresse.data.gouv.fr/search/?q=${encodeURIComponent(city)}&limit=1`,
        )
            .then((r) => (r.ok ? r.json() : null))
            .then((j) => {
                const f = j?.features?.[0];
                // Score BAN faible (ex. nom de département JAL mal résolu) → on préfère la préfecture.
                if (f && (f.properties?.score ?? 0) > 0.5) {
                    flyToLocated(
                        row,
                        f.geometry.coordinates[1],
                        f.geometry.coordinates[0],
                        14,
                    );
                } else {
                    deptFallback();
                }
            })
            .catch(deptFallback);
    };

    if (!mounted) {
        return (
            <div className="flex h-[600px] items-center justify-center rounded-lg border bg-muted">
                <p className="text-muted-foreground">Chargement de la carte…</p>
            </div>
        );
    }

    // Au zoom ≥ 8 (et couche annonces active), les annonces passent en markers individuels.
    const showAnnonceMarkers =
        zoom >= 8 &&
        activeLayers.includes('annonces') &&
        annonceItems.length > 0;

    // Une couche bascule en markers individuels (zoom ≥ 8) → on masque alors ses cercles agrégés.
    const markersShownFor = (layer: CarteLayer): boolean => {
        if (layer === 'annonces') return showAnnonceMarkers;
        return (
            zoom >= 8 &&
            (companyMarkers[layer as 'opportunites' | 'vendeurs']?.length ??
                0) > 0
        );
    };

    return (
        <div>
            <div className="h-[600px] overflow-hidden rounded-lg border">
                <MapContainer
                    ref={mapRef}
                    center={[46.6, 2.4]}
                    zoom={6}
                    style={{ height: '100%', width: '100%' }}
                >
                    <TileLayer
                        attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
                        url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
                    />
                    <MapWatcher
                        onZoom={(z) => {
                            setZoom(z);
                            onZoomChange?.(z);
                        }}
                        onBounds={setBounds}
                    />

                    {activeLayers.map((layer) => {
                        // Au zoom ≥ 8, la couche passe en markers individuels (plus bas) :
                        // on masque alors ses cercles agrégés.
                        if (markersShownFor(layer)) return null;
                        const points = layers[layer] ?? [];
                        const max = points.reduce(
                            (m, p) => Math.max(m, p.count),
                            0,
                        );
                        const meta = LAYER_META[layer];

                        return points.map((p) => {
                            const coords = departmentCoordinates[p.department];
                            if (!coords || p.count <= 0) return null;
                            const isThis =
                                drill?.layer === layer &&
                                drill?.dept === p.department;
                            // Annonces non filtrables par secteur → grisées quand un secteur est filtré.
                            const dimmed =
                                layer === 'annonces' && sectorFilterActive;
                            return (
                                <CircleMarker
                                    key={`${layer}-${p.department}`}
                                    center={[
                                        coords.lat + meta.offset[0],
                                        coords.lng + meta.offset[1],
                                    ]}
                                    radius={radiusFor(p.count, max)}
                                    fillColor={meta.color}
                                    color="#fff"
                                    weight={1}
                                    opacity={dimmed ? 0.4 : 1}
                                    fillOpacity={dimmed ? 0.15 : 0.55}
                                    dashArray={dimmed ? '3' : undefined}
                                    eventHandlers={{
                                        click: () => {
                                            onDrill?.(layer, p.department);
                                            zoomToDept(coords.lat, coords.lng);
                                        },
                                    }}
                                >
                                    <Popup
                                        minWidth={250}
                                        maxWidth={300}
                                        keepInView
                                        autoPanPaddingTopLeft={[16, 70]}
                                        autoPanPaddingBottomRight={[16, 24]}
                                    >
                                        <div className="p-1">
                                            <h4 className="font-semibold">
                                                {p.department} — {coords.name}
                                            </h4>
                                            <p
                                                className="mt-0.5 text-xs"
                                                style={{ color: meta.color }}
                                            >
                                                {meta.label} :{' '}
                                                <strong>
                                                    {p.count.toLocaleString(
                                                        'fr-FR',
                                                    )}
                                                </strong>
                                            </p>

                                            {layer === 'opportunites' &&
                                                (planCessionByDept[
                                                    p.department
                                                ] ?? 0) > 0 && (
                                                    <p className="mt-0.5 flex items-center gap-1 text-[11px] text-amber-600">
                                                        <Gavel className="h-3 w-3" />
                                                        dont{' '}
                                                        <strong>
                                                            {
                                                                planCessionByDept[
                                                                    p.department
                                                                ]
                                                            }
                                                        </strong>{' '}
                                                        en plan de cession
                                                    </p>
                                                )}

                                            {dimmed && (
                                                <p className="mt-1 text-[11px] leading-snug text-amber-600">
                                                    ⚠️ Non filtré par secteur —
                                                    les annonces officielles
                                                    n'ont pas de code NAF.
                                                </p>
                                            )}

                                            {isThis && (
                                                <div className="mt-2 border-t pt-2">
                                                    {drillLoading &&
                                                    drillRows.length === 0 ? (
                                                        <p className="py-2 text-center text-xs text-muted-foreground">
                                                            Chargement…
                                                        </p>
                                                    ) : drillRows.length ===
                                                      0 ? (
                                                        <p className="py-2 text-center text-xs text-muted-foreground">
                                                            Aucune entité à
                                                            afficher.
                                                        </p>
                                                    ) : (
                                                        <>
                                                            <p className="mb-1 text-[10px] leading-snug text-muted-foreground">
                                                                Clic : localiser
                                                                sur la carte ·
                                                                Ctrl/Cmd+clic :
                                                                ouvrir la fiche
                                                            </p>
                                                            <div className="-mr-1 max-h-56 space-y-0.5 overflow-y-auto pr-1">
                                                                {drillRows.map(
                                                                    (
                                                                        row,
                                                                        i,
                                                                    ) => (
                                                                        <DrillRow
                                                                            key={`${row.siren ?? row.url}-${i}`}
                                                                            row={
                                                                                row
                                                                            }
                                                                            color={
                                                                                meta.color
                                                                            }
                                                                            layer={
                                                                                layer
                                                                            }
                                                                            onLocate={
                                                                                localizeRow
                                                                            }
                                                                        />
                                                                    ),
                                                                )}
                                                            </div>
                                                            {onOpenInTable && (
                                                                <button
                                                                    onClick={() =>
                                                                        onOpenInTable(
                                                                            layer,
                                                                            p.department,
                                                                        )
                                                                    }
                                                                    className="mt-1.5 w-full rounded px-2 py-1 text-center text-xs font-medium text-primary transition-colors hover:bg-accent"
                                                                >
                                                                    Voir tout
                                                                    dans le
                                                                    tableau (
                                                                    {drillTotal.toLocaleString(
                                                                        'fr-FR',
                                                                    )}
                                                                    ) →
                                                                </button>
                                                            )}
                                                        </>
                                                    )}
                                                </div>
                                            )}
                                        </div>
                                    </Popup>
                                </CircleMarker>
                            );
                        });
                    })}

                    {/* Zoom ≥ 8 : annonces en markers individuels groupés — popup LocatedCard réutilisé. */}
                    {showAnnonceMarkers && (
                        <MarkerClusterGroup
                            chunkedLoading
                            iconCreateFunction={annonceClusterIcon}
                        >
                            {annonceItems.map((item) => {
                                const pos = annonceLatLng(item);
                                if (!pos) return null;
                                return (
                                    <Marker
                                        key={`annonce-${item.id}`}
                                        position={pos}
                                        icon={annonceIconFor(item.source)}
                                    >
                                        <Popup minWidth={240} maxWidth={240}>
                                            <LocatedCard
                                                row={listingToRow(item)}
                                                lat={pos[0]}
                                                lng={pos[1]}
                                            />
                                        </Popup>
                                    </Marker>
                                );
                            })}
                        </MarkerClusterGroup>
                    )}

                    {/* Zoom ≥ 8 : points individuels des couches Reprises / Vendeurs (groupés), couleur par couche. */}
                    {(['opportunites', 'vendeurs'] as const).map((layer) =>
                        zoom >= 8 &&
                        activeLayers.includes(layer) &&
                        companyMarkers[layer].length > 0 ? (
                            <MarkerClusterGroup
                                key={`cluster-${layer}`}
                                chunkedLoading
                                iconCreateFunction={layerClusterIcon(
                                    LAYER_META[layer].color,
                                )}
                            >
                                {companyMarkers[layer].map((item) => (
                                    <Marker
                                        key={`${layer}-${item.siren}`}
                                        position={[
                                            item.latitude,
                                            item.longitude,
                                        ]}
                                        icon={layerMarkerIcon(
                                            LAYER_META[layer].color,
                                        )}
                                    >
                                        <Popup minWidth={240} maxWidth={240}>
                                            <LocatedCard
                                                row={companyToRow(item, layer)}
                                                lat={item.latitude}
                                                lng={item.longitude}
                                            />
                                        </Popup>
                                    </Marker>
                                ))}
                            </MarkerClusterGroup>
                        ) : null,
                    )}

                    {/* Entité localisée au clic — marqueur + carte entreprise (ouverte automatiquement). */}
                    {located && (
                        <CircleMarker
                            key={`loc-${located.lat}-${located.lng}-${located.row.siren ?? located.row.url}`}
                            center={[located.lat, located.lng]}
                            radius={10}
                            fillColor="#111827"
                            color="#fff"
                            weight={3}
                            opacity={1}
                            fillOpacity={0.95}
                            eventHandlers={{ add: (e) => e.target.openPopup() }}
                        >
                            <Popup minWidth={240} maxWidth={240}>
                                <LocatedCard
                                    row={located.row}
                                    lat={located.lat}
                                    lng={located.lng}
                                />
                            </Popup>
                        </CircleMarker>
                    )}
                </MapContainer>
            </div>

            {/* Légende des couches actives */}
            <div className="mt-3 flex flex-wrap items-center justify-center gap-4 text-sm">
                {activeLayers.map((layer) => (
                    <div key={layer} className="flex items-center gap-2">
                        <span
                            className="inline-block h-3 w-3 rounded-full"
                            style={{ background: LAYER_META[layer].color }}
                        />
                        <span>{LAYER_META[layer].label}</span>
                    </div>
                ))}
                {activeLayers.length === 0 && (
                    <span className="text-muted-foreground">
                        Aucune couche active — activez-en une ci-dessus.
                    </span>
                )}
            </div>

            {/* Sous-légende des annonces par source (markers individuels au zoom ≥ 8) */}
            {activeLayers.includes('annonces') && (
                <div className="mt-2 flex flex-wrap items-center justify-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
                    <span>Annonces par source :</span>
                    {Object.entries(ANNONCE_SOURCE_META).map(([src, meta]) => (
                        <div key={src} className="flex items-center gap-1.5">
                            <span
                                className="inline-block h-2.5 w-2.5 rounded-full"
                                style={{ background: meta.color }}
                            />
                            <span>{meta.label}</span>
                        </div>
                    ))}
                </div>
            )}
        </div>
    );
}
