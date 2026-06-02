import HomeMap, { type LayerDeptPoint } from '@/components/carte/HomeMap';
import { Card, CardContent } from '@/components/ui/card';
import { useDebounce } from '@/hooks/use-debounce';
import { departmentCoordinates } from '@/lib/departmentCoordinates';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { cn } from '@/lib/utils';
import type { CarteLayer, CartePageProps } from '@/types';
import { router } from '@inertiajs/react';
import { Building2, ExternalLink, Map as MapIcon, Search, Table2, Tag, Target } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

const LAYER_PILLS: { id: CarteLayer; label: string; color: string; icon: typeof Target }[] = [
    { id: 'opportunites', label: 'Opportunités', color: '#e11d48', icon: Target },
    { id: 'vendeurs', label: 'Vendeurs', color: '#2563eb', icon: Tag },
    { id: 'annonces', label: 'Annonces', color: '#059669', icon: Building2 },
];

const LAYER_ORDER: CarteLayer[] = ['opportunites', 'vendeurs', 'annonces'];
const LAYER_LABEL: Record<CarteLayer, string> = { opportunites: 'Opportunités', vendeurs: 'Vendeurs', annonces: 'Annonces' };

/**
 * Carte d'accueil — vue géographique unifiée des 3 couches (opportunités / vendeurs / annonces).
 *
 * Carte : données en props Inertia (caches chauds), filtrage couches/secteur/département 100 % client.
 * Tableau : liste des résultats de la couche active (toggle), chargée à la demande via Inertia::optional
 * (`tableData`), filtrée par les mêmes critères. Lignes cliquables → fiche / annonce.
 */
