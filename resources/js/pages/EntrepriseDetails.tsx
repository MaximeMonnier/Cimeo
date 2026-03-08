import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { HealthStatusCard } from '@/components/entreprise-details/HealthStatusCard';
import { CompanyInfoCard } from '@/components/entreprise-details/CompanyInfoCard';
import { AnnouncementsList } from '@/components/entreprise-details/AnnouncementsList';
import { DifficultyReasonsCard } from '@/components/entreprise-details/DifficultyReasonsCard';
import { ProcedureTimelineCard } from '@/components/entreprise-details/ProcedureTimelineCard';
import { FinancialDataCard } from '@/components/entreprise-details/FinancialDataCard';
import { OfficersListCard } from '@/components/entreprise-details/OfficersListCard';
import { OpportunityScoreCard } from '@/components/company/OpportunityScoreCard';
import ValuationCard from '@/components/company/ValuationCard';
import { Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import React, { useState, useEffect } from 'react';
import type { Company } from '@/types';

interface EntrepriseDetailsProps {
    company: Company;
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

interface EnrichmentData {
    difficulty_reasons: DifficultyReason[];
    procedure_timeline: ProcedureEvent[];
    financial_data: FinancialEntry[];
    officers: Officer[];
    documents: any[];
    valuation: any;
    enrichment_stats: {
        has_difficulty_reasons: boolean;
        has_timeline: boolean;
        has_financials: boolean;
        has_officers: boolean;
        has_valuation: boolean;
        last_enriched: string | null;
    };
}

function EntrepriseDetails({ company }: EntrepriseDetailsProps) {
    const [enrichmentData, setEnrichmentData] = useState<EnrichmentData | null>(null);
    const [isLoading, setIsLoading] = useState(true);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        const controller = new AbortController();

        fetch(`/api/companies/${company.id}/enrichment`, { signal: controller.signal })
            .then(res => {
                if (!res.ok) throw new Error(`HTTP ${res.status}`);
                return res.json();
            })
            .then(data => {
                setEnrichmentData(data);
                setIsLoading(false);
            })
            .catch(err => {
                if (err.name === 'AbortError') return; // Navigation, ignorer
                console.error('Failed to load enrichment data:', err);
                setIsLoading(false);
                setError('Impossible de charger les données d\'enrichissement.');
            });

        return () => controller.abort();
    }, [company.id]);

    return (
        <AppSidebarLayout>
            <div className="space-y-6">
                {/* Header avec bouton retour */}
                <div className="flex items-center gap-4">
                    <Link
                        href="/entreprise"
                        className="inline-flex items-center gap-2 rounded-md border bg-background px-3 py-2 text-sm font-medium hover:bg-accent"
                    >
                        <ArrowLeft className="h-4 w-4" />
                        Retour
                    </Link>
                    <div>
                        <h2 className="text-2xl font-bold">{company.name}</h2>
                        <p className="text-sm text-muted-foreground">
                            SIREN: {company.siren}
                        </p>
                    </div>
                </div>

                {/* Erreur de chargement enrichissement */}
                {error && (
                    <div className="rounded-md border border-destructive/30 bg-destructive/10 px-4 py-3 text-sm text-destructive">
                        {error}
                    </div>
                )}

                {/* Carte statut santé */}
                <HealthStatusCard company={company} />

                {/* Score d'opportunité M&A */}
                <OpportunityScoreCard score={company.opportunity_score || null} />

                {/* Valorisation estimée */}
                {!isLoading && enrichmentData && (
                    <ValuationCard valuation={enrichmentData.valuation} />
                )}

                {/* Carte informations générales */}
                <CompanyInfoCard company={company} />

                {/* Données enrichies */}
                {!isLoading && enrichmentData && (
                    <>
                        {/* Raisons des difficultés */}
                        {enrichmentData.difficulty_reasons.length > 0 && (
                            <DifficultyReasonsCard reasons={enrichmentData.difficulty_reasons} />
                        )}

                        {/* Timeline des procédures */}
                        {enrichmentData.procedure_timeline.length > 0 && (
                            <ProcedureTimelineCard events={enrichmentData.procedure_timeline} />
                        )}

                        {/* Données financières */}
                        {enrichmentData.financial_data.length > 0 && (
                            <FinancialDataCard data={enrichmentData.financial_data} />
                        )}

                        {/* Dirigeants */}
                        {enrichmentData.officers.length > 0 && (
                            <OfficersListCard officers={enrichmentData.officers} />
                        )}
                    </>
                )}

                {/* Annonces BODACC */}
                <AnnouncementsList annonces={company.bodacc_announcements || []} />
            </div>
        </AppSidebarLayout>
    );
}

export default EntrepriseDetails;
