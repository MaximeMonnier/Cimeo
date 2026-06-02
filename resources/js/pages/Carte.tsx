import HomeMap, { type LayerDeptPoint } from '@/components/carte/HomeMap';
import { Card, CardContent } from '@/components/ui/card';
import { departmentCoordinates } from '@/lib/departmentCoordinates';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { cn } from '@/lib/utils';
import type { CarteLayer, CartePageProps } from '@/types';
import { Building2, Map as MapIcon, Tag, Target } from 'lucide-react';
import { useMemo, useState } from 'react';

const LAYER_PILLS: { id: CarteLayer; label: string; color: string; icon: typeof Target }[] = [
    { id: 'opportunites', label: 'Opportunités', color: '#e11d48', icon: Target },
    { id: 'vendeurs', label: 'Vendeurs', color: '#2563eb', icon: Tag },
    { id: 'annonces', label: 'Annonces', color: '#059669', icon: Building2 },
];

const LAYER_ORDER: CarteLayer[] = ['opportunites', 'vendeurs', 'annonces'];

/**
 * Carte d'accueil — vue géographique unifiée des 3 couches (opportunités / vendeurs / annonces).
 *
 * Toutes les données arrivent en props Inertia (caches chauds). Le filtrage couches/secteur/département
 * est 100 % côté client (agrégations légères) → instantané, sans requête. Recherche de ville sur la carte.
 */
export default function Carte({ layers, familles }: CartePageProps) {
    const [activeLayers, setActiveLayers] = useState<CarteLayer[]>([...LAYER_ORDER]);
    const [famille, setFamille] = useState('');
    const [departement, setDepartement] = useState('');

    // Départements présents dans les données (avec centroïde connu) — pour le select.
    const departementOptions = useMemo(() => {
        const set = new Set<string>();
        layers.opportunites.forEach((p) => set.add(p.department));
        layers.vendeurs.forEach((p) => set.add(p.department));
        layers.annonces.forEach((p) => set.add(p.department));
        return [...set]
            .filter((d) => departmentCoordinates[d])
            .sort()
            .map((d) => ({ code: d, name: departmentCoordinates[d].name }));
    }, [layers]);

    // Agrégation filtrée par département + famille, sommée par département (pour la carte).
    const mapLayers = useMemo<Record<CarteLayer, LayerDeptPoint[]>>(() => {
        const aggregate = (
            rows: { department: string; famille?: string; count: number }[],
            applyFamille: boolean,
        ): LayerDeptPoint[] => {
            const acc: Record<string, number> = {};
            for (const r of rows) {
                if (departement && r.department !== departement) continue;
                if (applyFamille && famille && r.famille !== famille) continue;
                acc[r.department] = (acc[r.department] ?? 0) + r.count;
            }
            return Object.entries(acc).map(([department, count]) => ({ department, count }));
        };
        return {
            opportunites: aggregate(layers.opportunites, true),
            vendeurs: aggregate(layers.vendeurs, true),
            annonces: aggregate(layers.annonces, false), // pas de dimension famille pour les annonces
        };
    }, [layers, famille, departement]);

    const totals = useMemo(
        () => ({
            opportunites: mapLayers.opportunites.reduce((s, p) => s + p.count, 0),
            vendeurs: mapLayers.vendeurs.reduce((s, p) => s + p.count, 0),
            annonces: mapLayers.annonces.reduce((s, p) => s + p.count, 0),
        }),
        [mapLayers],
    );

    const orderedActive = LAYER_ORDER.filter((l) => activeLayers.includes(l));

    const toggleLayer = (l: CarteLayer) =>
        setActiveLayers((prev) => (prev.includes(l) ? prev.filter((x) => x !== l) : [...prev, l]));

    return (
        <AppSidebarLayout title="Carte d'accueil">
            <div className="space-y-4">
                {/* En-tête */}
                <div>
                    <h1 className="flex items-center gap-2 text-2xl font-bold">
                        <MapIcon className="h-6 w-6 text-primary" />
                        Carte d'accueil
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Vue géographique unifiée — opportunités, vendeurs potentiels et annonces officielles.
                    </p>
                </div>

                {/* Barre de filtres */}
                <Card>
                    <CardContent className="flex flex-wrap items-center gap-3 py-3">
                        {/* Toggles de couches (cliquables) */}
                        <div className="flex flex-wrap gap-2">
                            {LAYER_PILLS.map((pill) => {
                                const active = activeLayers.includes(pill.id);
                                const Icon = pill.icon;
                                return (
                                    <button
                                        key={pill.id}
                                        onClick={() => toggleLayer(pill.id)}
                                        className={cn(
                                            'flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-sm font-medium transition-colors',
                                            active
                                                ? 'text-white'
                                                : 'border-border bg-background text-muted-foreground hover:bg-accent',
                                        )}
                                        style={active ? { background: pill.color, borderColor: pill.color } : undefined}
                                        title={active ? 'Masquer cette couche' : 'Afficher cette couche'}
                                    >
                                        <Icon className="h-3.5 w-3.5" />
                                        {pill.label}
                                        <span className={cn('rounded px-1 text-xs', active ? 'bg-white/20' : 'bg-muted')}>
                                            {totals[pill.id].toLocaleString('fr-FR')}
                                        </span>
                                    </button>
                                );
                            })}
                        </div>

                        <div className="ml-auto flex flex-wrap items-center gap-2">
                            {/* Filtre secteur (famille) */}
                            <select
                                value={famille}
                                onChange={(e) => setFamille(e.target.value)}
                                className="h-8 rounded-md border bg-background px-2 text-sm focus:ring-1 focus:ring-ring focus:outline-none"
                                title="Filtrer par secteur (opportunités + vendeurs)"
                            >
                                <option value="">Tous les secteurs</option>
                                {familles.map((f) => (
                                    <option key={f} value={f}>
                                        {f}
                                    </option>
                                ))}
                            </select>

                            {/* Filtre département */}
                            <select
                                value={departement}
                                onChange={(e) => setDepartement(e.target.value)}
                                className="h-8 rounded-md border bg-background px-2 text-sm focus:ring-1 focus:ring-ring focus:outline-none"
                                title="Filtrer par département"
                            >
                                <option value="">Tous les départements</option>
                                {departementOptions.map((d) => (
                                    <option key={d.code} value={d.code}>
                                        {d.code} — {d.name}
                                    </option>
                                ))}
                            </select>
                        </div>
                    </CardContent>
                </Card>

                {/* Carte */}
                <Card>
                    <CardContent className="pt-4">
                        <HomeMap layers={mapLayers} activeLayers={orderedActive} />
                        {famille !== '' && activeLayers.includes('annonces') && (
                            <p className="mt-2 text-center text-xs text-muted-foreground">
                                Le filtre secteur ne s'applique pas aux annonces officielles (sans code NAF) — elles
                                restent affichées en totalité.
                            </p>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppSidebarLayout>
    );
}