export default function Carte({ layers, familles, tableData }: CartePageProps) {
    const [activeLayers, setActiveLayers] = useState<CarteLayer[]>([...LAYER_ORDER]);
    const [famille, setFamille] = useState('');
    const [departement, setDepartement] = useState('');

    // Vue carte / tableau
    const [viewMode, setViewMode] = useState<'carte' | 'tableau'>('carte');
    const [tableTab, setTableTab] = useState<CarteLayer>('opportunites');
    const [tablePage, setTablePage] = useState(1);
    const [tableSearch, setTableSearch] = useState('');
    const [tableLoading, setTableLoading] = useState(false);
    const debouncedSearch = useDebounce(tableSearch, 300);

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

    // Agrégation filtrée (département + famille), sommée par département (pour la carte).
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
            annonces: aggregate(layers.annonces, false),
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

    // Réinitialise la page quand la couche / les filtres / la recherche changent.
    useEffect(() => {
        setTablePage(1);
    }, [tableTab, famille, departement, debouncedSearch]);

    // Charge la liste à la demande (mode tableau uniquement) via partial reload Inertia.
    useEffect(() => {
        if (viewMode !== 'tableau') return;
        setTableLoading(true);
        router.reload({
            only: ['tableData'],
            data: { tab: tableTab, famille, departement, q: debouncedSearch, page: tablePage },
            onFinish: () => setTableLoading(false),
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [viewMode, tableTab, famille, departement, debouncedSearch, tablePage]);

    const rows = tableData?.tab === tableTab ? tableData.rows : [];

    return (
        <AppSidebarLayout title="Carte d'accueil">
            <div className="space-y-4">
                {/* En-tête + toggle Carte/Tableau */}
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="flex items-center gap-2 text-2xl font-bold">
                            <MapIcon className="h-6 w-6 text-primary" />
                            Carte d'accueil
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Vue unifiée — opportunités, vendeurs potentiels et annonces officielles.
                        </p>
                    </div>
                    <div className="flex items-center rounded-lg border p-0.5">
                        <button
                            onClick={() => setViewMode('carte')}
                            className={cn(
                                'flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium transition-colors',
                                viewMode === 'carte' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-accent',
                            )}
                        >
                            <MapIcon className="h-4 w-4" /> Carte
                        </button>
                        <button
                            onClick={() => setViewMode('tableau')}
                            className={cn(
                                'flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium transition-colors',
                                viewMode === 'tableau' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-accent',
                            )}
                        >
                            <Table2 className="h-4 w-4" /> Tableau
                        </button>
                    </div>
                </div>

                {/* Barre de filtres */}
                <Card>
                    <CardContent className="flex flex-wrap items-center gap-3 py-3">
                        {viewMode === 'carte' ? (
                            // Toggles multi-couches (carte)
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
                                                active ? 'text-white' : 'border-border bg-background text-muted-foreground hover:bg-accent',
                                            )}
                                            style={active ? { background: pill.color, borderColor: pill.color } : undefined}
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
                        ) : (
                            // Onglets mono-couche (tableau)
                            <div className="flex flex-wrap gap-2">
                                {LAYER_PILLS.map((pill) => {
                                    const active = tableTab === pill.id;
                                    const Icon = pill.icon;
                                    return (
                                        <button
                                            key={pill.id}
                                            onClick={() => setTableTab(pill.id)}
                                            className={cn(
                                                'flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-sm font-medium transition-colors',
                                                active ? 'text-white' : 'border-border bg-background text-muted-foreground hover:bg-accent',
                                            )}
                                            style={active ? { background: pill.color, borderColor: pill.color } : undefined}
                                        >
                                            <Icon className="h-3.5 w-3.5" />
                                            {pill.label}
                                        </button>
                                    );
                                })}
                            </div>
                        )}

                        <div className="ml-auto flex flex-wrap items-center gap-2">
                            <select
                                value={famille}
                                onChange={(e) => setFamille(e.target.value)}
                                className="h-8 rounded-md border bg-background px-2 text-sm focus:ring-1 focus:ring-ring focus:outline-none"
                                title="Filtrer par secteur"
                            >
                                <option value="">Tous les secteurs</option>
                                {familles.map((f) => (
                                    <option key={f} value={f}>
                                        {f}
                                    </option>
                                ))}
                            </select>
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

                {/* Contenu : carte ou tableau */}
                {viewMode === 'carte' ? (
                    <Card>
                        <CardContent className="pt-4">
                            <HomeMap layers={mapLayers} activeLayers={orderedActive} />
                            {famille !== '' && activeLayers.includes('annonces') && (
                                <p className="mt-2 text-center text-xs text-muted-foreground">
                                    Le filtre secteur ne s'applique pas aux annonces officielles (sans code NAF).
                                </p>
                            )}
                        </CardContent>
                    </Card>
                ) : (
                    <Card>
                        <CardContent className="space-y-3 pt-4">
                            {/* Recherche table */}
                            <div className="relative w-full max-w-sm">
                                <Search className="pointer-events-none absolute top-1/2 left-2.5 h-3.5 w-3.5 -translate-y-1/2 text-muted-foreground" />
                                <input
                                    type="text"
                                    value={tableSearch}
                                    onChange={(e) => setTableSearch(e.target.value)}
                                    placeholder="Rechercher (nom, SIREN, commune…)"
                                    className="h-8 w-full rounded-md border bg-background pr-3 pl-8 text-sm placeholder:text-muted-foreground focus:ring-1 focus:ring-ring focus:outline-none"
                                />
                            </div>

                            {/* Tableau */}
                            <div className="overflow-x-auto rounded-md border">
                                <table className="w-full text-sm">
                                    <thead className="border-b bg-muted/50 text-left text-xs text-muted-foreground">
                                        <tr>
                                            <th className="px-3 py-2 font-medium">Nom</th>
                                            <th className="px-3 py-2 font-medium">Localisation</th>
                                            <th className="px-3 py-2 font-medium">Score</th>
                                            <th className="px-3 py-2 font-medium"></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {tableLoading && (
                                            <tr>
                                                <td colSpan={4} className="px-3 py-8 text-center text-muted-foreground">
                                                    Chargement…
                                                </td>
                                            </tr>
                                        )}
                                        {!tableLoading && rows.length === 0 && (
                                            <tr>
                                                <td colSpan={4} className="px-3 py-8 text-center text-muted-foreground">
                                                    Aucun résultat pour ces filtres.
                                                </td>
                                            </tr>
                                        )}
                                        {!tableLoading &&
                                            rows.map((row, i) => {
                                                const cells = (
                                                    <>
                                                        <td className="px-3 py-2 font-medium">
                                                            {row.name || '—'}
                                                            {row.badge && (
                                                                <span className="ml-2 rounded bg-muted px-1.5 py-0.5 text-[10px] text-muted-foreground">
                                                                    {row.badge}
                                                                </span>
                                                            )}
                                                        </td>
                                                        <td className="px-3 py-2 text-muted-foreground">{row.location || '—'}</td>
                                                        <td className="px-3 py-2">
                                                            {row.score != null ? (
                                                                <span className="font-semibold">{row.score}</span>
                                                            ) : (
                                                                <span className="text-muted-foreground">—</span>
                                                            )}
                                                            {row.level && <span className="ml-1 text-xs text-muted-foreground">{row.level}</span>}
                                                        </td>
                                                        <td className="px-3 py-2 text-right text-primary">
                                                            <ExternalLink className="ml-auto h-3.5 w-3.5" />
                                                        </td>
                                                    </>
                                                );
                                                const rowClass = 'cursor-pointer border-b transition-colors hover:bg-accent/50';
                                                return row.external ? (
                                                    <tr
                                                        key={`${row.siren ?? row.url}-${i}`}
                                                        className={rowClass}
                                                        onClick={() => window.open(row.url, '_blank', 'noopener')}
                                                    >
                                                        {cells}
                                                    </tr>
                                                ) : (
                                                    <tr
                                                        key={`${row.siren ?? row.url}-${i}`}
                                                        className={rowClass}
                                                        onClick={() => router.visit(row.url)}
                                                    >
                                                        {cells}
                                                    </tr>
                                                );
                                            })}
                                    </tbody>
                                </table>
                            </div>

                            {/* Pagination */}
                            {tableData && tableData.last_page > 1 && (
                                <div className="flex items-center justify-between text-sm">
                                    <span className="text-muted-foreground">
                                        {tableData.total.toLocaleString('fr-FR')} {LAYER_LABEL[tableTab].toLowerCase()} · page{' '}
                                        {tableData.current_page}/{tableData.last_page}
                                    </span>
                                    <div className="flex gap-2">
                                        <button
                                            onClick={() => setTablePage((p) => Math.max(1, p - 1))}
                                            disabled={tablePage <= 1 || tableLoading}
                                            className="rounded-md border px-3 py-1 transition-colors hover:bg-accent disabled:opacity-40"
                                        >
                                            Précédent
                                        </button>
                                        <button
                                            onClick={() => setTablePage((p) => Math.min(tableData.last_page, p + 1))}
                                            disabled={tablePage >= tableData.last_page || tableLoading}
                                            className="rounded-md border px-3 py-1 transition-colors hover:bg-accent disabled:opacity-40"
                                        >
                                            Suivant
                                        </button>
                                    </div>
                                </div>
                            )}

                            <p className="text-xs text-muted-foreground">
                                Cliquez sur une ligne pour ouvrir la fiche détaillée.
                            </p>
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppSidebarLayout>
    );
}
