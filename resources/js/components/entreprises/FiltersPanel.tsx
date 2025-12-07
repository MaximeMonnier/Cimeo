import { Badge } from '@/components/ui/badge';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    AlertTriangle,
    Filter,
    HelpCircle,
    Shield,
    TrendingDown,
} from 'lucide-react';
import React from 'react';

interface Filters {
    healthStatus: string;
    isTarget: string;
    hasAnnouncements: string;
}

interface FiltersPanelProps {
    filters: Filters;
    onFilterChange: (key: keyof Filters, value: string) => void;
    onClearFilters: () => void;
    activeFiltersCount: number;
}

export function FiltersPanel({
    filters,
    onFilterChange,
    onClearFilters,
    activeFiltersCount,
}: FiltersPanelProps) {
    return (
        <div className="rounded-lg border bg-card p-4 shadow-sm">
            <div className="mb-4 flex items-center justify-between">
                <div className="flex items-center gap-2">
                    <Filter className="h-4 w-4 text-muted-foreground" />
                    <h3 className="font-semibold">Filtres</h3>
                    {activeFiltersCount > 0 && (
                        <Badge variant="secondary">{activeFiltersCount}</Badge>
                    )}
                </div>
                {activeFiltersCount > 0 && (
                    <button
                        onClick={onClearFilters}
                        className="text-sm text-muted-foreground hover:text-foreground"
                        type="button"
                    >
                        Réinitialiser
                    </button>
                )}
            </div>

            <div className="grid gap-4 md:grid-cols-3">
                {/* Filtre par statut de santé */}
                <div className="space-y-2">
                    <label className="text-sm font-medium">
                        Statut de santé
                    </label>
                    <Select
                        value={filters.healthStatus}
                        onValueChange={(value) =>
                            onFilterChange('healthStatus', value)
                        }
                    >
                        <SelectTrigger>
                            <SelectValue placeholder="Tous les statuts" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Tous les statuts</SelectItem>
                            <SelectItem value="liquidation">
                                <div className="flex items-center gap-2">
                                    <TrendingDown className="h-3 w-3 text-destructive" />
                                    Liquidation
                                </div>
                            </SelectItem>
                            <SelectItem value="judicial_recovery">
                                <div className="flex items-center gap-2">
                                    <AlertTriangle className="h-3 w-3 text-orange-500" />
                                    Redressement judiciaire
                                </div>
                            </SelectItem>
                            <SelectItem value="collective_procedure">
                                <div className="flex items-center gap-2">
                                    <AlertTriangle className="h-3 w-3 text-yellow-500" />
                                    Procédure collective
                                </div>
                            </SelectItem>
                            <SelectItem value="in_difficulty">
                                <div className="flex items-center gap-2">
                                    <AlertTriangle className="h-3 w-3 text-yellow-500" />
                                    En difficulté
                                </div>
                            </SelectItem>
                            <SelectItem value="healthy">
                                <div className="flex items-center gap-2">
                                    <Shield className="h-3 w-3 text-green-500" />
                                    Saine
                                </div>
                            </SelectItem>
                            <SelectItem value="unknown">
                                <div className="flex items-center gap-2">
                                    <HelpCircle className="h-3 w-3 text-gray-500" />
                                    Inconnu
                                </div>
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                {/* Filtre par cible */}
                <div className="space-y-2">
                    <label className="text-sm font-medium">
                        Type d'entreprise
                    </label>
                    <Select
                        value={filters.isTarget}
                        onValueChange={(value) =>
                            onFilterChange('isTarget', value)
                        }
                    >
                        <SelectTrigger>
                            <SelectValue placeholder="Toutes" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Toutes</SelectItem>
                            <SelectItem value="true">
                                Cibles identifiées
                            </SelectItem>
                            <SelectItem value="false">Non-cibles</SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                {/* Filtre par annonces */}
                <div className="space-y-2">
                    <label className="text-sm font-medium">
                        Annonces BODACC
                    </label>
                    <Select
                        value={filters.hasAnnouncements}
                        onValueChange={(value) =>
                            onFilterChange('hasAnnouncements', value)
                        }
                    >
                        <SelectTrigger>
                            <SelectValue placeholder="Toutes" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Toutes</SelectItem>
                            <SelectItem value="true">Avec annonces</SelectItem>
                            <SelectItem value="false">Sans annonces</SelectItem>
                        </SelectContent>
                    </Select>
                </div>
            </div>
        </div>
    );
}
