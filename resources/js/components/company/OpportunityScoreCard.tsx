import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Award,
    TrendingUp,
    Building2,
    Activity,
    Clock,
    AlertTriangle,
    CheckCircle,
} from 'lucide-react';

interface OpportunityScore {
    score: number;
    level: string;
    confidence: string;
    criteria_details: Record<
        string,
        {
            score: number;
            max: number;
            details: string;
        }
    >;
    recommendation: string;
    calculated_at: string;
}

interface OpportunityScoreCardProps {
    score: OpportunityScore | null;
}

export function OpportunityScoreCard({ score }: OpportunityScoreCardProps) {
    if (!score) {
        return (
            <Card className="border-dashed">
                <CardHeader>
                    <CardTitle className="flex items-center gap-2 text-muted-foreground">
                        <Award className="h-5 w-5" />
                        Score d'Opportunité M&A
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <p className="text-sm text-muted-foreground">
                        Le score d'opportunité n'a pas encore été calculé pour
                        cette entreprise.
                    </p>
                </CardContent>
            </Card>
        );
    }

    const getLevelColor = (level: string) => {
        switch (level) {
            case 'excellent':
                return 'text-green-600 bg-green-50 border-green-200';
            case 'good':
                return 'text-blue-600 bg-blue-50 border-blue-200';
            case 'medium':
                return 'text-yellow-600 bg-yellow-50 border-yellow-200';
            case 'low':
                return 'text-red-600 bg-red-50 border-red-200';
            default:
                return 'text-gray-600 bg-gray-50 border-gray-200';
        }
    };

    const getLevelLabel = (level: string) => {
        switch (level) {
            case 'excellent':
                return 'Opportunité Excellente';
            case 'good':
                return 'Bonne Opportunité';
            case 'medium':
                return 'Opportunité Moyenne';
            case 'low':
                return 'Opportunité Faible';
            default:
                return 'Non évalué';
        }
    };

    const getConfidenceLabel = (confidence: string) => {
        switch (confidence) {
            case 'high':
                return 'Élevée';
            case 'medium':
                return 'Moyenne';
            case 'low':
                return 'Faible';
            default:
                return 'Inconnue';
        }
    };

    const getCriterionIcon = (name: string) => {
        switch (name.toLowerCase()) {
            case 'secteur':
                return <Building2 className="h-4 w-4" />;
            case 'taille':
                return <TrendingUp className="h-4 w-4" />;
            case 'santé':
                return <Activity className="h-4 w-4" />;
            case 'timeline':
                return <Clock className="h-4 w-4" />;
            case 'difficultés':
                return <AlertTriangle className="h-4 w-4" />;
            default:
                return <CheckCircle className="h-4 w-4" />;
        }
    };

    const getScoreColor = (score: number) => {
        if (score >= 75) return 'text-green-600';
        if (score >= 60) return 'text-blue-600';
        if (score >= 40) return 'text-yellow-600';
        return 'text-red-600';
    };

    const percentage = (current: number, max: number) =>
        Math.round((current / max) * 100);

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2">
                    <Award className="h-5 w-5 text-primary" />
                    Score d'Opportunité M&A
                </CardTitle>
            </CardHeader>
            <CardContent className="space-y-6">
                {/* Score principal */}
                <div className="flex items-center justify-between">
                    <div className="flex-1">
                        <div className="mb-2 flex items-baseline gap-2">
                            <span
                                className={`text-5xl font-bold ${getScoreColor(score.score)}`}
                            >
                                {score.score}
                            </span>
                            <span className="text-2xl text-muted-foreground">
                                /100
                            </span>
                        </div>
                        <div
                            className={`inline-block rounded-full border px-3 py-1 text-sm font-medium ${getLevelColor(score.level)}`}
                        >
                            {getLevelLabel(score.level)}
                        </div>
                    </div>

                    <div className="text-right">
                        <div className="text-sm text-muted-foreground">
                            Confiance
                        </div>
                        <div className="text-lg font-semibold">
                            {getConfidenceLabel(score.confidence)}
                        </div>
                    </div>
                </div>

                {/* Recommandation */}
                <div className="rounded-lg bg-muted/50 p-4">
                    <h4 className="mb-2 text-sm font-semibold">
                        Recommandation
                    </h4>
                    <p className="text-sm leading-relaxed">
                        {score.recommendation}
                    </p>
                </div>

                {/* Détails des critères */}
                <div>
                    <h4 className="mb-3 text-sm font-semibold">
                        Détail des Critères
                    </h4>
                    <div className="space-y-3">
                        {Object.entries(score.criteria_details).map(
                            ([name, criterion]) => (
                                <div key={name}>
                                    <div className="mb-1 flex items-center justify-between">
                                        <div className="flex items-center gap-2">
                                            {getCriterionIcon(name)}
                                            <span className="text-sm font-medium capitalize">
                                                {name}
                                            </span>
                                        </div>
                                        <span className="text-sm text-muted-foreground">
                                            {criterion.score}/{criterion.max}{' '}
                                            points (
                                            {percentage(
                                                criterion.score,
                                                criterion.max
                                            )}
                                            %)
                                        </span>
                                    </div>
                                    <div className="mb-1 h-2 w-full overflow-hidden rounded-full bg-secondary">
                                        <div
                                            className={`h-full transition-all ${
                                                percentage(
                                                    criterion.score,
                                                    criterion.max
                                                ) >= 80
                                                    ? 'bg-green-500'
                                                    : percentage(
                                                            criterion.score,
                                                            criterion.max
                                                        ) >= 60
                                                      ? 'bg-blue-500'
                                                      : percentage(
                                                              criterion.score,
                                                              criterion.max
                                                          ) >= 40
                                                        ? 'bg-yellow-500'
                                                        : 'bg-red-500'
                                            }`}
                                            style={{
                                                width: `${percentage(criterion.score, criterion.max)}%`,
                                            }}
                                        />
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        {criterion.details}
                                    </p>
                                </div>
                            )
                        )}
                    </div>
                </div>

                {/* Footer */}
                <div className="pt-4 text-xs text-muted-foreground border-t">
                    Calculé le{' '}
                    {new Date(score.calculated_at).toLocaleDateString('fr-FR', {
                        day: 'numeric',
                        month: 'long',
                        year: 'numeric',
                        hour: '2-digit',
                        minute: '2-digit',
                    })}
                </div>
            </CardContent>
        </Card>
    );
}
