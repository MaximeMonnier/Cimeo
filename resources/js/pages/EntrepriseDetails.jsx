import {
    Accordion,
    AccordionContent,
    AccordionItem,
    AccordionTrigger,
} from '@/components/ui/accordion';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { ArrowLeft, Building2, Calendar, FileText, MapPin, Users } from 'lucide-react';

function EntrepriseDetails({ company }) {
    const formatDate = (dateString) => {
        if (!dateString) return '-';
        return new Date(dateString).toLocaleDateString('fr-FR', {
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        });
    };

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

                {/* Carte informations générales */}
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
                            <p className="text-sm text-muted-foreground">
                                Effectifs
                            </p>
                            <p className="flex items-center gap-1 font-medium">
                                <Users className="h-4 w-4" />
                                {company.effectifs || 0}
                            </p>
                        </div>
                        {company.status && (
                            <div>
                                <p className="text-sm text-muted-foreground">
                                    Statut
                                </p>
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
                        {company.address && (
                            <div className="md:col-span-2">
                                <p className="text-sm text-muted-foreground">
                                    Adresse
                                </p>
                                <p className="flex items-start gap-1 font-medium">
                                    <MapPin className="mt-0.5 h-4 w-4" />
                                    {company.address}
                                </p>
                            </div>
                        )}
                        {company.ape_label && (
                            <div className="md:col-span-2 lg:col-span-3">
                                <p className="text-sm text-muted-foreground">
                                    Code APE / Label
                                </p>
                                <p className="font-medium">{company.ape_label}</p>
                            </div>
                        )}
                    </div>
                </div>

                {/* Annonces BODACC */}
                {company.annonces && company.annonces.length > 0 && (
                    <div className="rounded-lg border bg-card p-6 shadow-sm">
                        <div className="mb-4 flex items-center gap-2">
                            <FileText className="h-5 w-5 text-primary" />
                            <h3 className="text-xl font-semibold">
                                Annonces BODACC
                            </h3>
                            <span className="rounded-full bg-primary/10 px-3 py-1 text-sm font-medium text-primary">
                                {company.annonces.length}
                            </span>
                        </div>
                        <Accordion type="single" collapsible className="w-full">
                            {company.annonces.map((annonce, index) => (
                                <AccordionItem
                                    key={annonce.id}
                                    value={`item-${index}`}
                                >
                                    <AccordionTrigger className="hover:no-underline">
                                        <div className="flex w-full items-center justify-between pr-4 text-left">
                                            <div className="flex items-center gap-3">
                                                <div className="flex h-10 w-10 items-center justify-center rounded-full bg-primary/10">
                                                    <span className="font-semibold text-primary">
                                                        {index + 1}
                                                    </span>
                                                </div>
                                                <div>
                                                    <h4 className="font-medium">
                                                        {annonce.title ||
                                                            'Annonce BODACC'}
                                                    </h4>
                                                    {annonce.date && (
                                                        <div className="flex items-center gap-1 text-sm text-muted-foreground">
                                                            <Calendar className="h-3 w-3" />
                                                            {formatDate(
                                                                annonce.date,
                                                            )}
                                                        </div>
                                                    )}
                                                </div>
                                            </div>
                                        </div>
                                    </AccordionTrigger>
                                    <AccordionContent>
                                        <div className="space-y-4 pt-2 pl-[52px]">
                                            {annonce.content && (
                                                <div className="rounded-lg bg-muted/50 p-4">
                                                    <p className="whitespace-pre-line text-sm leading-relaxed">
                                                        {annonce.content}
                                                    </p>
                                                </div>
                                            )}
                                            <div className="flex flex-wrap gap-2">
                                                {annonce.title && (
                                                    <div className="inline-flex items-center gap-1 rounded-md bg-secondary px-3 py-1.5 text-xs font-medium">
                                                        <FileText className="h-3 w-3" />
                                                        Type: {annonce.title}
                                                    </div>
                                                )}
                                                {annonce.date && (
                                                    <div className="inline-flex items-center gap-1 rounded-md bg-secondary px-3 py-1.5 text-xs font-medium">
                                                        <Calendar className="h-3 w-3" />
                                                        Parution:{' '}
                                                        {formatDate(annonce.date)}
                                                    </div>
                                                )}
                                            </div>
                                        </div>
                                    </AccordionContent>
                                </AccordionItem>
                            ))}
                        </Accordion>
                    </div>
                )}

                {/* Message si pas d'annonces */}
                {(!company.annonces || company.annonces.length === 0) && (
                    <div className="rounded-lg border border-dashed bg-muted/50 p-8 text-center">
                        <FileText className="mx-auto mb-2 h-8 w-8 text-muted-foreground" />
                        <p className="text-sm text-muted-foreground">
                            Aucune annonce BODACC pour cette entreprise
                        </p>
                    </div>
                )}
            </div>
        </AppSidebarLayout>
    );
}

export default EntrepriseDetails;
