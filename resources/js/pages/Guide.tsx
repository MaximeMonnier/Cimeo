import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import {
    Target,
    TrendingUp,
    Search,
    Database,
    BarChart3,
    Euro,
    CheckCircle2,
    ArrowRight,
    Zap,
    Clock,
    BookOpen,
    Code,
    Server,
    Terminal,
    AlertCircle,
    Award,
    GitBranch,
    FileCode,
    Layers,
    FolderOpen,
    Heart,
    BookMarked,
} from 'lucide-react';
import { useState } from 'react';
import {
    Accordion,
    AccordionContent,
    AccordionItem,
    AccordionTrigger,
} from '@/components/ui/accordion';

export default function Guide() {
    const [activeTab, setActiveTab] = useState<'fonctionnement' | 'technique'>(
        'fonctionnement'
    );

    return (
        <AppSidebarLayout>
            <div className="max-w-6xl mx-auto space-y-6">
                {/* Header */}
                <div>
                    <h1 className="text-3xl font-bold mb-2">
                        Guide Complet de la Plateforme
                    </h1>
                    <p className="text-muted-foreground mb-4">
                        Documentation complète pour associés et développeurs
                    </p>
                    <div className="inline-flex rounded-lg border bg-muted p-1">
                        <button
                            onClick={() => setActiveTab('fonctionnement')}
                            className={`inline-flex items-center gap-2 rounded-md px-4 py-2 text-sm font-medium transition-all ${
                                activeTab === 'fonctionnement'
                                    ? 'bg-background text-foreground shadow-sm'
                                    : 'text-muted-foreground hover:text-foreground'
                            }`}
                        >
                            <Target className="h-4 w-4" />
                            Fonctionnement
                        </button>
                        <button
                            onClick={() => setActiveTab('technique')}
                            className={`inline-flex items-center gap-2 rounded-md px-4 py-2 text-sm font-medium transition-all ${
                                activeTab === 'technique'
                                    ? 'bg-background text-foreground shadow-sm'
                                    : 'text-muted-foreground hover:text-foreground'
                            }`}
                        >
                            <Code className="h-4 w-4" />
                            Référence Technique
                        </button>
                    </div>
                </div>

                {/* ONGLET 1 : FONCTIONNEMENT */}
                {activeTab === 'fonctionnement' && (
                    <div className="space-y-6">
                        {/* Vue d'ensemble */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Search className="h-5 w-5 text-primary" />
                                    Vue d'ensemble
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <p>
                                    La plateforme automatise l'identification
                                    et l'évaluation d'opportunités d'acquisition
                                    parmi les entreprises françaises en procédure
                                    collective. Elle scanne quotidiennement le
                                    BODACC, enrichit les données via 6 sources
                                    officielles, calcule un score de reprise et estime
                                    la valorisation.
                                </p>
                                <div className="grid gap-4 md:grid-cols-2 mt-4">
                                    <div className="rounded-lg border bg-muted/50 p-4">
                                        <h3 className="font-semibold mb-2 flex items-center gap-2">
                                            <Database className="h-4 w-4 text-primary" />
                                            Données actuelles (mai 2026)
                                        </h3>
                                        <ul className="text-sm space-y-1 text-muted-foreground">
                                            <li>• 47 119 entreprises en base</li>
                                            <li>• 34 453 scores calculés (73.1%)</li>
                                            <li>• 23 559 valorisations (68.4% des scorées)</li>
                                            <li>• 1 120 215 annonces BODACC</li>
                                            <li>• 14 familles NAF couvertes</li>
                                        </ul>
                                    </div>
                                    <div className="rounded-lg border bg-muted/50 p-4">
                                        <h3 className="font-semibold mb-2 flex items-center gap-2">
                                            <Zap className="h-4 w-4 text-primary" />
                                            Automatisation
                                        </h3>
                                        <ul className="text-sm space-y-1 text-muted-foreground">
                                            <li>• Scan BODACC quotidien (11h)</li>
                                            <li>• Enrichissement multi-sources (12h–14h)</li>
                                            <li>• Scoring quotidien (00h)</li>
                                            <li>• Valorisation quotidienne (01h)</li>
                                            <li>• INPI bodacc_scan quotidien (05h)</li>
                                            <li>• Correction NAF manquants (06h)</li>
                                        </ul>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Fonctionnalités récentes */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Zap className="h-5 w-5 text-primary" />
                                    Fonctionnalités Récentes
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="grid gap-4 md:grid-cols-3">
                                    <div className="rounded-lg border bg-muted/50 p-4">
                                        <h3 className="font-semibold mb-2 flex items-center gap-2">
                                            <Search className="h-4 w-4 text-primary" />
                                            Moteur de recherche
                                        </h3>
                                        <p className="text-sm text-muted-foreground mb-2">
                                            Recherche SIREN, SIRET ou nom directement depuis le Dashboard.
                                        </p>
                                        <ul className="text-xs space-y-1 text-muted-foreground">
                                            <li>• SIREN (9 chiffres) → BDD locale + Annuaire public</li>
                                            <li>• SIRET (14 chiffres) → extrait le SIREN</li>
                                            <li>• Nom → recherche dans la BDD locale</li>
                                            <li>• Rate limit : 30 req/min par IP</li>
                                        </ul>
                                    </div>
                                    <div className="rounded-lg border bg-muted/50 p-4">
                                        <h3 className="font-semibold mb-2 flex items-center gap-2">
                                            <FolderOpen className="h-4 w-4 text-primary" />
                                            Page "Mes Données"
                                        </h3>
                                        <p className="text-sm text-muted-foreground mb-2">
                                            Espace centralisé pour les entreprises suivies manuellement, favoris et historique de recherches.
                                        </p>
                                        <ul className="text-xs space-y-1 text-muted-foreground">
                                            <li>• Entreprises suivies (source="manual")</li>
                                            <li>• Favoris (cookie visiteur)</li>
                                            <li>• Recherches récentes (localStorage)</li>
                                        </ul>
                                    </div>
                                    <div className="rounded-lg border bg-muted/50 p-4">
                                        <h3 className="font-semibold mb-2 flex items-center gap-2">
                                            <BookMarked className="h-4 w-4 text-primary" />
                                            Enrichissement à la demande
                                        </h3>
                                        <p className="text-sm text-muted-foreground mb-2">
                                            Depuis "Mes Données", enrichissez chaque entreprise suivie via les 4 services disponibles.
                                        </p>
                                        <ul className="text-xs space-y-1 text-muted-foreground">
                                            <li>• <strong>Annuaire</strong> — adresse, effectifs (gratuit)</li>
                                            <li>• <strong>Pappers</strong> — financiers + dirigeants (~0.10€)</li>
                                            <li>• <strong>INPI</strong> — capital social, forme juridique (gratuit)</li>
                                            <li>• <strong>Infogreffe</strong> — comptes annuels (gratuit)</li>
                                        </ul>
                                    </div>
                                </div>

                                <div className="rounded-lg border bg-blue-50/50 border-blue-200 p-4">
                                    <h4 className="font-semibold text-sm mb-2 flex items-center gap-2">
                                        <Heart className="h-4 w-4 text-red-400" />
                                        Carte Analytics interactive
                                    </h4>
                                    <p className="text-sm text-muted-foreground">
                                        La carte sur la page Analytics est zoomable : au zoom ≥ 8, elle charge les entreprises géocodées du département visible et affiche leurs scores individuels. Un clic ouvre la fiche entreprise.
                                    </p>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Pipeline de données */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <GitBranch className="h-5 w-5 text-primary" />
                                    Pipeline de Données
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="space-y-6">
                                    <div className="flex gap-4">
                                        <div className="flex-shrink-0">
                                            <div className="flex h-10 w-10 items-center justify-center rounded-full bg-blue-100 text-blue-700 font-bold">
                                                1
                                            </div>
                                        </div>
                                        <div className="flex-1">
                                            <h3 className="font-semibold mb-1">Scan BODACC</h3>
                                            <p className="text-sm text-muted-foreground mb-2">
                                                Scan des annonces BODACC (liquidations, redressements, sauvegardes). Extraction des numéros SIREN.
                                            </p>
                                            <code className="text-xs bg-muted px-2 py-1 rounded">
                                                php artisan bodacc:scan --days=7
                                            </code>
                                        </div>
                                    </div>

                                    <div className="flex justify-center">
                                        <ArrowRight className="h-6 w-6 text-muted-foreground" />
                                    </div>

                                    <div className="flex gap-4">
                                        <div className="flex-shrink-0">
                                            <div className="flex h-10 w-10 items-center justify-center rounded-full bg-green-100 text-green-700 font-bold">
                                                2
                                            </div>
                                        </div>
                                        <div className="flex-1">
                                            <h3 className="font-semibold mb-1">Synchronisation SIRENE</h3>
                                            <p className="text-sm text-muted-foreground">
                                                Chaque SIREN est enrichi via l'API INSEE/SIRENE : raison sociale, adresse, code NAF, effectifs, forme juridique.
                                            </p>
                                        </div>
                                    </div>

                                    <div className="flex justify-center">
                                        <ArrowRight className="h-6 w-6 text-muted-foreground" />
                                    </div>

                                    <div className="flex gap-4">
                                        <div className="flex-shrink-0">
                                            <div className="flex h-10 w-10 items-center justify-center rounded-full bg-purple-100 text-purple-700 font-bold">
                                                3
                                            </div>
                                        </div>
                                        <div className="flex-1">
                                            <h3 className="font-semibold mb-1">Enrichissement Multi-Sources</h3>
                                            <p className="text-sm text-muted-foreground mb-2">
                                                Sources complémentaires pour les données légales, financières et raisons de difficulté.
                                            </p>
                                            <div className="flex flex-wrap gap-2 mt-2">
                                                <Badge variant="outline">Annuaire Entreprises</Badge>
                                                <Badge variant="outline">INPI API (RNE)</Badge>
                                                <Badge variant="outline">INPI Open Data — Comptes annuels</Badge>
                                                <Badge variant="outline">INPI Open Data — Formalités RNE</Badge>
                                                <Badge variant="outline">DataInfogreffe — Chiffres Clés</Badge>
                                                <Badge variant="outline">Infogreffe</Badge>
                                                <Badge variant="outline">Pappers (payant)</Badge>
                                                <Badge variant="outline">Timeline BODACC</Badge>
                                                <Badge variant="outline">Raisons difficulté (BODACC local)</Badge>
                                            </div>
                                        </div>
                                    </div>

                                    <div className="flex justify-center">
                                        <ArrowRight className="h-6 w-6 text-muted-foreground" />
                                    </div>

                                    <div className="flex gap-4">
                                        <div className="flex-shrink-0">
                                            <div className="flex h-10 w-10 items-center justify-center rounded-full bg-orange-100 text-orange-700 font-bold">
                                                4
                                            </div>
                                        </div>
                                        <div className="flex-1">
                                            <h3 className="font-semibold mb-1">Calcul du Score de reprise</h3>
                                            <p className="text-sm text-muted-foreground">
                                                Algorithme de notation 0-100 basé sur 5 critères pondérés : secteur NAF, statut de santé, taille, fraîcheur de la procédure et raisons de difficulté.
                                            </p>
                                        </div>
                                    </div>

                                    <div className="flex justify-center">
                                        <ArrowRight className="h-6 w-6 text-muted-foreground" />
                                    </div>

                                    <div className="flex gap-4">
                                        <div className="flex-shrink-0">
                                            <div className="flex h-10 w-10 items-center justify-center rounded-full bg-pink-100 text-pink-700 font-bold">
                                                5
                                            </div>
                                        </div>
                                        <div className="flex-1">
                                            <h3 className="font-semibold mb-1">Valorisation</h3>
                                            <p className="text-sm text-muted-foreground">
                                                Estimation de valeur via 3 méthodes complémentaires. La méthode "multiples d'effectifs" s'applique toujours ; les méthodes CA et patrimoniale nécessitent des données financières Pappers.
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Sources de données */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Database className="h-5 w-5 text-primary" />
                                    Sources de Données
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <Accordion type="single" collapsible className="w-full">
                                    <AccordionItem value="bodacc">
                                        <AccordionTrigger>
                                            <div className="flex items-center gap-2">
                                                <Database className="h-5 w-5 text-primary" />
                                                <span className="font-semibold">BODACC (Source primaire)</span>
                                                <Badge variant="outline">Gratuit</Badge>
                                            </div>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-3 pt-2">
                                                <p className="text-sm">
                                                    <strong>Bulletin Officiel des Annonces Civiles et Commerciales</strong> — source gouvernementale officielle publiée quotidiennement sur data.gouv.fr.
                                                </p>
                                                <div className="rounded-md bg-muted/50 p-4">
                                                    <h4 className="font-semibold mb-2">Données extraites :</h4>
                                                    <ul className="list-disc space-y-1 pl-5 text-sm">
                                                        <li>Type de procédure (liquidation, redressement, sauvegarde)</li>
                                                        <li>Numéros SIREN des entreprises</li>
                                                        <li>Date du jugement</li>
                                                        <li>Tribunal compétent</li>
                                                    </ul>
                                                    <h4 className="font-semibold mt-3 mb-2">Fréquence :</h4>
                                                    <p className="text-sm">Publication quotidienne (lundi–vendredi) — scan automatique à 11h.</p>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>

                                    <AccordionItem value="annuaire">
                                        <AccordionTrigger>
                                            <div className="flex items-center gap-2">
                                                <CheckCircle2 className="h-5 w-5 text-green-500" />
                                                <span className="font-semibold">Annuaire Entreprises</span>
                                                <Badge variant="outline">Gratuit</Badge>
                                            </div>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-3 pt-2">
                                                <p className="text-sm">
                                                    API publique de recherche-entreprises.api.gouv.fr — première source d'enrichissement pour toutes les entreprises.
                                                </p>
                                                <div className="rounded-md bg-muted/50 p-4">
                                                    <h4 className="font-semibold mb-2">Données collectées :</h4>
                                                    <ul className="list-disc space-y-1 pl-5 text-sm">
                                                        <li>Adresse du siège social</li>
                                                        <li>Code NAF/APE (secteur d'activité)</li>
                                                        <li>Effectifs (tranche INSEE)</li>
                                                        <li>Date de création</li>
                                                        <li>Statut actif/radié</li>
                                                    </ul>
                                                    <h4 className="font-semibold mt-3 mb-2">Commande :</h4>
                                                    <code className="text-xs">php artisan enrich:annuaire</code>
                                                    <p className="text-sm text-muted-foreground mt-1">Cron quotidien à 12h.</p>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>

                                    <AccordionItem value="inpi">
                                        <AccordionTrigger>
                                            <div className="flex items-center gap-2">
                                                <Award className="h-5 w-5 text-blue-500" />
                                                <span className="font-semibold">INPI</span>
                                                <Badge variant="outline">Gratuit</Badge>
                                            </div>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-3 pt-2">
                                                <p className="text-sm">
                                                    Institut National de la Propriété Industrielle — fournit les données légales et structurelles de l'entreprise via l'API RNCS.
                                                </p>
                                                <div className="rounded-md bg-muted/50 p-4">
                                                    <h4 className="font-semibold mb-2">Données collectées :</h4>
                                                    <ul className="list-disc space-y-1 pl-5 text-sm">
                                                        <li><strong>Capital social</strong></li>
                                                        <li><strong>Forme juridique</strong> (SAS, SARL, SA…)</li>
                                                        <li><strong>Dirigeant principal</strong></li>
                                                        <li><strong>Bilans PDF</strong> déposés au greffe</li>
                                                    </ul>
                                                    <h4 className="font-semibold mt-3 mb-2">Commande :</h4>
                                                    <code className="text-xs">php artisan enrich:inpi</code>
                                                    <p className="text-sm text-muted-foreground mt-1">Cron quotidien à 05h — quota 10k appels/jour (max 5k SIREN).</p>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>

                                    <AccordionItem value="infogreffe">
                                        <AccordionTrigger>
                                            <div className="flex items-center gap-2">
                                                <Server className="h-5 w-5 text-cyan-600" />
                                                <span className="font-semibold">Infogreffe</span>
                                                <Badge variant="outline">Gratuit</Badge>
                                            </div>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-3 pt-2">
                                                <p className="text-sm">
                                                    Infogreffe Open Data — comptes annuels déposés au greffe du tribunal de commerce. Source gratuite complémentaire à Pappers.
                                                </p>
                                                <div className="rounded-md bg-muted/50 p-4">
                                                    <h4 className="font-semibold mb-2">Données collectées :</h4>
                                                    <ul className="list-disc space-y-1 pl-5 text-sm">
                                                        <li>Chiffre d'affaires par exercice</li>
                                                        <li>Résultat net</li>
                                                        <li>Total bilan</li>
                                                    </ul>
                                                    <h4 className="font-semibold mt-3 mb-2">Intérêt :</h4>
                                                    <p className="text-sm">
                                                        Augmente le taux de valorisation (méthode CA) sans coût. Ne remplace pas Pappers (moins de données) mais utile quand Pappers n'est pas activé.
                                                    </p>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>

                                    <AccordionItem value="pappers">
                                        <AccordionTrigger>
                                            <div className="flex items-center gap-2">
                                                <Euro className="h-5 w-5 text-orange-500" />
                                                <span className="font-semibold">Pappers API</span>
                                                <Badge variant="outline">Premium — 0.10€/appel</Badge>
                                            </div>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-3 pt-2">
                                                <p className="text-sm">
                                                    Source premium pour données financières et dirigeants détaillés.
                                                </p>
                                                <div className="rounded-md bg-muted/50 p-4">
                                                    <h4 className="font-semibold mb-2">Données collectées :</h4>
                                                    <ul className="list-disc space-y-1 pl-5 text-sm">
                                                        <li><strong>Bilans financiers</strong> : CA, résultat net, EBITDA, actifs, passifs</li>
                                                        <li><strong>Dirigeants</strong> : Nom, fonction, date de nomination</li>
                                                        <li><strong>Procédures collectives</strong> : Historique complet</li>
                                                        <li><strong>Bénéficiaires effectifs</strong></li>
                                                        <li><strong>Capital social</strong></li>
                                                    </ul>
                                                    <h4 className="font-semibold mt-3 mb-2">Statut :</h4>
                                                    <p className="text-sm text-amber-600">
                                                        Service payant — partiellement activé (482 entreprises enrichies). Commande : <code>php artisan opportunities:enrich --limit=500 --min-score=60</code>
                                                    </p>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>

                                    <AccordionItem value="legifrance">
                                        <AccordionTrigger>
                                            <div className="flex items-center gap-2">
                                                <BookMarked className="h-5 w-5 text-purple-500" />
                                                <span className="font-semibold">Raisons de difficulté</span>
                                                <Badge variant="outline">Gratuit — BODACC local</Badge>
                                            </div>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-3 pt-2">
                                                <p className="text-sm">
                                                    Détection automatique des raisons de difficulté par analyse textuelle des annonces BODACC déjà stockées en base. <strong>Aucun appel API externe.</strong>
                                                </p>
                                                <div className="rounded-md bg-muted/50 p-4">
                                                    <h4 className="font-semibold mb-2">Raisons détectées :</h4>
                                                    <ul className="list-disc space-y-1 pl-5 text-sm">
                                                        <li><strong>Insolvabilité</strong> — cessation des paiements</li>
                                                        <li><strong>Crise de liquidité</strong> — difficultés de trésorerie</li>
                                                        <li><strong>Endettement excessif</strong> — passif supérieur à l'actif</li>
                                                        <li><strong>Déficit d'exploitation</strong> — pertes d'exploitation</li>
                                                        <li><strong>Perte de marchés</strong> — baisse du CA</li>
                                                        <li><strong>Fraude</strong> — abus de biens sociaux, détournement</li>
                                                    </ul>
                                                    <h4 className="font-semibold mt-3 mb-2">Impact scoring :</h4>
                                                    <p className="text-sm">
                                                        0 raison = 10 pts (max) — pénalité si insolvabilité ou fraude détectée. Confiance : 0.95 si phrase exacte, 0.75 si mot-clé partiel.
                                                    </p>
                                                    <h4 className="font-semibold mt-3 mb-2">Commande :</h4>
                                                    <code className="text-xs">php artisan enrich:legifrance</code>
                                                    <p className="text-sm text-muted-foreground mt-1">Cron quotidien à 14h.</p>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>

                                    <AccordionItem value="inpi-bulk">
                                        <AccordionTrigger>
                                            <div className="flex items-center gap-2">
                                                <Database className="h-5 w-5 text-blue-600" />
                                                <span className="font-semibold">INPI Open Data — Comptes annuels + Formalités RNE</span>
                                                <Badge variant="outline">Gratuit — Importé avr 2026</Badge>
                                            </div>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-3 pt-2">
                                                <p className="text-sm">
                                                    Deux imports bulk depuis data.inpi.fr — sources locales, aucun quota API, données de masse.
                                                </p>
                                                <div className="rounded-md bg-muted/50 p-4 space-y-3">
                                                    <div>
                                                        <h4 className="font-semibold mb-2">Comptes annuels (stock RNE) :</h4>
                                                        <ul className="list-disc space-y-1 pl-5 text-sm">
                                                            <li>Chiffre d'affaires, résultat net (codes liasse EE / HN)</li>
                                                            <li>Total actif (DL), capitaux propres (DI)</li>
                                                            <li>Table cible : <code className="text-xs bg-muted px-1 rounded">financial_data</code></li>
                                                        </ul>
                                                        <code className="text-xs block mt-2">php artisan inpi:import-comptes [--resume]</code>
                                                    </div>
                                                    <div className="border-t pt-3">
                                                        <h4 className="font-semibold mb-2">Formalités RNE (ZIP ~15 Go) :</h4>
                                                        <ul className="list-disc space-y-1 pl-5 text-sm">
                                                            <li>Nom du dirigeant, date de naissance (format YYYY-MM)</li>
                                                            <li>Capital social, forme juridique</li>
                                                            <li>Tables cibles : <code className="text-xs bg-muted px-1 rounded">bodacc_scan</code>, <code className="text-xs bg-muted px-1 rounded">companies</code>, <code className="text-xs bg-muted px-1 rounded">company_officers</code></li>
                                                        </ul>
                                                        <code className="text-xs block mt-2">php artisan inpi:import-formalites [--resume]</code>
                                                        <p className="text-xs text-muted-foreground mt-1">Auto-resume via fichier de progression. Ne jamais extraire le ZIP entier (117 Go décompressé).</p>
                                                    </div>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>

                                    <AccordionItem value="datainfogreffe">
                                        <AccordionTrigger>
                                            <div className="flex items-center gap-2">
                                                <Server className="h-5 w-5 text-teal-600" />
                                                <span className="font-semibold">DataInfogreffe — Chiffres Clés</span>
                                                <Badge variant="outline">Gratuit — Import annuel</Badge>
                                            </div>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-3 pt-2">
                                                <p className="text-sm">
                                                    Fichiers CSV "Chiffres Clés N-1" publiés annuellement sur <strong>opendata.datainfogreffe.fr</strong> — couvrent CA, résultat et effectifs des entreprises ayant déposé leurs comptes au greffe.
                                                </p>
                                                <div className="rounded-md bg-muted/50 p-4">
                                                    <h4 className="font-semibold mb-2">Données collectées :</h4>
                                                    <ul className="list-disc space-y-1 pl-5 text-sm">
                                                        <li>Chiffre d'affaires par exercice</li>
                                                        <li>Résultat net</li>
                                                        <li>Effectifs déclarés</li>
                                                        <li>Mise à jour des colonnes NAF + effectifs sur <code className="text-xs bg-muted px-1 rounded">companies</code> (option)</li>
                                                    </ul>
                                                    <h4 className="font-semibold mt-3 mb-2">Commande :</h4>
                                                    <code className="text-xs">php artisan datainfogreffe:import-chiffres-cles [--update-companies]</code>
                                                    <p className="text-sm text-muted-foreground mt-1">Procédure annuelle — télécharger le CSV sur opendata.datainfogreffe.fr chaque début d'année. Après import : relancer scoring + valuation.</p>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>

                                    <AccordionItem value="decp">
                                        <AccordionTrigger className="text-sm font-medium">
                                            <div className="flex items-center gap-2">
                                                <span>DECP — Marchés Publics</span>
                                                <span className="inline-flex items-center rounded-full bg-blue-100 px-2 py-0.5 text-xs font-medium text-blue-700">Gratuit · Hebdomadaire</span>
                                            </div>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-3 pt-2">
                                                <p className="text-sm">
                                                    Données Essentielles de la Commande Publique publiées sur <strong>data.gouv.fr</strong> — CSV direct ~2 Go couvrant tous les marchés publics notifiés depuis 2019.
                                                </p>
                                                <div className="rounded-md bg-muted/50 p-4">
                                                    <h4 className="font-semibold mb-2">Données collectées :</h4>
                                                    <ul className="list-disc space-y-1 pl-5 text-sm">
                                                        <li>Montant du marché</li>
                                                        <li>Durée en mois + date de fin estimée</li>
                                                        <li>Objet du marché (description)</li>
                                                        <li>SIRET de l'acheteur public</li>
                                                        <li>Indicateur de marché actif (<code className="text-xs bg-muted px-1 rounded">date_fin_estimee ≥ aujourd'hui</code>)</li>
                                                    </ul>
                                                    <h4 className="font-semibold mt-3 mb-2">Impact valorisation :</h4>
                                                    <p className="text-sm text-muted-foreground">Bonus multiplicateur appliqué dans <code className="text-xs bg-muted px-1 rounded">ValuationCalculator</code> selon le montant total des contrats actifs : ×1.05 (&lt;100k€) / ×1.10 (100k–500k€) / ×1.20 (500k–2M€) / ×1.30 (&gt;2M€).</p>
                                                    <h4 className="font-semibold mt-3 mb-2">Commande :</h4>
                                                    <code className="text-xs">php artisan decp:import [--force] [--file=path] [--dry-run]</code>
                                                    <p className="text-sm text-muted-foreground mt-1">Import hebdomadaire automatique (lundi 07h30). Téléchargement CSV (~2 Go) + jointure SIREN avec <code className="text-xs bg-muted px-1 rounded">companies</code>. Après import : relancer valuation:calculate pour recalculer les bonus.</p>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>
                                </Accordion>
                            </CardContent>
                        </Card>

                        {/* Identification des cibles */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Target className="h-5 w-5 text-primary" />
                                    Comment on Identifie les Opportunités
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <p className="text-sm">
                                    Une entreprise devient une <strong>"cible de reprise"</strong> ({' '}
                                    <code className="text-xs bg-muted px-1 py-0.5 rounded">is_target = true</code>
                                    ) dès qu'une procédure collective est détectée dans le BODACC :
                                </p>
                                <div className="space-y-2">
                                    {[
                                        { label: 'Liquidation judiciaire', color: 'bg-red-50 border-red-200 text-red-700' },
                                        { label: 'Redressement judiciaire', color: 'bg-orange-50 border-orange-200 text-orange-700' },
                                        { label: 'Sauvegarde / procédure collective générique', color: 'bg-yellow-50 border-yellow-200 text-yellow-700' },
                                        { label: 'Difficultés détectées (in_difficulty)', color: 'bg-amber-50 border-amber-200 text-amber-700' },
                                    ].map((item) => (
                                        <div key={item.label} className={`flex items-center gap-2 rounded-lg border px-3 py-2 text-sm ${item.color}`}>
                                            <CheckCircle2 className="h-4 w-4 flex-shrink-0" />
                                            {item.label}
                                        </div>
                                    ))}
                                </div>
                                <p className="text-xs text-muted-foreground">
                                    Priorité de détection : Liquidation {'>'} Redressement {'>'} Sauvegarde (premier match gagne, annonce la plus récente prioritaire).
                                </p>
                                <div className="rounded-lg border-2 border-primary/20 bg-primary/5 p-4 mt-2">
                                    <h4 className="font-semibold mb-2 flex items-center gap-2">
                                        <BarChart3 className="h-4 w-4 text-primary" />
                                        Résultat actuel
                                    </h4>
                                    <p className="text-sm">
                                        Sur 6 889 entreprises analysées,{' '}
                                        <strong>4 588 sont identifiées comme cibles de reprise</strong>{' '}
                                        (66.6% de taux de qualification)
                                    </p>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Système de scoring */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Award className="h-5 w-5 text-primary" />
                                    Calcul du Score de reprise
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <p className="text-sm">
                                    Le score de reprise (0-100) évalue l'attractivité d'une entreprise pour une acquisition. Il combine 5 critères pondérés.
                                </p>

                                <h3 className="font-semibold mt-4">5 critères (100 points max)</h3>
                                <div className="space-y-3">
                                    <div className="p-3 rounded-lg bg-blue-50 border border-blue-200">
                                        <div className="flex items-center justify-between mb-2">
                                            <h4 className="font-semibold text-sm">1. Attractivité du secteur (NAF)</h4>
                                            <Badge variant="outline">30 pts</Badge>
                                        </div>
                                        <ul className="text-xs space-y-1 pl-4">
                                            <li>• <strong>28–30 pts</strong> : Tech/IT (62, 63)</li>
                                            <li>• <strong>26–28 pts</strong> : Conseil, Santé (70, 71, 86, 87)</li>
                                            <li>• <strong>22–25 pts</strong> : Services B2B (69, 73, 74)</li>
                                            <li>• <strong>18–20 pts</strong> : Commerce (46, 47)</li>
                                            <li>• <strong>10–15 pts</strong> : Restauration, BTP traditionnel</li>
                                        </ul>
                                    </div>

                                    <div className="p-3 rounded-lg bg-green-50 border border-green-200">
                                        <div className="flex items-center justify-between mb-2">
                                            <h4 className="font-semibold text-sm">2. Statut de santé</h4>
                                            <Badge variant="outline">25 pts</Badge>
                                        </div>
                                        <ul className="text-xs space-y-1 pl-4">
                                            <li>• <strong>25 pts</strong> : Redressement judiciaire (meilleure opportunité d'acquisition)</li>
                                            <li>• <strong>20 pts</strong> : Sauvegarde</li>
                                            <li>• <strong>12 pts</strong> : Liquidation (actifs récupérables, décote forte)</li>
                                            <li>• <strong>8 pts</strong> : En difficulté</li>
                                        </ul>
                                    </div>

                                    <div className="p-3 rounded-lg bg-purple-50 border border-purple-200">
                                        <div className="flex items-center justify-between mb-2">
                                            <h4 className="font-semibold text-sm">3. Taille (effectifs)</h4>
                                            <Badge variant="outline">20 pts</Badge>
                                        </div>
                                        <ul className="text-xs space-y-1 pl-4">
                                            <li>• <strong>20 pts</strong> : 10–20 employés (taille idéale)</li>
                                            <li>• <strong>17 pts</strong> : 20–50 employés</li>
                                            <li>• <strong>14 pts</strong> : 50–200 employés</li>
                                            <li>• <strong>10 pts</strong> : 5–10 ou 200–500 employés</li>
                                            <li>• <strong>5 pts</strong> : {'<'}5 ou {'>'}500 employés</li>
                                        </ul>
                                    </div>

                                    <div className="p-3 rounded-lg bg-orange-50 border border-orange-200">
                                        <div className="flex items-center justify-between mb-2">
                                            <h4 className="font-semibold text-sm">4. Fraîcheur de la procédure</h4>
                                            <Badge variant="outline">15 pts</Badge>
                                        </div>
                                        <ul className="text-xs space-y-1 pl-4">
                                            <li>• <strong>15 pts</strong> : {'<'} 3 mois (fenêtre d'action optimale)</li>
                                            <li>• <strong>12 pts</strong> : 3–6 mois</li>
                                            <li>• <strong>8 pts</strong> : 6–12 mois</li>
                                            <li>• <strong>5 pts</strong> : 1–3 ans</li>
                                            <li>• <strong>4 pts</strong> : {'>'} 3 ans (procédure ancienne)</li>
                                        </ul>
                                    </div>

                                    <div className="p-3 rounded-lg bg-pink-50 border border-pink-200">
                                        <div className="flex items-center justify-between mb-2">
                                            <h4 className="font-semibold text-sm">5. Raisons de difficulté</h4>
                                            <Badge variant="outline">10 pts</Badge>
                                        </div>
                                        <ul className="text-xs space-y-1 pl-4">
                                            <li>• <strong>10 pts</strong> : Aucune raison détectée</li>
                                            <li>• <strong>7 pts</strong> : Raisons détectées (perte de marchés, déficit…)</li>
                                            <li>• <strong>3 pts</strong> : Insolvabilité ou endettement excessif</li>
                                            <li>• <strong>0 pt</strong> : Fraude ou abus détectés</li>
                                        </ul>
                                    </div>
                                </div>

                                <div className="rounded-lg border-2 border-primary/20 bg-primary/5 p-4 mt-4">
                                    <h4 className="font-semibold mb-3">Classification des scores</h4>
                                    <div className="grid grid-cols-2 gap-2 text-sm">
                                        <div className="flex items-center gap-2">
                                            <div className="w-3 h-3 rounded-full bg-green-500"></div>
                                            <span><strong>Excellent</strong> : ≥ 75 pts (430 entreprises)</span>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <div className="w-3 h-3 rounded-full bg-blue-500"></div>
                                            <span><strong>Good</strong> : 60–74 pts (1 546 entreprises)</span>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <div className="w-3 h-3 rounded-full bg-yellow-500"></div>
                                            <span><strong>Medium</strong> : 40–59 pts</span>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <div className="w-3 h-3 rounded-full bg-red-500"></div>
                                            <span><strong>Low</strong> : {'<'} 40 pts</span>
                                        </div>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Valorisation */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Euro className="h-5 w-5 text-primary" />
                                    Méthodes de Valorisation
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <p className="text-sm">
                                    3 méthodes complémentaires sont appliquées selon les données disponibles. La méthode "multiples d'effectifs" s'applique dès qu'un effectif est renseigné. Les méthodes CA et patrimoniale nécessitent des données financières (Pappers ou Infogreffe).
                                </p>

                                <Accordion type="single" collapsible className="w-full">
                                    <AccordionItem value="employees">
                                        <AccordionTrigger>
                                            <span className="font-semibold">1. Multiples d'Effectifs (toujours disponible)</span>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-3 pt-2">
                                                <p className="text-sm">
                                                    Valorisation = Effectifs × Valeur par employé × Coefficient santé
                                                </p>
                                                <div className="rounded-md bg-muted/50 p-4">
                                                    <h4 className="font-semibold mb-2">Valeur par employé :</h4>
                                                    <ul className="text-sm space-y-1">
                                                        <li>• Tech/Conseil : <strong>100 k€</strong></li>
                                                        <li>• Services B2B : <strong>75 k€</strong></li>
                                                        <li>• Industrie : <strong>50 k€</strong></li>
                                                        <li>• Commerce/Restauration : <strong>30 k€</strong></li>
                                                    </ul>
                                                    <h4 className="font-semibold mt-3 mb-2">Coefficient santé :</h4>
                                                    <ul className="text-sm space-y-1">
                                                        <li>• Liquidation : <strong>0.20×</strong></li>
                                                        <li>• Redressement : <strong>0.50×</strong></li>
                                                        <li>• Saine : <strong>1.0×</strong></li>
                                                    </ul>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>

                                    <AccordionItem value="revenue">
                                        <AccordionTrigger>
                                            <span className="font-semibold">2. Multiples de Chiffre d'Affaires (si données financières)</span>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-3 pt-2">
                                                <p className="text-sm">
                                                    Valorisation = CA × Multiple sectoriel × Coefficient santé
                                                </p>
                                                <div className="rounded-md bg-muted/50 p-4">
                                                    <h4 className="font-semibold mb-2">Multiples par secteur :</h4>
                                                    <ul className="text-sm space-y-1">
                                                        <li>• Tech/IT (62, 63) : <strong>1.5×</strong></li>
                                                        <li>• Services (70, 71) : <strong>1.3×</strong></li>
                                                        <li>• Industrie : <strong>0.8×</strong></li>
                                                        <li>• Commerce : <strong>0.3×</strong></li>
                                                        <li>• Défaut : <strong>0.6×</strong></li>
                                                    </ul>
                                                    <h4 className="font-semibold mt-3 mb-2">Coefficient santé :</h4>
                                                    <ul className="text-sm space-y-1">
                                                        <li>• Liquidation : <strong>0.30×</strong></li>
                                                        <li>• Redressement : <strong>0.50×</strong></li>
                                                        <li>• Saine : <strong>1.0×</strong></li>
                                                    </ul>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>

                                    <AccordionItem value="patrimonial">
                                        <AccordionTrigger>
                                            <span className="font-semibold">3. Méthode Patrimoniale (si bilan complet)</span>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-3 pt-2">
                                                <p className="text-sm">
                                                    Valorisation = (Actifs − Passifs) × Coefficient de réalisation
                                                </p>
                                                <div className="rounded-md bg-muted/50 p-4">
                                                    <h4 className="font-semibold mb-2">Coefficient de réalisation :</h4>
                                                    <ul className="text-sm space-y-1">
                                                        <li>• Liquidation : <strong>30%</strong> (vente forcée)</li>
                                                        <li>• Redressement : <strong>65%</strong></li>
                                                        <li>• Saine : <strong>100%</strong></li>
                                                    </ul>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>
                                </Accordion>

                                <div className="rounded-lg border-2 border-primary/20 bg-primary/5 p-4 mt-4">
                                    <h4 className="font-semibold mb-2">Résultat final</h4>
                                    <p className="text-sm mb-2">
                                        Résultat = moyenne pondérée des méthodes applicables → fourchette Min/Médiane/Max + niveau de confiance.
                                    </p>
                                    <p className="text-sm text-amber-600">
                                        <AlertCircle className="h-4 w-4 inline mr-1" />
                                        2 347/4 588 entreprises valorisées (51%) — principalement limité par les effectifs = 0 (données SIRENE indisponibles).
                                    </p>
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                )}

                {/* ONGLET 2 : TECHNIQUE */}
                {activeTab === 'technique' && (
                    <div className="space-y-6">
                        {/* Architecture */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Layers className="h-5 w-5 text-primary" />
                                    Architecture Technique
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="grid gap-4 md:grid-cols-2">
                                    <div className="rounded-lg border bg-muted/50 p-4">
                                        <h3 className="font-semibold mb-2">Backend</h3>
                                        <ul className="text-sm space-y-1 text-muted-foreground">
                                            <li>• Laravel 12, PHP 8.3</li>
                                            <li>• MySQL 5.7</li>
                                            <li>• Saloon (client HTTP)</li>
                                            <li>• Docker + Docker Compose + Nginx</li>
                                        </ul>
                                    </div>
                                    <div className="rounded-lg border bg-muted/50 p-4">
                                        <h3 className="font-semibold mb-2">Frontend</h3>
                                        <ul className="text-sm space-y-1 text-muted-foreground">
                                            <li>• React 19, TypeScript</li>
                                            <li>• Inertia.js (SPA sans API séparée)</li>
                                            <li>• Tailwind CSS v4 + shadcn/ui</li>
                                            <li>• Recharts + React-Leaflet</li>
                                        </ul>
                                    </div>
                                </div>
                                <div className="rounded-lg border bg-muted/50 p-4">
                                    <h3 className="font-semibold mb-2">Ports locaux</h3>
                                    <ul className="text-sm space-y-1 text-muted-foreground font-mono">
                                        <li>• http://localhost:8080 → Application</li>
                                        <li>• http://localhost:8081 → phpMyAdmin</li>
                                        <li>• http://localhost:5173 → Vite dev server (HMR)</li>
                                    </ul>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Commandes Artisan */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Terminal className="h-5 w-5 text-primary" />
                                    Commandes Artisan Disponibles
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="space-y-4">
                                    <div className="rounded-lg border p-4">
                                        <h3 className="font-semibold mb-2 flex items-center gap-2">
                                            <Database className="h-4 w-4 text-primary" />
                                            bodacc:scan
                                        </h3>
                                        <code className="block bg-muted p-3 rounded text-sm mb-2 font-mono">
                                            php artisan bodacc:scan [--days=7] [--deep]
                                        </code>
                                        <p className="text-sm text-muted-foreground">
                                            Scan BODACC et extraction des SIREN en procédure collective. <code>--deep</code> = 30 jours.
                                        </p>
                                    </div>

                                    <div className="rounded-lg border p-4">
                                        <h3 className="font-semibold mb-2 flex items-center gap-2">
                                            <Server className="h-4 w-4 text-primary" />
                                            Enrichissements
                                        </h3>
                                        <div className="space-y-2">
                                            {[
                                                { cmd: 'php artisan enrich:annuaire', desc: 'Adresse, effectifs, NAF via Annuaire Entreprises (gratuit)' },
                                                { cmd: 'php artisan bodacc:enrich-inpi --limit=5000', desc: 'Capital social, dirigeant via INPI (quota 10k/j) — table bodacc_scan' },
                                                { cmd: 'php artisan enrich:legifrance', desc: 'Raisons de difficulté — analyse BODACC local (0 appel API)' },
                                                { cmd: 'php artisan enrich:boamp', desc: 'Timeline procédures depuis BODACC local' },
                                                { cmd: 'php artisan enrich:geocode --limit=500', desc: 'Géocodage lat/lng via API BAN' },
                                                { cmd: 'php artisan bodacc:fix-naf --api-limit=5000', desc: 'Correction codes NAF manquants — 4 passes (SQL A/B/C + API Annuaire)' },
                                                { cmd: 'php artisan inpi:import-comptes [--resume]', desc: 'Import bulk comptes annuels INPI — fichiers stock_*.json dans storage/app/inpi_comptes/' },
                                                { cmd: 'php artisan inpi:import-formalites [--resume]', desc: 'Import bulk formalités RNE — ZIP stock_RNE_formalites_*.zip (~15 Go)' },
                                                { cmd: 'php artisan datainfogreffe:import-chiffres-cles', desc: 'Import CSV DataInfogreffe Chiffres Clés N-1 (annuel)' },
                                                { cmd: 'php artisan opportunities:enrich --limit=500 --min-score=60', desc: 'Enrichissement Pappers top opportunités (~0.10€/appel)' },
                                            ].map(({ cmd, desc }) => (
                                                <div key={cmd} className="rounded-md bg-muted/50 p-3">
                                                    <code className="text-xs font-mono">{cmd}</code>
                                                    <p className="text-xs text-muted-foreground mt-1">{desc}</p>
                                                </div>
                                            ))}
                                        </div>
                                    </div>

                                    <div className="rounded-lg border p-4">
                                        <h3 className="font-semibold mb-2 flex items-center gap-2">
                                            <Award className="h-4 w-4 text-primary" />
                                            Scoring & Valorisation
                                        </h3>
                                        <div className="space-y-2">
                                            <div className="rounded-md bg-muted/50 p-3">
                                                <code className="text-xs font-mono">php artisan scoring:calculate [--limit=100] [--force]</code>
                                                <p className="text-xs text-muted-foreground mt-1">Calcule les scores de reprise pour toutes les cibles (<code>is_target=true</code>).</p>
                                            </div>
                                            <div className="rounded-md bg-muted/50 p-3">
                                                <code className="text-xs font-mono">php artisan vendeur:calculate-scores [--limit=N] [--force]</code>
                                                <p className="text-xs text-muted-foreground mt-1">Calcule la probabilité de cession (Module Vendeur) — 5 critères, table <code>vendeur_scores</code>. Cron 00h30.</p>
                                            </div>
                                            <div className="rounded-md bg-muted/50 p-3">
                                                <code className="text-xs font-mono">php artisan valuation:calculate --no-interaction</code>
                                                <p className="text-xs text-muted-foreground mt-1">Calcule les valorisations (3 méthodes).</p>
                                            </div>
                                            <div className="rounded-md bg-muted/50 p-3">
                                                <code className="text-xs font-mono">php artisan scores:recalculate-with-financials</code>
                                                <p className="text-xs text-muted-foreground mt-1">Recalcul des scores après enrichissement Pappers.</p>
                                            </div>
                                        </div>
                                    </div>

                                    <div className="rounded-lg border p-4">
                                        <h3 className="font-semibold mb-2 flex items-center gap-2">
                                            <Database className="h-4 w-4 text-destructive" />
                                            Maintenance
                                        </h3>
                                        <div className="rounded-md bg-muted/50 p-3">
                                            <code className="text-xs font-mono">php artisan companies:purge [--days=90] [--dry-run]</code>
                                            <p className="text-xs text-muted-foreground mt-1">Suppression définitive des entreprises soft-deleted. Planifié le 1er du mois à 03h30.</p>
                                        </div>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Structure BDD */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <FileCode className="h-5 w-5 text-primary" />
                                    Structure de la Base de Données
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <Accordion type="single" collapsible className="w-full">
                                    <AccordionItem value="companies">
                                        <AccordionTrigger>
                                            <span className="font-semibold">Table: companies</span>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-2 pt-2">
                                                <p className="text-sm mb-2">Table principale — toutes les entreprises détectées dans le BODACC. Clé d'unicité : <code>siren</code>.</p>
                                                <div className="rounded-md bg-muted/50 p-3 font-mono text-xs space-y-1">
                                                    <div>id, siren, name, activity, category</div>
                                                    <div>effectifs, creation_date, address</div>
                                                    <div>postal_code, city, naf_code, ape_label</div>
                                                    <div>health_status, procedure_date, procedure_type</div>
                                                    <div>is_target, source, last_synced_at</div>
                                                    <div>inpi_enriched_at, legal_form, capital_social</div>
                                                    <div>latitude, longitude (géocodage BAN)</div>
                                                    <div>deleted_at (soft delete)</div>
                                                </div>
                                                <p className="text-xs text-muted-foreground">
                                                    ⚠️ <code>opportunity_score</code> est une <strong>relation HasOne</strong>, pas une colonne. Ne jamais faire <code>SELECT companies.opportunity_score</code>.
                                                </p>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>

                                    <AccordionItem value="scores">
                                        <AccordionTrigger>
                                            <span className="font-semibold">Table: opportunity_scores</span>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-2 pt-2">
                                                <p className="text-sm mb-2">Scores de reprise calculés — relation HasOne depuis Company.</p>
                                                <div className="rounded-md bg-muted/50 p-3 font-mono text-xs space-y-1">
                                                    <div>id, company_id, score (0-100), level</div>
                                                    <div>confidence (high/medium/low)</div>
                                                    <div>criteria_details (JSON — détail des 5 critères)</div>
                                                    <div>recommendation, calculated_at</div>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>

                                    <AccordionItem value="valuations">
                                        <AccordionTrigger>
                                            <span className="font-semibold">Table: company_valuations</span>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-2 pt-2">
                                                <p className="text-sm mb-2">Valorisations calculées — relation HasOne depuis Company.</p>
                                                <div className="rounded-md bg-muted/50 p-3 font-mono text-xs space-y-1">
                                                    <div>id, company_id</div>
                                                    <div>valuation_min, valuation_median, valuation_max</div>
                                                    <div>confidence, methods_used (JSON)</div>
                                                    <div>calculated_at</div>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>

                                    <AccordionItem value="financials">
                                        <AccordionTrigger>
                                            <span className="font-semibold">Table: financial_data</span>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-2 pt-2">
                                                <p className="text-sm mb-2">Données financières annuelles — relation HasMany depuis Company. Source : Pappers ou Infogreffe.</p>
                                                <div className="rounded-md bg-muted/50 p-3 font-mono text-xs space-y-1">
                                                    <div>id, company_id, fiscal_year_end</div>
                                                    <div>revenue, net_income, ebitda</div>
                                                    <div>total_assets, total_liabilities, equity</div>
                                                    <div>source ('pappers' | 'infogreffe')</div>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>

                                    <AccordionItem value="bodacc">
                                        <AccordionTrigger>
                                            <span className="font-semibold">Autres tables clés</span>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-2 pt-2 text-sm">
                                                <div className="rounded-md bg-muted/50 p-3 space-y-2">
                                                    {[
                                                        ['bodacc_announcements', 'Annonces BODACC brutes — HasMany depuis Company'],
                                                        ['difficulty_reasons', 'Raisons de difficulté (SoftDeletes) — source : analyse BODACC local'],
                                                        ['procedure_timeline', 'Timeline événements procédure (SoftDeletes) — source : BODACC local'],
                                                        ['company_officers', 'Dirigeants — source : INPI Formalités / Pappers. Inclut date_naissance (format Y-m-d)'],
                                                        ['vendeur_scores', 'Probabilité de cession Module Vendeur — siren UNIQUE, score (0-100), level, confidence, details JSON. Calculé par vendeur:calculate-scores (cron 00h30)'],
                                                        ['public_contracts', 'Marchés publics DECP — uid UNIQUE, siren, montant, date_fin_estimee. Alimente le bonus valorisation (+5% à +30%)'],
                                                        ['bodacc_sync_queue', 'File de staging BODACC → sync SIRENE (ADR-003 — chunking mémoire)'],
                                                        ['scan_history', 'Historique des scans BODACC (started_at, sirens_detected, companies_synced, status)'],
                                                        ['favorites', 'Favoris par cookie visiteur (session_id)'],
                                                    ].map(([table, desc]) => (
                                                        <div key={table}>
                                                            <code className="text-xs font-semibold">{table}</code>
                                                            <p className="text-xs text-muted-foreground">{desc}</p>
                                                        </div>
                                                    ))}
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>
                                </Accordion>
                            </CardContent>
                        </Card>

                        {/* Services disponibles */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Code className="h-5 w-5 text-primary" />
                                    Services & Classes Principales
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="space-y-3">
                                    {[
                                        { cls: 'App\\Services\\Bodacc\\BodaccScanner', desc: 'Scan BODACC + extraction SIREN' },
                                        { cls: 'App\\Services\\AnnuaireEntreprisesService', desc: 'Enrichissement adresse, effectifs, NAF' },
                                        { cls: 'App\\Services\\PappersService', desc: 'Données financières + dirigeants (payant)' },
                                        { cls: 'App\\Services\\InpiEnrichmentService', desc: 'Capital social, dirigeant, forme juridique, bilans PDF' },
                                        { cls: 'App\\Services\\InfogreffeService', desc: 'Comptes annuels (CA, résultat, bilan) depuis Infogreffe Open Data' },
                                        { cls: 'App\\Services\\Scoring\\OpportunityScorer', desc: 'Calcul du score de reprise (0-100) — 5 critères pondérés (is_target=true)' },
                                        { cls: 'App\\Services\\Scoring\\VendeurScorer', desc: 'Probabilité de cession (0-100) — 5 critères, input array bodacc_scan. Table vendeur_scores.' },
                                        { cls: 'App\\Services\\Valuation\\ValuationCalculator', desc: 'Calcul des valorisations (3 méthodes + moyenne pondérée + bonus marchés publics DECP)' },
                                        { cls: 'App\\Services\\NafService', desc: 'Logique NAF centralisée — familles, scores, labels (singleton)' },
                                        { cls: 'App\\Services\\BanGeocoderService', desc: 'Géocodage lat/lng via API BAN (adresse.data.gouv.fr)' },
                                        { cls: 'App\\Repository\\CompanyRepository', desc: 'Requêtes complexes — opportunités filtrées, stats, pipeline BODACC' },
                                        { cls: 'App\\Repository\\AnalyticsRepository', desc: 'Données page Analytics — scores, carte, timeline' },
                                        { cls: 'App\\Repository\\VendeurRepository', desc: 'Module Vendeur — vendeurs potentiels, acquereurs, stats, analyse agrégée' },
                                    ].map(({ cls, desc }) => (
                                        <div key={cls} className="rounded-lg border p-3">
                                            <code className="text-xs font-semibold">{cls}</code>
                                            <p className="text-sm text-muted-foreground mt-1">{desc}</p>
                                        </div>
                                    ))}
                                </div>
                            </CardContent>
                        </Card>

                        {/* CRON Configuration */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Clock className="h-5 w-5 text-primary" />
                                    Automatisation (CRON)
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <p className="text-sm mb-4">
                                    Les tâches sont planifiées via <code>routes/console.php</code> (Laravel Scheduler). Un seul cron système suffit : <code>* * * * * php artisan schedule:run</code>.
                                </p>
                                <div className="space-y-2 text-sm">
                                    {[
                                        ['00h', 'scoring:calculate', 'Calcul des scores de reprise (Module Reprise)'],
                                        ['00h30', 'vendeur:calculate-scores', 'Probabilité de cession — Module Vendeur (table vendeur_scores)'],
                                        ['01h', 'valuation:calculate --only-targets --no-interaction', 'Calcul des valorisations'],
                                        ['02h', 'bodacc:enrich-sirene --year=2025', 'Enrichissement SIRENE BODACC 2025'],
                                        ['03h', 'bodacc:enrich-sirene --year=2024', 'Enrichissement SIRENE BODACC 2024'],
                                        ['04h', 'enrich:geocode --limit=500', 'Géocodage adresses (API BAN)'],
                                        ['05h', 'bodacc:enrich-inpi --limit=5000 --session-size=200 --session-pause=600', 'Enrichissement INPI bodacc_scan (quota 10k/j — pauses anti-blocage IP)'],
                                        ['06h', 'bodacc:fix-naf --api-limit=5000', 'Correction NAF manquants — passes SQL A/B/C + API Annuaire (~5 000 SIREN/j)'],
                                        ['07h30', 'decp:import --force', 'Import marchés publics DECP — public_contracts (bonus valorisation)'],
                                        ['11h', 'bodacc:scan', 'Scan BODACC quotidien'],
                                        ['12h', 'enrich:annuaire', 'Enrichissement Annuaire Entreprises'],
                                        ['13h', 'enrich:boamp', 'Timeline procédures (BODACC local)'],
                                        ['14h', 'enrich:legifrance', 'Raisons de difficulté (BODACC local)'],
                                    ].map(([time, cmd, desc]) => (
                                        <div key={cmd} className="flex items-start gap-3 rounded-md border px-3 py-2">
                                            <span className="w-10 shrink-0 font-mono text-xs font-bold text-muted-foreground">{time}</span>
                                            <div>
                                                <code className="text-xs">{cmd}</code>
                                                <p className="text-xs text-muted-foreground">{desc}</p>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                )}

                        {/* Sources à venir */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Clock className="h-5 w-5 text-primary" />
                                    Sources de données à venir
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="space-y-3">
                                    {[
                                        {
                                            title: 'Nantissements INPI (RNE)',
                                            badge: 'Priorité 1 — Effort nul',
                                            color: 'green',
                                            desc: 'Les nantissements sur matériel, véhicules et fonds de commerce font partie du flux RNE déjà importé. Extraire les actes de type "nantissement" permet d\'approcher la valeur des actifs physiques (montant garanti = estimation basse) sans Pappers.',
                                        },
                                        {
                                            title: 'Marques et Brevets INPI',
                                            badge: 'Priorité 1 — Effort moyen',
                                            color: 'blue',
                                            desc: 'Open Data INPI via FTP (format XML, inscription gratuite). 3 M+ de marques depuis 1976. Permet d\'identifier les actifs immatériels d\'une cible : une PME tech en liquidation avec des brevets actifs vaut 3 à 10× plus qu\'une PME sans PI.',
                                        },
                                        {
                                            title: 'Journal Officiel DILA',
                                            badge: 'Priorité 2 — Connecteur prêt',
                                            color: 'purple',
                                            desc: 'DilaConnector déjà codé dans le projet. Détecte les AGE convoquées et modifications statutaires publiées au JO, qui précèdent une cession de 6 à 18 mois — signal pré-cession plus précoce que le BODACC.',
                                        },
                                        {
                                            title: 'ICPE — Installations Classées (Géorisques)',
                                            badge: 'Priorité 2 — Faible effort',
                                            color: 'orange',
                                            desc: 'CSV national sur georisques.gouv.fr (SIRET présent, mis à jour quotidiennement). Révèle les entreprises avec installations industrielles lourdes (régime Autorisation ou Seveso) — signal d\'actifs physiques substantiels.',
                                        },
                                        {
                                            title: 'INSEE ESANE — Benchmarks sectoriels',
                                            badge: 'Priorité 3 — Effort moyen',
                                            color: 'gray',
                                            desc: 'Marges, CA médians et taux de survie par code NAF (data.gouv.fr). Permet de remplacer les multiples de valorisation codés en dur dans ValuationCalculator par de vrais ratios sectoriels mis à jour annuellement.',
                                        },
                                    ].map(({ title, badge, color, desc }) => (
                                        <div key={title} className={`rounded-lg border p-3 ${
                                            color === 'green'  ? 'border-green-200 bg-green-50/50'   :
                                            color === 'blue'   ? 'border-blue-200 bg-blue-50/50'     :
                                            color === 'purple' ? 'border-purple-200 bg-purple-50/50' :
                                            color === 'orange' ? 'border-orange-200 bg-orange-50/50' :
                                            'border-gray-200 bg-gray-50/50'
                                        }`}>
                                            <div className="flex items-center gap-2 mb-1 flex-wrap">
                                                <span className="font-medium text-sm">{title}</span>
                                                <Badge variant="outline" className="text-xs">{badge}</Badge>
                                            </div>
                                            <p className="text-xs text-muted-foreground">{desc}</p>
                                        </div>
                                    ))}
                                </div>
                            </CardContent>
                        </Card>

                {/* Footer */}
                <div className="text-center text-sm text-muted-foreground pb-8 pt-4">
                    <p>Plateforme Reprise • Version 1.7.x • Mai 2026</p>
                    <p className="text-xs mt-1">
                        Laravel 12 • React 19 • TypeScript • Inertia.js • Tailwind CSS v4
                    </p>
                </div>
            </div>
        </AppSidebarLayout>
    );
}
