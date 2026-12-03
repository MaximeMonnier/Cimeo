import { StatusBadge } from '@/components/common/StatusBadge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { estEstimee, getLevelBadgeClass, NON_ESTIMABLE } from '@/lib/utils';
import type { Company } from '@/types';
import { nafLabel } from '@/utils/nafUtils';
import { Link } from '@inertiajs/react';
import { ArrowUpDown, Database, Gavel, Star } from 'lucide-react';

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

function formatFreshness(dateStr: string | null | undefined): string {
    if (!dateStr) return '—';
    const date = new Date(dateStr);
    const now = new Date();
    const diffMs = now.getTime() - date.getTime();
    const diffDays = Math.floor(diffMs / (1000 * 60 * 60 * 24));
    if (diffDays < 30) return `${diffDays}j`;
    if (diffDays < 365) return `${Math.floor(diffDays / 30)}mois`;
    return `${Math.floor(diffDays / 365)}an${Math.floor(diffDays / 365) > 1 ? 's' : ''}`;
}

function freshnessColor(dateStr: string | null | undefined): string {
    if (!dateStr) return 'text-muted-foreground';
    const diffDays = Math.floor(
        (Date.now() - new Date(dateStr).getTime()) / 86400000,
    );
    if (diffDays < 90) return 'text-green-600 font-semibold';
    if (diffDays < 180) return 'text-yellow-600 font-semibold';
    if (diffDays < 365) return 'text-orange-600';
    return 'text-muted-foreground';
}

function BoutonTri({
    field,
    sortBy,
    sortOrder,
    onSortChange,
    children,
}: {
    field: string;
    sortBy: string;
    sortOrder: string;
    onSortChange: (sortBy: string, sortOrder: string) => void;
    children: React.ReactNode;
}) {
    return (
        <button
            onClick={() =>
                onSortChange(
                    field,
                    sortBy === field && sortOrder === 'desc' ? 'asc' : 'desc',
                )
            }
            className="flex cursor-pointer items-center gap-1 hover:text-primary"
        >
            {children}
            <ArrowUpDown className="h-3 w-3" />
        </button>
    );
}

interface CompanyTableProps {
    viewMode: 'all' | 'opportunities';
    companies: Company[];
    loading: boolean;
    sortBy: string;
    sortOrder: string;
    onSortChange: (sortBy: string, sortOrder: string) => void;
    onToggleFavorite: (id: number) => void;
    onEditNote?: (company: Company) => void;
}

