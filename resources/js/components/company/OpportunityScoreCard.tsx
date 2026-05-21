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

const getLevelColor = (level: string) => {
    switch (level) {
        case 'excellent': return 'text-green-600 bg-green-50 border-green-200';
        case 'good':      return 'text-blue-600 bg-blue-50 border-blue-200';
        case 'medium':    return 'text-yellow-600 bg-yellow-50 border-yellow-200';
        case 'low':       return 'text-red-600 bg-red-50 border-red-200';
        default:          return 'text-gray-600 bg-gray-50 border-gray-200';
    }
};

const getLevelLabel = (level: string) => {
    switch (level) {
        case 'excellent': return 'Opportunité Excellente';
        case 'good':      return 'Bonne Opportunité';
        case 'medium':    return 'Opportunité Moyenne';
        case 'low':       return 'Opportunité Faible';
        default:          return 'Non évalué';
    }
};

const getScoreColor = (score: number) => {
    if (score >= 75) return 'text-green-600';
    if (score >= 60) return 'text-blue-600';
    if (score >= 40) return 'text-yellow-600';
    return 'text-red-600';
};

const getBarColor = (pct: number) => {
    if (pct >= 80) return 'bg-green-500';
    if (pct >= 60) return 'bg-blue-500';
    if (pct >= 40) return 'bg-yellow-500';
    return 'bg-red-500';
};

const getCriterionIcon = (name: string) => {
    switch (name.toLowerCase()) {
        case 'secteur':      return <Building2 className="h-3.5 w-3.5 shrink-0" />;
        case 'taille':       return <TrendingUp className="h-3.5 w-3.5 shrink-0" />;
        case 'santé':        return <Activity className="h-3.5 w-3.5 shrink-0" />;
        case 'timeline':     return <Clock className="h-3.5 w-3.5 shrink-0" />;
        case 'difficultés':  return <AlertTriangle className="h-3.5 w-3.5 shrink-0" />;
        default:             return <CheckCircle className="h-3.5 w-3.5 shrink-0" />;
    }
};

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
                        Le score d'opportunité n'a pas encore été calculé pour cette entreprise.
                    </p>
                </CardContent>
            </Card>
        );
    }

    const pct = (s: number, m: number) => Math.round((s / m) * 100);

    return (
        <Card>
            <CardHeader className="pb-3">
                <CardTitle className="flex items-center gap-2">
                    <Award className="h-5 w-5 text-primary" />
                    Score d'Opportunité M&A
                </CardTitle>
            </CardHeader>
            <CardContent className="space-y-4">

                {/* Ligne principale : score à gauche, critères à droite */}
                <div className="flex gap-6">

                    {/* Colonne gauche — score */}
                    <div className="flex flex-col items-center justify-center gap-2 shrink-0 w-36 border-r pr-6">
                        <div className="flex items-baseline gap-1">
                            <span className={`text-5xl font-bold leading-none ${getScoreColor(score.score)}`}>
                                {score.score}
                            </span>
                            <span className="text-xl text-muted-foreground">/100</span>
                        </div>
                        <div className={`rounded-full border px-2.5 py-0.5 text-xs font-medium text-center ${getLevelColor(score.level)}`}>
                            {getLevelLabel(score.level)}
                        </div>
                        <div className="text-center">
                            <p className="text-xs text-muted-foreground">Confiance</p>
                            <p className="text-sm font-semibold">
                                {score.confidence === 'high' ? 'Élevée'
                                    : score.confidence === 'medium' ? 'Moyenne'
                                    : 'Faible'}
                            </p>
                        </div>
                    </div>

                    {/* Colonne droite — critères */}
                    <div className="flex-1 space-y-2.5 min-w-0">
                        {Object.entries(score.criteria_details).map(([name, criterion]) => {
                            const p = pct(criterion.score, criterion.max);
                            return (
                                <div key={name}>
                                    <div className="flex items-center justify-between mb-1 gap-2">
                                        <div className="flex items-center gap-1.5 text-xs font-medium capitalize min-w-0">
                                            {getCriterionIcon(name)}
                                            <span className="truncate">{name}</span>
                                        </div>
                                        <span className="text-xs text-muted-foreground shrink-0 tabular-nums">
                                            {criterion.score}/{criterion.max}
                                        </span>
                                    </div>
                                    <div className="h-2 w-full overflow-hidden rounded-full bg-secondary">
                                        <div
                                            className={`h-full transition-all ${getBarColor(p)}`}
                                            style={{ width: `${p}%` }}
                                        />
                                    </div>
                                    <p className="mt-0.5 text-xs text-muted-foreground truncate">{criterion.details}</p>
                                </div>
                            );
                        })}
                    </div>
                </div>

                {/* Recommandation — pleine largeur */}
                <div className="rounded-lg bg-muted/50 px-4 py-3">
                    <p className="text-xs font-semibold text-muted-foreground uppercase tracking-wide mb-1">Recommandation</p>
                    <p className="text-sm leading-relaxed">{score.recommendation}</p>
                </div>

                {/* Footer */}
                <p className="text-xs text-muted-foreground border-t pt-3">
                    Calculé le{' '}
                    {new Date(score.calculated_at).toLocaleDateString('fr-FR', {
                        day: 'numeric',
                        month: 'long',
                        year: 'numeric',
                    })}
                    {' '}à{' '}
                    {new Date(score.calculated_at).toLocaleTimeString('fr-FR', {
                        hour: '2-digit',
                        minute: '2-digit',
                    })}
                </p>
            </CardContent>
        </Card>
    );
}
