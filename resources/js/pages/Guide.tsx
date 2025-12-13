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
    Shield,
    Clock,
    Users,
    BookOpen,
    Code,
    Server,
    Terminal,
    AlertCircle,
    Award,
} from 'lucide-react';
import { useState } from 'react';
import {
    Accordion,
    AccordionContent,
    AccordionItem,
    AccordionTrigger,
} from '@/components/ui/accordion';

export default function Guide() {
    const [activeTab, setActiveTab] = useState<'presentation' | 'guide'>(
        'presentation'
    );

    return (
        <AppSidebarLayout>
            <div className="max-w-6xl mx-auto space-y-6">
                {/* Tabs Header */}
                <div>
                    <h2 className="text-3xl font-bold mb-4">
                        Guide & Présentation
                    </h2>
                    <div className="inline-flex rounded-lg border bg-muted p-1">
                        <button
                            onClick={() => setActiveTab('presentation')}
                            className={`inline-flex items-center gap-2 rounded-md px-4 py-2 text-sm font-medium transition-all ${
                                activeTab === 'presentation'
                                    ? 'bg-background text-foreground shadow-sm'
                                    : 'text-muted-foreground hover:text-foreground'
                            }`}
                        >
                            <Target className="h-4 w-4" />
                            Présentation
                        </button>
                        <button
                            onClick={() => setActiveTab('guide')}
                            className={`inline-flex items-center gap-2 rounded-md px-4 py-2 text-sm font-medium transition-all ${
                                activeTab === 'guide'
                                    ? 'bg-background text-foreground shadow-sm'
                                    : 'text-muted-foreground hover:text-foreground'
                            }`}
                        >
                            <BookOpen className="h-4 w-4" />
                            Guide technique
                        </button>
                    </div>
                </div>

                {/* ONGLET 1 : PRÉSENTATION */}
                {activeTab === 'presentation' && (
                    <div className="space-y-8">
                        {/* Hero Section */}
                        <div className="text-center space-y-4 py-8">
                            <Badge className="mb-4" variant="outline">
                                Plateforme M&A v1.3.0
                            </Badge>
                            <h1 className="text-4xl font-bold tracking-tight">
                                Identifiez les Meilleures Opportunités M&A
                            </h1>
                            <p className="text-xl text-muted-foreground max-w-3xl mx-auto">
                                Une plateforme intelligente qui analyse
                                automatiquement les entreprises en difficulté
                                pour identifier les meilleures cibles
                                d'acquisition.
                            </p>
                        </div>

                        {/* Stats Cards */}
                        <div className="grid grid-cols-1 md:grid-cols-4 gap-4">
                            <Card>
                                <CardContent className="pt-6">
                                    <div className="text-center">
                                        <Database className="h-8 w-8 mx-auto mb-2 text-primary" />
                                        <div className="text-2xl font-bold">
                                            6,889
                                        </div>
                                        <p className="text-sm text-muted-foreground">
                                            Entreprises analysées
                                        </p>
                                    </div>
                                </CardContent>
                            </Card>
                            <Card>
                                <CardContent className="pt-6">
                                    <div className="text-center">
                                        <Target className="h-8 w-8 mx-auto mb-2 text-primary" />
                                        <div className="text-2xl font-bold">
                                            4,588
                                        </div>
                                        <p className="text-sm text-muted-foreground">
                                            Scores M&A calculés
                                        </p>
                                    </div>
                                </CardContent>
                            </Card>
                            <Card>
                                <CardContent className="pt-6">
                                    <div className="text-center">
                                        <Euro className="h-8 w-8 mx-auto mb-2 text-primary" />
                                        <div className="text-2xl font-bold">
                                            10
                                        </div>
                                        <p className="text-sm text-muted-foreground">
                                            Valorisations complètes
                                        </p>
                                    </div>
                                </CardContent>
                            </Card>
                            <Card>
                                <CardContent className="pt-6">
                                    <div className="text-center">
                                        <BarChart3 className="h-8 w-8 mx-auto mb-2 text-primary" />
                                        <div className="text-2xl font-bold">
                                            96
                                        </div>
                                        <p className="text-sm text-muted-foreground">
                                            Départements couverts
                                        </p>
                                    </div>
                                </CardContent>
                            </Card>
                        </div>

                        {/* What is it */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Search className="h-5 w-5" />
                                    Qu'est-ce que cette plateforme ?
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <p className="text-muted-foreground">
                                    La <strong>Plateforme M&A</strong> est un
                                    outil d'analyse automatisé qui identifie,
                                    qualifie et valorise les entreprises
                                    françaises en procédure collective
                                    (liquidations, redressements judiciaires)
                                    pour faciliter les opérations de
                                    fusion-acquisition.
                                </p>
                                <div className="grid md:grid-cols-3 gap-4 mt-6">
                                    <div className="flex flex-col items-center text-center p-4 rounded-lg bg-muted/50">
                                        <Zap className="h-8 w-8 mb-2 text-primary" />
                                        <h3 className="font-semibold mb-2">
                                            Automatique
                                        </h3>
                                        <p className="text-sm text-muted-foreground">
                                            Scan quotidien du BODACC et
                                            enrichissement automatique des
                                            données
                                        </p>
                                    </div>
                                    <div className="flex flex-col items-center text-center p-4 rounded-lg bg-muted/50">
                                        <Shield className="h-8 w-8 mb-2 text-primary" />
                                        <h3 className="font-semibold mb-2">
                                            Fiable
                                        </h3>
                                        <p className="text-sm text-muted-foreground">
                                            Sources officielles : BODACC, INSEE,
                                            Legifrance, BOAMP, Pappers
                                        </p>
                                    </div>
                                    <div className="flex flex-col items-center text-center p-4 rounded-lg bg-muted/50">
                                        <Clock className="h-8 w-8 mb-2 text-primary" />
                                        <h3 className="font-semibold mb-2">
                                            Rapide
                                        </h3>
                                        <p className="text-sm text-muted-foreground">
                                            Score et valorisation instantanés
                                            pour chaque entreprise
                                        </p>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        {/* How it works */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <TrendingUp className="h-5 w-5" />
                                    Comment ça fonctionne ?
                                        </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="space-y-6">
                                    {/* Steps 1-5 (même contenu que Presentation.tsx) */}
                                    <div className="flex gap-4">
                                        <div className="flex-shrink-0">
                                            <div className="flex h-10 w-10 items-center justify-center rounded-full bg-primary text-primary-foreground font-bold">
                                                1
                                            </div>
                                        </div>
                                        <div className="flex-1">
                                            <h3 className="font-semibold mb-2">
                                                Collecte automatique des données
                                            </h3>
                                            <p className="text-muted-foreground">
                                                Scan automatique du BODACC
                                                quotidien pour détecter les
                                                nouvelles procédures collectives.
                                            </p>
                                        </div>
                                    </div>

                                    <div className="flex justify-center">
                                        <ArrowRight className="h-6 w-6 text-muted-foreground" />
                                    </div>

                                    <div className="flex gap-4">
                                        <div className="flex-shrink-0">
                                            <div className="flex h-10 w-10 items-center justify-center rounded-full bg-primary text-primary-foreground font-bold">
                                                2
                                            </div>
                                        </div>
                                        <div className="flex-1">
                                            <h3 className="font-semibold mb-2">
                                                Enrichissement multi-sources
                                            </h3>
                                            <p className="text-muted-foreground">
                                                Enrichissement automatique via 5
                                                sources de données officielles.
                                            </p>
                                        </div>
                                    </div>

                                    <div className="flex justify-center">
                                        <ArrowRight className="h-6 w-6 text-muted-foreground" />
                                    </div>

                                    <div className="flex gap-4">
                                        <div className="flex-shrink-0">
                                            <div className="flex h-10 w-10 items-center justify-center rounded-full bg-primary text-primary-foreground font-bold">
                                                3
                                            </div>
                                        </div>
                                        <div className="flex-1">
                                            <h3 className="font-semibold mb-2">
                                                Scoring intelligent
                                            </h3>
                                            <p className="text-muted-foreground">
                                                Calcul automatique d'un score M&A
                                                0-100 basé sur 5 critères +
                                                ajustements financiers.
                                            </p>
                                        </div>
                                    </div>

                                    <div className="flex justify-center">
                                        <ArrowRight className="h-6 w-6 text-muted-foreground" />
                                    </div>

                                    <div className="flex gap-4">
                                        <div className="flex-shrink-0">
                                            <div className="flex h-10 w-10 items-center justify-center rounded-full bg-primary text-primary-foreground font-bold">
                                                4
                                            </div>
                                        </div>
                                        <div className="flex-1">
                                            <h3 className="font-semibold mb-2">
                                                Valorisation automatique
                                            </h3>
                                            <p className="text-muted-foreground">
                                                Estimation de la valeur marchande
                                                avec 3 méthodes complémentaires.
                                            </p>
                                        </div>
                                    </div>

                                    <div className="flex justify-center">
                                        <ArrowRight className="h-6 w-6 text-muted-foreground" />
                                    </div>

                                    <div className="flex gap-4">
                                        <div className="flex-shrink-0">
                                            <div className="flex h-10 w-10 items-center justify-center rounded-full bg-primary text-primary-foreground font-bold">
                                                5
                                            </div>
                                        </div>
                                        <div className="flex-1">
                                            <h3 className="font-semibold mb-2">
                                                Analyse et visualisation
                                            </h3>
                                            <p className="text-muted-foreground">
                                                Explorez les opportunités via des
                                                dashboards interactifs.
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        {/* CTA */}
                        <Card className="bg-primary text-primary-foreground">
                            <CardContent className="py-8">
                                <div className="text-center space-y-4">
                                    <h2 className="text-2xl font-bold">
                                        Prêt à Explorer les Opportunités ?
                                    </h2>
                                    <div className="flex justify-center gap-4 mt-6">
                                        <a
                                            href="/entreprise?view=opportunities"
                                            className="inline-flex items-center gap-2 bg-background text-foreground px-6 py-3 rounded-md font-semibold hover:bg-background/90 transition-colors"
                                        >
                                            <Target className="h-4 w-4" />
                                            Voir les Opportunités
                                        </a>
                                        <a
                                            href="/analytics"
                                            className="inline-flex items-center gap-2 bg-primary-foreground/10 text-primary-foreground px-6 py-3 rounded-md font-semibold hover:bg-primary-foreground/20 transition-colors"
                                        >
                                            <BarChart3 className="h-4 w-4" />
                                            Analytics
                                        </a>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                )}

                {/* ONGLET 2 : GUIDE TECHNIQUE */}
                {activeTab === 'guide' && (
                    <div className="space-y-6">
                        {/* Vue d'ensemble */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Zap className="h-6 w-6 text-primary" />
                                    Vue d'ensemble
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <p className="text-muted-foreground">
                                    Cette application permet de scanner,
                                    enrichir et analyser les entreprises en
                                    procédure collective à partir des données
                                    BODACC.
                                </p>
                                <div className="grid gap-4 md:grid-cols-3">
                                    <div className="rounded-lg border bg-muted/50 p-4">
                                        <h3 className="mb-2 font-semibold">
                                            6,889 Entreprises
                                        </h3>
                                        <p className="text-sm text-muted-foreground">
                                            4,588 avec scores M&A calculés
                                        </p>
                                    </div>
                                    <div className="rounded-lg border bg-muted/50 p-4">
                                        <h3 className="mb-2 font-semibold">
                                            5 Services d'enrichissement
                                        </h3>
                                        <p className="text-sm text-muted-foreground">
                                            Annuaire, BOAMP, Legifrance, Pappers,
                                            INPI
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
                            </CardContent>
                        </Card>

                        {/* Services d'enrichissement */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Server className="h-6 w-6 text-primary" />
                                    Services d'enrichissement
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <Accordion
                                    type="single"
                                    collapsible
                                    className="w-full"
                                >
                                    <AccordionItem value="annuaire">
                                        <AccordionTrigger>
                                            <div className="flex items-center gap-2">
                                                <CheckCircle2 className="h-5 w-5 text-green-500" />
                                                <span className="font-semibold">
                                                    Annuaire Entreprises
                                                </span>
                                                <Badge variant="outline">
                                                    Gratuit
                                                </Badge>
                                            </div>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-3 pt-2">
                                                <p className="text-sm">
                                                    Enrichit les données
                                                    complètes depuis l'API
                                                    officielle.
                                                </p>
                                                <div className="rounded-md bg-muted/50 p-4">
                                                    <h4 className="mb-2 font-semibold">
                                                        Données collectées:
                                                    </h4>
                                                    <ul className="list-disc space-y-1 pl-5 text-sm">
                                                        <li>Nom, raison sociale</li>
                                                        <li>SIREN, SIRET</li>
                                                        <li>Adresse complète</li>
                                                        <li>Code NAF / APE</li>
                                                        <li>Forme juridique</li>
                                                        <li>Effectifs</li>
                                                    </ul>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>

                                    <AccordionItem value="pappers">
                                        <AccordionTrigger>
                                            <div className="flex items-center gap-2">
                                                <CheckCircle2 className="h-5 w-5 text-green-500" />
                                                <span className="font-semibold">
                                                    Pappers
                                                </span>
                                                <Badge variant="outline">
                                                    Premium - 0.10€/call
                                                </Badge>
                                            </div>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-3 pt-2">
                                                <p className="text-sm">
                                                    Données financières,
                                                    dirigeants, procédures.
                                                </p>
                                                <div className="rounded-md bg-muted/50 p-4">
                                                    <ul className="list-disc space-y-1 pl-5 text-sm">
                                                        <li>
                                                            Bilans financiers
                                                            (CA, résultat, actifs)
                                                        </li>
                                                        <li>Liste dirigeants</li>
                                                        <li>
                                                            Procédures
                                                            collectives détaillées
                                                        </li>
                                                        <li>
                                                            Documents officiels
                                                        </li>
                                                    </ul>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>
                                </Accordion>
                            </CardContent>
                        </Card>

                        {/* Commandes disponibles */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Terminal className="h-6 w-6 text-primary" />
                                    Commandes disponibles
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="space-y-4">
                                    <div className="rounded-lg border p-4">
                                        <Code className="h-5 w-5 mb-2 text-primary" />
                                        <h3 className="font-semibold mb-2">
                                            Scanner BODACC
                                        </h3>
                                        <code className="block bg-muted p-2 rounded text-sm mb-2">
                                            php artisan bodacc:scan
                                            --days=7
                                        </code>
                                        <p className="text-sm text-muted-foreground">
                                            Lance un scan des annonces BODACC sur
                                            les 7 derniers jours.
                                        </p>
                                    </div>

                                    <div className="rounded-lg border p-4">
                                        <Code className="h-5 w-5 mb-2 text-primary" />
                                        <h3 className="font-semibold mb-2">
                                            Calculer scores M&A
                                        </h3>
                                        <code className="block bg-muted p-2 rounded text-sm mb-2">
                                            php artisan scores:calculate
                                        </code>
                                        <p className="text-sm text-muted-foreground">
                                            Calcule les scores M&A pour toutes les
                                            entreprises cibles.
                                        </p>
                                    </div>

                                    <div className="rounded-lg border p-4">
                                        <Code className="h-5 w-5 mb-2 text-primary" />
                                        <h3 className="font-semibold mb-2">
                                            Calculer valorisations
                                        </h3>
                                        <code className="block bg-muted p-2 rounded text-sm mb-2">
                                            php artisan valuation:calculate
                                        </code>
                                        <p className="text-sm text-muted-foreground">
                                            Calcule les valorisations pour les
                                            entreprises avec données financières.
                                        </p>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Scoring M&A */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Award className="h-6 w-6 text-primary" />
                                    Score M&A - Critères
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="space-y-4">
                                    <p className="text-sm text-muted-foreground">
                                        Score de 0 à 100 basé sur 5 critères
                                        pondérés :
                                    </p>
                                    <div className="space-y-3">
                                        <div className="flex items-start gap-3">
                                            <div className="rounded-full bg-primary/10 p-2">
                                                <CheckCircle2 className="h-4 w-4 text-primary" />
                                            </div>
                                            <div className="flex-1">
                                                <h4 className="font-semibold text-sm">
                                                    Attractivité du secteur (30%)
                                                </h4>
                                                <p className="text-sm text-muted-foreground">
                                                    Secteurs technologiques et
                                                    innovants favorisés
                                                </p>
                                            </div>
                                        </div>
                                        <div className="flex items-start gap-3">
                                            <div className="rounded-full bg-primary/10 p-2">
                                                <CheckCircle2 className="h-4 w-4 text-primary" />
                                            </div>
                                            <div className="flex-1">
                                                <h4 className="font-semibold text-sm">
                                                    Taille entreprise (25%)
                                                </h4>
                                                <p className="text-sm text-muted-foreground">
                                                    Effectifs optimaux : 20-200
                                                    employés
                                                </p>
                                            </div>
                                        </div>
                                        <div className="flex items-start gap-3">
                                            <div className="rounded-full bg-primary/10 p-2">
                                                <CheckCircle2 className="h-4 w-4 text-primary" />
                                            </div>
                                            <div className="flex-1">
                                                <h4 className="font-semibold text-sm">
                                                    Stade procédure (20%)
                                                </h4>
                                                <p className="text-sm text-muted-foreground">
                                                    Redressement {'>'}{' '}
                                                    Liquidation {'>'} Sauvegarde
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                )}

                {/* Version Info */}
                <div className="text-center text-sm text-muted-foreground pb-8">
                    <p>Plateforme M&A • Version 1.3.0 • Décembre 2025</p>
                </div>
            </div>
        </AppSidebarLayout>
    );
}
