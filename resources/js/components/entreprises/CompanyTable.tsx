import { StatusBadge } from '@/components/common/StatusBadge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { getLevelBadgeClass } from '@/lib/utils';
import type { Company } from '@/types';
import { ArrowUpDown, Star } from 'lucide-react';
import { Link } from '@inertiajs/react';

const formatCurrency = (value: number) =>
    new Intl.NumberFormat('fr-FR', {
        style: 'currency',
        currency: 'EUR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(value);

const formatNumber = (value: number) =>
    new Intl.NumberFormat('fr-FR', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(value);

interface CompanyTableProps {
    viewMode: 'all' | 'opportunities';
    companies: Company[];
    loading: boolean;
    sortBy: string;
    sortOrder: string;
    onSortChange: (sortBy: string, sortOrder: string) => void;
    onToggleFavorite: (id: number) => void;
}

export function CompanyTable({
    viewMode,
    companies,
    loading,
    sortBy,
    sortOrder,
    onSortChange,
    onToggleFavorite,
}: CompanyTableProps) {
    const colSpan = viewMode === 'opportunities' ? 7 : 6;

    const SortButton = ({
        field,
        children,
    }: {
        field: string;
        children: React.ReactNode;
    }) => (
        <button
            onClick={() =>
                onSortChange(
                    field,
                    sortBy === field && sortOrder === 'desc' ? 'asc' : 'desc',
                )
            }
            className="flex items-center gap-1 hover:text-primary"
        >
            {children}
            <ArrowUpDown className="h-3 w-3" />
        </button>
    );

    return (
        <Card>
            <CardContent className="p-0">
                <div className="overflow-x-auto">
                    <table className="w-full">
                        <thead className="border-b bg-muted/50">
                            <tr>
                                {viewMode === 'opportunities' && (
                                    <th className="p-3 text-left text-sm font-medium">
                                        <SortButton field="score">Score</SortButton>
                                    </th>
                                )}
                                <th className="p-3 text-left text-sm font-medium">
                                    <SortButton field="name">Entreprise</SortButton>
                                </th>
                                <th className="p-3 text-left text-sm font-medium">Secteur</th>
                                <th className="p-3 text-left text-sm font-medium">
                                    <SortButton field="city">Localisation</SortButton>
                                </th>
                                <th className="p-3 text-left text-sm font-medium">
                                    <SortButton field="effectifs">Effectifs</SortButton>
                                </th>
                                {viewMode === 'all' && (
                                    <th className="p-3 text-left text-sm font-medium">Statut</th>
                                )}
                                {viewMode === 'opportunities' && (
                                    <th className="p-3 text-left text-sm font-medium">
                                        <SortButton field="valuation">Valorisation</SortButton>
                                    </th>
                                )}
                                <th className="p-3 text-left text-sm font-medium">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {loading ? (
                                <tr>
                                    <td
                                        colSpan={colSpan}
                                        className="p-8 text-center text-muted-foreground"
                                    >
                                        Chargement...
                                    </td>
                                </tr>
                            ) : companies.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={colSpan}
                                        className="p-8 text-center text-muted-foreground"
                                    >
                                        Aucune entreprise trouvée
                                    </td>
                                </tr>
                            ) : (
                                companies.map((company) => (
                                    <tr
                                        key={company.id}
                                        className="border-b transition-colors hover:bg-muted/50"
                                    >
                                        {/* Score */}
                                        {viewMode === 'opportunities' &&
                                            company.opportunity_score && (
                                                <td className="p-3">
                                                    <div className="flex items-center gap-2">
                                                        <div className="text-2xl font-bold">
                                                            {company.opportunity_score.score}
                                                        </div>
                                                        <div
                                                            className={`rounded-full border px-2 py-0.5 text-xs font-medium ${getLevelBadgeClass(company.opportunity_score.level)}`}
                                                        >
                                                            {company.opportunity_score.level}
                                                        </div>
                                                    </div>
                                                </td>
                                            )}

                                        {/* Entreprise */}
                                        <td className="p-3">
                                            <Link
                                                href={`/entreprise/${company.siren}`}
                                                className="font-semibold hover:text-primary hover:underline"
                                            >
                                                {company.name}
                                            </Link>
                                            <div className="text-xs text-muted-foreground">
                                                SIREN: {company.siren}
                                            </div>
                                        </td>

                                        {/* Secteur */}
                                        <td className="p-3">
                                            <div className="text-sm">{company.naf_code}</div>
                                            <div className="text-xs text-muted-foreground">
                                                {company.ape_label &&
                                                    company.ape_label.substring(0, 30)}
                                                {company.ape_label &&
                                                company.ape_label.length > 30
                                                    ? '...'
                                                    : ''}
                                            </div>
                                        </td>

                                        {/* Localisation */}
                                        <td className="p-3">
                                            <div className="text-sm">{company.city}</div>
                                            <div className="text-xs text-muted-foreground">
                                                Dép. {company.postal_code?.substring(0, 2)}
                                            </div>
                                        </td>

                                        {/* Effectifs */}
                                        <td className="p-3 text-sm">
                                            {company.effectifs} employés
                                        </td>

                                        {/* Statut */}
                                        {viewMode === 'all' && (
                                            <td className="p-3">
                                                <StatusBadge
                                                    healthStatus={company.health_status}
                                                    isTarget={company.is_target}
                                                />
                                            </td>
                                        )}

                                        {/* Valorisation */}
                                        {viewMode === 'opportunities' && (
                                            <td className="p-3">
                                                {company.valuation ? (
                                                    <div>
                                                        <div className="text-sm font-semibold">
                                                            {formatCurrency(
                                                                company.valuation.valuation_median,
                                                            )}
                                                        </div>
                                                        <div className="text-xs text-muted-foreground">
                                                            {formatNumber(
                                                                company.valuation.valuation_min,
                                                            )}{' '}
                                                            -{' '}
                                                            {formatNumber(
                                                                company.valuation.valuation_max,
                                                            )}{' '}
                                                            €
                                                        </div>
                                                    </div>
                                                ) : (
                                                    <div className="text-xs text-muted-foreground">
                                                        Non valorisée
                                                    </div>
                                                )}
                                            </td>
                                        )}

                                        {/* Actions */}
                                        <td className="p-3">
                                            {viewMode === 'opportunities' && (
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() => onToggleFavorite(company.id)}
                                                >
                                                    <Star
                                                        className={`h-4 w-4 ${company.is_favorite ? 'fill-yellow-400 text-yellow-400' : ''}`}
                                                    />
                                                </Button>
                                            )}
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
            </CardContent>
        </Card>
    );
}
