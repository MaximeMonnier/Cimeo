import { StatusBadge } from '@/components/common/StatusBadge';
import {
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Calendar, Users } from 'lucide-react';
import React from 'react';
import type { Company } from '@/types';

interface CompanyTableProps {
    companies: Company[];
    onRowClick: (siren: string) => void;
}

export function CompanyTable({ companies, onRowClick }: CompanyTableProps) {
    const formatDate = (dateString: string | null): string => {
        if (!dateString) return '-';
        return new Date(dateString).toLocaleDateString('fr-FR');
    };

    if (companies.length === 0) {
        return (
            <div className="rounded-lg border bg-card shadow-sm">
                <Table>
                    <TableCaption>Liste des entreprises enregistrées</TableCaption>
                    <TableHeader>
                        <TableRow>
                            <TableHead>SIREN</TableHead>
                            <TableHead>Nom</TableHead>
                            <TableHead>Statut</TableHead>
                            <TableHead>Activité</TableHead>
                            <TableHead className="text-right">Effectifs</TableHead>
                            <TableHead>Date création</TableHead>
                            <TableHead className="text-right">Annonces</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow>
                            <TableCell
                                colSpan={7}
                                className="text-center text-muted-foreground"
                            >
                                Aucune entreprise trouvée
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>
        );
    }

    return (
        <div className="rounded-lg border bg-card shadow-sm">
            <Table>
                <TableCaption>Liste des entreprises enregistrées</TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead>SIREN</TableHead>
                        <TableHead>Nom</TableHead>
                        <TableHead>Statut</TableHead>
                        <TableHead>Activité</TableHead>
                        <TableHead className="text-right">Effectifs</TableHead>
                        <TableHead>Date création</TableHead>
                        <TableHead className="text-right">Annonces</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {companies.map((company) => (
                        <TableRow
                            key={company.id}
                            onClick={() => onRowClick(company.siren)}
                            className="cursor-pointer transition-colors hover:bg-muted/50"
                        >
                            <TableCell className="font-mono text-sm">
                                {company.siren}
                            </TableCell>
                            <TableCell className="font-medium">
                                {company.name}
                            </TableCell>
                            <TableCell>
                                <StatusBadge
                                    healthStatus={company.health_status}
                                    isTarget={company.is_target}
                                />
                            </TableCell>
                            <TableCell>
                                <div className="max-w-xs truncate">
                                    {company.activity ||
                                        company.ape_label ||
                                        '-'}
                                </div>
                            </TableCell>
                            <TableCell className="text-right">
                                <div className="inline-flex items-center gap-1">
                                    <Users className="h-3 w-3" />
                                    {company.effectifs || 0}
                                </div>
                            </TableCell>
                            <TableCell>
                                <div className="inline-flex items-center gap-1 text-sm">
                                    <Calendar className="h-3 w-3" />
                                    {formatDate(company.creation_date)}
                                </div>
                            </TableCell>
                            <TableCell className="text-right">
                                <span className="inline-flex items-center rounded-full bg-primary/10 px-2 py-1 text-xs font-medium text-primary">
                                    {company.bodacc_announcements?.length || 0}
                                </span>
                            </TableCell>
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
        </div>
    );
}
