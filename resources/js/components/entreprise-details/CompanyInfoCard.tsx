import type { Company } from '@/types';
import { nafLabel } from '@/utils/nafUtils';
import { Building2, Calendar, MapPin, Users } from 'lucide-react';

interface CompanyInfoCardProps {
    company: Company;
}

export function CompanyInfoCard({ company }: CompanyInfoCardProps) {
    const formatDate = (dateString: string | null): string => {
        if (!dateString) return '-';
        return new Date(dateString).toLocaleDateString('fr-FR', {
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        });
    };

    // L'adresse de l'identité ne porte que la voie (ADR-013) : code postal et ville la suivent,
    // sauf sur une adresse de l'ancien code, qui les contient déjà.
    const commune = [company.postal_code, company.city]
        .filter(Boolean)
        .join(' ');
    const adresse = [
        company.address,
        company.address?.includes(commune) ? '' : commune,
    ]
        .filter(Boolean)
        .join(', ');

    return (
        <div className="rounded-lg border bg-card p-6 shadow-sm">
            <div className="mb-4 flex items-center gap-2">
                <Building2 className="h-5 w-5 text-primary" />
                <h3 className="text-xl font-semibold">
                    Informations générales
                </h3>
            </div>
            <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                <div>
                    <p className="text-sm text-muted-foreground">SIREN</p>
                    <p className="font-mono text-lg font-medium">
                        {company.siren}
                    </p>
                </div>
                <div>
                    <p className="text-sm text-muted-foreground">
                        Nom de l'entreprise
                    </p>
                    <p className="font-medium">{company.name}</p>
                </div>
                {company.activity && (
                    <div>
                        <p className="text-sm text-muted-foreground">
                            Activité
                        </p>
                        <p className="font-medium">{company.activity}</p>
                    </div>
                )}
                {company.category && (
                    <div>
                        <p className="text-sm text-muted-foreground">
                            Catégorie
                        </p>
                        <p className="font-medium">{company.category}</p>
                    </div>
                )}
                <div>
                    <p className="text-sm text-muted-foreground">Effectifs</p>
                    <p className="flex items-center gap-1 font-medium">
                        <Users className="h-4 w-4" />
                        {company.effectifs || 0}
                    </p>
                </div>
                {company.status && (
                    <div>
                        <p className="text-sm text-muted-foreground">Statut</p>
                        <p className="font-medium">{company.status}</p>
                    </div>
                )}
                {company.creation_date && (
                    <div>
                        <p className="text-sm text-muted-foreground">
                            Date de création
                        </p>
                        <p className="flex items-center gap-1 font-medium">
                            <Calendar className="h-4 w-4" />
                            {formatDate(company.creation_date)}
                        </p>
                    </div>
                )}
                {adresse && (
                    <div className="md:col-span-2">
                        <p className="text-sm text-muted-foreground">Adresse</p>
                        <p className="flex items-start gap-1 font-medium">
                            <MapPin className="mt-0.5 h-4 w-4" />
                            {adresse}
                        </p>
                    </div>
                )}
                {company.naf_code && (
                    <div className="md:col-span-2 lg:col-span-3">
                        <p className="text-sm text-muted-foreground">
                            Code APE / Label
                        </p>
                        <p className="font-medium">
                            {nafLabel(company.naf_code, company.ape_label)}
                        </p>
                    </div>
                )}
            </div>
        </div>
    );
}
