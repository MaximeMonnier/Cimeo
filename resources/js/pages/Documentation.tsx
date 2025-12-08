import {
    Accordion,
    AccordionContent,
    AccordionItem,
    AccordionTrigger,
} from '@/components/ui/accordion';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import {
    BookOpen,
    Code,
    Database,
    Server,
    Terminal,
    Zap,
    CheckCircle2,
    AlertCircle,
} from 'lucide-react';

function Documentation() {
    return (
        <AppSidebarLayout>
            <div className="space-y-6">
                {/* Header */}
                <div>
                    <div className="flex items-center gap-3 mb-2">
                        <BookOpen className="h-8 w-8 text-primary" />
                        <h1 className="text-3xl font-bold">
                            Documentation M&A Platform
                        </h1>
                    </div>
                    <p className="text-muted-foreground">
                        Guide complet pour utiliser la plateforme d'analyse
                        d'entreprises en difficulté
                    </p>
                </div>

                {/* Vue d'ensemble */}
                <div className="rounded-lg border bg-card p-6 shadow-sm">
                    <h2 className="mb-4 flex items-center gap-2 text-2xl font-semibold">
                        <Zap className="h-6 w-6 text-primary" />
                        Vue d'ensemble
                    </h2>
                    <p className="mb-4 text-muted-foreground">
                        Cette application permet de scanner, enrichir et
                        analyser les entreprises en procédure collective à
                        partir des données BODACC (Bulletin Officiel des
                        Annonces Civiles et Commerciales).
                    </p>
                    <div className="grid gap-4 md:grid-cols-3">
                        <div className="rounded-lg border bg-muted/50 p-4">
                            <h3 className="mb-2 font-semibold">
                                6888 Entreprises
                            </h3>
                            <p className="text-sm text-muted-foreground">
                                Base de données complète enrichie
                            </p>
                        </div>
                        <div className="rounded-lg border bg-muted/50 p-4">
                            <h3 className="mb-2 font-semibold">
                                3 Services d'enrichissement
                            </h3>
                            <p className="text-sm text-muted-foreground">
                                Annuaire, BOAMP, Legifrance
                            </p>
                        </div>
                        <div className="rounded-lg border bg-muted/50 p-4">
                            <h3 className="mb-2 font-semibold">
                                100% Automatisé
                            </h3>
                            <p className="text-sm text-muted-foreground">
                                Scan quotidien via CRON
                            </p>
                        </div>
                    </div>
                </div>

                {/* Services d'enrichissement */}
                <div className="rounded-lg border bg-card p-6 shadow-sm">
                    <h2 className="mb-4 flex items-center gap-2 text-2xl font-semibold">
                        <Server className="h-6 w-6 text-primary" />
                        Services d'enrichissement
                    </h2>
                    <Accordion type="single" collapsible className="w-full">
                        <AccordionItem value="annuaire">
                            <AccordionTrigger>
                                <div className="flex items-center gap-2">
                                    <CheckCircle2 className="h-5 w-5 text-green-500" />
                                    <span className="font-semibold">
                                        1. Annuaire Entreprises
                                    </span>
                                    <span className="text-xs text-muted-foreground">
                                        (API Gouvernementale)
                                    </span>
                                </div>
                            </AccordionTrigger>
                            <AccordionContent>
                                <div className="space-y-3 pt-2">
                                    <p className="text-sm">
                                        Enrichit les données complètes de
                                        l'entreprise depuis l'API officielle.
                                    </p>
                                    <div className="rounded-md bg-muted/50 p-4">
                                        <h4 className="mb-2 font-semibold">
                                            Données collectées:
                                        </h4>
                                        <ul className="list-disc space-y-1 pl-5 text-sm">
                                            <li>Nom, raison sociale</li>
                                            <li>SIREN, SIRET</li>
                                            <li>Adresse complète</li>
                                            <li>
                                                Code NAF / APE et libellé
                                                d'activité
                                            </li>
                                            <li>Forme juridique</li>
                                            <li>Date de création</li>
                                            <li>Effectifs</li>
                                            <li>Statut actuel</li>
                                        </ul>
                                    </div>
                                    <div className="rounded-md bg-blue-500/10 p-3">
                                        <p className="text-sm text-blue-700">
                                            <strong>Source:</strong> API
                                            gratuite recherche-entreprises.api.gouv.fr
                                        </p>
                                        <p className="text-sm text-blue-700">
                                            <strong>Couverture:</strong> 100%
                                            (6888/6888 entreprises)
                                        </p>
                                    </div>
                                </div>
                            </AccordionContent>
                        </AccordionItem>

                        <AccordionItem value="boamp">
                            <AccordionTrigger>
                                <div className="flex items-center gap-2">
                                    <CheckCircle2 className="h-5 w-5 text-green-500" />
                                    <span className="font-semibold">
                                        2. BOAMP Timeline
                                    </span>
                                    <span className="text-xs text-muted-foreground">
                                        (Données locales BODACC)
                                    </span>
                                </div>
                            </AccordionTrigger>
                            <AccordionContent>
                                <div className="space-y-3 pt-2">
                                    <p className="text-sm">
                                        Extrait la chronologie des événements de
                                        procédure collective depuis les annonces
                                        BODACC stockées localement.
                                    </p>
                                    <div className="rounded-md bg-muted/50 p-4">
                                        <h4 className="mb-2 font-semibold">
                                            Événements détectés:
                                        </h4>
                                        <ul className="list-disc space-y-1 pl-5 text-sm">
                                            <li>
                                                Jugement d'ouverture
                                                (sauvegarde, redressement,
                                                liquidation)
                                            </li>
                                            <li>
                                                Conversion de procédure
                                                (redressement → liquidation)
                                            </li>
                                            <li>Clôture de procédure</li>
                                            <li>
                                                Nomination administrateur /
                                                mandataire
                                            </li>
                                            <li>Dépôt au greffe</li>
                                        </ul>
                                    </div>
                                    <div className="rounded-md bg-blue-500/10 p-3">
                                        <p className="text-sm text-blue-700">
                                            <strong>Traitement:</strong> Analyse
                                            de texte locale (très rapide)
                                        </p>
                                        <p className="text-sm text-blue-700">
                                            <strong>Couverture:</strong> 64%
                                            (5844/6888 entreprises avec
                                            événements)
                                        </p>
                                        <p className="text-sm text-blue-700">
                                            <strong>Total:</strong> 8913
                                            événements créés
                                        </p>
                                    </div>
                                </div>
                            </AccordionContent>
                        </AccordionItem>

                        <AccordionItem value="legifrance">
                            <AccordionTrigger>
                                <div className="flex items-center gap-2">
                                    <CheckCircle2 className="h-5 w-5 text-green-500" />
                                    <span className="font-semibold">
                                        3. Legifrance Raisons
                                    </span>
                                    <span className="text-xs text-muted-foreground">
                                        (Données locales BODACC)
                                    </span>
                                </div>
                            </AccordionTrigger>
                            <AccordionContent>
                                <div className="space-y-3 pt-2">
                                    <p className="text-sm">
                                        Identifie et classe les raisons des
                                        difficultés financières depuis le
                                        contenu des annonces BODACC.
                                    </p>
                                    <div className="rounded-md bg-muted/50 p-4">
                                        <h4 className="mb-2 font-semibold">
                                            Raisons détectées:
                                        </h4>
                                        <ul className="list-disc space-y-1 pl-5 text-sm">
                                            <li>
                                                <strong>Insolvency:</strong>{' '}
                                                Cessation de paiements,
                                                liquidation (confiance 95%)
                                            </li>
                                            <li>
                                                <strong>
                                                    Liquidity Crisis:
                                                </strong>{' '}
                                                Redressement judiciaire
                                                (confiance 90%)
                                            </li>
                                            <li>
                                                <strong>Debt Burden:</strong>{' '}
                                                Surendettement, sauvegarde
                                                (confiance 85%)
                                            </li>
                                        </ul>
                                    </div>
                                    <div className="rounded-md bg-blue-500/10 p-3">
                                        <p className="text-sm text-blue-700">
                                            <strong>Traitement:</strong> Analyse
                                            sémantique + détection regex
                                        </p>
                                        <p className="text-sm text-blue-700">
                                            <strong>Couverture:</strong> 64%
                                            (5830/6888 entreprises avec raisons)
                                        </p>
                                        <p className="text-sm text-blue-700">
                                            <strong>Total:</strong> 4546 raisons
                                            identifiées
                                        </p>
                                    </div>
                                </div>
                            </AccordionContent>
                        </AccordionItem>
                    </Accordion>
                </div>

                {/* Commandes Artisan */}
                <div className="rounded-lg border bg-card p-6 shadow-sm">
                    <h2 className="mb-4 flex items-center gap-2 text-2xl font-semibold">
                        <Terminal className="h-6 w-6 text-primary" />
                        Commandes Artisan
                    </h2>
                    <div className="space-y-4">
                        <div className="rounded-lg border bg-muted/50 p-4">
                            <h3 className="mb-2 flex items-center gap-2 font-semibold">
                                <Code className="h-4 w-4" />
                                Scan BODACC (collecte des annonces)
                            </h3>
                            <pre className="overflow-x-auto rounded-md bg-slate-900 p-3 text-sm text-slate-100">
docker exec laravel-inertia-app php artisan bodacc:scan
docker exec laravel-inertia-app php artisan bodacc:scan --days=7
docker exec laravel-inertia-scheduler php artisan bodacc:scan
                            </pre>
                            <p className="mt-2 text-sm text-muted-foreground">
                                Scanne les annonces BODACC et enrichit via
                                l'API Annuaire (500ms/entreprise)
                            </p>
                        </div>

                        <div className="rounded-lg border bg-muted/50 p-4">
                            <h3 className="mb-2 flex items-center gap-2 font-semibold">
                                <Code className="h-4 w-4" />
                                Enrichissement Annuaire Entreprises
                            </h3>
                            <pre className="overflow-x-auto rounded-md bg-slate-900 p-3 text-sm text-slate-100">
docker exec laravel-inertia-app php artisan enrich:annuaire
docker exec laravel-inertia-app php artisan enrich:annuaire --limit=100
docker exec laravel-inertia-app php artisan enrich:annuaire --siren=123456789
docker exec laravel-inertia-app php artisan enrich:annuaire --force
                            </pre>
                        </div>

                        <div className="rounded-lg border bg-muted/50 p-4">
                            <h3 className="mb-2 flex items-center gap-2 font-semibold">
                                <Code className="h-4 w-4" />
                                Enrichissement BOAMP (Timeline)
                            </h3>
                            <pre className="overflow-x-auto rounded-md bg-slate-900 p-3 text-sm text-slate-100">
docker exec laravel-inertia-app php artisan enrich:boamp
docker exec laravel-inertia-app php artisan enrich:boamp --limit=50
docker exec laravel-inertia-app php artisan enrich:boamp --siren=123456789
docker exec laravel-inertia-app php artisan enrich:boamp --force
                            </pre>
                            <p className="mt-2 text-sm text-muted-foreground">
                                Très rapide (~1-2 min pour 6888 entreprises) -
                                traitement local
                            </p>
                        </div>

                        <div className="rounded-lg border bg-muted/50 p-4">
                            <h3 className="mb-2 flex items-center gap-2 font-semibold">
                                <Code className="h-4 w-4" />
                                Enrichissement Legifrance (Raisons)
                            </h3>
                            <pre className="overflow-x-auto rounded-md bg-slate-900 p-3 text-sm text-slate-100">
docker exec laravel-inertia-app php artisan enrich:legifrance
docker exec laravel-inertia-app php artisan enrich:legifrance --limit=50
docker exec laravel-inertia-app php artisan enrich:legifrance --siren=123456789
docker exec laravel-inertia-app php artisan enrich:legifrance --force
                            </pre>
                            <p className="mt-2 text-sm text-muted-foreground">
                                Très rapide (~1-2 min pour 6888 entreprises) -
                                traitement local
                            </p>
                        </div>
                    </div>
                </div>

                {/* Architecture technique */}
                <div className="rounded-lg border bg-card p-6 shadow-sm">
                    <h2 className="mb-4 flex items-center gap-2 text-2xl font-semibold">
                        <Database className="h-6 w-6 text-primary" />
                        Architecture technique
                    </h2>
                    <div className="space-y-4">
                        <div className="rounded-lg border bg-muted/50 p-4">
                            <h3 className="mb-2 font-semibold">
                                Stack technologique
                            </h3>
                            <ul className="list-disc space-y-1 pl-5 text-sm">
                                <li>
                                    <strong>Backend:</strong> Laravel 12 + PHP
                                    8.x
                                </li>
                                <li>
                                    <strong>Frontend:</strong> React 18 +
                                    TypeScript + Inertia.js
                                </li>
                                <li>
                                    <strong>UI:</strong> Tailwind CSS + shadcn/ui
                                </li>
                                <li>
                                    <strong>Base de données:</strong> MySQL
                                </li>
                                <li>
                                    <strong>HTTP Client:</strong> Saloon (PHP)
                                </li>
                                <li>
                                    <strong>Conteneurisation:</strong> Docker
                                </li>
                            </ul>
                        </div>

                        <div className="rounded-lg border bg-muted/50 p-4">
                            <h3 className="mb-2 font-semibold">
                                Tables principales
                            </h3>
                            <ul className="list-disc space-y-1 pl-5 text-sm">
                                <li>
                                    <code className="rounded bg-slate-900 px-1 text-slate-100">
                                        companies
                                    </code>{' '}
                                    - Données entreprises
                                </li>
                                <li>
                                    <code className="rounded bg-slate-900 px-1 text-slate-100">
                                        bodacc_announcements
                                    </code>{' '}
                                    - Annonces BODACC brutes
                                </li>
                                <li>
                                    <code className="rounded bg-slate-900 px-1 text-slate-100">
                                        procedure_timeline
                                    </code>{' '}
                                    - Timeline des événements
                                </li>
                                <li>
                                    <code className="rounded bg-slate-900 px-1 text-slate-100">
                                        difficulty_reasons
                                    </code>{' '}
                                    - Raisons de difficultés
                                </li>
                                <li>
                                    <code className="rounded bg-slate-900 px-1 text-slate-100">
                                        enrichment_logs
                                    </code>{' '}
                                    - Logs d'enrichissement
                                </li>
                            </ul>
                        </div>

                        <div className="rounded-lg border bg-muted/50 p-4">
                            <h3 className="mb-2 font-semibold">
                                Services Laravel
                            </h3>
                            <ul className="list-disc space-y-1 pl-5 text-sm">
                                <li>
                                    <code className="rounded bg-slate-900 px-1 text-slate-100">
                                        AnnuaireEntreprisesService
                                    </code>{' '}
                                    - Appels API gouvernementale
                                </li>
                                <li>
                                    <code className="rounded bg-slate-900 px-1 text-slate-100">
                                        BoampService
                                    </code>{' '}
                                    - Extraction timeline procédures
                                </li>
                                <li>
                                    <code className="rounded bg-slate-900 px-1 text-slate-100">
                                        LegifranceService
                                    </code>{' '}
                                    - Détection raisons difficultés
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>

                {/* Informations importantes */}
                <div className="rounded-lg border border-yellow-500/50 bg-yellow-500/10 p-6">
                    <h2 className="mb-4 flex items-center gap-2 text-2xl font-semibold text-yellow-700">
                        <AlertCircle className="h-6 w-6" />
                        Informations importantes
                    </h2>
                    <div className="space-y-3 text-sm">
                        <div className="rounded-md bg-white p-3">
                            <h3 className="mb-1 font-semibold">
                                Rate limiting
                            </h3>
                            <p className="text-muted-foreground">
                                Les services BOAMP et Legifrance n'ont PAS de
                                rate limit (traitement local). Le service
                                Annuaire utilise 500ms par requête pour
                                respecter l'API gouvernementale.
                            </p>
                        </div>
                        <div className="rounded-md bg-white p-3">
                            <h3 className="mb-1 font-semibold">
                                Gestion mémoire
                            </h3>
                            <p className="text-muted-foreground">
                                Les commandes utilisent{' '}
                                <code className="rounded bg-slate-900 px-1 text-slate-100">
                                    chunk(100)
                                </code>{' '}
                                pour traiter par lots de 100 entreprises et
                                éviter les problèmes de mémoire.
                            </p>
                        </div>
                        <div className="rounded-md bg-white p-3">
                            <h3 className="mb-1 font-semibold">CRON jobs</h3>
                            <p className="text-muted-foreground">
                                Le scan BODACC est automatisé quotidiennement
                                via le scheduler Laravel. Les enrichissements
                                sont lancés manuellement ou sur les nouvelles
                                entreprises.
                            </p>
                        </div>
                        <div className="rounded-md bg-white p-3">
                            <h3 className="mb-1 font-semibold">
                                API gratuites
                            </h3>
                            <p className="text-muted-foreground">
                                Toutes les sources de données utilisées sont
                                gratuites : API Annuaire Entreprises (données
                                publiques INSEE/INPI), BODACC (données
                                publiques).
                            </p>
                        </div>
                    </div>
                </div>

                {/* Footer */}
                <div className="rounded-lg border bg-muted/50 p-4 text-center text-sm text-muted-foreground">
                    Documentation mise à jour le{' '}
                    {new Date().toLocaleDateString('fr-FR', {
                        day: 'numeric',
                        month: 'long',
                        year: 'numeric',
                    })}
                </div>
            </div>
        </AppSidebarLayout>
    );
}

export default Documentation;
