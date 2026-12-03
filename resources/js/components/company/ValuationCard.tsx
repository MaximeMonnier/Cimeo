import {
    Accordion,
    AccordionContent,
    AccordionItem,
    AccordionTrigger,
} from '@/components/ui/accordion';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { estEstimee, NON_ESTIMABLE } from '@/lib/utils';
import {
    Activity,
    AlertCircle,
    BarChart3,
    CheckCircle2,
    Euro,
    FileText,
    Percent,
    TrendingUp,
    Users,
} from 'lucide-react';

interface MethodDetails {
    effectifs?: number;
    secteur?: string;
    prix_par_employe?: number;
    valeur_base?: number;
    coefficient_sante?: number;
    ajustement_difficultes?: number;
    ajustement_financier?: number;
    coefficient_final?: number;
    [key: string]: unknown;
}

interface ValuationDetail {
    method: string;
    min: number;
    median: number;
    max: number;
    confidence: string;
    details: MethodDetails;
}

interface Valuation {
    valuation_min: number | null;
    valuation_median: number | null;
    valuation_max: number | null;
    confidence: string;
    methods_used: string[];
    explanation: string | null;
    details: ValuationDetail[] | null;
}

interface ValuationCardProps {
    valuation: Valuation | null;
}

const formatCurrency = (value: number) =>
    new Intl.NumberFormat('fr-FR', {
        style: 'currency',
        currency: 'EUR',
        maximumFractionDigits: 0,
    }).format(value);

const getConfidenceBadge = (confidence: string) => {
    const colors: Record<string, string> = {
        high: 'bg-green-100 text-green-800 border-green-200',
        medium: 'bg-yellow-100 text-yellow-800 border-yellow-200',
        low: 'bg-red-100 text-red-800 border-red-200',
    };
    const labels: Record<string, string> = {
        high: 'Confiance élevée',
        medium: 'Confiance moyenne',
        low: 'Confiance faible',
    };
    return (
        <Badge variant="outline" className={colors[confidence] ?? colors.low}>
            {labels[confidence] ?? confidence}
        </Badge>
    );
};

const getConfidenceIcon = (confidence: string) => {
    if (confidence === 'high')
        return <CheckCircle2 className="h-5 w-5 text-green-600" />;
    if (confidence === 'medium')
        return <TrendingUp className="h-5 w-5 text-yellow-600" />;
    return <AlertCircle className="h-5 w-5 text-red-600" />;
};

/* ── Barre de progression colorée ─────────────────────────────── */
function CoefficientBar({
    label,
    value,
    maxValue = 1,
    icon,
    description,
}: {
    label: string;
    value: number;
    maxValue?: number;
    icon: React.ReactNode;
    description?: string;
}) {
    const pct = Math.min(100, Math.round((value / maxValue) * 100));
    const barColor =
        pct >= 80
            ? 'bg-green-500'
            : pct >= 60
              ? 'bg-blue-500'
              : pct >= 40
                ? 'bg-yellow-500'
                : 'bg-red-500';

    const valueFormatted =
        value === 1
            ? '×1.0 (neutre)'
            : value > 1
              ? `×${value.toFixed(2)} (+${Math.round((value - 1) * 100)}%)`
              : `×${value.toFixed(2)} (−${Math.round((1 - value) * 100)}%)`;

    return (
        <div>
            <div className="mb-1 flex items-center justify-between">
                <div className="flex items-center gap-2">
                    {icon}
                    <span className="text-sm font-medium">{label}</span>
                </div>
                <span className="text-sm text-muted-foreground">
                    {valueFormatted}
                </span>
            </div>
            <div className="mb-1 h-2 w-full overflow-hidden rounded-full bg-secondary">
                <div
                    className={`h-full transition-all ${barColor}`}
                    style={{ width: `${pct}%` }}
                />
            </div>
            {description && (
                <p className="text-xs text-muted-foreground">{description}</p>
            )}
        </div>
    );
}

const HEALTH_LABELS: Record<string, string> = {
    '0.2': 'Liquidation judiciaire — actifs en vente forcée',
    '0.5': 'Redressement judiciaire — restructuration en cours',
    '0.65': 'Procédure collective — situation précaire',
    '0.75': 'Difficultés identifiées',
    '1.0': 'Entreprise saine',
};

