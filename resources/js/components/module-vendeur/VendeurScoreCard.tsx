import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { TrendingUp, User, Activity, Clock, ShoppingBag, BarChart2 } from 'lucide-react';

export interface VendeurCriterion {
    score: number;
    max: number;
    label: string;
    details: string;
}

export interface VendeurScoreData {
    score: number;
    level: string;
    confidence: string;
    criteria: Record<string, VendeurCriterion>;
    recommendation: string;
}

interface VendeurScoreCardProps {
    vendeurScore: VendeurScoreData | null;
}

const getLevelColor = (level: string) => {
    switch (level) {
        case 'tres_probable': return 'text-green-700 bg-green-50 border-green-300';
        case 'probable':      return 'text-blue-700 bg-blue-50 border-blue-300';
        case 'possible':      return 'text-yellow-700 bg-yellow-50 border-yellow-300';
        case 'faible':        return 'text-gray-600 bg-gray-50 border-gray-200';
        default:              return 'text-gray-600 bg-gray-50 border-gray-200';
    }
};

const getLevelLabel = (level: string) => {
    switch (level) {
        case 'tres_probable': return 'Très probable';
        case 'probable':      return 'Probable';
        case 'possible':      return 'Possible';
        case 'faible':        return 'Faible';
        default:              return 'Non calculé';
    }
};

const getScoreColor = (score: number) => {
    if (score >= 70) return 'text-green-600';
    if (score >= 50) return 'text-blue-600';
    if (score >= 30) return 'text-yellow-600';
    return 'text-gray-500';
};

const getBarColor = (pct: number) => {
    if (pct >= 70) return 'bg-green-500';
    if (pct >= 50) return 'bg-blue-500';
    if (pct >= 30) return 'bg-yellow-500';
    return 'bg-gray-400';
};

const getCriterionIcon = (key: string) => {
    switch (key) {
        case 'age_dirigeant':     return <User className="h-3.5 w-3.5 shrink-0" />;
        case 'intensite_signaux': return <Activity className="h-3.5 w-3.5 shrink-0" />;
        case 'type_signaux':      return <BarChart2 className="h-3.5 w-3.5 shrink-0" />;
        case 'anciennete':        return <Clock className="h-3.5 w-3.5 shrink-0" />;
        case 'secteur_cession':   return <ShoppingBag className="h-3.5 w-3.5 shrink-0" />;
        default:                  return <TrendingUp className="h-3.5 w-3.5 shrink-0" />;
    }
};

export function VendeurScoreCard({ vendeurScore }: VendeurScoreCardProps) {
    if (!vendeurScore) {
        return (
            <Card className="border-dashed">
                <CardHeader>
                    <CardTitle className="flex items-center gap-2 text-muted-foreground">
                        <TrendingUp className="h-5 w-5" />
                        Probabilité de cession
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <p className="text-sm text-muted-foreground">
                        Le score de probabilité de cession n'a pas encore été calculé.
                        Il sera disponible après le prochain passage du cron quotidien (00h30).
                    </p>
                </CardContent>
            </Card>
        );
    }

    const pct = (s: number, m: number) => (m > 0 ? Math.round((s / m) * 100) : 0);

    return (
        <Card>
            <CardHeader className="pb-3">
                <CardTitle className="flex items-center gap-2">
                    <TrendingUp className="h-5 w-5 text-primary" />
                    Probabilité de cession
                </CardTitle>
            </CardHeader>
            <CardContent className="space-y-4">

                {/* Ligne principale : score à gauche, critères à droite */}
                <div className="flex gap-6">

                    {/* Colonne gauche — score */}
                    <div className="flex flex-col items-center justify-center gap-2 shrink-0 w-36 border-r pr-6">
                        <div className="flex items-baseline gap-1">
                            <span className={`text-5xl font-bold leading-none ${getScoreColor(vendeurScore.score)}`}>
                                {vendeurScore.score}
                            </span>
                            <span className="text-xl text-muted-foreground">/100</span>
                        </div>
                        <div className={`rounded-full border px-2.5 py-0.5 text-xs font-medium text-center ${getLevelColor(vendeurScore.level)}`}>
                            {getLevelLabel(vendeurScore.level)}
                        </div>
                        <div className="text-center">
                            <p className="text-xs text-muted-foreground">Confiance</p>
                            <p className="text-sm font-semibold">
                                {vendeurScore.confidence === 'high' ? 'Élevée'
                                    : vendeurScore.confidence === 'medium' ? 'Moyenne'
                                    : 'Faible'}
                            </p>
                        </div>
                    </div>

                    {/* Colonne droite — critères */}
                    <div className="flex-1 space-y-2.5 min-w-0">
                        {Object.entries(vendeurScore.criteria).map(([key, criterion]) => {
                            const p = pct(criterion.score, criterion.max);
                            return (
                                <div key={key}>
                                    <div className="flex items-center justify-between mb-1 gap-2">
                                        <div className="flex items-center gap-1.5 text-xs font-medium min-w-0">
                                            {getCriterionIcon(key)}
                                            <span className="truncate">{criterion.label}</span>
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

                {/* Recommandation */}
                <div className="rounded-lg bg-muted/50 px-4 py-3">
                    <p className="text-xs font-semibold text-muted-foreground uppercase tracking-wide mb-1">Recommandation</p>
                    <p className="text-sm leading-relaxed">{vendeurScore.recommendation}</p>
                </div>
            </CardContent>
        </Card>
    );
}
