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
} from 'lucide-react';

export default function Presentation() {
    return (
        <AppSidebarLayout>
            <div className="max-w-6xl mx-auto space-y-8">
                {/* Hero Section */}
                <div className="text-center space-y-4 py-8">
                    <Badge className="mb-4" variant="outline">
                        Plateforme M&A v1.3.0
                    </Badge>
                    <h1 className="text-4xl font-bold tracking-tight">
                        Identifiez les Meilleures Opportunités M&A
                    </h1>
                    <p className="text-xl text-muted-foreground max-w-3xl mx-auto">
                        Une plateforme intelligente qui analyse automatiquement
                        les entreprises en difficulté pour identifier les
                        meilleures cibles d'acquisition.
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
                                <div className="text-2xl font-bold">4,588</div>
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
                                <div className="text-2xl font-bold">10</div>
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
                                <div className="text-2xl font-bold">96</div>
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
                            La <strong>Plateforme M&A</strong> est un outil
                            d'analyse automatisé qui identifie, qualifie et
                            valorise les entreprises françaises en procédure
                            collective (liquidations, redressements judiciaires)
                            pour faciliter les opérations de fusion-acquisition.
                        </p>
                        <div className="grid md:grid-cols-3 gap-4 mt-6">
                            <div className="flex flex-col items-center text-center p-4 rounded-lg bg-muted/50">
                                <Zap className="h-8 w-8 mb-2 text-primary" />
                                <h3 className="font-semibold mb-2">
                                    Automatique
                                </h3>
                                <p className="text-sm text-muted-foreground">
                                    Scan quotidien du BODACC et enrichissement
                                    automatique des données
                                </p>
                            </div>
                            <div className="flex flex-col items-center text-center p-4 rounded-lg bg-muted/50">
                                <Shield className="h-8 w-8 mb-2 text-primary" />
                                <h3 className="font-semibold mb-2">Fiable</h3>
                                <p className="text-sm text-muted-foreground">
                                    Sources officielles : BODACC, INSEE,
                                    Legifrance, BOAMP, Pappers
                                </p>
                            </div>
                            <div className="flex flex-col items-center text-center p-4 rounded-lg bg-muted/50">
                                <Clock className="h-8 w-8 mb-2 text-primary" />
                                <h3 className="font-semibold mb-2">Rapide</h3>
                                <p className="text-sm text-muted-foreground">
                                    Score et valorisation instantanés pour
                                    chaque entreprise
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
                            {/* Step 1 */}
                            <div className="flex gap-4">
                                <div className="flex-shrink-0">
                                    <div className="flex h-10 w-10 items-center justify-center rounded-full bg-primary text-primary-foreground font-bold">
                                        1
                                    </div>
                                </div>
                                <div className="flex-1">
                                    <h3 className="font-semibold mb-2 flex items-center gap-2">
                                        Collecte automatique des données
                                        <Badge variant="secondary">
                                            Quotidien
                                        </Badge>
                                    </h3>
                                    <p className="text-muted-foreground mb-3">
                                        Scan automatique du Bulletin Officiel
                                        des Annonces Civiles et Commerciales
                                        (BODACC) pour détecter les nouvelles
                                        procédures collectives.
                                    </p>
                                    <div className="grid md:grid-cols-2 gap-2 text-sm">
                                        <div className="flex items-center gap-2">
                                            <CheckCircle2 className="h-4 w-4 text-green-500" />
                                            <span>
                                                Liquidations judiciaires
                                            </span>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <CheckCircle2 className="h-4 w-4 text-green-500" />
                                            <span>
                                                Redressements judiciaires
                                            </span>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <CheckCircle2 className="h-4 w-4 text-green-500" />
                                            <span>Procédures de sauvegarde</span>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <CheckCircle2 className="h-4 w-4 text-green-500" />
                                            <span>Données INSEE/SIRENE</span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div className="flex justify-center">
                                <ArrowRight className="h-6 w-6 text-muted-foreground" />
                            </div>

                            {/* Step 2 */}
                            <div className="flex gap-4">
                                <div className="flex-shrink-0">
                                    <div className="flex h-10 w-10 items-center justify-center rounded-full bg-primary text-primary-foreground font-bold">
                                        2
                                    </div>
                                </div>
                                <div className="flex-1">
                                    <h3 className="font-semibold mb-2 flex items-center gap-2">
                                        Enrichissement multi-sources
                                        <Badge variant="secondary">
                                            Automatique
                                        </Badge>
                                    </h3>
                                    <p className="text-muted-foreground mb-3">
                                        Enrichissement automatique via 5 sources
                                        de données officielles pour compléter le
                                        profil de chaque entreprise.
                                    </p>
                                    <div className="grid md:grid-cols-2 gap-2 text-sm">
                                        <div className="flex items-center gap-2">
                                            <CheckCircle2 className="h-4 w-4 text-green-500" />
                                            <span>
                                                Annuaire Entreprises (gratuit)
                                            </span>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <CheckCircle2 className="h-4 w-4 text-green-500" />
                                            <span>Legifrance (gratuit)</span>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <CheckCircle2 className="h-4 w-4 text-green-500" />
                                            <span>BOAMP (gratuit)</span>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <CheckCircle2 className="h-4 w-4 text-green-500" />
                                            <span>
                                                Pappers (premium - optionnel)
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div className="flex justify-center">
                                <ArrowRight className="h-6 w-6 text-muted-foreground" />
                            </div>

                            {/* Step 3 */}
                            <div className="flex gap-4">
                                <div className="flex-shrink-0">
                                    <div className="flex h-10 w-10 items-center justify-center rounded-full bg-primary text-primary-foreground font-bold">
                                        3
                                    </div>
                                </div>
                                <div className="flex-1">
                                    <h3 className="font-semibold mb-2 flex items-center gap-2">
                                        Scoring intelligent
                                        <Badge variant="secondary">IA</Badge>
                                    </h3>
                                    <p className="text-muted-foreground mb-3">
                                        Calcul automatique d'un score M&A de 0 à
                                        100 basé sur 5 critères pondérés +
                                        ajustements financiers.
                                    </p>
                                    <div className="grid md:grid-cols-2 gap-2 text-sm">
                                        <div className="flex items-center gap-2">
                                            <CheckCircle2 className="h-4 w-4 text-green-500" />
                                            <span>Attractivité du secteur</span>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <CheckCircle2 className="h-4 w-4 text-green-500" />
                                            <span>Taille de l'entreprise</span>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <CheckCircle2 className="h-4 w-4 text-green-500" />
                                            <span>
                                                Stade de la procédure
                                            </span>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <CheckCircle2 className="h-4 w-4 text-green-500" />
                                            <span>Santé financière</span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div className="flex justify-center">
                                <ArrowRight className="h-6 w-6 text-muted-foreground" />
                            </div>

                            {/* Step 4 */}
                            <div className="flex gap-4">
                                <div className="flex-shrink-0">
                                    <div className="flex h-10 w-10 items-center justify-center rounded-full bg-primary text-primary-foreground font-bold">
                                        4
                                    </div>
                                </div>
                                <div className="flex-1">
                                    <h3 className="font-semibold mb-2 flex items-center gap-2">
                                        Valorisation automatique
                                        <Badge variant="secondary">
                                            v1.3.0
                                        </Badge>
                                    </h3>
                                    <p className="text-muted-foreground mb-3">
                                        Estimation de la valeur marchande avec 3
                                        méthodes complémentaires et agrégation
                                        intelligente.
                                    </p>
                                    <div className="grid md:grid-cols-2 gap-2 text-sm">
                                        <div className="flex items-center gap-2">
                                            <CheckCircle2 className="h-4 w-4 text-green-500" />
                                            <span>
                                                Multiples de chiffre
                                                d'affaires
                                            </span>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <CheckCircle2 className="h-4 w-4 text-green-500" />
                                            <span>Actif net comptable</span>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <CheckCircle2 className="h-4 w-4 text-green-500" />
                                            <span>Multiples d'effectifs</span>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <CheckCircle2 className="h-4 w-4 text-green-500" />
                                            <span>
                                                Fourchette min/médiane/max
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div className="flex justify-center">
                                <ArrowRight className="h-6 w-6 text-muted-foreground" />
                            </div>

                            {/* Step 5 */}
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
                                    <p className="text-muted-foreground mb-3">
                                        Explorez les opportunités via des
                                        tableaux de bord interactifs et des
                                        filtres avancés.
                                    </p>
                                    <div className="grid md:grid-cols-2 gap-2 text-sm">
                                        <div className="flex items-center gap-2">
                                            <CheckCircle2 className="h-4 w-4 text-green-500" />
                                            <span>
                                                Filtres multi-critères
                                            </span>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <CheckCircle2 className="h-4 w-4 text-green-500" />
                                            <span>Carte géographique</span>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <CheckCircle2 className="h-4 w-4 text-green-500" />
                                            <span>Graphiques sectoriels</span>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <CheckCircle2 className="h-4 w-4 text-green-500" />
                                            <span>Export CSV</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                {/* Key Features */}
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Target className="h-5 w-5" />
                            Fonctionnalités Principales
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div className="grid md:grid-cols-2 gap-6">
                            <div>
                                <h3 className="font-semibold mb-2 flex items-center gap-2">
                                    <Database className="h-4 w-4 text-primary" />
                                    Base de Données Enrichie
                                </h3>
                                <ul className="space-y-2 text-sm text-muted-foreground">
                                    <li>
                                        • 6,889 entreprises en procédure
                                        collective
                                    </li>
                                    <li>
                                        • 4,588 entreprises avec score M&A
                                        calculé
                                    </li>
                                    <li>• Mise à jour quotidienne automatique</li>
                                    <li>
                                        • 5 sources de données officielles
                                    </li>
                                </ul>
                            </div>

                            <div>
                                <h3 className="font-semibold mb-2 flex items-center gap-2">
                                    <BarChart3 className="h-4 w-4 text-primary" />
                                    Analytics Avancés
                                </h3>
                                <ul className="space-y-2 text-sm text-muted-foreground">
                                    <li>
                                        • Carte géographique interactive (96
                                        départements)
                                    </li>
                                    <li>
                                        • Évolution temporelle des procédures
                                    </li>
                                    <li>• Analyse sectorielle (top 10 NAF)</li>
                                    <li>• Métriques de performance en temps réel</li>
                                </ul>
                            </div>

                            <div>
                                <h3 className="font-semibold mb-2 flex items-center gap-2">
                                    <Euro className="h-4 w-4 text-primary" />
                                    Valorisation Intelligente
                                </h3>
                                <ul className="space-y-2 text-sm text-muted-foreground">
                                    <li>• 3 méthodes de valorisation</li>
                                    <li>
                                        • Fourchette de prix (min/médiane/max)
                                    </li>
                                    <li>• Niveau de confiance par estimation</li>
                                    <li>• Détails par méthode utilisée</li>
                                </ul>
                            </div>

                            <div>
                                <h3 className="font-semibold mb-2 flex items-center gap-2">
                                    <Search className="h-4 w-4 text-primary" />
                                    Recherche Avancée
                                </h3>
                                <ul className="space-y-2 text-sm text-muted-foreground">
                                    <li>
                                        • Filtres multi-select
                                        (secteurs/départements)
                                    </li>
                                    <li>• Range slider de score (0-100)</li>
                                    <li>
                                        • Recherche par SIREN, nom, localisation
                                    </li>
                                    <li>• Export CSV des résultats filtrés</li>
                                </ul>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                {/* Benefits */}
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Users className="h-5 w-5" />
                            Pour Qui et Pourquoi ?
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div className="grid md:grid-cols-3 gap-6">
                            <div className="space-y-3">
                                <div className="h-12 w-12 rounded-lg bg-primary/10 flex items-center justify-center">
                                    <Target className="h-6 w-6 text-primary" />
                                </div>
                                <h3 className="font-semibold">
                                    Investisseurs M&A
                                </h3>
                                <p className="text-sm text-muted-foreground">
                                    Identifiez rapidement les meilleures cibles
                                    d'acquisition selon vos critères
                                    (secteur, taille, localisation).
                                </p>
                            </div>

                            <div className="space-y-3">
                                <div className="h-12 w-12 rounded-lg bg-primary/10 flex items-center justify-center">
                                    <BarChart3 className="h-6 w-6 text-primary" />
                                </div>
                                <h3 className="font-semibold">
                                    Analystes Financiers
                                </h3>
                                <p className="text-sm text-muted-foreground">
                                    Analysez les tendances du marché M&A
                                    français et produisez des rapports
                                    sectoriels.
                                </p>
                            </div>

                            <div className="space-y-3">
                                <div className="h-12 w-12 rounded-lg bg-primary/10 flex items-center justify-center">
                                    <Clock className="h-6 w-6 text-primary" />
                                </div>
                                <h3 className="font-semibold">
                                    Cabinets de Conseil
                                </h3>
                                <p className="text-sm text-muted-foreground">
                                    Gagnez du temps dans la prospection et la
                                    qualification des opportunités M&A.
                                </p>
                            </div>
                        </div>

                        <div className="mt-8 p-4 rounded-lg bg-primary/5 border border-primary/20">
                            <h4 className="font-semibold mb-2 flex items-center gap-2">
                                <Zap className="h-4 w-4 text-primary" />
                                Gains de Temps et d'Efficacité
                            </h4>
                            <div className="grid md:grid-cols-2 gap-3 text-sm">
                                <div className="flex items-start gap-2">
                                    <CheckCircle2 className="h-4 w-4 text-green-500 mt-0.5 flex-shrink-0" />
                                    <span>
                                        <strong>Prospection automatisée :</strong>{' '}
                                        Plus besoin de scanner manuellement le
                                        BODACC
                                    </span>
                                </div>
                                <div className="flex items-start gap-2">
                                    <CheckCircle2 className="h-4 w-4 text-green-500 mt-0.5 flex-shrink-0" />
                                    <span>
                                        <strong>
                                            Qualification instantanée :
                                        </strong>{' '}
                                        Score et valorisation en 1 clic
                                    </span>
                                </div>
                                <div className="flex items-start gap-2">
                                    <CheckCircle2 className="h-4 w-4 text-green-500 mt-0.5 flex-shrink-0" />
                                    <span>
                                        <strong>Recherche ciblée :</strong>{' '}
                                        Filtres avancés pour trouver
                                        exactement ce que vous cherchez
                                    </span>
                                </div>
                                <div className="flex items-start gap-2">
                                    <CheckCircle2 className="h-4 w-4 text-green-500 mt-0.5 flex-shrink-0" />
                                    <span>
                                        <strong>
                                            Vision marché complète :
                                        </strong>{' '}
                                        Analytics pour anticiper les tendances
                                    </span>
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
                            <p className="text-primary-foreground/80 max-w-2xl mx-auto">
                                Commencez par consulter le Dashboard pour une
                                vue d'ensemble, puis explorez les Opportunités
                                classées par score M&A.
                            </p>
                            <div className="flex justify-center gap-4 mt-6">
                                <a
                                    href="/opportunites"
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

                {/* Version Info */}
                <div className="text-center text-sm text-muted-foreground pb-8">
                    <p>Plateforme M&A • Version 1.3.0 • Décembre 2025</p>
                    <p className="mt-1">
                        Valorisation automatique • Analytics avancés • Filtres
                        intelligents
                    </p>
                </div>
            </div>
        </AppSidebarLayout>
    );
}
