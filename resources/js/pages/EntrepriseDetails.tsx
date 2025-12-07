import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { HealthStatusCard } from '@/components/entreprise-details/HealthStatusCard';
import { CompanyInfoCard } from '@/components/entreprise-details/CompanyInfoCard';
import { AnnouncementsList } from '@/components/entreprise-details/AnnouncementsList';
import { ArrowLeft } from 'lucide-react';
import React from 'react';
import type { Company } from '@/types';

interface EntrepriseDetailsProps {
    company: Company;
}

function EntrepriseDetails({ company }: EntrepriseDetailsProps) {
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

                {/* Carte informations générales */}
                <CompanyInfoCard company={company} />

                {/* Annonces BODACC */}
                <AnnouncementsList annonces={company.annonces || []} />
            </div>
        </AppSidebarLayout>
    );
}

export default EntrepriseDetails;
