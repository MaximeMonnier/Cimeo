import { OpportunityScoreCard } from '@/components/company/OpportunityScoreCard';
import ValuationCard from '@/components/company/ValuationCard';
import { AnnouncementsList } from '@/components/entreprise-details/AnnouncementsList';
import { CompanyInfoCard } from '@/components/entreprise-details/CompanyInfoCard';
import { DifficultyReasonsCard } from '@/components/entreprise-details/DifficultyReasonsCard';
import { FinancialDataCard } from '@/components/entreprise-details/FinancialDataCard';
import { HealthStatusCard } from '@/components/entreprise-details/HealthStatusCard';
import { OfficersListCard } from '@/components/entreprise-details/OfficersListCard';
import { ProcedureTimelineCard } from '@/components/entreprise-details/ProcedureTimelineCard';
import { PublicContractsCard } from '@/components/entreprise-details/PublicContractsCard';
import { Button } from '@/components/ui/button';
import { useCsrfToken } from '@/hooks/useCsrfToken';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import type { Company } from '@/types';
import { Link } from '@inertiajs/react';
import {
    ArrowLeft,
    BookMarked,
    CheckCircle2,
    Database,
    FileDown,
    Gavel,
    Loader2,
    RefreshCw,
    Star,
    TrendingUp,
} from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';

interface EntrepriseDetailsProps {
    // `inpi_enriched_at` : colonne de `companies` sérialisée par la page, absente du type partagé.
    company: Company & { inpi_enriched_at?: string | null };
    isFavorite: boolean;
}

interface DifficultyReason {
    id: number;
    reason: string;
    confidence: number;
    source_type: string | null;
    source_excerpt: string | null;
    detected_date: string | null;
}

interface ProcedureEvent {
    id: number;
    event_type: string;
    event_date: string | null;
    description: string | null;
    court_name: string | null;
    case_number: string | null;
}

interface FinancialEntry {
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

interface Officer {
    id: number;
    full_name: string;
    role: string | null;
    role_type: string | null;
    appointment_date: string | null;
}

interface CompanyDocument {
    id: number;
    document_type:
        | 'financial_statement'
        | 'judgment'
        | 'notice'
        | 'act'
        | 'other';
    title: string;
    description: string | null;
    document_date: string | null;
    url: string | null;
    file_path?: string | null;
    source: string | null;
}

interface ValuationMethodDetails {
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
    details: ValuationMethodDetails;
}

interface CompanyValuation {
    id: number;
    valuation_min: number;
    valuation_median: number;
    valuation_max: number;
    confidence: string;
    methods_used: string[];
    explanation: string | null;
    details: ValuationDetail[] | null;
    calculated_at: string;
}

interface PublicContract {
    id: number;
    montant: number | null;
    duree_mois: number | null;
    date_notification: string | null;
    date_fin_estimee: string | null;
    objet: string | null;
    acheteur_siret: string | null;
    modification_id: number;
    is_active: boolean;
}

interface ContractsStats {
    total: number;
    actifs: number;
    montant_total: number;
}

interface EnrichmentData {
    difficulty_reasons: DifficultyReason[];
    procedure_timeline: ProcedureEvent[];
    financial_data: FinancialEntry[];
    officers: Officer[];
    documents: CompanyDocument[];
    valuation: CompanyValuation | null;
    public_contracts: PublicContract[];
    contracts_stats: ContractsStats;
    enrichment_stats: {
        has_difficulty_reasons: boolean;
        has_timeline: boolean;
        has_financials: boolean;
        has_officers: boolean;
        has_valuation: boolean;
        has_public_contracts: boolean;
        last_enriched: string | null;
    };
}

function EntrepriseDetails({ company, isFavorite }: EntrepriseDetailsProps) {
    const [enrichmentData, setEnrichmentData] = useState<EnrichmentData | null>(
        null,
    );
    const [isLoading, setIsLoading] = useState(true);
    const [error, setError] = useState<string | null>(null);
    const [fav, setFav] = useState(isFavorite);
    const [favLoading, setFavLoading] = useState(false);
    const [enriching, setEnriching] = useState<
        'annuaire' | 'pappers' | 'inpi' | null
    >(null);
    const [enrichFeedback, setEnrichFeedback] = useState<{
        ok: boolean;
        msg: string;
    } | null>(null);
    const [enrichedTypes, setEnrichedTypes] = useState<Set<string>>(new Set());

    const csrf = useCsrfToken;

    const loadEnrichment = useCallback(() => {
        setIsLoading(true);
        fetch(`/api/companies/${company.id}/enrichment`)
            .then((res) => {
                if (!res.ok) throw new Error(`HTTP ${res.status}`);
                return res.json();
            })
            .then((data) => {
                setEnrichmentData(data);
                setIsLoading(false);
            })
            .catch((err) => {
                console.error('Failed to load enrichment data:', err);
                setIsLoading(false);
                setError("Impossible de charger les données d'enrichissement.");
            });
    }, [company.id]);

    useEffect(() => {
        loadEnrichment();
    }, [loadEnrichment]);

    const enrich = async (type: 'annuaire' | 'pappers' | 'inpi') => {
        setEnriching(type);
        setEnrichFeedback(null);
        try {
            const res = await fetch(
                `/api/companies/${company.siren}/enrich/${type}`,
                {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrf(),
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                    },
                },
            );
            const text = await res.text();
            let data: { message?: string; error?: string } = {};
            try {
                data = JSON.parse(text);
            } catch {
                /* réponse HTML inattendue */
            }
            if (res.ok) {
                setEnrichFeedback({
                    ok: true,
                    msg: data.message ?? 'Enrichissement réussi.',
                });
                setEnrichedTypes((prev) => new Set(prev).add(type));
                loadEnrichment();
            } else if (res.status === 419) {
                setEnrichFeedback({
                    ok: false,
                    msg: 'Session expirée. Rechargez la page.',
                });
            } else {
                setEnrichFeedback({
                    ok: false,
                    msg: data.message ?? data.error ?? `Erreur ${res.status}.`,
                });
            }
        } catch {
            setEnrichFeedback({
                ok: false,
                msg: 'Erreur réseau — vérifiez votre connexion.',
            });
        } finally {
            setEnriching(null);
        }
    };

