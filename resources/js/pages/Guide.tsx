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
                        Guide Complet de la Plateforme M&A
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
                                    La plateforme M&A automatise l'identification
                                    et l'évaluation d'opportunités d'acquisition
                                    parmi les entreprises françaises en procédure
                                    collective. Elle scanne quotidiennement le
                                    BODACC, enrichit les données via 5 sources
                                    officielles, calcule un score M&A et estime
                                    la valorisation.
                                </p>
                                <div className="grid gap-4 md:grid-cols-2 mt-4">
                                    <div className="rounded-lg border bg-muted/50 p-4">
                                        <h3 className="font-semibold mb-2 flex items-center gap-2">
                                            <Database className="h-4 w-4 text-primary" />
                                            Données actuelles
                                        </h3>
                                        <ul className="text-sm space-y-1 text-muted-foreground">
                                            <li>• 6,889 entreprises analysées</li>
                                            <li>• 4,588 scores M&A calculés</li>
                                            <li>• 2,347 valorisations</li>
                                            <li>• 96 départements couverts</li>
                                        </ul>
                                    </div>
                                    <div className="rounded-lg border bg-muted/50 p-4">
                                        <h3 className="font-semibold mb-2 flex items-center gap-2">
                                            <Zap className="h-4 w-4 text-primary" />
                                            Automatisation
                                        </h3>
                                        <ul className="text-sm space-y-1 text-muted-foreground">
                                            <li>• Scan BODACC quotidien</li>
                                            <li>• Enrichissement automatique</li>
                                            <li>• Scoring en temps réel</li>
                                            <li>• Mise à jour continue</li>
                                        </ul>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Nouvelles fonctionnalités */}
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
                                            Validation stricte côté client et serveur.
                                        </p>
                                        <ul className="text-xs space-y-1 text-muted-foreground">
                                            <li>• SIREN (9 chiffres) → BDD locale + Annuaire public</li>
                                            <li>• SIRET (14 chiffres) → extrait le SIREN automatiquement</li>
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
                                            Espace centralisé groupant les entreprises ajoutées manuellement, les favoris et l'historique de recherches.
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
                                            Depuis "Mes Données", enrichissez chaque entreprise suivie via les 3 services disponibles.
                                        </p>
                                        <ul className="text-xs space-y-1 text-muted-foreground">
                                            <li>• <strong>Annuaire</strong> — adresse, effectifs (gratuit)</li>
                                            <li>• <strong>Pappers</strong> — financiers + dirigeants (~0.10€)</li>
                                            <li>• <strong>INPI</strong> — brevets + marques (gratuit)</li>
                                        </ul>
                                    </div>
                                </div>

                                <div className="rounded-lg border bg-blue-50/50 border-blue-200 p-4">
                                    <h4 className="font-semibold text-sm mb-2 flex items-center gap-2">
                                        <Heart className="h-4 w-4 text-red-400" />
                                        Carte Analytics interactive
                                    </h4>
                                    <p className="text-sm text-muted-foreground">
                                        La carte sur la page Analytics est désormais zoomable : au zoom ≥ 8, elle charge les entreprises individuelles du département visible et affiche leurs scores. Un clic ouvre la fiche entreprise.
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
                                            <h3 className="font-semibold mb-2">
                                                Scan BODACC
                                            </h3>
                                            <p className="text-sm text-muted-foreground mb-2">
                                                Téléchargement et parsing des
                                                fichiers XML du BODACC publiés
                                                quotidiennement sur data.gouv.fr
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
                                            <h3 className="font-semibold mb-2">
                                                Extraction SIREN
                                            </h3>
                                            <p className="text-sm text-muted-foreground">
                                                Détection des numéros SIREN dans
                                                les annonces de procédures
                                                collectives (jugements
                                                d'ouverture, redressement,
                                                liquidation)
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
                                            <h3 className="font-semibold mb-2">
                                                Enrichissement Multi-Sources
                                            </h3>
                                            <p className="text-sm text-muted-foreground mb-2">
                                                Chaque SIREN est enrichi via plusieurs
                                                sources officielles pour collecter données
                                                légales, financières, administratives et
                                                raisons de difficulté
                                            </p>
                                            <div className="flex flex-wrap gap-2 mt-2">
                                                <Badge variant="outline">
                                                    Annuaire Entreprises
                                                </Badge>
                                                <Badge variant="outline">
                                                    Pappers
                                                </Badge>
                                                <Badge variant="outline">
                                                    INPI
                                                </Badge>
                                                <Badge variant="outline">
                                                    Timeline BODACC
                                                </Badge>
                                                <Badge variant="outline">
                                                    Raisons difficulté (BODACC local)
                                                </Badge>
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
                                            <h3 className="font-semibold mb-2">
                                                Calcul du Score M&A
                                            </h3>
                                            <p className="text-sm text-muted-foreground">
                                                Algorithme de notation 0-100 basé
                                                sur 5 critères pondérés + bonus
                                                financiers (CA, résultat, liquidité)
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
                                            <h3 className="font-semibold mb-2">
                                                Valorisation
                                            </h3>
                                            <p className="text-sm text-muted-foreground">
                                                Estimation de valeur via 3 méthodes
                                                complémentaires (multiples de CA,
                                                multiples d'effectifs, patrimoniale)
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
                                <Accordion
                                    type="single"
                                    collapsible
                                    className="w-full"
                                >
                                    <AccordionItem value="bodacc">
                                        <AccordionTrigger>
                                            <div className="flex items-center gap-2">
                                                <Database className="h-5 w-5 text-primary" />
                                                <span className="font-semibold">
                                                    BODACC (Source primaire)
                                                </span>
                                                <Badge variant="outline">
                                                    Gratuit
                                                </Badge>
                                            </div>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-3 pt-2">
                                                <p className="text-sm">
                                                    <strong>
                                                        Bulletin Officiel des
                                                        Annonces Civiles et
                                                        Commerciales
                                                    </strong>{' '}
                                                    - Source gouvernementale
                                                    officielle publiée quotidiennement
                                                </p>
                                                <div className="rounded-md bg-muted/50 p-4">
                                                    <h4 className="font-semibold mb-2">
                                                        URL :
                                                    </h4>
                                                    <code className="text-xs">
                                                        https://www.data.gouv.fr/fr/datasets/bodacc/
                                                    </code>
                                                    <h4 className="font-semibold mt-3 mb-2">
                                                        Données extraites :
                                                    </h4>
                                                    <ul className="list-disc space-y-1 pl-5 text-sm">
                                                        <li>
                                                            Numéros SIREN des
                                                            entreprises
                                                        </li>
                                                        <li>
                                                            Type de procédure
                                                            (liquidation,
                                                            redressement, sauvegarde)
                                                        </li>
                                                        <li>
                                                            Date du jugement
                                                        </li>
                                                        <li>Tribunal compétent</li>
                                                        <li>
                                                            Numéro RCS / RM
                                                        </li>
                                                    </ul>
                                                    <h4 className="font-semibold mt-3 mb-2">
                                                        Fréquence :
                                                    </h4>
                                                    <p className="text-sm">
                                                        Publication quotidienne (du
                                                        lundi au vendredi) - Scan
                                                        automatique configuré via CRON
                                                    </p>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>

                                    <AccordionItem value="annuaire">
                                        <AccordionTrigger>
                                            <div className="flex items-center gap-2">
                                                <CheckCircle2 className="h-5 w-5 text-green-500" />
                                                <span className="font-semibold">
                                                    Annuaire Entreprises (INSEE)
                                                </span>
                                                <Badge variant="outline">
                                                    Gratuit
                                                </Badge>
                                            </div>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-3 pt-2">
                                                <p className="text-sm">
                                                    API officielle de l'INSEE pour
                                                    les données d'immatriculation
                                                </p>
                                                <div className="rounded-md bg-muted/50 p-4">
                                                    <h4 className="font-semibold mb-2">
                                                        URL :
                                                    </h4>
                                                    <code className="text-xs">
                                                        https://api.gouv.fr/les-api/api-entreprise
                                                    </code>
                                                    <h4 className="font-semibold mt-3 mb-2">
                                                        Données collectées :
                                                    </h4>
                                                    <ul className="list-disc space-y-1 pl-5 text-sm">
                                                        <li>
                                                            Raison sociale complète
                                                        </li>
                                                        <li>Adresse du siège social</li>
                                                        <li>
                                                            Code NAF/APE (secteur
                                                            d'activité)
                                                        </li>
                                                        <li>Forme juridique</li>
                                                        <li>
                                                            Effectifs (tranche INSEE)
                                                        </li>
                                                        <li>Date de création</li>
                                                        <li>
                                                            Statut actif/radié
                                                        </li>
                                                    </ul>
                                                    <h4 className="font-semibold mt-3 mb-2">
                                                        Utilisation :
                                                    </h4>
                                                    <p className="text-sm">
                                                        Première source
                                                        d'enrichissement pour toutes
                                                        les entreprises. Gratuit,
                                                        fiable, exhaustif.
                                                    </p>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>

                                    <AccordionItem value="pappers">
                                        <AccordionTrigger>
                                            <div className="flex items-center gap-2">
                                                <Euro className="h-5 w-5 text-orange-500" />
                                                <span className="font-semibold">
                                                    Pappers API
                                                </span>
                                                <Badge variant="outline">
                                                    Premium - 0.10€/appel
                                                </Badge>
                                            </div>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-3 pt-2">
                                                <p className="text-sm">
                                                    Source premium pour données
                                                    financières et juridiques
                                                    détaillées
                                                </p>
                                                <div className="rounded-md bg-muted/50 p-4">
                                                    <h4 className="font-semibold mb-2">
                                                        URL :
                                                    </h4>
                                                    <code className="text-xs">
                                                        https://www.pappers.fr/api
                                                    </code>
                                                    <h4 className="font-semibold mt-3 mb-2">
                                                        Données collectées :
                                                    </h4>
                                                    <ul className="list-disc space-y-1 pl-5 text-sm">
                                                        <li>
                                                            <strong>
                                                                Bilans financiers
                                                            </strong>{' '}
                                                            : CA, résultat net,
                                                            EBITDA, actifs, passifs
                                                        </li>
                                                        <li>
                                                            <strong>
                                                                Dirigeants
                                                            </strong>{' '}
                                                            : Nom, fonction, date de
                                                            nomination
                                                        </li>
                                                        <li>
                                                            <strong>
                                                                Procédures
                                                                collectives
                                                            </strong>{' '}
                                                            : Historique complet des
                                                            jugements
                                                        </li>
                                                        <li>
                                                            <strong>
                                                                Bénéficiaires
                                                                effectifs
                                                            </strong>
                                                        </li>
                                                        <li>
                                                            <strong>Capital social</strong>
                                                        </li>
                                                    </ul>
                                                    <h4 className="font-semibold mt-3 mb-2">
                                                        Coût actuel :
                                                    </h4>
                                                    <p className="text-sm">
                                                        ~1,370 entreprises enrichies
                                                        = 137€ dépensés
                                                    </p>
                                                    <p className="text-sm text-amber-600 mt-1">
                                                        Service payant — non activé actuellement.
                                                    </p>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>

                                    <AccordionItem value="inpi">
                                        <AccordionTrigger>
                                            <div className="flex items-center gap-2">
                                                <Award className="h-5 w-5 text-blue-500" />
                                                <span className="font-semibold">
                                                    INPI
                                                </span>
                                                <Badge variant="outline">
                                                    Gratuit
                                                </Badge>
                                            </div>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-3 pt-2">
                                                <p className="text-sm">
                                                    Institut National de la
                                                    Propriété Industrielle - Marques
                                                    et brevets
                                                </p>
                                                <div className="rounded-md bg-muted/50 p-4">
                                                    <h4 className="font-semibold mb-2">
                                                        Données collectées :
                                                    </h4>
                                                    <ul className="list-disc space-y-1 pl-5 text-sm">
                                                        <li>
                                                            Marques déposées (nombre
                                                            et détails)
                                                        </li>
                                                        <li>Brevets actifs</li>
                                                        <li>
                                                            Dessins et modèles
                                                        </li>
                                                    </ul>
                                                    <h4 className="font-semibold mt-3 mb-2">
                                                        Impact scoring :
                                                    </h4>
                                                    <p className="text-sm">
                                                        Les marques et brevets
                                                        augmentent l'attractivité
                                                        (actif immatériel valorisable)
                                                    </p>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>

                                    <AccordionItem value="legifrance">
                                        <AccordionTrigger>
                                            <div className="flex items-center gap-2">
                                                <BookMarked className="h-5 w-5 text-purple-500" />
                                                <span className="font-semibold">
                                                    Raisons de difficulté
                                                </span>
                                                <Badge variant="outline">
                                                    Gratuit — BODACC local
                                                </Badge>
                                            </div>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-3 pt-2">
                                                <p className="text-sm">
                                                    Détection automatique des raisons de
                                                    difficulté par analyse textuelle des
                                                    annonces BODACC déjà stockées en base.
                                                    Aucun appel API externe — lecture locale uniquement.
                                                </p>
                                                <div className="rounded-md bg-muted/50 p-4">
                                                    <h4 className="font-semibold mb-2">
                                                        Raisons détectées :
                                                    </h4>
                                                    <ul className="list-disc space-y-1 pl-5 text-sm">
                                                        <li><strong>Insolvabilité</strong> — cessation des paiements</li>
                                                        <li><strong>Crise de liquidité</strong> — difficultés de trésorerie</li>
                                                        <li><strong>Endettement excessif</strong> — passif supérieur à l'actif</li>
                                                        <li><strong>Déficit d'exploitation</strong> — pertes d'exploitation</li>
                                                        <li><strong>Perte de marchés</strong> — baisse du CA</li>
                                                        <li><strong>Fraude</strong> — abus de biens sociaux, détournement</li>
                                                    </ul>
                                                    <h4 className="font-semibold mt-3 mb-2">
                                                        Score de confiance :
                                                    </h4>
                                                    <p className="text-sm">
                                                        0.95 si phrase exacte détectée — 0.75 si mot-clé partiel.
                                                        Impact sur le score M&A : critère "Difficultés" (max 10 pts).
                                                    </p>
                                                    <h4 className="font-semibold mt-3 mb-2">
                                                        Commande :
                                                    </h4>
                                                    <code className="text-xs">
                                                        php artisan enrich:legifrance
                                                    </code>
                                                    <p className="text-sm text-muted-foreground mt-1">
                                                        Cron quotidien à 14h — traite uniquement les entreprises non encore enrichies.
                                                    </p>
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
                                    Une entreprise devient une{' '}
                                    <strong>"cible M&A"</strong> si elle répond
                                    aux critères suivants :
                                </p>
                                <div className="space-y-3">
                                    <div className="flex items-start gap-3 p-3 rounded-lg bg-muted/50">
                                        <CheckCircle2 className="h-5 w-5 text-green-500 flex-shrink-0 mt-0.5" />
                                        <div>
                                            <h4 className="font-semibold text-sm">
                                                Procédure collective active
                                            </h4>
                                            <p className="text-sm text-muted-foreground">
                                                Entreprise en redressement
                                                judiciaire, liquidation ou
                                                sauvegarde (détectée via BODACC)
                                            </p>
                                        </div>
                                    </div>
                                    <div className="flex items-start gap-3 p-3 rounded-lg bg-muted/50">
                                        <CheckCircle2 className="h-5 w-5 text-green-500 flex-shrink-0 mt-0.5" />
                                        <div>
                                            <h4 className="font-semibold text-sm">
                                                Données enrichies suffisantes
                                            </h4>
                                            <p className="text-sm text-muted-foreground">
                                                Au minimum : raison sociale,
                                                secteur NAF, effectifs, adresse
                                            </p>
                                        </div>
                                    </div>
                                    <div className="flex items-start gap-3 p-3 rounded-lg bg-muted/50">
                                        <CheckCircle2 className="h-5 w-5 text-green-500 flex-shrink-0 mt-0.5" />
                                        <div>
                                            <h4 className="font-semibold text-sm">
                                                Statut actif ou récent
                                            </h4>
                                            <p className="text-sm text-muted-foreground">
                                                Entreprise non radiée au RCS
                                                (procédure en cours)
                                            </p>
                                        </div>
                                    </div>
                                </div>
                                <div className="rounded-lg border-2 border-primary/20 bg-primary/5 p-4 mt-4">
                                    <h4 className="font-semibold mb-2 flex items-center gap-2">
                                        <BarChart3 className="h-4 w-4 text-primary" />
                                        Résultat actuel
                                    </h4>
                                    <p className="text-sm">
                                        Sur 6,889 entreprises analysées,{' '}
                                        <strong>4,588 sont identifiées comme cibles M&A</strong>{' '}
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
                                    Calcul du Score M&A
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <p className="text-sm">
                                    Le score M&A (0-100) évalue l'attractivité
                                    d'une entreprise pour une acquisition. Il
                                    combine 5 critères de base pondérés + des
                                    bonus financiers.
                                </p>

                                <h3 className="font-semibold mt-4">
                                    Critères de base (100 points max)
                                </h3>
                                <div className="space-y-3">
                                    <div className="p-3 rounded-lg bg-blue-50 border border-blue-200">
                                        <div className="flex items-center justify-between mb-2">
                                            <h4 className="font-semibold text-sm">
                                                1. Attractivité du secteur
                                            </h4>
                                            <Badge variant="outline">30 pts</Badge>
                                        </div>
                                        <p className="text-sm text-muted-foreground mb-2">
                                            Notation du code NAF selon son potentiel
                                        </p>
                                        <ul className="text-xs space-y-1 pl-4">
                                            <li>
                                                • <strong>30 pts</strong> : Tech
                                                (62, 63), Conseil (70, 71), Santé
                                                (86, 87)
                                            </li>
                                            <li>
                                                • <strong>25 pts</strong> : Services
                                                B2B (69, 73, 74)
                                            </li>
                                            <li>
                                                • <strong>20 pts</strong> :
                                                Industrie innovante (26, 27, 28)
                                            </li>
                                            <li>
                                                • <strong>15 pts</strong> :
                                                Commerce (46, 47)
                                            </li>
                                            <li>
                                                • <strong>10 pts</strong> :
                                                Restauration, BTP traditionnel
                                            </li>
                                        </ul>
                                    </div>

                                    <div className="p-3 rounded-lg bg-green-50 border border-green-200">
                                        <div className="flex items-center justify-between mb-2">
                                            <h4 className="font-semibold text-sm">
                                                2. Taille de l'entreprise
                                            </h4>
                                            <Badge variant="outline">25 pts</Badge>
                                        </div>
                                        <p className="text-sm text-muted-foreground mb-2">
                                            Effectifs optimaux pour M&A
                                        </p>
                                        <ul className="text-xs space-y-1 pl-4">
                                            <li>
                                                • <strong>25 pts</strong> : 20-200
                                                employés (sweet spot)
                                            </li>
                                            <li>
                                                • <strong>20 pts</strong> : 10-20
                                                ou 200-500 employés
                                            </li>
                                            <li>
                                                • <strong>15 pts</strong> : 5-10
                                                employés
                                            </li>
                                            <li>
                                                • <strong>10 pts</strong> : {'<'}5 ou {'>'}500
                                                employés
                                            </li>
                                        </ul>
                                    </div>

                                    <div className="p-3 rounded-lg bg-purple-50 border border-purple-200">
                                        <div className="flex items-center justify-between mb-2">
                                            <h4 className="font-semibold text-sm">
                                                3. Stade de la procédure
                                            </h4>
                                            <Badge variant="outline">20 pts</Badge>
                                        </div>
                                        <ul className="text-xs space-y-1 pl-4">
                                            <li>
                                                • <strong>20 pts</strong> :
                                                Redressement judiciaire (meilleure
                                                opportunité)
                                            </li>
                                            <li>
                                                • <strong>15 pts</strong> :
                                                Liquidation (actifs récupérables)
                                            </li>
                                            <li>
                                                • <strong>10 pts</strong> :
                                                Sauvegarde (moins urgent)
                                            </li>
                                        </ul>
                                    </div>

                                    <div className="p-3 rounded-lg bg-orange-50 border border-orange-200">
                                        <div className="flex items-center justify-between mb-2">
                                            <h4 className="font-semibold text-sm">
                                                4. Localisation géographique
                                            </h4>
                                            <Badge variant="outline">15 pts</Badge>
                                        </div>
                                        <ul className="text-xs space-y-1 pl-4">
                                            <li>
                                                • <strong>15 pts</strong> : Île-de-France,
                                                Lyon, Marseille
                                            </li>
                                            <li>
                                                • <strong>12 pts</strong> : Grandes
                                                métropoles régionales
                                            </li>
                                            <li>
                                                • <strong>8 pts</strong> : Villes
                                                moyennes
                                            </li>
                                        </ul>
                                    </div>

                                    <div className="p-3 rounded-lg bg-pink-50 border border-pink-200">
                                        <div className="flex items-center justify-between mb-2">
                                            <h4 className="font-semibold text-sm">
                                                5. Âge de l'entreprise
                                            </h4>
                                            <Badge variant="outline">10 pts</Badge>
                                        </div>
                                        <ul className="text-xs space-y-1 pl-4">
                                            <li>
                                                • <strong>10 pts</strong> : 5-15
                                                ans (maturité idéale)
                                            </li>
                                            <li>
                                                • <strong>7 pts</strong> : 15-30
                                                ans
                                            </li>
                                            <li>
                                                • <strong>5 pts</strong> : {'<'}5 ou {'>'}30
                                                ans
                                            </li>
                                        </ul>
                                    </div>
                                </div>

                                <h3 className="font-semibold mt-6">
                                    Bonus financiers (si données Pappers disponibles)
                                </h3>
                                <div className="space-y-2">
                                    <div className="flex items-center justify-between p-2 rounded bg-muted/50 text-sm">
                                        <span>Chiffre d'affaires {'>'}1M€</span>
                                        <Badge>+5 pts</Badge>
                                    </div>
                                    <div className="flex items-center justify-between p-2 rounded bg-muted/50 text-sm">
                                        <span>Résultat net positif</span>
                                        <Badge>+5 pts</Badge>
                                    </div>
                                    <div className="flex items-center justify-between p-2 rounded bg-muted/50 text-sm">
                                        <span>Ratio de liquidité {'>'}1.5</span>
                                        <Badge>+5 pts</Badge>
                                    </div>
                                    <div className="flex items-center justify-between p-2 rounded bg-muted/50 text-sm">
                                        <span>Marques ou brevets INPI</span>
                                        <Badge>+3 pts</Badge>
                                    </div>
                                </div>

                                <div className="rounded-lg border-2 border-primary/20 bg-primary/5 p-4 mt-4">
                                    <h4 className="font-semibold mb-2">
                                        Classification des scores
                                    </h4>
                                    <div className="grid grid-cols-2 gap-2 text-sm">
                                        <div className="flex items-center gap-2">
                                            <div className="w-3 h-3 rounded-full bg-green-500"></div>
                                            <span>
                                                Excellent : 80-100 (430 entreprises)
                                            </span>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <div className="w-3 h-3 rounded-full bg-blue-500"></div>
                                            <span>
                                                Good : 60-79 (1,546 entreprises)
                                            </span>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <div className="w-3 h-3 rounded-full bg-yellow-500"></div>
                                            <span>Medium : 40-59</span>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <div className="w-3 h-3 rounded-full bg-red-500"></div>
                                            <span>Low : 0-39</span>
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
                                    La valorisation est calculée uniquement si
                                    l'entreprise possède des données financières
                                    (via Pappers). 3 méthodes complémentaires sont
                                    appliquées :
                                </p>

                                <Accordion
                                    type="single"
                                    collapsible
                                    className="w-full"
                                >
                                    <AccordionItem value="revenue">
                                        <AccordionTrigger>
                                            <span className="font-semibold">
                                                1. Multiples de Chiffre d'Affaires
                                            </span>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-3 pt-2">
                                                <p className="text-sm">
                                                    Valorisation = CA × Multiple
                                                    sectoriel × Coefficient santé
                                                </p>
                                                <div className="rounded-md bg-muted/50 p-4">
                                                    <h4 className="font-semibold mb-2">
                                                        Multiples par secteur :
                                                    </h4>
                                                    <ul className="text-sm space-y-1">
                                                        <li>
                                                            • Tech/IT (62, 63) :{' '}
                                                            <strong>1.5x</strong>
                                                        </li>
                                                        <li>
                                                            • Services (70, 71) :{' '}
                                                            <strong>1.3x</strong>
                                                        </li>
                                                        <li>
                                                            • Industrie : <strong>0.8x</strong>
                                                        </li>
                                                        <li>
                                                            • Commerce : <strong>0.3x</strong>
                                                        </li>
                                                        <li>
                                                            • Défaut : <strong>0.6x</strong>
                                                        </li>
                                                    </ul>
                                                    <h4 className="font-semibold mt-3 mb-2">
                                                        Coefficient santé :
                                                    </h4>
                                                    <ul className="text-sm space-y-1">
                                                        <li>
                                                            • Liquidation :{' '}
                                                            <strong>0.3x</strong> (décote forte)
                                                        </li>
                                                        <li>
                                                            • Redressement :{' '}
                                                            <strong>0.65x</strong>
                                                        </li>
                                                        <li>
                                                            • Saine : <strong>1.0x</strong>
                                                        </li>
                                                    </ul>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>

                                    <AccordionItem value="employees">
                                        <AccordionTrigger>
                                            <span className="font-semibold">
                                                2. Multiples d'Effectifs
                                            </span>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-3 pt-2">
                                                <p className="text-sm">
                                                    Valorisation = Effectifs ×
                                                    Valeur par employé × Coefficient
                                                    santé
                                                </p>
                                                <div className="rounded-md bg-muted/50 p-4">
                                                    <h4 className="font-semibold mb-2">
                                                        Valeur par employé :
                                                    </h4>
                                                    <ul className="text-sm space-y-1">
                                                        <li>
                                                            • Tech/Conseil :{' '}
                                                            <strong>100k€</strong>
                                                        </li>
                                                        <li>
                                                            • Services B2B :{' '}
                                                            <strong>75k€</strong>
                                                        </li>
                                                        <li>
                                                            • Industrie :{' '}
                                                            <strong>50k€</strong>
                                                        </li>
                                                        <li>
                                                            • Commerce/Resto :{' '}
                                                            <strong>30k€</strong>
                                                        </li>
                                                    </ul>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>

                                    <AccordionItem value="patrimonial">
                                        <AccordionTrigger>
                                            <span className="font-semibold">
                                                3. Méthode Patrimoniale
                                            </span>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-3 pt-2">
                                                <p className="text-sm">
                                                    Valorisation = (Actifs -
                                                    Passifs) × Coefficient de
                                                    réalisation
                                                </p>
                                                <div className="rounded-md bg-muted/50 p-4">
                                                    <h4 className="font-semibold mb-2">
                                                        Coefficient de réalisation :
                                                    </h4>
                                                    <ul className="text-sm space-y-1">
                                                        <li>
                                                            • Liquidation :{' '}
                                                            <strong>30%</strong> (vente
                                                            forcée)
                                                        </li>
                                                        <li>
                                                            • Redressement :{' '}
                                                            <strong>65%</strong>
                                                        </li>
                                                        <li>
                                                            • Saine :{' '}
                                                            <strong>100%</strong>
                                                        </li>
                                                    </ul>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>
                                </Accordion>

                                <div className="rounded-lg border-2 border-primary/20 bg-primary/5 p-4 mt-4">
                                    <h4 className="font-semibold mb-2">
                                        Résultat final
                                    </h4>
                                    <p className="text-sm mb-2">
                                        La plateforme affiche les 3 valorisations
                                        + une <strong>valorisation moyenne</strong>{' '}
                                        pour donner une fourchette d'estimation.
                                    </p>
                                    <p className="text-sm text-amber-600">
                                        <AlertCircle className="h-4 w-4 inline mr-1" />
                                        2,347/4,588 entreprises valorisées (51%) -
                                        Limité par disponibilité données Pappers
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
                                        <h3 className="font-semibold mb-2">
                                            Backend
                                        </h3>
                                        <ul className="text-sm space-y-1 text-muted-foreground">
                                            <li>• Laravel 12</li>
                                            <li>• PHP 8.3</li>
                                            <li>• MySQL 8.0</li>
                                            <li>• Docker + Docker Compose</li>
                                        </ul>
                                    </div>
                                    <div className="rounded-lg border bg-muted/50 p-4">
                                        <h3 className="font-semibold mb-2">
                                            Frontend
                                        </h3>
                                        <ul className="text-sm space-y-1 text-muted-foreground">
                                            <li>• React 19</li>
                                            <li>• TypeScript</li>
                                            <li>• Inertia.js (SSR)</li>
                                            <li>• Tailwind CSS</li>
                                            <li>• shadcn/ui</li>
                                        </ul>
                                    </div>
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
                                            php artisan bodacc:scan [--days=7]
                                            [--force]
                                        </code>
                                        <p className="text-sm text-muted-foreground mb-2">
                                            Télécharge et parse les fichiers XML du
                                            BODACC, extrait les SIREN et crée les
                                            enregistrements Company.
                                        </p>
                                        <div className="text-xs space-y-1 mt-2">
                                            <div>
                                                <code>--days=N</code> : Nombre de
                                                jours à scanner (défaut: 7)
                                            </div>
                                            <div>
                                                <code>--force</code> : Ignore le
                                                cache et force le re-téléchargement
                                            </div>
                                        </div>
                                    </div>

                                    <div className="rounded-lg border p-4">
                                        <h3 className="font-semibold mb-2 flex items-center gap-2">
                                            <Server className="h-4 w-4 text-primary" />
                                            company:enrich
                                        </h3>
                                        <code className="block bg-muted p-3 rounded text-sm mb-2 font-mono">
                                            php artisan company:enrich
                                            [--service=annuaire] [--limit=100]
                                        </code>
                                        <p className="text-sm text-muted-foreground mb-2">
                                            Enrichit les entreprises via les services
                                            d'API externes (Annuaire, Pappers, INPI).
                                        </p>
                                        <div className="text-xs space-y-1 mt-2">
                                            <div>
                                                <code>--service=annuaire</code> :
                                                Choisir le service (annuaire,
                                                pappers, inpi)
                                            </div>
                                            <div>
                                                <code>--limit=N</code> : Limiter le
                                                nombre d'entreprises
                                            </div>
                                        </div>
                                    </div>

                                    <div className="rounded-lg border p-4">
                                        <h3 className="font-semibold mb-2 flex items-center gap-2">
                                            <Award className="h-4 w-4 text-primary" />
                                            scores:calculate
                                        </h3>
                                        <code className="block bg-muted p-3 rounded text-sm mb-2 font-mono">
                                            php artisan scores:calculate [--siren=XXX]
                                        </code>
                                        <p className="text-sm text-muted-foreground mb-2">
                                            Calcule ou recalcule les scores M&A pour
                                            toutes les entreprises cibles.
                                        </p>
                                        <div className="text-xs space-y-1 mt-2">
                                            <div>
                                                <code>--siren=XXX</code> : Calculer
                                                pour un SIREN spécifique uniquement
                                            </div>
                                        </div>
                                    </div>

                                    <div className="rounded-lg border p-4">
                                        <h3 className="font-semibold mb-2 flex items-center gap-2">
                                            <Euro className="h-4 w-4 text-primary" />
                                            valuation:calculate
                                        </h3>
                                        <code className="block bg-muted p-3 rounded text-sm mb-2 font-mono">
                                            php artisan valuation:calculate
                                            [--siren=XXX]
                                        </code>
                                        <p className="text-sm text-muted-foreground mb-2">
                                            Calcule les valorisations pour les
                                            entreprises ayant des données
                                            financières.
                                        </p>
                                        <div className="text-xs space-y-1 mt-2">
                                            <div>
                                                <code>--siren=XXX</code> : Valoriser
                                                une entreprise spécifique
                                            </div>
                                        </div>
                                    </div>

                                    <div className="rounded-lg border p-4">
                                        <h3 className="font-semibold mb-2 flex items-center gap-2">
                                            <Database className="h-4 w-4 text-destructive" />
                                            companies:purge
                                        </h3>
                                        <code className="block bg-muted p-3 rounded text-sm mb-2 font-mono">
                                            php artisan companies:purge [--days=90]
                                            [--dry-run]
                                        </code>
                                        <p className="text-sm text-muted-foreground mb-2">
                                            Supprime définitivement les entreprises
                                            soft-deleted depuis plus de N jours.
                                            Planifié automatiquement le 1er du mois.
                                        </p>
                                        <div className="text-xs space-y-1 mt-2">
                                            <div>
                                                <code>--days=N</code> : Seuil en
                                                jours (défaut: 90)
                                            </div>
                                            <div>
                                                <code>--dry-run</code> : Affiche le
                                                nombre d'entreprises concernées sans
                                                supprimer
                                            </div>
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
                                <Accordion
                                    type="single"
                                    collapsible
                                    className="w-full"
                                >
                                    <AccordionItem value="companies">
                                        <AccordionTrigger>
                                            <span className="font-semibold">
                                                Table: companies
                                            </span>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-2 pt-2">
                                                <p className="text-sm mb-2">
                                                    Stocke toutes les entreprises
                                                    détectées dans le BODACC
                                                </p>
                                                <div className="rounded-md bg-muted/50 p-3 font-mono text-xs">
                                                    <div>
                                                        id, siren, name, activity,
                                                        category
                                                    </div>
                                                    <div>
                                                        effectifs, creation_date,
                                                        address
                                                    </div>
                                                    <div>
                                                        postal_code, city, status
                                                    </div>
                                                    <div>
                                                        health_status,
                                                        procedure_date,
                                                        procedure_type
                                                    </div>
                                                    <div>
                                                        is_target, last_synced_at
                                                    </div>
                                                    <div>
                                                        ape_label, naf_code,
                                                        legal_form, capital
                                                    </div>
                                                    <div>
                                                        deleted_at (soft delete)
                                                    </div>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>

                                    <AccordionItem value="scores">
                                        <AccordionTrigger>
                                            <span className="font-semibold">
                                                Table: opportunity_scores
                                            </span>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-2 pt-2">
                                                <p className="text-sm mb-2">
                                                    Scores M&A calculés pour chaque
                                                    cible
                                                </p>
                                                <div className="rounded-md bg-muted/50 p-3 font-mono text-xs">
                                                    <div>
                                                        id, company_id, score, level
                                                    </div>
                                                    <div>
                                                        sector_score, size_score,
                                                        procedure_score
                                                    </div>
                                                    <div>
                                                        location_score, age_score
                                                    </div>
                                                    <div>
                                                        financial_bonus, details
                                                        (JSON)
                                                    </div>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>

                                    <AccordionItem value="valuations">
                                        <AccordionTrigger>
                                            <span className="font-semibold">
                                                Table: valuations
                                            </span>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-2 pt-2">
                                                <p className="text-sm mb-2">
                                                    Valorisations calculées
                                                </p>
                                                <div className="rounded-md bg-muted/50 p-3 font-mono text-xs">
                                                    <div>
                                                        id, company_id,
                                                        revenue_method_value
                                                    </div>
                                                    <div>
                                                        employee_method_value,
                                                        patrimonial_method_value
                                                    </div>
                                                    <div>
                                                        average_value, method_details
                                                        (JSON)
                                                    </div>
                                                    <div>calculated_at</div>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>

                                    <AccordionItem value="financials">
                                        <AccordionTrigger>
                                            <span className="font-semibold">
                                                Table: financials
                                            </span>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-2 pt-2">
                                                <p className="text-sm mb-2">
                                                    Données financières annuelles
                                                    (Pappers)
                                                </p>
                                                <div className="rounded-md bg-muted/50 p-3 font-mono text-xs">
                                                    <div>
                                                        id, company_id, year,
                                                        revenue
                                                    </div>
                                                    <div>
                                                        net_income, ebitda, assets,
                                                        liabilities
                                                    </div>
                                                    <div>equity, cash_flow</div>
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
                                    <div className="rounded-lg border p-3">
                                        <code className="text-sm font-semibold">
                                            App\Services\Bodacc\BodaccScanner
                                        </code>
                                        <p className="text-sm text-muted-foreground mt-1">
                                            Service de scan et parsing des fichiers
                                            BODACC XML
                                        </p>
                                    </div>
                                    <div className="rounded-lg border p-3">
                                        <code className="text-sm font-semibold">
                                            App\Services\Enrichment\AnnuaireService
                                        </code>
                                        <p className="text-sm text-muted-foreground mt-1">
                                            Enrichissement via API Annuaire
                                            Entreprises
                                        </p>
                                    </div>
                                    <div className="rounded-lg border p-3">
                                        <code className="text-sm font-semibold">
                                            App\Services\Enrichment\PappersService
                                        </code>
                                        <p className="text-sm text-muted-foreground mt-1">
                                            Enrichissement données financières via
                                            Pappers API
                                        </p>
                                    </div>
                                    <div className="rounded-lg border p-3">
                                        <code className="text-sm font-semibold">
                                            App\Services\Scoring\OpportunityScoreCalculator
                                        </code>
                                        <p className="text-sm text-muted-foreground mt-1">
                                            Calcul du score M&A (0-100)
                                        </p>
                                    </div>
                                    <div className="rounded-lg border p-3">
                                        <code className="text-sm font-semibold">
                                            App\Services\Valuation\ValuationCalculator
                                        </code>
                                        <p className="text-sm text-muted-foreground mt-1">
                                            Calcul des valorisations (3 méthodes)
                                        </p>
                                    </div>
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
                                    Configuration recommandée pour automatiser le
                                    pipeline :
                                </p>
                                <div className="rounded-lg bg-muted p-4 font-mono text-sm space-y-2">
                                    <div># Scan BODACC quotidien (6h du matin)</div>
                                    <div>
                                        0 6 * * * cd /path/to/app && php artisan
                                        bodacc:scan --days=1
                                    </div>
                                    <div className="mt-4">
                                        # Enrichissement Annuaire (tous les jours à
                                        7h)
                                    </div>
                                    <div>
                                        0 7 * * * cd /path/to/app && php artisan
                                        company:enrich --service=annuaire
                                        --limit=100
                                    </div>
                                    <div className="mt-4">
                                        # Calcul des scores (tous les jours à 8h)
                                    </div>
                                    <div>
                                        0 8 * * * cd /path/to/app && php artisan
                                        scores:calculate
                                    </div>
                                    <div className="mt-4">
                                        # Calcul valorisations (tous les jours à
                                        9h)
                                    </div>
                                    <div>
                                        0 9 * * * cd /path/to/app && php artisan
                                        valuation:calculate
                                    </div>
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                )}

                {/* Footer */}
                <div className="text-center text-sm text-muted-foreground pb-8 pt-4">
                    <p>Plateforme M&A • Version 1.4.0 • Mars 2026</p>
                    <p className="text-xs mt-1">
                        Laravel 12 • React 19 • TypeScript • Inertia.js
                    </p>
                </div>
            </div>
        </AppSidebarLayout>
    );
}
