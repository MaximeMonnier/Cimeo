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
    BarChart3,
    TrendingUp,
    Award,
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
                                Dont 482 avec données financières complètes
                            </p>
                        </div>
                        <div className="rounded-lg border bg-muted/50 p-4">
                            <h3 className="mb-2 font-semibold">
                                4 Services d'enrichissement
                            </h3>
                            <p className="text-sm text-muted-foreground">
                                Annuaire, BOAMP, Legifrance, Pappers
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

                        <AccordionItem value="pappers">
                            <AccordionTrigger>
                                <div className="flex items-center gap-2">
                                    <CheckCircle2 className="h-5 w-5 text-green-500" />
                                    <span className="font-semibold">
                                        4. Pappers Enrichissement Premium
                                    </span>
                                    <span className="text-xs text-muted-foreground">
                                        (API Pappers - Payant)
                                    </span>
                                </div>
                            </AccordionTrigger>
                            <AccordionContent>
                                <div className="space-y-3 pt-2">
                                    <p className="text-sm">
                                        Enrichissement premium des meilleures opportunités avec données financières complètes,
                                        dirigeants, et ratios calculés automatiquement.
                                    </p>
                                    <div className="rounded-md bg-muted/50 p-4">
                                        <h4 className="mb-2 font-semibold">
                                            Données collectées:
                                        </h4>
                                        <ul className="list-disc space-y-1 pl-5 text-sm">
                                            <li><strong>Informations générales:</strong> Forme juridique, capital social, effectifs précis, adresse complète</li>
                                            <li><strong>Dirigeants:</strong> Nom, rôle, dates de mandat, nationalité, type (PP/PM)</li>
                                            <li><strong>Finances (3 derniers exercices):</strong> CA, résultat, EBITDA, actif/passif, capitaux propres</li>
                                            <li><strong>Ratios calculés:</strong> Endettement, solvabilité, profitabilité, liquidité</li>
                                            <li><strong>Procédures collectives:</strong> Statut RCS, dates, types de procédures</li>
                                        </ul>
                                    </div>
                                    <div className="rounded-md bg-purple-500/10 p-3">
                                        <p className="text-sm text-purple-700">
                                            <strong>Source:</strong> API Pappers (https://www.pappers.fr/api)
                                        </p>
                                        <p className="text-sm text-purple-700">
                                            <strong>Stratégie:</strong> Enrichissement ciblé des top 500 opportunités (score {'≥'} 60)
                                        </p>
                                        <p className="text-sm text-purple-700">
                                            <strong>Coût:</strong> ~0.10€ par entreprise (~50€ pour 500 entreprises)
                                        </p>
                                    </div>
                                    <div className="rounded-md bg-green-500/10 p-3 mt-3">
                                        <p className="text-sm text-green-700">
                                            <strong>✅ Statut actuel:</strong> 482 entreprises enrichies avec succès (96.4%)
                                        </p>
                                        <p className="text-sm text-green-700">
                                            <strong>📊 Résultat:</strong> 56% d'entreprises bénéficiaires parmi les meilleures opportunités
                                        </p>
                                        <p className="text-sm text-green-700">
                                            <strong>🏆 Top CA:</strong> CL DISTRIBUTION (46.7M€), PGD BATIMENT (41.2M€), I 2 C (38.7M€)
                                        </p>
                                    </div>
                                    <div className="rounded-md bg-yellow-500/10 p-3 mt-3">
                                        <p className="text-sm text-yellow-800">
                                            <strong>⚡ Optimisations:</strong> Le système détecte automatiquement les entreprises déjà enrichies
                                            et les ignore pour économiser vos crédits API.
                                        </p>
                                    </div>
                                </div>
                            </AccordionContent>
                        </AccordionItem>
                    </Accordion>
                </div>

                {/* Système de Scoring et Analyse */}
                <div className="rounded-lg border bg-card p-6 shadow-sm">
                    <h2 className="mb-4 flex items-center gap-2 text-2xl font-semibold">
                        <BarChart3 className="h-6 w-6 text-primary" />
                        Système de Scoring d'Opportunités M&A
                    </h2>
                    <p className="mb-4 text-muted-foreground">
                        Le système de scoring analyse automatiquement chaque
                        entreprise en difficulté pour évaluer son potentiel en
                        tant qu'opportunité M&A. Un score de 0 à 100 est
                        attribué selon 5 critères pondérés.
                    </p>

                    <Accordion type="single" collapsible className="w-full">
                        <AccordionItem value="criteres">
                            <AccordionTrigger>
                                <div className="flex items-center gap-2">
                                    <TrendingUp className="h-5 w-5 text-blue-500" />
                                    <span className="font-semibold">
                                        Les 5 Critères de Scoring
                                    </span>
                                </div>
                            </AccordionTrigger>
                            <AccordionContent>
                                <div className="space-y-4 pt-2">
                                    <div className="rounded-md border-l-4 border-purple-500 bg-muted/50 p-4">
                                        <h4 className="mb-2 font-semibold">
                                            1. Secteur d'Activité (30 points max)
                                        </h4>
                                        <p className="mb-2 text-sm">
                                            Évalue l'attractivité du secteur
                                            selon le code NAF. Certains secteurs
                                            sont plus recherchés en M&A.
                                        </p>
                                        <ul className="list-disc space-y-1 pl-5 text-sm">
                                            <li>
                                                <strong>Tech/Digital (62, 63):</strong> 28-30 points (très attractif)
                                            </li>
                                            <li>
                                                <strong>Services B2B (70, 71, 73):</strong> 22-25 points (attractif)
                                            </li>
                                            <li>
                                                <strong>Commerce (47):</strong> 18-20 points (moyen)
                                            </li>
                                            <li>
                                                <strong>Restauration (56):</strong> 12 points (moins attractif)
                                            </li>
                                        </ul>
                                    </div>

                                    <div className="rounded-md border-l-4 border-blue-500 bg-muted/50 p-4">
                                        <h4 className="mb-2 font-semibold">
                                            2. Taille de l'Entreprise (20 points
                                            max)
                                        </h4>
                                        <p className="mb-2 text-sm">
                                            Évalue la taille selon les effectifs.
                                            La zone idéale pour un repreneur
                                            individuel est 10-20 employés.
                                        </p>
                                        <ul className="list-disc space-y-1 pl-5 text-sm">
                                            <li>
                                                <strong>10-20 employés:</strong> 20 points (taille idéale)
                                            </li>
                                            <li>
                                                <strong>20-50 employés:</strong> 18 points
                                            </li>
                                            <li>
                                                <strong>5-10 employés:</strong> 16 points
                                            </li>
                                            <li>
                                                <strong>1-5 employés:</strong> 12 points (TPE)
                                            </li>
                                            <li>
                                                <strong>250+ employés:</strong> 8 points (trop grande)
                                            </li>
                                        </ul>
                                    </div>

                                    <div className="rounded-md border-l-4 border-green-500 bg-muted/50 p-4">
                                        <h4 className="mb-2 font-semibold">
                                            3. État de Santé (25 points max)
                                        </h4>
                                        <p className="mb-2 text-sm">
                                            Évalue la gravité de la situation.
                                            Une entreprise en redressement a plus
                                            de potentiel qu'une liquidation.
                                        </p>
                                        <ul className="list-disc space-y-1 pl-5 text-sm">
                                            <li>
                                                <strong>Redressement judiciaire:</strong> 25 points (savable)
                                            </li>
                                            <li>
                                                <strong>Sauvegarde:</strong> 22 points
                                            </li>
                                            <li>
                                                <strong>Procédure simplifiée:</strong> 18 points
                                            </li>
                                            <li>
                                                <strong>Liquidation:</strong> 12 points (actifs uniquement)
                                            </li>
                                        </ul>
                                    </div>

                                    <div className="rounded-md border-l-4 border-yellow-500 bg-muted/50 p-4">
                                        <h4 className="mb-2 font-semibold">
                                            4. Fraîcheur de la Procédure (15
                                            points max)
                                        </h4>
                                        <p className="mb-2 text-sm">
                                            Plus la procédure est récente, plus
                                            les chances de reprise sont élevées.
                                        </p>
                                        <ul className="list-disc space-y-1 pl-5 text-sm">
                                            <li>
                                                <strong>Moins de 3 mois:</strong> 15 points (très frais)
                                            </li>
                                            <li>
                                                <strong>3-6 mois:</strong> 14 points
                                            </li>
                                            <li>
                                                <strong>6-12 mois:</strong> 12 points
                                            </li>
                                            <li>
                                                <strong>1-2 ans:</strong> 8 points
                                            </li>
                                            <li>
                                                <strong>3+ ans:</strong> 4 points (procédure ancienne)
                                            </li>
                                        </ul>
                                    </div>

                                    <div className="rounded-md border-l-4 border-red-500 bg-muted/50 p-4">
                                        <h4 className="mb-2 font-semibold">
                                            5. Gravité des Difficultés (10 points
                                            max)
                                        </h4>
                                        <p className="mb-2 text-sm">
                                            Analyse le nombre et la nature des
                                            raisons de difficultés identifiées.
                                        </p>
                                        <ul className="list-disc space-y-1 pl-5 text-sm">
                                            <li>
                                                <strong>0-1 raison:</strong> 9-10 points
                                            </li>
                                            <li>
                                                <strong>2-3 raisons:</strong> 6-7 points
                                            </li>
                                            <li>
                                                <strong>4+ raisons:</strong> 2-3 points (risque élevé)
                                            </li>
                                            <li>
                                                <strong>Pénalités:</strong> -2 points par raison grave (insolvabilité, fraude)
                                            </li>
                                        </ul>
                                    </div>
                                </div>
                            </AccordionContent>
                        </AccordionItem>

                        <AccordionItem value="interpretation">
                            <AccordionTrigger>
                                <div className="flex items-center gap-2">
                                    <Award className="h-5 w-5 text-green-500" />
                                    <span className="font-semibold">
                                        Interprétation des Scores
                                    </span>
                                </div>
                            </AccordionTrigger>
                            <AccordionContent>
                                <div className="space-y-3 pt-2">
                                    <div className="rounded-md border-l-4 border-green-500 bg-green-500/10 p-4">
                                        <h4 className="mb-1 font-semibold text-green-700">
                                            Excellent (75-100 points)
                                        </h4>
                                        <p className="text-sm text-green-700">
                                            Opportunité de premier choix. Secteur
                                            attractif, taille idéale, procédure
                                            récente, potentiel de retournement
                                            élevé. À prioriser pour analyse
                                            approfondie.
                                        </p>
                                        <p className="mt-2 text-xs text-green-700">
                                            <strong>Statistiques:</strong> 447
                                            entreprises (9.8% du total)
                                        </p>
                                    </div>

                                    <div className="rounded-md border-l-4 border-blue-500 bg-blue-500/10 p-4">
                                        <h4 className="mb-1 font-semibold text-blue-700">
                                            Bon (60-74 points)
                                        </h4>
                                        <p className="text-sm text-blue-700">
                                            Opportunité intéressante qui mérite
                                            approfondissement. Bon potentiel avec
                                            quelques points d'attention à
                                            vérifier.
                                        </p>
                                        <p className="mt-2 text-xs text-blue-700">
                                            <strong>Statistiques:</strong> 1,526
                                            entreprises (33.3% du total)
                                        </p>
                                    </div>

                                    <div className="rounded-md border-l-4 border-yellow-500 bg-yellow-500/10 p-4">
                                        <h4 className="mb-1 font-semibold text-yellow-700">
                                            Moyen (40-59 points)
                                        </h4>
                                        <p className="text-sm text-yellow-700">
                                            Opportunité moyenne avec risques
                                            identifiés. Peut convenir si
                                            expertise dans le secteur ou volonté
                                            de restructuration profonde.
                                        </p>
                                        <p className="mt-2 text-xs text-yellow-700">
                                            <strong>Statistiques:</strong> 2,604
                                            entreprises (56.9% du total)
                                        </p>
                                    </div>

                                    <div className="rounded-md border-l-4 border-red-500 bg-red-500/10 p-4">
                                        <h4 className="mb-1 font-semibold text-red-700">
                                            Faible (0-39 points)
                                        </h4>
                                        <p className="text-sm text-red-700">
                                            Opportunité faible avec risques
                                            importants. Secteur peu attractif,
                                            difficultés multiples, ou procédure
                                            très avancée. À éviter sauf expertise
                                            très spécifique.
                                        </p>
                                        <p className="mt-2 text-xs text-red-700">
                                            <strong>Statistiques:</strong> 1
                                            entreprise (0% du total)
                                        </p>
                                    </div>
                                </div>
                            </AccordionContent>
                        </AccordionItem>

                        <AccordionItem value="dashboard">
                            <AccordionTrigger>
                                <div className="flex items-center gap-2">
                                    <BarChart3 className="h-5 w-5 text-purple-500" />
                                    <span className="font-semibold">
                                        Utiliser le Dashboard Analytics
                                    </span>
                                </div>
                            </AccordionTrigger>
                            <AccordionContent>
                                <div className="space-y-3 pt-2">
                                    <p className="text-sm">
                                        Le Dashboard Analytics (onglet "Analytics"
                                        dans la sidebar) offre une vue complète
                                        des opportunités identifiées.
                                    </p>

                                    <div className="rounded-md bg-muted/50 p-4">
                                        <h4 className="mb-2 font-semibold">
                                            Fonctionnalités disponibles:
                                        </h4>
                                        <ul className="list-disc space-y-1 pl-5 text-sm">
                                            <li>
                                                <strong>KPI Cards:</strong>{' '}
                                                Statistiques globales (total
                                                analysé, score moyen, nb
                                                d'excellentes opportunités)
                                            </li>
                                            <li>
                                                <strong>Distribution par
                                                niveau:</strong> Graphiques de
                                                répartition Excellent/Good/Medium/Low
                                            </li>
                                            <li>
                                                <strong>Distribution par
                                                tranches:</strong> Détail des
                                                scores par tranche de 10 points
                                                (90-100, 80-89, etc.)
                                            </li>
                                            <li>
                                                <strong>Top 10
                                                opportunités:</strong> Liste
                                                cliquable des meilleures cibles
                                                avec liens directs
                                            </li>
                                            <li>
                                                <strong>Top secteurs:</strong>{' '}
                                                Secteurs d'activité (NAF) avec le
                                                plus d'opportunités qualifiées
                                                (score 60+)
                                            </li>
                                            <li>
                                                <strong>Top
                                                départements:</strong>{' '}
                                                Départements français avec le plus
                                                d'opportunités géographiques
                                            </li>
                                        </ul>
                                    </div>

                                    <div className="rounded-md bg-blue-500/10 p-3">
                                        <p className="text-sm text-blue-700">
                                            <strong>Accès rapide:</strong> Cliquez
                                            sur "Analytics" dans la sidebar ou
                                            visitez <code>/analytics</code>
                                        </p>
                                        <p className="text-sm text-blue-700">
                                            <strong>Mise à jour:</strong> Les
                                            scores sont calculés automatiquement
                                            via la commande{' '}
                                            <code>scoring:calculate</code>
                                        </p>
                                    </div>
                                </div>
                            </AccordionContent>
                        </AccordionItem>

                        <AccordionItem value="commande-scoring">
                            <AccordionTrigger>
                                <div className="flex items-center gap-2">
                                    <Terminal className="h-5 w-5 text-orange-500" />
                                    <span className="font-semibold">
                                        Commande de Calcul des Scores
                                    </span>
                                </div>
                            </AccordionTrigger>
                            <AccordionContent>
                                <div className="space-y-3 pt-2">
                                    <p className="text-sm">
                                        La commande{' '}
                                        <code className="rounded bg-slate-900 px-1 text-slate-100">
                                            scoring:calculate
                                        </code>{' '}
                                        permet de calculer ou recalculer les
                                        scores d'opportunité pour toutes les
                                        entreprises cibles.
                                    </p>

                                    <div className="rounded-lg border bg-muted/50 p-4">
                                        <h4 className="mb-2 font-semibold">
                                            Exemples d'utilisation:
                                        </h4>
                                        <pre className="overflow-x-auto rounded-md bg-slate-900 p-3 text-sm text-slate-100">
{`# Calculer tous les scores (ignore les scores existants)
docker exec laravel-inertia-app php artisan scoring:calculate

# Limiter à 100 entreprises
docker exec laravel-inertia-app php artisan scoring:calculate --limit=100

# Recalculer TOUS les scores (même ceux existants)
docker exec laravel-inertia-app php artisan scoring:calculate --force

# Commencer à partir d'un ID spécifique
docker exec laravel-inertia-app php artisan scoring:calculate --min-id=1000`}
                                        </pre>
                                    </div>

                                    <div className="rounded-md bg-green-500/10 p-3">
                                        <p className="text-sm text-green-700">
                                            <strong>Performance:</strong> ~27
                                            secondes pour 4,578 entreprises (170
                                            entreprises/seconde)
                                        </p>
                                        <p className="text-sm text-green-700">
                                            <strong>Résultat:</strong> Affichage
                                            détaillé avec statistiques par niveau,
                                            confiance, et Top 5 opportunités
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
                                <li>
                                    <code className="rounded bg-slate-900 px-1 text-slate-100">
                                        PappersService
                                    </code>{' '}
                                    - Enrichissement premium avec données financières
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>

                {/* Commandes Pappers */}
                <div className="rounded-lg border bg-card p-6 shadow-sm">
                    <h2 className="mb-4 flex items-center gap-2 text-2xl font-semibold">
                        <Terminal className="h-6 w-6 text-primary" />
                        Commandes Enrichissement Pappers
                    </h2>
                    <p className="mb-4 text-muted-foreground">
                        Commandes pour enrichir et analyser les données financières des meilleures opportunités.
                    </p>

                    <Accordion type="single" collapsible className="w-full">
                        <AccordionItem value="enrich">
                            <AccordionTrigger>
                                <div className="flex items-center gap-2">
                                    <Code className="h-5 w-5 text-blue-500" />
                                    <span className="font-semibold">
                                        1. Enrichir les opportunités
                                    </span>
                                </div>
                            </AccordionTrigger>
                            <AccordionContent>
                                <div className="space-y-3 pt-2">
                                    <p className="text-sm">
                                        Enrichit les meilleures opportunités avec les données Pappers (dirigeants, finances, ratios).
                                    </p>
                                    <div className="rounded-md bg-slate-900 p-4">
                                        <code className="text-sm text-slate-100">
                                            php artisan opportunities:enrich \\<br />
                                            &nbsp;&nbsp;--limit=500 \\<br />
                                            &nbsp;&nbsp;--min-score=60 \\<br />
                                            &nbsp;&nbsp;--delay=500 \\<br />
                                            &nbsp;&nbsp;--skip-closed
                                        </code>
                                    </div>
                                    <div className="rounded-md bg-muted/50 p-3">
                                        <h4 className="mb-2 font-semibold text-sm">Options:</h4>
                                        <ul className="list-disc space-y-1 pl-5 text-sm">
                                            <li><code>--limit=500</code> : Nombre d'entreprises à enrichir</li>
                                            <li><code>--min-score=60</code> : Score minimum (par défaut 60)</li>
                                            <li><code>--delay=500</code> : Délai entre requêtes en ms</li>
                                            <li><code>--skip-closed</code> : Ignorer les entreprises fermées</li>
                                            <li><code>--force</code> : Ré-enrichir les entreprises déjà enrichies</li>
                                            <li><code>--dry-run</code> : Simulation sans enrichir</li>
                                        </ul>
                                    </div>
                                    <div className="rounded-md bg-green-500/10 p-3">
                                        <p className="text-sm text-green-700">
                                            <strong>💡 Optimisation:</strong> Le système ignore automatiquement les entreprises
                                            déjà enrichies pour économiser vos crédits API.
                                        </p>
                                    </div>
                                </div>
                            </AccordionContent>
                        </AccordionItem>

                        <AccordionItem value="recalculate">
                            <AccordionTrigger>
                                <div className="flex items-center gap-2">
                                    <TrendingUp className="h-5 w-5 text-purple-500" />
                                    <span className="font-semibold">
                                        2. Recalculer les scores avec données financières
                                    </span>
                                </div>
                            </AccordionTrigger>
                            <AccordionContent>
                                <div className="space-y-3 pt-2">
                                    <p className="text-sm">
                                        Recalcule les scores d'opportunité en intégrant les ratios financiers enrichis (profitabilité, croissance, solvabilité).
                                    </p>
                                    <div className="rounded-md bg-slate-900 p-4">
                                        <code className="text-sm text-slate-100">
                                            # Test (sans modifier)<br />
                                            php artisan scores:recalculate-with-financials --dry-run<br />
                                            <br />
                                            # Appliquer les changements<br />
                                            php artisan scores:recalculate-with-financials
                                        </code>
                                    </div>
                                    <div className="rounded-md bg-muted/50 p-3">
                                        <h4 className="mb-2 font-semibold text-sm">Bonus/Malus appliqués:</h4>
                                        <ul className="list-disc space-y-1 pl-5 text-sm">
                                            <li>✅ Profitabilité {'>'}5% : +5 points</li>
                                            <li>✅ Croissance CA {'>'} 10% : +5 points</li>
                                            <li>✅ Solvabilité {'>'} 30% : +3 points</li>
                                            <li>✅ Liquidité {'>'} 1.5 : +2 points</li>
                                            <li>❌ Endettement {'>'} 70% : -5 points</li>
                                            <li>❌ Pertes récurrentes : -5 points</li>
                                        </ul>
                                    </div>
                                </div>
                            </AccordionContent>
                        </AccordionItem>

                        <AccordionItem value="analyze">
                            <AccordionTrigger>
                                <div className="flex items-center gap-2">
                                    <BarChart3 className="h-5 w-5 text-orange-500" />
                                    <span className="font-semibold">
                                        3. Analyser les patterns financiers
                                    </span>
                                </div>
                            </AccordionTrigger>
                            <AccordionContent>
                                <div className="space-y-3 pt-2">
                                    <p className="text-sm">
                                        Analyse les patterns financiers des meilleures opportunités pour identifier les caractéristiques communes.
                                    </p>
                                    <div className="rounded-md bg-slate-900 p-4">
                                        <code className="text-sm text-slate-100">
                                            php artisan analyze:financial-patterns --min-score=75
                                        </code>
                                    </div>
                                    <div className="rounded-md bg-muted/50 p-3">
                                        <h4 className="mb-2 font-semibold text-sm">Insights fournis:</h4>
                                        <ul className="list-disc space-y-1 pl-5 text-sm">
                                            <li>💰 Taux de profitabilité (bénéfices vs pertes)</li>
                                            <li>📈 Ratios moyens (solvabilité, endettement)</li>
                                            <li>🏆 Top 10 par chiffre d'affaires</li>
                                            <li>🎯 Top 5 secteurs NAF représentés</li>
                                        </ul>
                                    </div>
                                </div>
                            </AccordionContent>
                        </AccordionItem>
                    </Accordion>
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
                                Sources de données
                            </h3>
                            <p className="text-muted-foreground">
                                <strong>Gratuites :</strong> API Annuaire Entreprises (données
                                publiques INSEE/INPI), BODACC (données publiques), BOAMP, Legifrance.<br />
                                <strong>Premium :</strong> Pappers API (~0.10€ par entreprise) pour données financières complètes.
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
