import {
    Accordion,
    AccordionContent,
    AccordionItem,
    AccordionTrigger,
} from '@/components/ui/accordion';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import {
    ArrowLeft,
    Building2,
    Calendar,
    FileText,
    MapPin,
    Users,
    AlertTriangle,
    TrendingDown,
    Shield,
    HelpCircle,
    Target,
    Clock
} from 'lucide-react';

const getStatusConfig = (healthStatus) => {
    const configs = {
        liquidation: {
            label: 'Liquidation Judiciaire',
            className: 'bg-destructive/10 text-destructive border-destructive/20',
            icon: TrendingDown,
            cardClass: 'border-destructive/20 bg-destructive/5',
        },
        judicial_recovery: {
            label: 'Redressement Judiciaire',
            className: 'bg-orange-500/10 text-orange-500 border-orange-500/20',
            icon: AlertTriangle,
            cardClass: 'border-orange-500/20 bg-orange-500/5',
        },
        collective_procedure: {
            label: 'Procédure Collective',
            className: 'bg-yellow-500/10 text-yellow-500 border-yellow-500/20',
            icon: AlertTriangle,
            cardClass: 'border-yellow-500/20 bg-yellow-500/5',
        },
        in_difficulty: {
            label: 'En Difficulté',
            className: 'bg-yellow-500/10 text-yellow-500 border-yellow-500/20',
            icon: AlertTriangle,
            cardClass: 'border-yellow-500/20 bg-yellow-500/5',
        },
        healthy: {
            label: 'Situation Saine',
            className: 'bg-green-500/10 text-green-500 border-green-500/20',
            icon: Shield,
            cardClass: 'border-green-500/20 bg-green-500/5',
        },
        unknown: {
            label: 'Statut Inconnu',
            className: 'bg-gray-500/10 text-gray-500 border-gray-500/20',
            icon: HelpCircle,
            cardClass: 'border-gray-500/20 bg-gray-500/5',
        },
    };

    return configs[healthStatus] || configs.unknown;
};

function EntrepriseDetails({ company }) {
    const formatDate = (dateString) => {
        if (!dateString) return '-';
        return new Date(dateString).toLocaleDateString('fr-FR', {
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        });
    };

    const statusConfig = getStatusConfig(company.health_status);
    const StatusIcon = statusConfig.icon;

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
                <div className={`rounded-lg border p-6 shadow-sm ${statusConfig.cardClass}`}>
                    <div className="flex items-start justify-between gap-4">
                        <div className="flex items-center gap-3">
                            <div className={`rounded-full p-3 ${statusConfig.className.replace('/10', '/20')}`}>
                                <StatusIcon className="h-6 w-6" />
                            </div>
                            <div>
                                <p className="text-sm font-medium text-muted-foreground">
                                    Statut de santé
                                </p>
                                <p className="text-2xl font-bold">{statusConfig.label}</p>
                            </div>
                        </div>
                        {company.is_target && (
                            <span className="inline-flex items-center gap-1 rounded-full border bg-blue-500/10 px-3 py-1 text-sm font-medium text-blue-500">
                                <Target className="h-4 w-4" />
                                Cible identifiée
                            </span>
                        )}
                    </div>
                    {(company.procedure_date || company.procedure_type) && (
                        <div className="mt-4 flex flex-wrap gap-4 border-t pt-4">
                            {company.procedure_date && (
                                <div className="flex items-center gap-2">
                                    <Calendar className="h-4 w-4 text-muted-foreground" />
                                    <div>
                                        <p className="text-xs text-muted-foreground">
                                            Date de la procédure
                                        </p>
                                        <p className="font-medium">
                                            {formatDate(company.procedure_date)}
                                        </p>
                                    </div>
                                </div>
                            )}
                            {company.procedure_type && (
                                <div className="flex items-center gap-2">
                                    <FileText className="h-4 w-4 text-muted-foreground" />
                                    <div>
                                        <p className="text-xs text-muted-foreground">
                                            Type de procédure
                                        </p>
                                        <p className="font-medium">
                                            {company.procedure_type}
                                        </p>
                                    </div>
                                </div>
                            )}
                            {company.last_synced_at && (
                                <div className="flex items-center gap-2">
                                    <Clock className="h-4 w-4 text-muted-foreground" />
                                    <div>
                                        <p className="text-xs text-muted-foreground">
                                            Dernière synchronisation
                                        </p>
                                        <p className="font-medium">
                                            {formatDate(company.last_synced_at)}
                                        </p>
                                    </div>
                                </div>
                            )}
                        </div>
                    )}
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
                                                <div className={`flex h-10 w-10 items-center justify-center rounded-full ${annonce.is_collective_procedure ? 'bg-destructive/10' : 'bg-primary/10'}`}>
                                                    <span className={`font-semibold ${annonce.is_collective_procedure ? 'text-destructive' : 'text-primary'}`}>
                                                        {index + 1}
                                                    </span>
                                                </div>
                                                <div>
                                                    <div className="flex items-center gap-2">
                                                        <h4 className="font-medium">
                                                            {annonce.title ||
                                                                'Annonce BODACC'}
                                                        </h4>
                                                        {annonce.is_collective_procedure && (
                                                            <span className="inline-flex items-center gap-1 rounded-md border border-destructive/20 bg-destructive/10 px-2 py-0.5 text-xs font-medium text-destructive">
                                                                <AlertTriangle className="h-3 w-3" />
                                                                Procédure
                                                            </span>
                                                        )}
                                                    </div>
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
                                                {annonce.category && (
                                                    <div className={`inline-flex items-center gap-1 rounded-md border px-3 py-1.5 text-xs font-medium ${
                                                        annonce.category === 'liquidation' ? 'bg-destructive/10 text-destructive border-destructive/20' :
                                                        annonce.category === 'judicial_recovery' ? 'bg-orange-500/10 text-orange-500 border-orange-500/20' :
                                                        'bg-yellow-500/10 text-yellow-500 border-yellow-500/20'
                                                    }`}>
                                                        <AlertTriangle className="h-3 w-3" />
                                                        Catégorie: {
                                                            annonce.category === 'liquidation' ? 'Liquidation' :
                                                            annonce.category === 'judicial_recovery' ? 'Redressement' :
                                                            annonce.category === 'safeguard' ? 'Sauvegarde' :
                                                            annonce.category
                                                        }
                                                    </div>
                                                )}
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
