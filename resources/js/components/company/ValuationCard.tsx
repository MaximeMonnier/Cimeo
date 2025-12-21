import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Euro, TrendingUp, FileText, AlertCircle, CheckCircle2 } from 'lucide-react';
import {
    Accordion,
    AccordionContent,
    AccordionItem,
    AccordionTrigger,
} from '@/components/ui/accordion';

interface ValuationDetail {
    method: string;
    min: number;
    median: number;
    max: number;
    confidence: string;
    details: Record<string, any>;
}

interface Valuation {
    valuation_min: number;
    valuation_median: number;
    valuation_max: number;
    confidence: string;
    methods: string[];
    explanation: string;
    details: ValuationDetail[];
}

interface ValuationCardProps {
    valuation: Valuation | null;
}

export default function ValuationCard({ valuation }: ValuationCardProps) {
    if (!valuation || valuation.valuation_median === 0) {
        return (
            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        <Euro className="h-5 w-5" />
                        Valorisation estimée
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <div className="flex items-center gap-2 text-muted-foreground">
                        <AlertCircle className="h-4 w-4" />
                        <p className="text-sm">
                            Données insuffisantes pour calculer une
                            valorisation. Aucune méthode applicable.
                        </p>
                    </div>
                </CardContent>
            </Card>
        );
    }

    const formatCurrency = (value: number) => {
        return new Intl.NumberFormat('fr-FR', {
            style: 'currency',
            currency: 'EUR',
            maximumFractionDigits: 0,
        }).format(value);
    };

    const getConfidenceBadge = (confidence: string) => {
        const colors = {
            high: 'bg-green-100 text-green-800 border-green-200',
            medium: 'bg-yellow-100 text-yellow-800 border-yellow-200',
            low: 'bg-red-100 text-red-800 border-red-200',
        };
        const labels = {
            high: 'Confiance élevée',
            medium: 'Confiance moyenne',
            low: 'Confiance faible',
        };
        return (
            <Badge
                variant="outline"
                className={
                    colors[confidence as keyof typeof colors] || colors.low
                }
            >
                {labels[confidence as keyof typeof labels] || confidence}
            </Badge>
        );
    };

    const getConfidenceIcon = (confidence: string) => {
        if (confidence === 'high') {
            return <CheckCircle2 className="h-5 w-5 text-green-600" />;
        }
        if (confidence === 'medium') {
            return <TrendingUp className="h-5 w-5 text-yellow-600" />;
        }
        return <AlertCircle className="h-5 w-5 text-red-600" />;
    };

    return (
        <Card>
            <CardHeader>
                <div className="flex items-center justify-between">
                    <CardTitle className="flex items-center gap-2">
                        <Euro className="h-5 w-5" />
                        Valorisation estimée
                    </CardTitle>
                    <div className="flex items-center gap-2">
                        {getConfidenceIcon(valuation.confidence)}
                        {getConfidenceBadge(valuation.confidence)}
                    </div>
                </div>
            </CardHeader>
            <CardContent>
                <div className="space-y-6">
                    {/* Valeur principale */}
                    <div className="text-center">
                        <div className="text-sm text-muted-foreground mb-2">
                            Valeur médiane estimée
                        </div>
                        <div className="text-4xl font-bold text-primary">
                            {formatCurrency(valuation.valuation_median)}
                        </div>
                        <div className="text-sm text-muted-foreground mt-2">
                            Fourchette :{' '}
                            <span className="font-medium">
                                {formatCurrency(valuation.valuation_min)}
                            </span>{' '}
                            -{' '}
                            <span className="font-medium">
                                {formatCurrency(valuation.valuation_max)}
                            </span>
                        </div>
                    </div>

                    {/* Barre de visualisation */}
                    <div className="relative pt-2">
                        <div className="h-3 w-full overflow-hidden rounded-full bg-secondary">
                            <div
                                className="h-full bg-primary"
                                style={{ width: '100%' }}
                            />
                        </div>
                        <div className="mt-2 flex justify-between text-xs text-muted-foreground">
                            <span>{formatCurrency(valuation.valuation_min)}</span>
                            <span>{formatCurrency(valuation.valuation_max)}</span>
                        </div>
                    </div>

                    {/* Méthodes utilisées */}
                    {valuation.methods && valuation.methods.length > 0 && (
                        <div>
                            <div className="text-sm font-medium mb-2">
                                Méthodes de valorisation appliquées
                            </div>
                            <div className="flex flex-wrap gap-2">
                                {valuation.methods.map((method, index) => (
                                    <Badge key={index} variant="secondary">
                                        {method}
                                    </Badge>
                                ))}
                            </div>
                        </div>
                    )}

                    {/* Explication */}
                    {valuation.explanation && (
                        <div className="rounded-lg bg-muted/50 p-3">
                            <div className="flex items-start gap-2">
                                <FileText className="h-4 w-4 mt-0.5 text-muted-foreground" />
                                <p className="text-sm text-muted-foreground">
                                    {valuation.explanation}
                                </p>
                            </div>
                        </div>
                    )}

                    {/* Détails par méthode */}
                    {valuation.details && valuation.details.length > 0 && (
                        <Accordion type="single" collapsible className="w-full">
                            <AccordionItem value="details">
                                <AccordionTrigger className="text-sm">
                                    Détails des calculs par méthode
                                </AccordionTrigger>
                                <AccordionContent>
                                    <div className="space-y-4 pt-2">
                                        {valuation.details.map(
                                            (detail, index) => (
                                                <div
                                                    key={index}
                                                    className="rounded-lg border p-3 space-y-2"
                                                >
                                                    <div className="flex items-center justify-between">
                                                        <h4 className="font-medium text-sm">
                                                            {detail.method}
                                                        </h4>
                                                        {getConfidenceBadge(
                                                            detail.confidence
                                                        )}
                                                    </div>
                                                    <div className="grid grid-cols-3 gap-2 text-sm">
                                                        <div>
                                                            <div className="text-muted-foreground text-xs">
                                                                Min
                                                            </div>
                                                            <div className="font-medium">
                                                                {formatCurrency(
                                                                    detail.min
                                                                )}
                                                            </div>
                                                        </div>
                                                        <div>
                                                            <div className="text-muted-foreground text-xs">
                                                                Médiane
                                                            </div>
                                                            <div className="font-medium">
                                                                {formatCurrency(
                                                                    detail.median
                                                                )}
                                                            </div>
                                                        </div>
                                                        <div>
                                                            <div className="text-muted-foreground text-xs">
                                                                Max
                                                            </div>
                                                            <div className="font-medium">
                                                                {formatCurrency(
                                                                    detail.max
                                                                )}
                                                            </div>
                                                        </div>
                                                    </div>
                                                    {detail.details && (
                                                        <div className="mt-3 pt-3 border-t space-y-1">
                                                            {Object.entries(
                                                                detail.details
                                                            ).map(
                                                                ([key, value]) => (
                                                                    <div
                                                                        key={
                                                                            key
                                                                        }
                                                                        className="flex justify-between text-xs"
                                                                    >
                                                                        <span className="text-muted-foreground">
                                                                            {key
                                                                                .replace(
                                                                                    /_/g,
                                                                                    ' '
                                                                                )
                                                                                .replace(
                                                                                    /\b\w/g,
                                                                                    (
                                                                                        l
                                                                                    ) =>
                                                                                        l.toUpperCase()
                                                                                )}
                                                                        </span>
                                                                        <span className="font-medium">
                                                                            {typeof value ===
                                                                            'number'
                                                                                ? value >
                                                                                  100
                                                                                    ? formatCurrency(
                                                                                          value
                                                                                      )
                                                                                    : value
                                                                                : value}
                                                                        </span>
                                                                    </div>
                                                                )
                                                            )}
                                                        </div>
                                                    )}
                                                </div>
                                            )
                                        )}
                                    </div>
                                </AccordionContent>
                            </AccordionItem>
                        </Accordion>
                    )}

                    {/* Avertissement */}
                    <div className="rounded-lg bg-muted/30 p-3">
                        <p className="text-xs text-muted-foreground">
                            ⚠️ Cette valorisation est une estimation basée sur
                            des données publiques et des multiples sectoriels.
                            Elle ne constitue pas un audit ni une recommandation
                            d'investissement. Une due diligence complète est
                            nécessaire.
                        </p>
                    </div>
                </div>
            </CardContent>
        </Card>
    );
}