export function CompanyTable({
    viewMode,
    companies,
    loading,
    sortBy,
    sortOrder,
    onSortChange,
    onToggleFavorite,
    onEditNote,
}: CompanyTableProps) {
    // opportunities: Score, Entreprise, Secteur, Statut, Fraîcheur, Effectifs, Valorisation, Actions = 8
    // all: Entreprise, Secteur, Localisation, Effectifs, Statut, Actions = 6
    const colSpan = viewMode === 'opportunities' ? 8 : 6;

    const tri = { sortBy, sortOrder, onSortChange };

    return (
        <Card>
            <CardContent className="p-0">
                <div className="overflow-x-auto">
                    <table className="w-full">
                        <thead className="border-b bg-muted/50">
                            <tr>
                                {viewMode === 'opportunities' && (
                                    <th className="p-3 text-left text-sm font-medium">
                                        <BoutonTri {...tri} field="score">
                                            Score
                                        </BoutonTri>
                                    </th>
                                )}
                                <th className="p-3 text-left text-sm font-medium">
                                    <BoutonTri {...tri} field="name">
                                        Entreprise
                                    </BoutonTri>
                                </th>
                                <th className="p-3 text-left text-sm font-medium">
                                    Secteur
                                </th>
                                {viewMode === 'opportunities' ? (
                                    <th className="p-3 text-left text-sm font-medium">
                                        Statut
                                    </th>
                                ) : (
                                    <th className="p-3 text-left text-sm font-medium">
                                        <BoutonTri {...tri} field="city">
                                            Localisation
                                        </BoutonTri>
                                    </th>
                                )}
                                {viewMode === 'opportunities' && (
                                    <th className="p-3 text-left text-sm font-medium">
                                        <BoutonTri
                                            {...tri}
                                            field="procedure_date"
                                        >
                                            Fraîcheur
                                        </BoutonTri>
                                    </th>
                                )}
                                <th className="p-3 text-left text-sm font-medium">
                                    <BoutonTri {...tri} field="effectifs">
                                        Effectifs
                                    </BoutonTri>
                                </th>
                                {viewMode === 'all' && (
                                    <th className="p-3 text-left text-sm font-medium">
                                        Statut
                                    </th>
                                )}
                                {viewMode === 'opportunities' && (
                                    <th className="p-3 text-left text-sm font-medium">
                                        <BoutonTri {...tri} field="valuation">
                                            Valorisation
                                        </BoutonTri>
                                    </th>
                                )}
                                <th className="p-3 text-left text-sm font-medium">
                                    Actions
                                </th>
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
                                                            {
                                                                company
                                                                    .opportunity_score
                                                                    .score
                                                            }
                                                        </div>
                                                        <div className="flex flex-col gap-0.5">
                                                            <span
                                                                className={`rounded-full border px-2 py-0.5 text-xs font-medium ${getLevelBadgeClass(company.opportunity_score.level)}`}
                                                            >
                                                                {
                                                                    company
                                                                        .opportunity_score
                                                                        .level
                                                                }
                                                            </span>
                                                            <span className="text-[10px] text-muted-foreground">
                                                                {
                                                                    company
                                                                        .opportunity_score
                                                                        .confidence
                                                                }
                                                            </span>
                                                        </div>
                                                    </div>
                                                </td>
                                            )}

                                        {/* Entreprise */}
                                        <td className="p-3">
                                            <div className="flex items-center gap-1.5">
                                                <Link
                                                    href={`/entreprise/${company.siren}`}
                                                    className="font-semibold hover:text-primary hover:underline"
                                                >
                                                    {company.name}
                                                </Link>
                                                {/* Badge Pappers */}
                                                {viewMode === 'opportunities' &&
                                                    (company.financial_data_count ??
                                                        0) > 0 && (
                                                        <span
                                                            title="Données financières Pappers disponibles"
                                                            className="flex items-center gap-0.5 rounded bg-blue-100 px-1.5 py-0.5 text-[10px] font-medium text-blue-700"
                                                        >
                                                            <Database className="h-2.5 w-2.5" />
                                                            Pappers
                                                        </span>
                                                    )}
                                                {/* Badge Plan de cession (vente judiciaire active) */}
                                                {viewMode === 'opportunities' &&
                                                    company.has_plan_cession && (
                                                        <span
                                                            title="Plan de cession judiciaire ouvert (vente active)"
                                                            className="flex items-center gap-0.5 rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-medium text-amber-700"
                                                        >
                                                            <Gavel className="h-2.5 w-2.5" />
                                                            Plan de cession
                                                        </span>
                                                    )}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                SIREN: {company.siren}
                                            </div>
                                            {/* Note favori */}
                                            {viewMode === 'opportunities' &&
                                                company.favorite_note && (
                                                    <div className="mt-0.5 max-w-[180px] truncate text-xs text-muted-foreground italic">
                                                        "{company.favorite_note}
                                                        "
                                                    </div>
                                                )}
                                        </td>

                                        {/* Secteur */}
                                        <td className="p-3">
                                            <div className="text-sm">
                                                {company.naf_code}
                                            </div>
                                            {(() => {
                                                const nafLabelText =
                                                    company.naf_code
                                                        ? nafLabel(
                                                              company.naf_code,
                                                              company.ape_label,
                                                          )
                                                        : undefined;
                                                return (
                                                    <div
                                                        className="text-xs text-muted-foreground"
                                                        title={nafLabelText}
                                                    >
                                                        {nafLabelText
                                                            ? nafLabelText.substring(
                                                                  0,
                                                                  30,
                                                              ) +
                                                              (nafLabelText.length >
                                                              30
                                                                  ? '...'
                                                                  : '')
                                                            : '—'}
                                                    </div>
                                                );
                                            })()}
                                        </td>

                                        {/* Statut (opp) ou Localisation (all) */}
                                        {viewMode === 'opportunities' ? (
                                            <td className="p-3">
                                                <StatusBadge
                                                    healthStatus={
                                                        company.health_status
                                                    }
                                                    isTarget={company.is_target}
                                                />
                                            </td>
                                        ) : (
                                            <td className="p-3">
                                                <div className="text-sm">
                                                    {company.city}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    Dép.{' '}
                                                    {company.postal_code?.substring(
                                                        0,
                                                        2,
                                                    )}
                                                </div>
                                            </td>
                                        )}

                                        {/* Fraîcheur procédure — opp seulement */}
                                        {viewMode === 'opportunities' && (
                                            <td className="p-3">
                                                <span
                                                    className={`text-sm ${freshnessColor(company.procedure_date)}`}
                                                >
                                                    {formatFreshness(
                                                        company.procedure_date,
                                                    )}
                                                </span>
                                                {company.procedure_date && (
                                                    <div className="text-xs text-muted-foreground">
                                                        {new Date(
                                                            company.procedure_date,
                                                        ).toLocaleDateString(
                                                            'fr-FR',
                                                        )}
                                                    </div>
                                                )}
                                            </td>
                                        )}

                                        {/* Effectifs */}
                                        <td className="p-3 text-sm">
                                            {company.effectifs ? (
                                                `${company.effectifs} emp.`
                                            ) : (
                                                <span className="text-muted-foreground">
                                                    —
                                                </span>
                                            )}
                                        </td>

                                        {/* Statut — all seulement */}
                                        {viewMode === 'all' && (
                                            <td className="p-3">
                                                <StatusBadge
                                                    healthStatus={
                                                        company.health_status
                                                    }
                                                    isTarget={company.is_target}
                                                />
                                            </td>
                                        )}

                                        {/* Valorisation — opp seulement */}
                                        {viewMode === 'opportunities' && (
                                            <td className="p-3">
                                                {company.valuation &&
                                                estEstimee(
                                                    company.valuation,
                                                ) ? (
                                                    <div>
                                                        <div className="text-sm font-semibold">
                                                            {formatCurrency(
                                                                company
                                                                    .valuation
                                                                    .valuation_median,
                                                            )}
                                                        </div>
                                                        <div className="text-xs text-muted-foreground">
                                                            {formatNumber(
                                                                company
                                                                    .valuation
                                                                    .valuation_min,
                                                            )}{' '}
                                                            –{' '}
                                                            {formatNumber(
                                                                company
                                                                    .valuation
                                                                    .valuation_max,
                                                            )}{' '}
                                                            €
                                                        </div>
                                                        <div className="text-[10px] text-muted-foreground">
                                                            {
                                                                company
                                                                    .valuation
                                                                    .confidence
                                                            }
                                                        </div>
                                                    </div>
                                                ) : (
                                                    <span className="text-xs text-muted-foreground">
                                                        {company.valuation
                                                            ? NON_ESTIMABLE
                                                            : 'Non valorisée'}
                                                    </span>
                                                )}
                                            </td>
                                        )}

                                        {/* Actions */}
                                        <td className="p-3">
                                            {viewMode === 'opportunities' && (
                                                <div className="flex items-center gap-1">
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                        onClick={() =>
                                                            onToggleFavorite(
                                                                company.id,
                                                            )
                                                        }
                                                        title={
                                                            company.is_favorite
                                                                ? 'Retirer des favoris'
                                                                : 'Ajouter aux favoris'
                                                        }
                                                    >
                                                        <Star
                                                            className={`h-4 w-4 ${company.is_favorite ? 'fill-yellow-400 text-yellow-400' : ''}`}
                                                        />
                                                    </Button>
                                                    {company.is_favorite &&
                                                        onEditNote && (
                                                            <Button
                                                                variant="ghost"
                                                                size="sm"
                                                                onClick={() =>
                                                                    onEditNote(
                                                                        company,
                                                                    )
                                                                }
                                                                title="Ajouter / modifier une note"
                                                                className="text-xs text-muted-foreground"
                                                            >
                                                                Note
                                                            </Button>
                                                        )}
                                                </div>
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