function getHealthDescription(coeff?: number): string {
    if (coeff === undefined) return '';
    const key = coeff.toFixed(1);
    return (
        HEALTH_LABELS[key] ??
        HEALTH_LABELS[coeff.toFixed(2)] ??
        `Coefficient ${coeff.toFixed(2)}`
    );
}

/* ── Détail par méthode ───────────────────────────────────────── */
function MethodBreakdown({ detail }: { detail: ValuationDetail }) {
    const d = detail.details;
    const hasCoefficients =
        d.coefficient_sante !== undefined ||
        d.ajustement_difficultes !== undefined ||
        d.ajustement_financier !== undefined;

    return (
        <div className="space-y-4 rounded-lg border p-4">
            {/* En-tête méthode */}
            <div className="flex items-center justify-between">
                <h4 className="text-sm font-semibold">{detail.method}</h4>
                {getConfidenceBadge(detail.confidence)}
            </div>

            {/* Fourchette */}
            <div className="grid grid-cols-3 gap-2 text-center text-sm">
                <div className="rounded-md bg-muted/40 px-2 py-1.5">
                    <div className="mb-0.5 text-xs text-muted-foreground">
                        Min
                    </div>
                    <div className="font-medium">
                        {formatCurrency(detail.min)}
                    </div>
                </div>
                <div className="rounded-md bg-primary/10 px-2 py-1.5 ring-1 ring-primary/20">
                    <div className="mb-0.5 text-xs text-muted-foreground">
                        Médiane
                    </div>
                    <div className="font-semibold text-primary">
                        {formatCurrency(detail.median)}
                    </div>
                </div>
                <div className="rounded-md bg-muted/40 px-2 py-1.5">
                    <div className="mb-0.5 text-xs text-muted-foreground">
                        Max
                    </div>
                    <div className="font-medium">
                        {formatCurrency(detail.max)}
                    </div>
                </div>
            </div>

            {/* Facteurs de calcul — barres visuelles */}
            {hasCoefficients && (
                <div className="space-y-3 pt-1">
                    <div className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                        Facteurs d'ajustement
                    </div>

                    {d.coefficient_sante !== undefined && (
                        <CoefficientBar
                            label="Santé de l'entreprise"
                            value={d.coefficient_sante}
                            maxValue={1}
                            icon={
                                <Activity className="h-4 w-4 text-muted-foreground" />
                            }
                            description={getHealthDescription(
                                d.coefficient_sante,
                            )}
                        />
                    )}

                    {d.ajustement_difficultes !== undefined &&
                        d.ajustement_difficultes !== 1 && (
                            <CoefficientBar
                                label="Raisons de difficulté"
                                value={d.ajustement_difficultes}
                                maxValue={1}
                                icon={
                                    <AlertCircle className="h-4 w-4 text-muted-foreground" />
                                }
                                description={
                                    d.ajustement_difficultes < 1
                                        ? `Pénalité de −${Math.round((1 - d.ajustement_difficultes) * 100)}% pour les difficultés identifiées`
                                        : 'Aucune difficulté identifiée'
                                }
                            />
                        )}

                    {d.ajustement_financier !== undefined &&
                        d.ajustement_financier !== 1 && (
                            <CoefficientBar
                                label="Données financières"
                                value={d.ajustement_financier}
                                maxValue={1.3}
                                icon={
                                    <BarChart3 className="h-4 w-4 text-muted-foreground" />
                                }
                                description={
                                    d.ajustement_financier > 1
                                        ? `Bonus de +${Math.round((d.ajustement_financier - 1) * 100)}% — entreprise rentable`
                                        : `Malus de −${Math.round((1 - d.ajustement_financier) * 100)}% — dette ou liquidité dégradée`
                                }
                            />
                        )}

                    {d.coefficient_final !== undefined && (
                        <CoefficientBar
                            label="Impact global"
                            value={d.coefficient_final}
                            maxValue={1}
                            icon={
                                <Percent className="h-4 w-4 text-muted-foreground" />
                            }
                            description={`La valeur de base est réduite à ${Math.round(d.coefficient_final * 100)}% de sa valeur nominale`}
                        />
                    )}
                </div>
            )}

            {/* Base de calcul */}
            {(d.effectifs !== undefined || d.valeur_base !== undefined) && (
                <div className="flex flex-wrap gap-3 border-t pt-1 text-sm">
                    {d.effectifs !== undefined && (
                        <div className="flex items-center gap-1.5 text-muted-foreground">
                            <Users className="h-3.5 w-3.5" />
                            <span>{d.effectifs} employés</span>
                        </div>
                    )}
                    {d.prix_par_employe !== undefined && (
                        <div className="flex items-center gap-1.5 text-muted-foreground">
                            <Euro className="h-3.5 w-3.5" />
                            <span>
                                {formatCurrency(d.prix_par_employe)}/employé
                                (secteur)
                            </span>
                        </div>
                    )}
                    {d.valeur_base !== undefined && (
                        <div className="flex items-center gap-1.5 text-muted-foreground">
                            <TrendingUp className="h-3.5 w-3.5" />
                            <span>Base : {formatCurrency(d.valeur_base)}</span>
                        </div>
                    )}
                </div>
            )}
        </div>
    );
}

