import CitySearchBox from '@/components/common/CitySearchBox';
import { departmentCoordinates } from '@/lib/departmentCoordinates';
import type { CarteLayer } from '@/types';
import type { Map as LeafletMap } from 'leaflet';
import { useEffect, useRef, useState } from 'react';
import { CircleMarker, MapContainer, Popup, TileLayer } from 'react-leaflet';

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
}

/** Métadonnées d'affichage par couche. L'offset sépare visuellement les cercles superposés d'un même département. */
const LAYER_META: Record<CarteLayer, { label: string; color: string; offset: [number, number] }> = {
    opportunites: { label: 'Opportunités', color: '#e11d48', offset: [0, 0] },
    vendeurs:     { label: 'Vendeurs',     color: '#2563eb', offset: [0.14, 0.10] },
    annonces:     { label: 'Annonces',     color: '#059669', offset: [-0.10, 0.14] },
};

/** Rayon normalisé PAR COUCHE (chaque couche est mise à l'échelle de son propre max → pas d'écrasement
 *  des petites couches comme les annonces par les grosses comme les vendeurs). */
function radiusFor(count: number, max: number): number {
    if (max <= 0 || count <= 0) return 0;
    return 5 + Math.sqrt(count / max) * 22; // 5 → 27 px
}

/**
 * Carte d'accueil multi-couches — cercles par département pour les 3 couches superposées.
 *
 * Les données arrivent déjà agrégées/filtrées par la page (CarteController + filtrage client-side).
 * Recherche de ville via CitySearchBox (flyTo). Pas de drill-down points individuels en v1 :
 * la liste exacte des entités est fournie par le toggle « Tableau » (lignes cliquables → fiches).
 */
export default function HomeMap({ layers, activeLayers }: HomeMapProps) {
    const [mounted, setMounted] = useState(false);
    const mapRef = useRef<LeafletMap | null>(null);

    // react-leaflet ne monte qu'après hydratation client (SSR guard).
    useEffect(() => {
        setMounted(true);
    }, []);

    if (!mounted) {
        return (
            <div className="flex h-[600px] items-center justify-center rounded-lg border bg-muted">
                <p className="text-muted-foreground">Chargement de la carte…</p>
            </div>
        );
    }

    return (
        <div className="relative">
            {/* Recherche ville — superposée en haut à droite de la carte */}
            <div className="absolute top-3 right-3 z-[1000] w-60">
                <CitySearchBox onSelect={(lat, lng) => mapRef.current?.flyTo([lat, lng], 11, { duration: 1 })} />
            </div>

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

                    {activeLayers.map((layer) => {
                        const points = layers[layer] ?? [];
                        const max = points.reduce((m, p) => Math.max(m, p.count), 0);
                        const meta = LAYER_META[layer];

                        return points.map((p) => {
                            const coords = departmentCoordinates[p.department];
                            if (!coords || p.count <= 0) return null;
                            return (
                                <CircleMarker
                                    key={`${layer}-${p.department}`}
                                    center={[coords.lat + meta.offset[0], coords.lng + meta.offset[1]]}
                                    radius={radiusFor(p.count, max)}
                                    fillColor={meta.color}
                                    color="#fff"
                                    weight={1}
                                    opacity={1}
                                    fillOpacity={0.55}
                                    eventHandlers={{
                                        click: () => mapRef.current?.flyTo([coords.lat, coords.lng], 8, { duration: 0.8 }),
                                    }}
                                >
                                    <Popup>
                                        <div className="p-1">
                                            <h4 className="font-semibold">
                                                {p.department} — {coords.name}
                                            </h4>
                                            <p className="mt-1 text-sm" style={{ color: meta.color }}>
                                                {meta.label} : <strong>{p.count.toLocaleString('fr-FR')}</strong>
                                            </p>
                                        </div>
                                    </Popup>
                                </CircleMarker>
                            );
                        });
                    })}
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
                    <span className="text-muted-foreground">Aucune couche active — activez-en une ci-dessus.</span>
                )}
            </div>
        </div>
    );
}
