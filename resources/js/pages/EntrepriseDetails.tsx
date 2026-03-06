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
import { ArrowLeft } from 'lucide-react';
import React, { useState, useEffect } from 'react';
import type { Company } from '@/types';

interface EntrepriseDetailsProps {
    company: Company;
}

interface EnrichmentData {
    difficulty_reasons: any[];
    procedure_timeline: any[];
    financial_data: any[];
    officers: any[];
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

    useEffect(() => {
        fetch(`/api/companies/${company.id}/enrichment`)
            .then(res => res.json())
            .then(data => {
                setEnrichmentData(data);
                setIsLoading(false);
            })
            .catch(err => {
                console.error('Failed to load enrichment data:', err);
                setIsLoading(false);
            });
    }, [company.id]);

    return (
        <AppSidebarLayout>
            <div className="space-y-6">
                {/* Header avec bouton retour */}
                <div className="flex items-center gap-4">
                    <a
                        href="/entreprise"
                        className="inline-flex items-center gap-2 rounded-md border bg-background px-3 py-2 text-sm font-medium hover:bg-accent"
                    >
                        <ArrowLeft className="h-4 w-4" />
                        Retour
                    </a>
                    <div>
                        <h2 className="text-2xl font-bold">{company.name}</h2>
                        <p className="text-sm text-muted-foreground">
                            SIREN: {company.siren}
                        </p>
                    </div>
                </div>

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