export default function ValuationCard({ valuation }: ValuationCardProps) {
    if (!valuation || !estEstimee(valuation)) {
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
                            {NON_ESTIMABLE} : données insuffisantes pour
                            calculer une valorisation.
                        </p>
                    </div>
                </CardContent>
            </Card>
        );
    }

    const details = valuation.details ?? [];
    const hasDetails = details.length > 0;
    const isMultiMethod = details.length > 1;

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
                        <div className="mb-2 text-sm text-muted-foreground">
                            Valeur médiane estimée
                        </div>
                        <div className="text-4xl font-bold text-primary">
                            {formatCurrency(valuation.valuation_median)}
                        </div>
                        <div className="mt-2 text-sm text-muted-foreground">
                            Fourchette :{' '}
                            <span className="font-medium">
                                {formatCurrency(valuation.valuation_min)}
                            </span>{' '}
                            –{' '}
                            <span className="font-medium">
                                {formatCurrency(valuation.valuation_max)}
                            </span>
                        </div>
                    </div>

                    {/* Barre de plage */}
                    <div className="relative pt-1">
                        <div className="h-3 w-full overflow-hidden rounded-full bg-secondary">
                            <div
                                className="h-full bg-gradient-to-r from-primary/60 via-primary to-primary/60"
                                style={{ width: '100%' }}
                            />
                        </div>
                        <div className="mt-1.5 flex justify-between text-xs text-muted-foreground">
                            <span>
                                {formatCurrency(valuation.valuation_min)}
                            </span>
                            <span>
                                {formatCurrency(valuation.valuation_max)}
                            </span>
                        </div>
                    </div>

                    {/* Détail par méthode — visible directement */}
                    {hasDetails && (
                        <div className="space-y-3">
                            <div className="flex items-center justify-between">
                                <h4 className="text-sm font-semibold">
                                    {isMultiMethod
                                        ? `${details.length} méthodes appliquées — moyenne pondérée`
                                        : 'Méthode de valorisation'}
                                </h4>
                                {isMultiMethod && (
                                    <span className="text-xs text-muted-foreground">
                                        Résultat = moyenne des méthodes
                                    </span>
                                )}
                            </div>
                            {details.map((detail, i) => (
                                <MethodBreakdown key={i} detail={detail} />
                            ))}
                        </div>
                    )}

                    {/* Explication textuelle */}
                    {valuation.explanation && (
                        <div className="rounded-lg bg-muted/50 p-3">
                            <div className="flex items-start gap-2">
                                <FileText className="mt-0.5 h-4 w-4 shrink-0 text-muted-foreground" />
                                <p className="text-sm text-muted-foreground">
                                    {valuation.explanation}
                                </p>
                            </div>
                        </div>
                    )}

                    {/* Méthodologie & Sources */}
                    <Accordion type="single" collapsible className="w-full">
                        <AccordionItem value="methodology">
                            <AccordionTrigger className="text-sm font-medium">
                                D'où viennent ces chiffres ?
                            </AccordionTrigger>
                            <AccordionContent>
                                <div className="space-y-4 pt-2 text-xs">
                                    {/* Données sources */}
                                    <div>
                                        <p className="mb-2 text-sm font-semibold">
                                            Sources des données d'entrée
                                        </p>
                                        <div className="space-y-2">
                                            <div className="flex gap-2 rounded-md border bg-blue-50/50 px-3 py-2 dark:bg-blue-950/20">
                                                <span className="w-28 shrink-0 font-medium text-blue-700 dark:text-blue-400">
                                                    Effectifs
                                                </span>
                                                <span className="text-muted-foreground">
                                                    Annuaire Entreprises (API
                                                    Recherche Entreprises,
                                                    source INSEE/DGEFP) —
                                                    données publiques
                                                    officielles.
                                                </span>
                                            </div>
                                            <div className="flex gap-2 rounded-md border bg-blue-50/50 px-3 py-2 dark:bg-blue-950/20">
                                                <span className="w-28 shrink-0 font-medium text-blue-700 dark:text-blue-400">
                                                    CA & Bilan
                                                </span>
                                                <span className="text-muted-foreground">
                                                    Pappers — dépôts légaux au
                                                    Greffe du Tribunal de
                                                    Commerce (comptes annuels
                                                    certifiés). Disponible
                                                    uniquement si l'entreprise a
                                                    été enrichie via Pappers.
                                                </span>
                                            </div>
                                            <div className="flex gap-2 rounded-md border bg-blue-50/50 px-3 py-2 dark:bg-blue-950/20">
                                                <span className="w-28 shrink-0 font-medium text-blue-700 dark:text-blue-400">
                                                    Statut santé
                                                </span>
                                                <span className="text-muted-foreground">
                                                    BODACC (Bulletin Officiel
                                                    des Annonces Civiles et
                                                    Commerciales) — publications
                                                    légales officielles des
                                                    procédures judiciaires.
                                                </span>
                                            </div>
                                            <div className="flex gap-2 rounded-md border bg-blue-50/50 px-3 py-2 dark:bg-blue-950/20">
                                                <span className="w-28 shrink-0 font-medium text-blue-700 dark:text-blue-400">
                                                    Code NAF
                                                </span>
                                                <span className="text-muted-foreground">
                                                    SIRENE (INSEE) — registre
                                                    national des entreprises.
                                                </span>
                                            </div>
                                        </div>
                                    </div>

                                    {/* Multiples sectoriels */}
                                    <div>
                                        <p className="mb-2 text-sm font-semibold">
                                            Multiples sectoriels — paramètres
                                            internes
                                        </p>
                                        <p className="mb-2 text-muted-foreground">
                                            Les multiples (prix par employé,
                                            multiple de CA) sont des{' '}
                                            <strong>
                                                estimations internes
                                            </strong>{' '}
                                            calibrées sur des pratiques
                                            observées dans les transactions M&A
                                            de PME françaises. Ils ne
                                            proviennent pas d'une base de
                                            données externe officielle.
                                        </p>
                                        <div className="space-y-1.5 rounded-md border bg-muted/30 p-3">
                                            <div className="flex justify-between">
                                                <span className="text-muted-foreground">
                                                    Tech / Informatique (NAF
                                                    62-63)
                                                </span>
                                                <span className="font-medium">
                                                    90 000–100 000 €/employé ·
                                                    ×1.3–1.5 CA
                                                </span>
                                            </div>
                                            <div className="flex justify-between">
                                                <span className="text-muted-foreground">
                                                    Conseil / Services B2B (NAF
                                                    70-74)
                                                </span>
                                                <span className="font-medium">
                                                    70 000–80 000 €/employé ·
                                                    ×0.9–1.2 CA
                                                </span>
                                            </div>
                                            <div className="flex justify-between">
                                                <span className="text-muted-foreground">
                                                    Industrie / Fabrication (NAF
                                                    10-33)
                                                </span>
                                                <span className="font-medium">
                                                    90 000–110 000 €/employé ·
                                                    ×0.6–1.2 CA
                                                </span>
                                            </div>
                                            <div className="flex justify-between">
                                                <span className="text-muted-foreground">
                                                    Construction (NAF 41-43)
                                                </span>
                                                <span className="font-medium">
                                                    65 000–75 000 €/employé ·
                                                    ×0.5–0.7 CA
                                                </span>
                                            </div>
                                            <div className="flex justify-between">
                                                <span className="text-muted-foreground">
                                                    Commerce de détail (NAF 47)
                                                </span>
                                                <span className="font-medium">
                                                    50 000 €/employé · ×0.3 CA
                                                </span>
                                            </div>
                                            <div className="flex justify-between">
                                                <span className="text-muted-foreground">
                                                    Restauration (NAF 56)
                                                </span>
                                                <span className="font-medium">
                                                    40 000 €/employé · ×0.5 CA
                                                </span>
                                            </div>
                                        </div>
                                    </div>

                                    {/* Décotes judiciaires */}
                                    <div>
                                        <p className="mb-2 text-sm font-semibold">
                                            Décotes judiciaires — raisonnement
                                            interne
                                        </p>
                                        <p className="mb-2 text-muted-foreground">
                                            Ces coefficients traduisent la
                                            réduction de valeur liée au contexte
                                            judiciaire. En liquidation, les
                                            actifs sont vendus en urgence (vente
                                            forcée, acheteurs peu nombreux) ; en
                                            redressement, une restructuration
                                            est possible ce qui préserve
                                            davantage de valeur.
                                        </p>
                                        <div className="space-y-1.5 rounded-md border bg-muted/30 p-3">
                                            <div className="flex justify-between">
                                                <span className="text-muted-foreground">
                                                    Liquidation judiciaire
                                                </span>
                                                <span className="font-medium text-red-600">
                                                    ×0.15–0.30 — vente forcée
                                                    d'actifs
                                                </span>
                                            </div>
                                            <div className="flex justify-between">
                                                <span className="text-muted-foreground">
                                                    Redressement judiciaire
                                                </span>
                                                <span className="font-medium text-orange-600">
                                                    ×0.40–0.65 — restructuration
                                                    en cours
                                                </span>
                                            </div>
                                            <div className="flex justify-between">
                                                <span className="text-muted-foreground">
                                                    Procédure collective
                                                </span>
                                                <span className="font-medium text-yellow-600">
                                                    ×0.60–0.75 — situation
                                                    précaire
                                                </span>
                                            </div>
                                            <div className="flex justify-between">
                                                <span className="text-muted-foreground">
                                                    Difficultés identifiées
                                                </span>
                                                <span className="font-medium text-amber-600">
                                                    ×0.75–0.85 — risque détecté
                                                </span>
                                            </div>
                                            <div className="flex justify-between">
                                                <span className="text-muted-foreground">
                                                    Entreprise saine
                                                </span>
                                                <span className="font-medium text-green-600">
                                                    ×1.0 — valeur nominale
                                                </span>
                                            </div>
                                        </div>
                                    </div>

                                    {/* Données brutes */}
                                    {hasDetails && (
                                        <div>
                                            <p className="mb-2 text-sm font-semibold">
                                                Données brutes du calcul
                                            </p>
                                            <div className="space-y-2">
                                                {details.map((detail, i) => (
                                                    <div
                                                        key={i}
                                                        className="space-y-1.5 rounded-md border p-2.5"
                                                    >
                                                        <p className="font-medium">
                                                            {detail.method}
                                                        </p>
                                                        {Object.entries(
                                                            detail.details,
                                                        ).map(
                                                            ([key, value]) => (
                                                                <div
                                                                    key={key}
                                                                    className="flex justify-between"
                                                                >
                                                                    <span className="text-muted-foreground">
                                                                        {key
                                                                            .replace(
                                                                                /_/g,
                                                                                ' ',
                                                                            )
                                                                            .replace(
                                                                                /\b\w/g,
                                                                                (
                                                                                    l,
                                                                                ) =>
                                                                                    l.toUpperCase(),
                                                                            )}
                                                                    </span>
                                                                    <span className="font-medium">
                                                                        {typeof value ===
                                                                        'number'
                                                                            ? value >
                                                                              100
                                                                                ? formatCurrency(
                                                                                      value,
                                                                                  )
                                                                                : value
                                                                            : String(
                                                                                  value ??
                                                                                      '—',
                                                                              )}
                                                                    </span>
                                                                </div>
                                                            ),
                                                        )}
                                                    </div>
                                                ))}
                                            </div>
                                        </div>
                                    )}
                                </div>
                            </AccordionContent>
                        </AccordionItem>
                    </Accordion>

                    {/* Avertissement */}
                    <div className="rounded-lg border border-amber-200 bg-amber-50/50 p-3 dark:border-amber-800 dark:bg-amber-950/20">
                        <p className="text-xs text-amber-800 dark:text-amber-300">
                            <strong>Avertissement :</strong> Cette estimation
                            combine des données publiques officielles (BODACC,
                            INSEE, Greffe) et des paramètres sectoriels internes
                            non audités. Elle ne constitue pas une expertise de
                            valorisation, un audit, ni une recommandation
                            d'investissement. Une due diligence complète est
                            indispensable avant toute décision.
                        </p>
                    </div>
                </div>
            </CardContent>
        </Card>
    );
}
