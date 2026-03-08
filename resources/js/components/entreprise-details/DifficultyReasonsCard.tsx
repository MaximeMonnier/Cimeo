import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";
import { AlertTriangle, TrendingDown, Users, DollarSign, Factory, Zap } from "lucide-react";

interface DifficultyReason {
    id: number;
    reason: string;
    confidence: number;
    source_type: string | null;
    source_excerpt: string | null;
    detected_date: string | null;
}

interface DifficultyReasonsCardProps {
    reasons: DifficultyReason[];
}

/**
 * Formater le source_excerpt pour enlever le JSON et afficher du texte lisible
 */
function formatSourceExcerpt(excerpt: string): string {
    if (!excerpt) return '';

    try {
        // Si c'est du JSON, essayer de l'extraire et de ne garder que les infos importantes
        const jsonMatch = excerpt.match(/\{[\s\S]*\}/);
        if (jsonMatch) {
            const jsonData = JSON.parse(jsonMatch[0]);
            const textParts: string[] = [];

            // Extraire le texte avant le JSON
            const textBefore = excerpt.substring(0, excerpt.indexOf(jsonMatch[0])).trim();
            if (textBefore) {
                textParts.push(textBefore);
            }

            // Extraire les informations importantes du JSON
            if (jsonData.jugement) {
                const jugement = jsonData.jugement;
                if (jugement.famille) textParts.push(`Type: ${jugement.famille}`);
                if (jugement.nature) textParts.push(`Nature: ${jugement.nature}`);
                if (jugement.date) textParts.push(`Date: ${jugement.date}`);
            }

            if (jsonData.famille) textParts.push(`Famille: ${jsonData.famille}`);
            if (jsonData.nature) textParts.push(`Nature: ${jsonData.nature}`);
            if (jsonData.date) textParts.push(`Date: ${jsonData.date}`);

            // Extraire le texte après le JSON
            const textAfter = excerpt.substring(excerpt.indexOf(jsonMatch[0]) + jsonMatch[0].length).trim();
            if (textAfter) {
                textParts.push(textAfter);
            }

            return textParts.length > 0 ? textParts.join(' | ') : excerpt;
        }

        // Pas de JSON, retourner le texte normalement
        return excerpt;
    } catch (error) {
        // En cas d'erreur, enlever le JSON et retourner le texte restant
        const textWithoutJson = excerpt.replace(/\{[\s\S]*\}/, '').trim();
        return textWithoutJson || excerpt;
    }
}

const REASON_LABELS: Record<string, { label: string; icon: React.ReactNode; color: string }> = {
    insolvency: {
        label: "Insolvabilité",
        icon: <DollarSign className="h-4 w-4" />,
        color: "destructive"
    },
    liquidity_crisis: {
        label: "Crise de trésorerie",
        icon: <TrendingDown className="h-4 w-4" />,
        color: "destructive"
    },
    market_loss: {
        label: "Perte de marché",
        icon: <TrendingDown className="h-4 w-4" />,
        color: "secondary"
    },
    competition: {
        label: "Concurrence accrue",
        icon: <Users className="h-4 w-4" />,
        color: "secondary"
    },
    mismanagement: {
        label: "Mauvaise gestion",
        icon: <AlertTriangle className="h-4 w-4" />,
        color: "destructive"
    },
    debt_burden: {
        label: "Endettement excessif",
        icon: <DollarSign className="h-4 w-4" />,
        color: "destructive"
    },
    structural: {
        label: "Problème structurel",
        icon: <Factory className="h-4 w-4" />,
        color: "secondary"
    },
    external_shock: {
        label: "Choc externe",
        icon: <Zap className="h-4 w-4" />,
        color: "secondary"
    },
    other: {
        label: "Autre raison",
        icon: <AlertTriangle className="h-4 w-4" />,
        color: "secondary"
    },
};

export function DifficultyReasonsCard({ reasons }: DifficultyReasonsCardProps) {
    if (reasons.length === 0) {
        return null;
    }

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2">
                    <AlertTriangle className="h-5 w-5 text-destructive" />
                    Raisons des difficultés
                </CardTitle>
                <CardDescription>
                    {reasons.length} raison{reasons.length > 1 ? 's' : ''} détectée{reasons.length > 1 ? 's' : ''}
                </CardDescription>
            </CardHeader>
            <CardContent>
                <div className="space-y-4">
                    {reasons.map((reason) => {
                        const config = REASON_LABELS[reason.reason] || REASON_LABELS.other;

                        return (
                            <div key={reason.id} className="border-l-4 border-destructive pl-4 py-2">
                                <div className="flex items-center justify-between mb-2">
                                    <div className="flex items-center gap-2">
                                        {config.icon}
                                        <span className="font-semibold">{config.label}</span>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <Badge variant="outline">
                                            {Math.round(reason.confidence * 100)}% confiance
                                        </Badge>
                                        <Badge variant="secondary">
                                            {reason.source_type}
                                        </Badge>
                                    </div>
                                </div>
                                {reason.source_excerpt && (
                                    <div className="text-sm text-muted-foreground italic">
                                        "{formatSourceExcerpt(reason.source_excerpt)}"
                                    </div>
                                )}
                                {reason.detected_date && (
                                    <p className="text-xs text-muted-foreground mt-1">
                                        Détecté le {new Date(reason.detected_date).toLocaleDateString('fr-FR')}
                                    </p>
                                )}
                            </div>
                        );
                    })}
                </div>
            </CardContent>
        </Card>
    );
}
