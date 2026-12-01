import { FilterMultiSelect } from '@/components/common/FilterSelect';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { getLevelLabel, getLevelRange } from '@/lib/utils';
import type { ScoreLevel } from '@/types';
import { Filter, Search, X } from 'lucide-react';
import Slider from 'rc-slider';
import 'rc-slider/assets/index.css';

/** Du meilleur au moins bon — ordre d'affichage du filtre. */
const LEVELS: ScoreLevel[] = ['excellent', 'good', 'medium', 'low'];

export interface Filters {
    score_range: [number, number];
    level: string;
    naf_search: string;
    departments: string[];
    effectifs_min: string;
    effectifs_max: string;
    valuation_min: string;
    valuation_max: string;
    has_valuation: boolean;
    has_financial_data: boolean;
    has_public_contracts: boolean;
    plan_cession_only: boolean;
    favorites_only: boolean;
    health_status: string;
    procedure_freshness: string;
    sort_by: string;
    sort_order: string;
}

interface FiltersPanelProps {
    viewMode: 'all' | 'opportunities';
    filters: Filters;
    setFilters: (f: Filters) => void;
    searchInput: string;
    setSearchInput: (v: string) => void;
    onReset: () => void;
    departments: string[];
}

export function FiltersPanel({
    viewMode,
    filters,
    setFilters,
    searchInput,
    setSearchInput,
    onReset,
    departments,
}: FiltersPanelProps) {
    const set = (partial: Partial<Filters>) =>
        setFilters({ ...filters, ...partial });

    const selectClassName =
        'mt-1 flex h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring';

    return (
        <Card>
            <CardHeader>
                <div className="flex items-center justify-between">
                    <CardTitle className="flex items-center gap-2">
                        <Filter className="h-4 w-4" />
                        Filtres
                    </CardTitle>
                    <Button variant="ghost" size="sm" onClick={onReset}>
                        <X className="mr-2 h-4 w-4" />
                        Réinitialiser
                    </Button>
                </div>
            </CardHeader>
            <CardContent>
                <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                    {/* Recherche */}
                    <div className="lg:col-span-3">
                        <label className="text-sm font-medium">Recherche</label>
                        <div className="relative mt-1">
                            <Search className="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                placeholder="Nom, SIREN, ville..."
                                value={searchInput}
                                onChange={(e) => setSearchInput(e.target.value)}
                                className="pl-10"
                            />
                        </div>
                    </div>

                    {/* Score range — reprises seulement */}
                    {viewMode === 'opportunities' && (
                        <div className="lg:col-span-2">
                            <label className="text-sm font-medium">
                                Plage de score : {filters.score_range[0]} -{' '}
                                {filters.score_range[1]}
                            </label>
                            <div className="mt-3 px-2">
                                <Slider
                                    range
                                    min={0}
                                    max={100}
                                    value={filters.score_range}
                                    onChange={(value) =>
                                        set({
                                            score_range: value as [
                                                number,
                                                number,
                                            ],
                                        })
                                    }
                                    trackStyle={[
                                        {
                                            backgroundColor:
                                                'hsl(var(--primary))',
                                        },
                                    ]}
                                    handleStyle={[
                                        { borderColor: 'hsl(var(--primary))' },
                                        { borderColor: 'hsl(var(--primary))' },
                                    ]}
                                />
                            </div>
                        </div>
                    )}

                    {/* Niveau — reprises seulement */}
                    {viewMode === 'opportunities' && (
                        <div>
                            <label className="text-sm font-medium">
                                Niveau
                            </label>
                            <select
                                value={filters.level}
                                onChange={(e) => set({ level: e.target.value })}
                                className={selectClassName}
                            >
                                <option value="">Tous les niveaux</option>
                                {LEVELS.map((lvl) => (
                                    <option key={lvl} value={lvl}>
                                        {getLevelLabel(lvl)} (
                                        {getLevelRange(lvl)})
                                    </option>
                                ))}
                            </select>
                        </div>
                    )}

                    {/* Statut de santé — les deux modes */}
                    <div>
                        <label className="text-sm font-medium">
                            Statut de santé
                        </label>
                        <select
                            value={filters.health_status}
                            onChange={(e) =>
                                set({ health_status: e.target.value })
                            }
                            className={selectClassName}
                        >
                            <option value="">Tous les statuts</option>
                            <option value="liquidation">Liquidation</option>
                            <option value="judicial_recovery">
                                Redressement judiciaire
                            </option>
                            <option value="collective_procedure">
                                Procédure collective
                            </option>
                            <option value="in_difficulty">En difficulté</option>
                            {viewMode === 'all' && (
                                <option value="healthy">Saine</option>
                            )}
                        </select>
                    </div>

                    {/* Fraîcheur de la procédure — reprises seulement */}
                    {viewMode === 'opportunities' && (
                        <div>
                            <label className="text-sm font-medium">
                                Fraîcheur de la procédure
                            </label>
                            <select
                                value={filters.procedure_freshness}
                                onChange={(e) =>
                                    set({ procedure_freshness: e.target.value })
                                }
                                className={selectClassName}
                            >
                                <option value="">Toutes les dates</option>
                                <option value="3months">Moins de 3 mois</option>
                                <option value="6months">Moins de 6 mois</option>
                                <option value="1year">Moins d'1 an</option>
                            </select>
                        </div>
                    )}

                    {/* Code NAF */}
                    <div>
                        <label className="text-sm font-medium">Code NAF</label>
                        <Input
                            placeholder="ex: 47.11Z ou 4711"
                            value={filters.naf_search}
                            onChange={(e) =>
                                set({ naf_search: e.target.value })
                            }
                            className="mt-1"
                        />
                    </div>

                    {/* Départements */}
                    {departments.length > 0 && (
                        <div>
                            <label className="text-sm font-medium">
                                Départements
                            </label>
                            <FilterMultiSelect
                                options={departments.map((d) => ({
                                    value: d,
                                    label: d,
                                }))}
                                values={filters.departments}
                                onChange={(departments) => set({ departments })}
                                placeholder="Départements..."
                                emptyMessage="Aucun département"
                                className="mt-1"
                            />
                        </div>
                    )}

                    {/* Effectifs */}
                    <div>
                        <label className="text-sm font-medium">
                            Effectifs min
                        </label>
                        <Input
                            type="number"
                            placeholder="0"
                            min="0"
                            value={filters.effectifs_min}
                            onChange={(e) =>
                                set({ effectifs_min: e.target.value })
                            }
                            className="mt-1"
                        />
                    </div>
                    <div>
                        <label className="text-sm font-medium">
                            Effectifs max
                        </label>
                        <Input
                            type="number"
                            placeholder="1000"
                            min="0"
                            value={filters.effectifs_max}
                            onChange={(e) =>
                                set({ effectifs_max: e.target.value })
                            }
                            className="mt-1"
                        />
                    </div>

                    {/* Valorisation + checkboxes — reprises seulement */}
                    {viewMode === 'opportunities' && (
                        <>
                            <div>
                                <label className="text-sm font-medium">
                                    Valorisation min (€)
                                </label>
                                <Input
                                    type="number"
                                    placeholder="100000"
                                    min="0"
                                    step="10000"
                                    value={filters.valuation_min}
                                    onChange={(e) =>
                                        set({ valuation_min: e.target.value })
                                    }
                                    className="mt-1"
                                />
                            </div>
                            <div>
                                <label className="text-sm font-medium">
                                    Valorisation max (€)
                                </label>
                                <Input
                                    type="number"
                                    placeholder="1000000"
                                    min="0"
                                    step="10000"
                                    value={filters.valuation_max}
                                    onChange={(e) =>
                                        set({ valuation_max: e.target.value })
                                    }
                                    className="mt-1"
                                />
                            </div>

                            {/* Checkboxes */}
                            <div className="flex flex-col justify-end gap-3">
                                <label className="flex cursor-pointer items-center gap-2">
                                    <input
                                        type="checkbox"
                                        checked={filters.has_valuation}
                                        onChange={(e) =>
                                            set({
                                                has_valuation: e.target.checked,
                                            })
                                        }
                                        className="h-4 w-4 rounded border-gray-300"
                                    />
                                    <span className="text-sm font-medium">
                                        Valorisées uniquement
                                    </span>
                                </label>
                                <label className="flex cursor-pointer items-center gap-2">
                                    <input
                                        type="checkbox"
                                        checked={filters.has_financial_data}
                                        onChange={(e) =>
                                            set({
                                                has_financial_data:
                                                    e.target.checked,
                                            })
                                        }
                                        className="h-4 w-4 rounded border-gray-300"
                                    />
                                    <span className="text-sm font-medium">
                                        Données financières (Pappers)
                                    </span>
                                </label>
                                <label className="flex cursor-pointer items-center gap-2">
                                    <input
                                        type="checkbox"
                                        checked={
                                            filters.has_public_contracts ??
                                            false
                                        }
                                        onChange={(e) =>
                                            set({
                                                has_public_contracts:
                                                    e.target.checked,
                                            })
                                        }
                                        className="h-4 w-4 rounded border-gray-300"
                                    />
                                    <span className="text-sm font-medium">
                                        Marchés publics (DECP)
                                    </span>
                                </label>
                                <label className="flex cursor-pointer items-center gap-2">
                                    <input
                                        type="checkbox"
                                        checked={
                                            filters.plan_cession_only ?? false
                                        }
                                        onChange={(e) =>
                                            set({
                                                plan_cession_only:
                                                    e.target.checked,
                                            })
                                        }
                                        className="h-4 w-4 rounded border-gray-300"
                                    />
                                    <span className="text-sm font-medium">
                                        Plan de cession ouvert
                                    </span>
                                </label>
                                <label className="flex cursor-pointer items-center gap-2">
                                    <input
                                        type="checkbox"
                                        checked={filters.favorites_only}
                                        onChange={(e) =>
                                            set({
                                                favorites_only:
                                                    e.target.checked,
                                            })
                                        }
                                        className="h-4 w-4 rounded border-gray-300"
                                    />
                                    <span className="text-sm font-medium">
                                        Favoris uniquement
                                    </span>
                                </label>
                            </div>
                        </>
                    )}
                </div>
            </CardContent>
        </Card>
    );
}
