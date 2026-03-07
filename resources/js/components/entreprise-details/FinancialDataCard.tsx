import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";
import { TrendingUp, TrendingDown, DollarSign, Minus } from "lucide-react";

interface FinancialData {
    id: number;
    fiscal_year: string | null;
    revenue: number | null;
    profit: number | null;
    ebitda: number | null;
    debt: number | null;
    debt_ratio: number | null;
    liquidity_ratio: number | null;
    profitability_margin: number | null;
    revenue_trend: string | null;
    profit_trend: string | null;
}

interface FinancialDataCardProps {
    data: FinancialData[];
}

const formatCurrency = (value: number | null): string => {
    if (value === null || value === undefined) return "N/A";
    const numValue = typeof value === 'string' ? parseFloat(value) : value;
    if (isNaN(numValue)) return "N/A";
    return new Intl.NumberFormat('fr-FR', {
        style: 'currency',
        currency: 'EUR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(numValue);
};

const formatPercent = (value: string | number | null): string => {
    if (value === null || value === undefined) return "N/A";
    const numValue = typeof value === 'string' ? parseFloat(value) : value;
    if (isNaN(numValue)) return "N/A";
    return `${numValue.toFixed(2)}%`;
};

const TrendIcon = ({ value }: { value: string | null }) => {
    if (value === null) return <Minus className="h-4 w-4 text-muted-foreground" />;
    const num = parseFloat(value);
    if (num > 0) return <TrendingUp className="h-4 w-4 text-green-500" />;
    if (num < 0) return <TrendingDown className="h-4 w-4 text-destructive" />;
    return <Minus className="h-4 w-4 text-muted-foreground" />;
};

export function FinancialDataCard({ data }: FinancialDataCardProps) {
    if (data.length === 0) {
        return null;
    }

    const latest = data[0];

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2">
                    <DollarSign className="h-5 w-5" />
                    Données financières
                </CardTitle>
                <CardDescription>
                    Exercice {latest.fiscal_year} (dernière année disponible)
                </CardDescription>
            </CardHeader>
            <CardContent>
                <div className="grid grid-cols-2 gap-4">
                    {/* Chiffre d'affaires */}
                    <div className="space-y-1">
                        <p className="text-sm font-medium text-muted-foreground">Chiffre d'affaires</p>
                        <div className="flex items-center justify-between">
                            <p className="text-lg font-bold">{formatCurrency(latest.revenue)}</p>
                            {latest.revenue_trend !== null && (
                                <Badge variant={parseFloat(latest.revenue_trend) > 0 ? "default" : "destructive"}>
                                    <TrendIcon value={latest.revenue_trend} />
                                    {formatPercent(latest.revenue_trend)}
                                </Badge>
                            )}
                        </div>
                    </div>

                    {/* Résultat net */}
                    <div className="space-y-1">
                        <p className="text-sm font-medium text-muted-foreground">Résultat net</p>
                        <div className="flex items-center justify-between">
                            <p className="text-lg font-bold">{formatCurrency(latest.profit)}</p>
                            {latest.profit_trend !== null && (
                                <Badge variant={parseFloat(latest.profit_trend) > 0 ? "default" : "destructive"}>
                                    <TrendIcon value={latest.profit_trend} />
                                    {formatPercent(latest.profit_trend)}
                                </Badge>
                            )}
                        </div>
                    </div>

                    {/* EBITDA */}
                    {latest.ebitda && (
                        <div className="space-y-1">
                            <p className="text-sm font-medium text-muted-foreground">EBITDA</p>
                            <p className="text-lg font-bold">{formatCurrency(latest.ebitda)}</p>
                        </div>
                    )}

                    {/* Dette */}
                    {latest.debt && (
                        <div className="space-y-1">
                            <p className="text-sm font-medium text-muted-foreground">Dette</p>
                            <p className="text-lg font-bold">{formatCurrency(latest.debt)}</p>
                        </div>
                    )}

                    {/* Ratios */}
                    {latest.debt_ratio && (
                        <div className="space-y-1">
                            <p className="text-sm font-medium text-muted-foreground">Taux d'endettement</p>
                            <p className="text-lg font-bold">{formatPercent(latest.debt_ratio)}</p>
                        </div>
                    )}

                    {latest.profitability_margin && (
                        <div className="space-y-1">
                            <p className="text-sm font-medium text-muted-foreground">Marge de rentabilité</p>
                            <p className="text-lg font-bold">{formatPercent(latest.profitability_margin)}</p>
                        </div>
                    )}
                </div>

                {/* Historical data */}
                {data.length > 1 && (
                    <div className="mt-6 pt-6 border-t">
                        <p className="text-sm font-medium mb-3">Historique</p>
                        <div className="space-y-2">
                            {data.slice(1).map((year) => (
                                <div key={year.id} className="flex justify-between text-sm">
                                    <span className="text-muted-foreground">{year.fiscal_year}</span>
                                    <span>CA: {formatCurrency(year.revenue)}</span>
                                    <span>RN: {formatCurrency(year.profit)}</span>
                                </div>
                            ))}
                        </div>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
