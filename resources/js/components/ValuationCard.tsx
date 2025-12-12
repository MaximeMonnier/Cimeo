import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";
import { Euro, TrendingUp, Info, Calculator } from "lucide-react";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";

interface ValuationData {
    valuation_min: number;
    valuation_median: number;
    valuation_max: number;
    confidence: 'low' | 'medium' | 'high';
    methods_used: string[];
    explanation: string;
    details?: any[];
    calculated_at: string;
}

interface ValuationCardProps {
    valuation: ValuationData | null;
}

export function ValuationCard({ valuation }: ValuationCardProps) {
    if (!valuation) {
        return (
            <Card className="border-dashed">
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        <Calculator className="h-5 w-5" />
                        Valorisation Estimée
                    </CardTitle>
                    <CardDescription>
                        Aucune valorisation disponible pour cette entreprise.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <p className="text-sm text-muted-foreground">
                        Données insuffisantes pour calculer une valorisation automatique.
                        L'entreprise doit avoir au minimum des effectifs connus.
                    </p>
                </CardContent>
            </Card>
        );
    }

    const formatCurrency = (amount: number) => {
        return new Intl.NumberFormat('fr-FR', {
            style: 'currency',
            currency: 'EUR',
            minimumFractionDigits: 0,
            maximumFractionDigits: 0,
        }).format(amount);
    };

    const getConfidenceBadge = (confidence: string) => {
        switch (confidence) {
            case 'high':
                return <Badge className="bg-green-500">Confiance élevée</Badge>;
            case 'medium':
                return <Badge className="bg-yellow-500">Confiance moyenne</Badge>;
            case 'low':
                return <Badge variant="destructive">Confiance faible</Badge>;
            default:
                return <Badge variant="secondary">Inconnue</Badge>;
        }
    };

    const calculatedDate = new Date(valuation.calculated_at);
    const isRecent = (Date.now() - calculatedDate.getTime()) < 30 * 24 * 60 * 60 * 1000; // 30 jours

    return (
        <Card className="border-primary/20 shadow-md">
            <CardHeader>
                <div className="flex items-start justify-between">
                    <div>
                        <CardTitle className="flex items-center gap-2 text-xl">
                            <Euro className="h-6 w-6 text-primary" />
                            Valorisation Estimée
                        </CardTitle>
                        <CardDescription className="mt-1">
                            Calcul automatique basé sur {valuation.methods_used.join(', ')}
                        </CardDescription>
                    </div>
                    {getConfidenceBadge(valuation.confidence)}
                </div>
            </CardHeader>

            <CardContent className="space-y-6">
                {/* Valorisation principale */}
                <div className="text-center space-y-2">
                    <div className="text-sm text-muted-foreground font-medium">
                        Valorisation médiane
                    </div>
                    <div className="text-4xl font-bold text-primary">
                        {formatCurrency(valuation.valuation_median)}
                    </div>
                </div>

                {/* Fourchette */}
                <div className="space-y-3">
                    <div className="flex items-center justify-between text-sm">
                        <span className="text-muted-foreground">Fourchette basse</span>
                        <span className="font-semibold">{formatCurrency(valuation.valuation_min)}</span>
                    </div>

                    {/* Barre de visualisation */}
                    <div className="relative h-2 bg-muted rounded-full overflow-hidden">
                        <div
                            className="absolute h-full bg-gradient-to-r from-orange-400 via-primary to-green-400"
                            style={{ width: '100%' }}
                        />
                    </div>

                    <div className="flex items-center justify-between text-sm">
                        <span className="text-muted-foreground">Fourchette haute</span>
                        <span className="font-semibold">{formatCurrency(valuation.valuation_max)}</span>
                    </div>
                </div>

                {/* Explication */}
                <div className="bg-muted/50 rounded-lg p-4">
                    <div className="flex items-start gap-2">
                        <Info className="h-4 w-4 mt-0.5 text-muted-foreground flex-shrink-0" />
                        <p className="text-sm text-muted-foreground leading-relaxed">
                            {valuation.explanation}
                        </p>
                    </div>
                </div>

                {/* Méthodes utilisées */}
                <div>
                    <div className="text-sm font-medium mb-2">Méthodes de valorisation</div>
                    <div className="flex flex-wrap gap-2">
                        {valuation.methods_used.map((method, index) => (
                            <Badge key={index} variant="outline" className="font-normal">
                                {method}
                            </Badge>
                        ))}
                    </div>
                </div>

                {/* Détails techniques (optionnel, affichable dans un accordéon) */}
                {valuation.details && valuation.details.length > 0 && (
                    <details className="text-xs text-muted-foreground">
                        <summary className="cursor-pointer hover:text-foreground transition-colors">
                            Voir les détails du calcul
                        </summary>
                        <div className="mt-2 space-y-2 bg-muted/30 rounded p-3">
                            {valuation.details.map((detail: any, index: number) => (
                                <div key={index} className="space-y-1">
                                    <div className="font-medium">{detail.method}</div>
                                    {detail.details && (
                                        <div className="pl-3 space-y-0.5">
                                            {Object.entries(detail.details).map(([key, value]) => (
                                                <div key={key} className="flex justify-between">
                                                    <span>{key.replace(/_/g, ' ')}</span>
                                                    <span className="font-mono">{String(value)}</span>
                                                </div>
                                            ))}
                                        </div>
                                    )}
                                </div>
                            ))}
                        </div>
                    </details>
                )}

                {/* Footer avec date */}
                <div className="flex items-center justify-between text-xs text-muted-foreground pt-2 border-t">
                    <span>
                        Calculé le {calculatedDate.toLocaleDateString('fr-FR', {
                            day: '2-digit',
                            month: 'long',
                            year: 'numeric'
                        })}
                    </span>
                    {!isRecent && (
                        <TooltipProvider>
                            <Tooltip>
                                <TooltipTrigger>
                                    <Badge variant="outline" className="text-xs">
                                        <TrendingUp className="h-3 w-3 mr-1" />
                                        À recalculer
                                    </Badge>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>Cette valorisation a plus de 30 jours</p>
                                </TooltipContent>
                            </Tooltip>
                        </TooltipProvider>
                    )}
                </div>
            </CardContent>
        </Card>
    );
}