    const toggleFavorite = async () => {
        setFavLoading(true);
        try {
            const res = await fetch(
                `/api/opportunites/${company.id}/favorite`,
                {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrf() },
                },
            );
            if (res.ok) {
                const data = await res.json();
                setFav(data.is_favorite);
            }
        } finally {
            setFavLoading(false);
        }
    };

    const handleExportPdf = () => {
        const date = new Date().toISOString().slice(0, 10);
        const slug = company.name
            .replace(/[^a-zA-Z0-9À-ÿ]/g, '_')
            .replace(/_+/g, '_')
            .toUpperCase();
        const filename = `Cimeo_${company.siren}_${slug}_${date}`;
        const prev = document.title;
        document.title = filename;
        let done = false;
        const restore = () => {
            if (done) return;
            done = true;
            document.title = prev;
            window.removeEventListener('afterprint', restore);
        };
        window.addEventListener('afterprint', restore);
        setTimeout(restore, 30000);
        window.print();
    };

    // Indicateurs "déjà enrichi"
    const annuaireDone =
        enrichedTypes.has('annuaire') ||
        !!(company.city || company.address || company.postal_code);
    const pappersDone =
        enrichedTypes.has('pappers') ||
        !!(
            enrichmentData?.enrichment_stats.has_financials ||
            enrichmentData?.enrichment_stats.has_officers
        );
    const inpiDone = enrichedTypes.has('inpi') || !!company.inpi_enriched_at;

    return (
        <AppSidebarLayout>
            <div className="space-y-6">
                {/* Header */}
                <div className="space-y-3">
                    {/* Header print-only — visible uniquement dans le PDF */}
                    <div className="hidden items-center gap-3 border-b pb-4 print:flex">
                        <div>
                            <h2 className="text-2xl font-bold">
                                {company.name}
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                SIREN : {company.siren}
                            </p>
                        </div>
                    </div>

                    <div className="flex items-center gap-4 print:hidden">
                        <Link
                            href="/entreprise"
                            className="inline-flex cursor-pointer items-center gap-2 rounded-md border bg-background px-3 py-2 text-sm font-medium hover:bg-accent"
                        >
                            <ArrowLeft className="h-4 w-4" />
                            Retour
                        </Link>
                        <div className="flex-1">
                            <h2 className="text-2xl font-bold">
                                {company.name}
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                SIREN: {company.siren}
                            </p>
                            {company.has_plan_cession && (
                                <span
                                    title="Une cession judiciaire de cette entreprise est officiellement ouverte (BODACC)"
                                    className="mt-1 inline-flex items-center gap-1 rounded bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-700"
                                >
                                    <Gavel className="h-3.5 w-3.5" />
                                    Plan de cession ouvert
                                </span>
                            )}
                        </div>
                    </div>

                    {/* Barre d'actions : enrichissement + favori */}
                    <div className="flex flex-wrap items-center gap-2 print:hidden">
                        <span className="text-xs font-medium text-muted-foreground">
                            Enrichir :
                        </span>

                        {/* Annuaire Entreprises */}
                        <button
                            onClick={() => enrich('annuaire')}
                            disabled={!!enriching}
                            title="Adresse, effectifs, NAF (gratuit)"
                            className="flex cursor-pointer items-center gap-1.5 rounded-md border px-3 py-1.5 text-xs font-medium transition-colors hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {enriching === 'annuaire' ? (
                                <Loader2 className="h-3 w-3 animate-spin" />
                            ) : annuaireDone ? (
                                <CheckCircle2 className="h-3 w-3 text-green-500" />
                            ) : (
                                <Database className="h-3 w-3" />
                            )}
                            Annuaire
                        </button>

                        {/* Pappers */}
                        <button
                            onClick={() => enrich('pappers')}
                            disabled={!!enriching}
                            title="Financiers + dirigeants (~0.10€)"
                            className="flex cursor-pointer items-center gap-1.5 rounded-md border px-3 py-1.5 text-xs font-medium transition-colors hover:border-violet-200 hover:bg-violet-50 hover:text-violet-700 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {enriching === 'pappers' ? (
                                <Loader2 className="h-3 w-3 animate-spin" />
                            ) : pappersDone ? (
                                <CheckCircle2 className="h-3 w-3 text-green-500" />
                            ) : (
                                <TrendingUp className="h-3 w-3" />
                            )}
                            Pappers
                            <span className="text-[10px] text-muted-foreground">
                                ~0.10€
                            </span>
                        </button>

                        {/* INPI */}
                        <button
                            onClick={() => enrich('inpi')}
                            disabled={!!enriching}
                            title="Capital, dirigeant, forme juridique (gratuit)"
                            className="flex cursor-pointer items-center gap-1.5 rounded-md border px-3 py-1.5 text-xs font-medium transition-colors hover:border-emerald-200 hover:bg-emerald-50 hover:text-emerald-700 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {enriching === 'inpi' ? (
                                <Loader2 className="h-3 w-3 animate-spin" />
                            ) : inpiDone ? (
                                <CheckCircle2 className="h-3 w-3 text-green-500" />
                            ) : (
                                <BookMarked className="h-3 w-3" />
                            )}
                            INPI
                        </button>

                        {/* Séparateur */}
                        <div className="mx-1 h-5 w-px bg-border" />

                        {/* Favori */}
                        <Button
                            variant={fav ? 'secondary' : 'outline'}
                            size="sm"
                            onClick={toggleFavorite}
                            disabled={favLoading}
                            title={
                                fav
                                    ? 'Retirer des favoris'
                                    : 'Ajouter aux favoris'
                            }
                            className="flex items-center gap-2"
                        >
                            <Star
                                className={`h-4 w-4 ${fav ? 'fill-yellow-400 text-yellow-400' : ''}`}
                            />
                            {fav ? 'Favori' : 'Ajouter aux favoris'}
                        </Button>

                        {/* Séparateur */}
                        <div className="mx-1 h-5 w-px bg-border" />

                        {/* Export PDF */}
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={handleExportPdf}
                            className="flex cursor-pointer items-center gap-2"
                            title="Exporter la fiche en PDF"
                        >
                            <FileDown className="h-4 w-4" />
                            Exporter PDF
                        </Button>
                    </div>

                    {/* Feedback enrichissement */}
                    {enrichFeedback && (
                        <div
                            className={`rounded-md px-3 py-2 text-sm print:hidden ${enrichFeedback.ok ? 'border border-green-200 bg-green-50 text-green-700' : 'border border-red-200 bg-red-50 text-red-700'}`}
                        >
                            {enrichFeedback.msg}
                        </div>
                    )}
                </div>

                {/* Erreur de chargement enrichissement */}
                {error && (
                    <div className="flex items-center justify-between rounded-md border border-destructive/30 bg-destructive/10 px-4 py-3 text-sm text-destructive">
                        <span>{error}</span>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={loadEnrichment}
                            className="ml-4 shrink-0 border-destructive/40 text-destructive hover:bg-destructive/10"
                        >
                            <RefreshCw className="mr-1 h-3 w-3" />
                            Réessayer
                        </Button>
                    </div>
                )}

                {/* 1. Statut de santé judiciaire */}
                <HealthStatusCard company={company} />

                {/* 2. Informations générales */}
                <CompanyInfoCard company={company} />

                {/* 3. Dirigeants & Mandataires — juste après l'identité */}
                {!isLoading &&
                    enrichmentData &&
                    enrichmentData.officers.length > 0 && (
                        <OfficersListCard officers={enrichmentData.officers} />
                    )}

                {/* 4. Score de reprise M&A */}
                <OpportunityScoreCard
                    score={company.opportunity_score || null}
                />

                {/* 5. Valorisation estimée */}
                {!isLoading && enrichmentData && (
                    <ValuationCard valuation={enrichmentData.valuation} />
                )}

                {/* 6. Situation judiciaire détaillée */}
                {!isLoading && enrichmentData && (
                    <>
                        {enrichmentData.difficulty_reasons.length > 0 && (
                            <DifficultyReasonsCard
                                reasons={enrichmentData.difficulty_reasons}
                            />
                        )}

                        {enrichmentData.procedure_timeline.length > 0 && (
                            <ProcedureTimelineCard
                                events={enrichmentData.procedure_timeline}
                            />
                        )}
                    </>
                )}

                {/* 7. Données financières */}
                {!isLoading &&
                    enrichmentData &&
                    enrichmentData.financial_data.length > 0 && (
                        <FinancialDataCard
                            data={enrichmentData.financial_data}
                        />
                    )}

                {/* 8. Marchés publics */}
                {!isLoading &&
                    enrichmentData &&
                    enrichmentData.public_contracts?.length > 0 && (
                        <PublicContractsCard
                            contracts={enrichmentData.public_contracts}
                            stats={enrichmentData.contracts_stats}
                        />
                    )}

                {/* 9. Annonces BODACC */}
                <AnnouncementsList
                    annonces={company.bodacc_announcements || []}
                />
            </div>
        </AppSidebarLayout>
    );
}

export default EntrepriseDetails;
