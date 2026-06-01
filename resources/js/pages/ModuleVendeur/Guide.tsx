import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import {
    Accordion,
    AccordionContent,
    AccordionItem,
    AccordionTrigger,
} from '@/components/ui/accordion';
import {
    AlertCircle,
    ArrowRight,
    Award,
    BarChart3,
    BookOpen,
    CheckCircle2,
    Clock,
    Code,
    Database,
    Euro,
    FileText,
    GitBranch,
    Layers,
    MessageSquare,
    Search,
    Server,
    Target,
    Terminal,
    TrendingUp,
    Users,
    Zap,
} from 'lucide-react';
import { useState } from 'react';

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
                        Guide — Module Vendeur
                    </h1>
                    <p className="text-muted-foreground mb-4">
                        Comment identifier des cédants potentiels avant qu'ils mettent leur entreprise en vente — signaux BODACC, scoring et annonces officielles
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

                {/* ============================================================ */}
                {/* ONGLET 1 — FONCTIONNEMENT                                     */}
                {/* ============================================================ */}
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
                                    Le Module Vendeur identifie les <strong>184 583 entreprises françaises susceptibles d'être cédées dans les 12 à 24 mois</strong>, avant même que leurs dirigeants ne publient une annonce officielle. Il analyse les signaux structurels publiés au BODACC (changements de direction, de capital, de siège…) et calcule un score de probabilité de cession pour chaque entreprise.
                                </p>
                                <div className="grid gap-4 md:grid-cols-2 mt-4">
                                    <div className="rounded-lg border bg-muted/50 p-4">
                                        <h3 className="font-semibold mb-2 flex items-center gap-2">
                                            <Database className="h-4 w-4 text-primary" />
                                            Données actuelles (mai 2026)
                                        </h3>
                                        <ul className="text-sm space-y-1 text-muted-foreground">
                                            <li>• 184 583 entreprises avec signaux pré-cession</li>
                                            <li>• Scores calculés pour les plus significatifs</li>
                                            <li>• 333 annonces de cession officielles (JAL + Greffe + Transentreprise)</li>
                                            <li>• 140 articles de presse M&A (68 pertinents, 52 SIREN résolus)</li>
                                            <li>• 4 types de signaux BODACC détectés</li>
                                        </ul>
                                    </div>
                                    <div className="rounded-lg border bg-muted/50 p-4">
                                        <h3 className="font-semibold mb-2 flex items-center gap-2">
                                            <Zap className="h-4 w-4 text-primary" />
                                            Automatisation
                                        </h3>
                                        <ul className="text-sm space-y-1 text-muted-foreground">
                                            <li>• Scoring vendeur quotidien (00h30)</li>
                                            <li>• Enrichissement INPI quotidien (05h) — âge dirigeant</li>
                                            <li>• Scrape annonces légales (07h) — JAL + Greffe + Transentreprise</li>
                                            <li>• Résolution SIREN annonces (08h)</li>
                                            <li>• Veille presse M&A (06h30) — 5 sources RSS + Claude Haiku 4.5</li>
                                        </ul>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Définition vendeur potentiel */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Target className="h-5 w-5 text-primary" />
                                    Comment on identifie un vendeur potentiel
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <p className="text-sm">
                                    Un SIREN est considéré <strong>"vendeur potentiel"</strong> s'il cumule deux conditions :
                                </p>
                                <div className="space-y-2">
                                    {[
                                        { label: 'Au moins 1 annonce de type modification dans les 24 derniers mois', color: 'bg-blue-50 border-blue-200 text-blue-700' },
                                        { label: "Aucune cession de fonds enregistrée pour 2024–2025 (pas déjà cédé)", color: 'bg-green-50 border-green-200 text-green-700' },
                                    ].map(item => (
                                        <div key={item.label} className={`flex items-center gap-2 rounded-lg border px-3 py-2 text-sm ${item.color}`}>
                                            <CheckCircle2 className="h-4 w-4 flex-shrink-0" />
                                            {item.label}
                                        </div>
                                    ))}
                                </div>
                                <div className="rounded-lg border-2 border-primary/20 bg-primary/5 p-4">
                                    <h4 className="font-semibold mb-2 flex items-center gap-2">
                                        <BarChart3 className="h-4 w-4 text-primary" />
                                        Résultat actuel
                                    </h4>
                                    <p className="text-sm">
                                        <strong>184 583 entreprises</strong> remplissent ces critères — toutes présentes dans la table <code className="text-xs bg-muted px-1 rounded">companies</code> depuis mai 2026 via <code className="text-xs bg-muted px-1 rounded">bodacc:sync-vendeurs</code>.
                                    </p>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Types de signaux */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <GitBranch className="h-5 w-5 text-primary" />
                                    Types de signaux pré-cession
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <p className="text-sm text-muted-foreground">
                                    Les annonces BODACC de type <code className="bg-muted px-1 rounded text-xs">modification</code> sont classifiées en 4 catégories. Plus il y en a, et plus leur nature est significative, plus le score vendeur augmente.
                                </p>
                                <div className="grid gap-3 md:grid-cols-2">
                                    {[
                                        {
                                            color: 'bg-blue-100 text-blue-800 border-blue-200',
                                            dot: 'bg-blue-500',
                                            label: 'Changement de direction',
                                            pts: '+12 pts',
                                            desc: "Nouveau gérant, PDG ou administrateur. Signal fort : le cédant prépare sa sortie. Précède statistiquement la cession de 6 à 18 mois.",
                                        },
                                        {
                                            color: 'bg-yellow-100 text-yellow-800 border-yellow-200',
                                            dot: 'bg-yellow-500',
                                            label: 'Modification du capital',
                                            pts: '+8 pts',
                                            desc: "Augmentation ou réduction du capital social. Peut signaler une restructuration avant cession ou un désengagement financier du fondateur.",
                                        },
                                        {
                                            color: 'bg-orange-100 text-orange-800 border-orange-200',
                                            dot: 'bg-orange-500',
                                            label: 'Changement de siège',
                                            pts: '+4 pts',
                                            desc: "Transfert du siège social. Souvent lié à une réorganisation géographique avant vente ou à un rachat par une holding.",
                                        },
                                        {
                                            color: 'bg-purple-100 text-purple-800 border-purple-200',
                                            dot: 'bg-purple-500',
                                            label: "Changement d'activité",
                                            pts: '+3 pts',
                                            desc: "Modification de l'objet social ou du code NAF. Signale une réorientation stratégique — souvent un pivot avant cession.",
                                        },
                                    ].map(s => (
                                        <div key={s.label} className={`rounded-lg border p-3 ${s.color}`}>
                                            <div className="flex items-center justify-between mb-1">
                                                <div className="flex items-center gap-2">
                                                    <div className={`w-2.5 h-2.5 rounded-full ${s.dot}`} />
                                                    <span className="font-semibold text-sm">{s.label}</span>
                                                </div>
                                                <Badge variant="outline" className="text-xs">{s.pts}</Badge>
                                            </div>
                                            <p className="text-xs opacity-80">{s.desc}</p>
                                        </div>
                                    ))}
                                </div>
                                <div className="rounded-md bg-muted/50 border p-3 text-xs text-muted-foreground">
                                    Le nombre de signaux (<code className="bg-muted px-1 rounded">nb_signaux</code>) est le COUNT des annonces de modification pour ce SIREN sur 24 mois. L'intensité (≥ 5 modifications = 25 pts max) est distincte du type de signal.
                                </div>
                            </CardContent>
                        </Card>

                        {/* Score vendeur */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Award className="h-5 w-5 text-primary" />
                                    Score vendeur — probabilité de cession (0–100)
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <p className="text-sm">
                                    Chaque vendeur potentiel reçoit un <strong>score de 0 à 100</strong> calculé par <code className="text-xs bg-muted px-1 rounded">VendeurScorer</code>. Ce score reflète la probabilité qu'un dirigeant cède son entreprise dans les 12 à 24 mois. Il est recalculé chaque nuit à <strong>00h30</strong>.
                                </p>

                                <h3 className="font-semibold mt-2">6 critères de base (normalisés sur 115 pts)</h3>
                                <div className="space-y-2">
                                    {[
                                        { label: 'Âge du dirigeant', pts: 30, note: '60–70 ans = 30 pts (zone optimale retraite) — calculé depuis date_naissance_dirigeant INPI', color: 'bg-blue-50 border-blue-200' },
                                        { label: 'Intensité des signaux', pts: 25, note: '≥ 5 modifications BODACC = 25 pts / 3–4 = 18 pts / 1–2 = 10 pts', color: 'bg-green-50 border-green-200' },
                                        { label: 'Types de signaux', pts: 20, note: 'Somme des types détectés : direction +12, capital +8, siège +4, activité +3', color: 'bg-purple-50 border-purple-200' },
                                        { label: 'Ancienneté entreprise', pts: 15, note: '≥ 20 ans = 15 pts / 15–19 ans = 12 pts / 10–14 ans = 8 pts / < 10 ans = 4 pts', color: 'bg-orange-50 border-orange-200' },
                                        { label: 'Retard dépôt comptable', pts: 15, note: '≥ 24 mois de retard = 15 pts / ≥ 18 mois = 10 pts / ≥ 12 mois = 5 pts (signal de désengagement)', color: 'bg-yellow-50 border-yellow-200' },
                                        { label: 'Secteur & activité de cession', pts: 10, note: 'Commerce / CHR / Industrie = 10 pts (familles NAF avec forte activité de cession historique)', color: 'bg-pink-50 border-pink-200' },
                                    ].map(c => (
                                        <div key={c.label} className={`rounded-lg border p-3 ${c.color}`}>
                                            <div className="flex items-center justify-between mb-1">
                                                <span className="font-semibold text-sm">{c.label}</span>
                                                <Badge variant="outline">{c.pts} pts</Badge>
                                            </div>
                                            <p className="text-xs text-muted-foreground">{c.note}</p>
                                        </div>
                                    ))}
                                </div>

                                <h3 className="font-semibold mt-4">2 critères bonus (hors normalisation)</h3>
                                <div className="space-y-2">
                                    {[
                                        { label: 'Annonce de cession officielle', pts: '+20', note: 'SIREN présent dans la table listings (JAL ou Greffe). Signal le plus fort — la vente est explicitement déclarée.', color: 'bg-amber-50 border-amber-200' },
                                        { label: 'Dissolution amiable déclarée', pts: '+12', note: 'Annonce BODACC de type modification contenant "dissolution" ou "liquidation amiable" dans les 36 derniers mois.', color: 'bg-amber-50 border-amber-200' },
                                    ].map(c => (
                                        <div key={c.label} className={`rounded-lg border p-3 ${c.color}`}>
                                            <div className="flex items-center justify-between mb-1">
                                                <span className="font-semibold text-sm">{c.label}</span>
                                                <Badge variant="outline" className="text-amber-700 border-amber-300">{c.pts} pts bonus</Badge>
                                            </div>
                                            <p className="text-xs text-muted-foreground">{c.note}</p>
                                        </div>
                                    ))}
                                </div>

                                <div className="rounded-lg bg-muted/50 border p-4 text-xs space-y-2">
                                    <p className="font-semibold text-foreground">Formule de calcul :</p>
                                    <ol className="space-y-1 list-decimal list-inside text-muted-foreground">
                                        <li>Les <strong>6 critères de base</strong> (max 115 pts) sont normalisés : <code className="bg-white/70 px-1 rounded">base_normalisé = (somme_base / 115) × 100</code></li>
                                        <li>Les <strong>2 critères bonus</strong> s'ajoutent directement, sans gonfler le dénominateur</li>
                                        <li>Score final : <code className="bg-white/70 px-1 rounded">min(100, base_normalisé + bonus_brut)</code></li>
                                    </ol>
                                    <p className="text-muted-foreground mt-1">
                                        <AlertCircle className="h-3 w-3 inline mr-1" />
                                        Les bonus ne pénalisent pas les 184k entreprises sans annonce officielle — ils élèvent directement le score sans abaisser celui des autres.
                                    </p>
                                </div>

                                <div className="rounded-lg border-2 border-primary/20 bg-primary/5 p-4">
                                    <h4 className="font-semibold mb-3">Niveaux d'interprétation</h4>
                                    <div className="grid grid-cols-2 gap-2 text-sm">
                                        {[
                                            { level: 'Très probable', range: '≥ 70 pts', color: 'bg-green-500' },
                                            { level: 'Probable', range: '50–69 pts', color: 'bg-blue-500' },
                                            { level: 'Possible', range: '30–49 pts', color: 'bg-yellow-500' },
                                            { level: 'Faible', range: '< 30 pts', color: 'bg-gray-400' },
                                        ].map(l => (
                                            <div key={l.level} className="flex items-center gap-2">
                                                <div className={`w-3 h-3 rounded-full shrink-0 ${l.color}`} />
                                                <span><strong>{l.level}</strong> : {l.range}</span>
                                            </div>
                                        ))}
                                    </div>
                                    <p className="text-xs text-muted-foreground mt-3">
                                        <strong>Niveau de confiance</strong> : <em>high</em> = 4 champs connus (date naissance, date création, NAF, nb signaux) / <em>medium</em> = 2–3 / <em>low</em> = 0–1.
                                    </p>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Page Analyse */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <BarChart3 className="h-5 w-5 text-primary" />
                                    Page Analyse — vue agrégée du marché
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <p className="text-sm text-muted-foreground">
                                    La page <code className="bg-muted px-1 rounded text-xs">/module-vendeur/analyse</code> agrège l'ensemble du marché en 6 KPIs, plusieurs graphiques et deux cards synthétiques sur les annonces et la presse. Toutes les données sont filtrables par famille NAF.
                                </p>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <div className="rounded-lg border p-3 space-y-2">
                                        <h4 className="font-semibold text-sm">6 KPIs</h4>
                                        <ul className="text-xs text-muted-foreground space-y-1">
                                            <li>• <strong>Vendeurs scorés</strong> — total avec score calculé</li>
                                            <li>• <strong>Très probables</strong> — score ≥ 70</li>
                                            <li>• <strong>Score moyen</strong> — moyenne du corpus filtré</li>
                                            <li>• <strong>Taux de couverture</strong> — % scorés / total vendeurs</li>
                                            <li className="text-red-700">• <strong>Avec annonce officielle</strong> — SIREN croisé JAL/Greffe</li>
                                            <li className="text-orange-700">• <strong>En dissolution amiable</strong> — détecté dans BODACC</li>
                                        </ul>
                                    </div>
                                    <div className="rounded-lg border p-3 space-y-2">
                                        <h4 className="font-semibold text-sm">Deux cards synthétiques</h4>
                                        <div className="text-xs text-muted-foreground space-y-2">
                                            <div>
                                                <p className="font-medium text-foreground">Card "Annonces de cession officielles"</p>
                                                <p>Total par source (JAL/Greffe/Transentreprise), barre SIREN résolus, top 5 départements (BarChart), lien → page Annonces. <em>Hors filtre famille.</em></p>
                                            </div>
                                            <div>
                                                <p className="font-medium text-foreground">Card "Presse M&A"</p>
                                                <p>Total articles, pertinents, SIREN résolus, publiés aujourd'hui. Lien → page Presse M&A. <em>Hors filtre famille.</em></p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div className="rounded-md bg-muted/50 border p-3 text-xs text-muted-foreground">
                                    Les 2 nouveaux KPIs (annonce officielle + dissolution) sont filtrés par famille NAF — ils varient avec le sélecteur. Les cards Annonces et Presse M&A affichent toujours les données globales (non filtrées).
                                </div>
                            </CardContent>
                        </Card>

                        {/* Sources de données */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Database className="h-5 w-5 text-primary" />
                                    Sources de données
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <Accordion type="single" collapsible className="w-full">
                                    <AccordionItem value="bodacc">
                                        <AccordionTrigger>
                                            <div className="flex items-center gap-2">
                                                <Database className="h-5 w-5 text-primary" />
                                                <span className="font-semibold">BODACC — Modifications</span>
                                                <Badge variant="outline">Gratuit</Badge>
                                            </div>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-3 pt-2">
                                                <p className="text-sm">
                                                    Source primaire du Module Vendeur. Les annonces de type <code className="bg-muted px-1 rounded text-xs">modification</code> publiées au BODACC signalent des changements structurels qui précèdent souvent une cession de 12 à 24 mois.
                                                </p>
                                                <div className="rounded-md bg-muted/50 p-4">
                                                    <h4 className="font-semibold mb-2">Données extraites :</h4>
                                                    <ul className="list-disc space-y-1 pl-5 text-sm">
                                                        <li>Type de modification (direction, capital, siège, activité)</li>
                                                        <li>Date de publication</li>
                                                        <li>SIREN de l'entreprise concernée</li>
                                                        <li>Contenu textuel de l'annonce (pour détecter dissolutions amiables)</li>
                                                    </ul>
                                                    <p className="text-xs text-muted-foreground mt-2">Cron quotidien à 11h — commande <code>bodacc:scan</code>. Fenêtre d'analyse : 24 derniers mois.</p>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>

                                    <AccordionItem value="inpi">
                                        <AccordionTrigger>
                                            <div className="flex items-center gap-2">
                                                <Award className="h-5 w-5 text-blue-500" />
                                                <span className="font-semibold">INPI Formalités — Âge du dirigeant</span>
                                                <Badge variant="outline">Gratuit</Badge>
                                            </div>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-3 pt-2">
                                                <p className="text-sm">
                                                    L'âge du dirigeant est le critère le plus pondéré du score (30 pts). Il est renseigné via l'API INPI (format <code className="bg-muted px-1 rounded text-xs">YYYY-MM</code>) et l'import bulk Formalités RNE effectué en avril 2026.
                                                </p>
                                                <div className="rounded-md bg-muted/50 p-4">
                                                    <h4 className="font-semibold mb-2">Interprétation par tranche :</h4>
                                                    <ul className="list-disc space-y-1 pl-5 text-sm">
                                                        <li><strong>{'<'} 45 ans</strong> — cession peu probable sauf opportunité exceptionnelle</li>
                                                        <li><strong>45–54 ans</strong> — à surveiller (restructuration, pivot)</li>
                                                        <li><strong className="text-orange-600">55–64 ans</strong> — signal fort de succession à 5 ans (badge orange)</li>
                                                        <li><strong className="text-red-600">65+ ans</strong> — cession imminente probable</li>
                                                        <li><strong>60–70 ans</strong> — zone optimale scoring (30 pts max)</li>
                                                    </ul>
                                                    <p className="text-xs text-muted-foreground mt-2">Couverture : ~40% des entrées bodacc_scan. Cron quotidien à 05h — <code>bodacc:enrich-inpi</code>.</p>
                                                </div>
                                                <div className="rounded-md bg-amber-50 border border-amber-200 p-3 text-xs">
                                                    En France, ~70% des PME cédées le sont pour départ à la retraite du dirigeant.
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>

                                    <AccordionItem value="jal">
                                        <AccordionTrigger>
                                            <div className="flex items-center gap-2">
                                                <FileText className="h-5 w-5 text-blue-600" />
                                                <span className="font-semibold">JAL — annonces-legales.fr</span>
                                                <Badge variant="outline">Gratuit · ~81% SIREN</Badge>
                                            </div>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-3 pt-2">
                                                <p className="text-sm">
                                                    ~70 Journaux d'Annonces Légales agrégés. En France, <strong>toute cession de fonds de commerce doit être publiée dans un JAL</strong> avant la transaction (obligation légale). Le texte contient le nom réel de l'entreprise et souvent le SIREN.
                                                </p>
                                                <div className="rounded-md bg-muted/50 p-4">
                                                    <h4 className="font-semibold mb-2">Résolution SIREN :</h4>
                                                    <ul className="list-disc space-y-1 pl-5 text-sm">
                                                        <li>68% par extraction directe du texte (confiance 100%)</li>
                                                        <li>13% via Annuaire Entreprises (confiance 70%)</li>
                                                        <li>19% non résolus → affichés sans lien fiche vendeur</li>
                                                    </ul>
                                                    <p className="text-xs text-muted-foreground mt-2">100 annonces actives. Données de droit public, librement réutilisables.</p>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>

                                    <AccordionItem value="greffe">
                                        <AccordionTrigger>
                                            <div className="flex items-center gap-2">
                                                <FileText className="h-5 w-5 text-violet-600" />
                                                <span className="font-semibold">Greffe — lelegaliste.fr</span>
                                                <Badge variant="outline">Gratuit · 97% SIREN</Badge>
                                            </div>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-3 pt-2">
                                                <p className="text-sm">
                                                    JAL habilité par l'État, spécialisé actes de greffe. Chaque acte de cession de fonds de commerce contient le SIREN du cédant par <strong>obligation légale</strong> (art. L141-12 Code de commerce). Taux de résolution SIREN le plus élevé de toutes les sources.
                                                </p>
                                                <div className="rounded-md bg-muted/50 p-4">
                                                    <h4 className="font-semibold mb-2">Caractéristiques :</h4>
                                                    <ul className="list-disc space-y-1 pl-5 text-sm">
                                                        <li>97% de SIREN directement extraits du texte de l'acte</li>
                                                        <li>149 annonces actives</li>
                                                        <li>Données de droit public, librement réutilisables</li>
                                                        <li>Priorité de déduplication : Greffe {'>'} JAL {'>'} Transentreprise</li>
                                                    </ul>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>

                                    <AccordionItem value="transentreprise">
                                        <AccordionTrigger>
                                            <div className="flex items-center gap-2">
                                                <FileText className="h-5 w-5 text-emerald-600" />
                                                <span className="font-semibold">Transentreprise</span>
                                                <Badge variant="outline">Gratuit · 0% SIREN</Badge>
                                            </div>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-3 pt-2">
                                                <p className="text-sm">
                                                    Portail national CCI/CMA — flux RSS de cédants actifs. Le titre RSS contient le secteur + la région, pas le nom réel de l'entreprise → aucune résolution SIREN possible. Chaque card affiche un lien vers l'annonce originale sur Transentreprise.
                                                </p>
                                                <div className="rounded-md bg-muted/50 p-4">
                                                    <h4 className="font-semibold mb-2">Données disponibles :</h4>
                                                    <ul className="list-disc space-y-1 pl-5 text-sm">
                                                        <li>Secteur d'activité</li>
                                                        <li>Région / département</li>
                                                        <li>Prix demandé (si renseigné)</li>
                                                        <li>CA et motif de cession (si renseignés)</li>
                                                    </ul>
                                                    <p className="text-xs text-muted-foreground mt-2">84 annonces actives. ⚠️ CGU Transentreprise : usage strictement personnel et privé.</p>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>

                                    <AccordionItem value="presse">
                                        <AccordionTrigger>
                                            <div className="flex items-center gap-2">
                                                <MessageSquare className="h-5 w-5 text-indigo-500" />
                                                <span className="font-semibold">Presse M&A — 5 flux RSS + Claude Haiku 4.5</span>
                                                <Badge variant="outline">~2€/mois</Badge>
                                            </div>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-3 pt-2">
                                                <p className="text-sm">
                                                    5 sources de presse sont agrégées chaque jour à 06h30. Claude Haiku 4.5 extrait les entités M&A de chaque article (acheteur, cible, montant, type d'opération, secteur). Quand le SIREN de la cible est résolu, une card violette "Couverture presse M&A" apparaît dans la fiche vendeur.
                                                </p>
                                                <div className="rounded-md bg-muted/50 p-4">
                                                    <h4 className="font-semibold mb-2">Sources actives :</h4>
                                                    <ul className="list-disc space-y-1 pl-5 text-sm">
                                                        <li><strong>La Tribune</strong> — presse économique généraliste</li>
                                                        <li><strong>Google News M&A</strong> (Les Échos, Le Figaro, L'Informé…)</li>
                                                        <li><strong>Google News OPA/Bourse</strong> — acquisitions cotées</li>
                                                        <li><strong>Google News PME/ETI</strong> — cessions de petites structures</li>
                                                        <li><strong>Maddyness</strong> — startups et scale-ups</li>
                                                    </ul>
                                                    <h4 className="font-semibold mt-3 mb-2">Résultats (mai 2026) :</h4>
                                                    <ul className="list-disc space-y-1 pl-5 text-sm">
                                                        <li>140 articles stockés — 68 pertinents (49%)</li>
                                                        <li>52 SIREN résolus (37% des pertinents)</li>
                                                        <li>Coût : ~0.001€/article, ~2€/mois</li>
                                                    </ul>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>
                                </Accordion>
                            </CardContent>
                        </Card>

                        {/* Pipeline automatique */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <ArrowRight className="h-5 w-5 text-primary" />
                                    Pipeline automatique — Annonces légales
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <p className="text-sm text-muted-foreground">
                                    Trois crons enchaînés chaque jour pour scraper, résoudre et nettoyer les annonces de cession :
                                </p>
                                <div className="space-y-4">
                                    {[
                                        {
                                            step: 1,
                                            time: '07h00',
                                            color: 'bg-blue-100 text-blue-700',
                                            title: 'Scrape',
                                            cmd: 'listings:scrape --source=all',
                                            desc: 'JAL (annonces-legales.fr) + Greffe (lelegaliste.fr) + Transentreprise RSS. Extraction SIREN directe depuis le texte des actes. ~333 annonces actives.',
                                        },
                                        {
                                            step: 2,
                                            time: '08h00',
                                            color: 'bg-purple-100 text-purple-700',
                                            title: 'Résolution SIREN',
                                            cmd: 'listings:resolve-sirens --source=all',
                                            desc: 'Résolution différée pour les annonces sans SIREN via Annuaire Entreprises (300ms/appel, 200 max/run). Déclenche automatiquement le recalcul du score vendeur pour les SIRENs nouvellement résolus (+20 pts critère ListingDetected).',
                                        },
                                        {
                                            step: 3,
                                            time: 'Dim. 09h00',
                                            color: 'bg-gray-100 text-gray-700',
                                            title: 'Nettoyage',
                                            cmd: 'listings:cleanup --source=all',
                                            desc: 'Vérification HTTP 404 des URLs actives → marquage inactif si l\'annonce a été retirée.',
                                        },
                                    ].map(step => (
                                        <div key={step.step} className="flex gap-4">
                                            <div className="flex-shrink-0">
                                                <div className={`flex h-10 w-10 items-center justify-center rounded-full font-bold text-sm ${step.color}`}>
                                                    {step.step}
                                                </div>
                                            </div>
                                            <div className="flex-1">
                                                <div className="flex items-center gap-2 mb-1">
                                                    <h3 className="font-semibold">{step.title}</h3>
                                                    <Badge variant="outline" className="font-mono text-xs">{step.time}</Badge>
                                                </div>
                                                <code className="text-xs bg-muted px-2 py-1 rounded block mb-2">
                                                    php artisan {step.cmd}
                                                </code>
                                                <p className="text-sm text-muted-foreground">{step.desc}</p>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                                <div className="rounded-md bg-amber-50 border border-amber-200 p-3 text-xs text-amber-900 space-y-1">
                                    <p className="font-semibold">Déduplication JAL / Greffe :</p>
                                    <p>Si un même SIREN apparaît dans plusieurs sources, une seule annonce est affichée. Priorité : <strong>Greffe {'>'} JAL {'>'} Transentreprise</strong>. Implémentation : <code>ROW_NUMBER() OVER (PARTITION BY siren)</code> dans <code>VendeurRepository::getListings()</code>.</p>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Fiche vendeur */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Users className="h-5 w-5 text-primary" />
                                    Fiche vendeur — données et enrichissements
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <p className="text-sm text-muted-foreground">
                                    La fiche d'un vendeur potentiel agrège toutes les données disponibles. Les sections s'affichent conditionnellement selon les données présentes.
                                </p>
                                <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                                    {[
                                        { color: 'border-red-200 bg-red-50/40', title: 'Annonce de cession officielle', titleColor: 'text-red-800', desc: 'Affiché si le SIREN est dans la table listings (JAL ou Greffe). Titre, source, date, prix demandé, lien vers l\'annonce originale. Signal le plus fort — la vente est explicitement déclarée.' },
                                        { color: 'border-orange-200 bg-orange-50/40', title: 'Dissolution amiable déclarée', titleColor: 'text-orange-800', desc: 'Détectée dans les modifications BODACC (mots-clés "dissolution", "liquidation amiable" dans les 36 derniers mois). Affiche la date de publication et le motif extrait.' },
                                        { color: 'border-blue-200 bg-blue-50/40', title: 'Données financières', titleColor: 'text-blue-800', desc: '3 derniers exercices connus (CA + résultat net) depuis financial_data (sources INPI Open Data + DataInfogreffe). Couverture : ~50 000 entreprises vendeurs.' },
                                        { color: 'border-violet-200 bg-violet-50/40', title: 'Couverture presse M&A', titleColor: 'text-violet-800', desc: 'Affiché si le SIREN est présent dans ma_news (articles pertinents avec SIREN résolu). Jusqu\'à 5 mentions presse récentes avec source, titre, date, type d\'opération, montant, acheteur.' },
                                        { color: 'border-gray-200 bg-gray-50/40', title: 'Vérification manuelle', titleColor: 'text-gray-700', desc: 'Si aucune annonce officielle n\'est détectée, 4 liens s\'affichent : annonces-legales.fr, lelegaliste.fr, BODACC (par SIREN), Transentreprise — pour vérifier manuellement.' },
                                    ].map(card => (
                                        <div key={card.title} className={`rounded border p-3 space-y-1 ${card.color}`}>
                                            <p className={`font-medium text-sm ${card.titleColor}`}>{card.title}</p>
                                            <p className="text-xs text-muted-foreground">{card.desc}</p>
                                        </div>
                                    ))}
                                </div>
                                <div className="rounded-md bg-muted/50 border p-3 text-xs space-y-1">
                                    <p className="font-medium text-foreground">Boutons d'enrichissement disponibles sur chaque fiche :</p>
                                    <div className="grid grid-cols-2 gap-x-4 gap-y-0.5 text-muted-foreground">
                                        <span>• <strong>Annuaire</strong> — adresse, effectifs, NAF (gratuit)</span>
                                        <span>• <strong>INPI</strong> — capital, dirigeant, date naissance (gratuit)</span>
                                        <span>• <strong>Infogreffe</strong> — comptes annuels CA/résultat (gratuit)</span>
                                        <span>• <strong>Recalcul score</strong> — recalcule immédiatement le score vendeur</span>
                                    </div>
                                    <p className="text-muted-foreground mt-1">
                                        Les boutons Annuaire et Infogreffe créent automatiquement la company dans la table <code className="bg-muted px-1 rounded">companies</code> si elle est absente.
                                    </p>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Croisement Module Reprise */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <TrendingUp className="h-5 w-5 text-primary" />
                                    Croisement avec le Module Reprise
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                <p className="text-sm text-muted-foreground">
                                    Le filtre <strong>"Croisé Module Reprise"</strong> dans la page Vendeurs limite les résultats aux entreprises ayant un score M&A calculé (table <code className="text-xs bg-muted px-1 rounded">opportunity_scores</code>).
                                </p>
                                <p className="text-sm text-muted-foreground">Ces entreprises cumulent deux signaux forts :</p>
                                <div className="space-y-2">
                                    {[
                                        'Une procédure collective détectée dans le BODACC (Module Reprise)',
                                        'Des modifications structurelles récentes sans cession enregistrée (Module Vendeur)',
                                    ].map(item => (
                                        <div key={item} className="flex items-start gap-2 text-sm text-muted-foreground">
                                            <CheckCircle2 className="h-4 w-4 text-primary mt-0.5 flex-shrink-0" />
                                            {item}
                                        </div>
                                    ))}
                                </div>
                                <div className="rounded-lg border-2 border-primary/20 bg-primary/5 p-4">
                                    <p className="text-sm">
                                        Ce croisement identifie les opportunités les plus urgentes — entreprises en difficulté qui montrent également des signaux actifs de réorganisation avant cession.
                                    </p>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Mentions légales */}
                        <Card className="border-amber-200">
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-amber-800">
                                    <AlertCircle className="h-5 w-5 text-amber-600" />
                                    Mentions légales — Sources tierces
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="space-y-3 text-xs text-amber-900">
                                    {[
                                        { source: 'JAL (annonces-legales.fr)', note: "Les annonces légales de cession de fonds de commerce sont des données de droit public publiées dans des journaux habilités par l'État. Leur réutilisation est autorisée. Chaque annonce affiche un lien vers la source originale." },
                                        { source: 'Greffe (lelegaliste.fr)', note: "Les actes de cession de fonds de commerce publiés dans les JAL habilités sont des données de droit public (obligation légale art. L141-12 Code de commerce). Réutilisation autorisée. Lien vers l'acte original sur lelegaliste.fr." },
                                        { source: 'Transentreprise', note: 'Les flux RSS sont publiés par Transentreprise (portail national CCI/CMA). Leurs CGU précisent que ces flux sont réservés à un "usage strictement personnel et privé" — toute redistribution commerciale est interdite. Seuls les liens vers les fiches originales sont affichés.' },
                                    ].map(item => (
                                        <div key={item.source} className="flex gap-2">
                                            <span className="font-semibold shrink-0">{item.source}</span>
                                            <span>{item.note}</span>
                                        </div>
                                    ))}
                                </div>
                            </CardContent>
                        </Card>

                    </div>
                )}

                {/* ============================================================ */}
                {/* ONGLET 2 — RÉFÉRENCE TECHNIQUE                                */}
                {/* ============================================================ */}
                {activeTab === 'technique' && (
                    <div className="space-y-6">

                        {/* Pages du module */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Layers className="h-5 w-5 text-primary" />
                                    Pages du Module Vendeur
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="space-y-3">
                                    {[
                                        { route: '/module-vendeur', page: 'Dashboard.tsx', desc: 'KPIs signaux + VendeurSearchWidget (recherche live SIREN/nom) + top 10 vendeurs par nb de signaux' },
                                        { route: '/module-vendeur/vendeurs', page: 'Vendeurs.tsx', desc: 'Liste paginée filtrée — famille NAF, département, âge dirigeant, nb signaux, has_score, has_listing. Lignes cliquables.' },
                                        { route: '/module-vendeur/vendeurs/{siren}', page: 'VendeurDetail.tsx', desc: 'Fiche détail — dirigeant, capital, VendeurScoreCard, signaux timeline, cartes conditionnelles (annonce, dissolution, financiers, presse). Boutons enrichissement.' },
                                        { route: '/module-vendeur/acquereurs', page: 'Acquereurs.tsx', desc: 'Acheteurs actifs identifiés dans les annonces BODACC cession_fonds — sélecteur année + filtre famille' },
                                        { route: '/module-vendeur/acquereurs/{siren}', page: 'AcquereurDetail.tsx', desc: 'Fiche détail acheteur — identité, stats, historique acquisitions + boutons enrichissement + lien "Voir fiche reprise"' },
                                        { route: '/module-vendeur/analyse', page: 'Analyse.tsx', desc: 'Analytics scoring : sélecteur famille NAF, 6 KPIs (dont "Avec annonce officielle" et "En dissolution amiable"), distribution niveaux, types signaux, évolution mensuelle, carte géographique, score par secteur, âge dirigeants, top 10 départements + Card "Annonces de cession officielles" (sources JAL/Greffe/Transentreprise, SIREN résolus, top 5 depts, lien CTA) + Card "Presse M&A" (total, pertinents, SIREN résolus, aujourd\'hui).' },
                                        { route: '/module-vendeur/annonces', page: 'Annonces.tsx', desc: '2 onglets : BODACC plans de cession + Annonces légales (JAL/Greffe/Transentreprise). Toggle liste/carte en vue annonces légales. Carte interactive : cercles par département colorés par source dominante (bleu JAL · violet Greffe · vert Transentreprise), flyTo au clic, popup avec jusqu\'à 4 annonces cliquables → fiche vendeur ou URL externe. Recherche filtrée côté client en vue carte (useMemo sur les 333 items en mémoire).' },
                                        { route: '/module-vendeur/presse-ma', page: 'PresseMA.tsx', desc: 'Feed paginé articles presse M&A — 5 flux RSS + extraction Claude Haiku 4.5. Filtres source/type/secteur/PME. Badges : PME vert, secteur slate, 🌍 achat étranger.' },
                                        { route: '/module-vendeur/guide', page: 'Guide.tsx', desc: 'Documentation module Vendeur (cette page)' },
                                    ].map(({ route, page, desc }) => (
                                        <div key={route} className="rounded-lg border p-3">
                                            <div className="flex items-start justify-between gap-2 mb-1">
                                                <code className="text-xs font-semibold text-primary">{route}</code>
                                                <Badge variant="outline" className="text-xs shrink-0">{page}</Badge>
                                            </div>
                                            <p className="text-sm text-muted-foreground">{desc}</p>
                                        </div>
                                    ))}
                                </div>
                            </CardContent>
                        </Card>

                        {/* Commandes Artisan */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Terminal className="h-5 w-5 text-primary" />
                                    Commandes Artisan
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="space-y-4">
                                    <div className="rounded-lg border p-4">
                                        <h3 className="font-semibold mb-3 flex items-center gap-2">
                                            <Database className="h-4 w-4 text-primary" />
                                            Synchronisation & Scoring
                                        </h3>
                                        <div className="space-y-2">
                                            {[
                                                { cmd: 'php artisan bodacc:sync-vendeurs [--dry-run]', desc: 'Synchronise bodacc_scan → companies pour les SIRENs manquants. Calcule automatiquement un score vendeur pour les nouveaux SIRENs créés (max 500/run).' },
                                                { cmd: 'php artisan vendeur:calculate-scores [--limit=N] [--force]', desc: 'Calcule la probabilité de cession (0–100) pour tous les vendeurs potentiels — 8 critères, table vendeur_scores. Cron 00h30.' },
                                            ].map(({ cmd, desc }) => (
                                                <div key={cmd} className="rounded-md bg-muted/50 p-3">
                                                    <code className="text-xs font-mono">{cmd}</code>
                                                    <p className="text-xs text-muted-foreground mt-1">{desc}</p>
                                                </div>
                                            ))}
                                        </div>
                                    </div>

                                    <div className="rounded-lg border p-4">
                                        <h3 className="font-semibold mb-3 flex items-center gap-2">
                                            <FileText className="h-4 w-4 text-primary" />
                                            Annonces légales
                                        </h3>
                                        <div className="space-y-2">
                                            {[
                                                { cmd: 'php artisan listings:scrape --source=all [--dry-run]', desc: 'Scrape JAL + Greffe + Transentreprise → table listings. Sources : jal | greffe | transentreprise | all.' },
                                                { cmd: 'php artisan listings:resolve-sirens --source=all [--dry-run]', desc: 'Résolution SIREN différée via Annuaire Entreprises (300ms/appel, max 200/run). Recalcul automatique des scores vendeur pour les SIRENs résolus.' },
                                                { cmd: 'php artisan listings:cleanup --source=all [--dry-run]', desc: 'Vérification HTTP 404 des URLs actives → marquage inactif si annonce retirée. Hebdomadaire dim. 09h.' },
                                            ].map(({ cmd, desc }) => (
                                                <div key={cmd} className="rounded-md bg-muted/50 p-3">
                                                    <code className="text-xs font-mono">{cmd}</code>
                                                    <p className="text-xs text-muted-foreground mt-1">{desc}</p>
                                                </div>
                                            ))}
                                        </div>
                                    </div>

                                    <div className="rounded-lg border p-4">
                                        <h3 className="font-semibold mb-3 flex items-center gap-2">
                                            <MessageSquare className="h-4 w-4 text-primary" />
                                            Veille Presse
                                        </h3>
                                        <div className="space-y-2">
                                            {[
                                                { cmd: 'php artisan ma:watch-rss [--dry-run] [--skip-claude]', desc: 'Fetch 5 flux RSS + extraction entités Claude Haiku 4.5 → table ma_news. Sources : latribune | google_news_ma | google_news_opa | google_news_pme | maddyness | all.' },
                                                { cmd: 'php artisan ma:watch-rss --source=latribune --limit=5', desc: 'Tester une source avec limite d\'articles. --skip-claude pour fetch sans appel Claude.' },
                                                { cmd: 'php artisan ma:reprocess-enrichment [--limit=100] [--dry-run]', desc: 'Ré-enrichit les articles ma_news pré-Phase B (secteur IS NULL) avec les nouveaux champs : secteur, is_pme, pays_acheteur.' },
                                            ].map(({ cmd, desc }) => (
                                                <div key={cmd} className="rounded-md bg-muted/50 p-3">
                                                    <code className="text-xs font-mono">{cmd}</code>
                                                    <p className="text-xs text-muted-foreground mt-1">{desc}</p>
                                                </div>
                                            ))}
                                        </div>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Tables BDD */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Server className="h-5 w-5 text-primary" />
                                    Tables de la base de données
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <Accordion type="single" collapsible className="w-full">
                                    <AccordionItem value="vendeur_scores">
                                        <AccordionTrigger>
                                            <span className="font-semibold">Table : vendeur_scores</span>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-2 pt-2">
                                                <p className="text-sm mb-2">Probabilités de cession calculées — une ligne par SIREN unique.</p>
                                                <div className="rounded-md bg-muted/50 p-3 font-mono text-xs space-y-1">
                                                    <div>id, siren (UNIQUE)</div>
                                                    <div>score (0-100), level (tres_probable|probable|possible|faible)</div>
                                                    <div>confidence (high|medium|low)</div>
                                                    <div>details (JSON — détail des 8 critères)</div>
                                                    <div>recommendation, calculated_at</div>
                                                </div>
                                                <p className="text-xs text-muted-foreground">
                                                    Calculé par <code>vendeur:calculate-scores</code> (cron 00h30). Recalcul immédiat possible via bouton "Recalcul score" sur la fiche vendeur.
                                                </p>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>

                                    <AccordionItem value="listings">
                                        <AccordionTrigger>
                                            <span className="font-semibold">Table : listings</span>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-2 pt-2">
                                                <p className="text-sm mb-2">Annonces de cession scrappées — JAL, Greffe et Transentreprise combinés.</p>
                                                <div className="rounded-md bg-muted/50 p-3 font-mono text-xs space-y-1">
                                                    <div>id, source ('jal'|'greffe'|'transentreprise')</div>
                                                    <div>titre, secteur_raw, departement, commune</div>
                                                    <div>prix_demande, ca_min, ca_max, motif_cession</div>
                                                    <div>siren (nullable), siren_confidence</div>
                                                    <div>url, date_publication, is_active</div>
                                                    <div>siren_resolved_at, last_checked_at</div>
                                                </div>
                                                <p className="text-xs text-muted-foreground">
                                                    Quand le SIREN est résolu, <code>listing_detected_at</code> est mis à jour sur <code>companies</code> — permet le croisement avec les signaux BODACC.
                                                </p>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>

                                    <AccordionItem value="ma_news">
                                        <AccordionTrigger>
                                            <span className="font-semibold">Table : ma_news</span>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-2 pt-2">
                                                <p className="text-sm mb-2">Articles de presse M&A extraits via Claude Haiku 4.5. Clé unique : (source, external_id).</p>
                                                <div className="rounded-md bg-muted/50 p-3 font-mono text-xs space-y-1">
                                                    <div>id, source, external_id (UNIQUE)</div>
                                                    <div>titre, url, date_publication</div>
                                                    <div>acheteur, cible, montant_euros</div>
                                                    <div>type_operation, pays_acheteur</div>
                                                    <div>secteur, is_pme (Phase B)</div>
                                                    <div>siren (nullable — résolu via SirenResolverService)</div>
                                                    <div>is_relevant (bool), raw_content</div>
                                                </div>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>

                                    <AccordionItem value="bodacc_scan">
                                        <AccordionTrigger>
                                            <span className="font-semibold">Table : bodacc_scan (vue Module Vendeur)</span>
                                        </AccordionTrigger>
                                        <AccordionContent>
                                            <div className="space-y-2 pt-2">
                                                <p className="text-sm mb-2">Source principale des signaux vendeur. Colonnes clés pour ce module :</p>
                                                <div className="rounded-md bg-muted/50 p-3 font-mono text-xs space-y-1">
                                                    <div>siren, type_annonce ('modification'|'cession_fonds'|...)</div>
                                                    <div>date_parution — date de publication BODACC</div>
                                                    <div>nom_dirigeant, date_naissance_dirigeant (YYYY-MM)</div>
                                                    <div>capital_social, forme_juridique</div>
                                                    <div>content (texte annonce — pour détection dissolution)</div>
                                                </div>
                                                <p className="text-xs text-muted-foreground">
                                                    Un vendeur potentiel = SIREN avec <code>type_annonce='modification'</code> dans les 24 derniers mois <strong>ET</strong> sans <code>type_annonce='cession_fonds'</code> pour 2024–2025.
                                                </p>
                                            </div>
                                        </AccordionContent>
                                    </AccordionItem>
                                </Accordion>
                            </CardContent>
                        </Card>

                        {/* Services et classes */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Code className="h-5 w-5 text-primary" />
                                    Services &amp; Classes principales
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="space-y-3">
                                    {[
                                        { cls: 'App\\Services\\Scoring\\VendeurScorer', desc: 'Calcul probabilité de cession (0-100) — 8 critères : 6 de base normalisés sur 115 pts + 2 bonus additifs (ListingDetected +20, DissolutionAmiable +12). Input : array bodacc_scan.' },
                                        { cls: 'App\\Repository\\VendeurRepository', desc: 'Toutes les requêtes Module Vendeur — vendeurs potentiels, acquereurs, stats, analyse agrégée, listings, ma_news. Pattern 6 : agrégation en une passe.' },
                                        { cls: 'App\\Http\\Controllers\\ModuleVendeur\\VendeurController', desc: 'Contrôleur unique pour les 9 routes : dashboard, vendeurs, acquereurs, analyse, annonces, presse-ma, guide + endpoints d\'enrichissement.' },
                                        { cls: 'App\\Services\\MaNews\\MaNewsWatcherService', desc: 'Fetch RSS 5 sources + orchestration — persist articles + appel Claude Haiku 4.5 + résolution SIREN. Cron 06h30.' },
                                        { cls: 'App\\Services\\MaNews\\MaNewsExtractor', desc: 'Wrapper Claude Haiku 4.5 — extraction entités M&A par batch de 10 articles. max_tokens 1300. Coût ~0.001€/article.' },
                                        { cls: 'App\\Services\\Listings\\JalScraperService', desc: 'Scraping annonces-legales.fr — extraction SIREN directe depuis texte (68%), fallback Annuaire (13%). 100 annonces actives.' },
                                        { cls: 'App\\Services\\Listings\\GreffeScraperService', desc: 'Scraping lelegaliste.fr — actes de greffe, 97% SIREN directs (obligation légale art. L141-12). 149 annonces actives.' },
                                        { cls: 'App\\Services\\Listings\\RssWatcherService', desc: 'Fetch RSS Transentreprise. 0% SIREN (titre = secteur + région). 84 annonces actives.' },
                                        { cls: 'App\\Services\\SirenResolverService', desc: 'Résolution SIREN depuis un nom d\'entreprise via Annuaire Entreprises. 300ms/appel, max 200/run par cron.' },
                                        { cls: 'App\\Repository\\MaNewsRepository', desc: 'Persistence et lecture ma_news — getPaginated(), getProcessedWithoutEnrichment(), updateEnrichmentOnly().' },
                                    ].map(({ cls, desc }) => (
                                        <div key={cls} className="rounded-lg border p-3">
                                            <code className="text-xs font-semibold">{cls}</code>
                                            <p className="text-sm text-muted-foreground mt-1">{desc}</p>
                                        </div>
                                    ))}
                                </div>
                            </CardContent>
                        </Card>

                        {/* Endpoints API */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <BookOpen className="h-5 w-5 text-primary" />
                                    Endpoints d'enrichissement à la demande
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="space-y-2 text-sm">
                                    {[
                                        { method: 'POST', route: '/api/module-vendeur/vendeurs/{siren}/enrich/annuaire', throttle: '20/min', note: 'Crée la company si absente' },
                                        { method: 'POST', route: '/api/module-vendeur/vendeurs/{siren}/enrich/inpi', throttle: '10/min', note: 'Enrichit bodacc_scan + companies si existante' },
                                        { method: 'POST', route: '/api/module-vendeur/vendeurs/{siren}/enrich/infogreffe', throttle: '20/min', note: 'Crée la company si absente' },
                                        { method: 'POST', route: '/api/module-vendeur/vendeurs/{siren}/recalculate-score', throttle: '10/min', note: 'Recalcule vendeur_scores uniquement' },
                                        { method: 'POST', route: '/api/module-vendeur/acquereurs/{siren}/enrich/annuaire', throttle: '20/min', note: 'Crée la company si absente' },
                                        { method: 'POST', route: '/api/module-vendeur/acquereurs/{siren}/enrich/inpi', throttle: '10/min', note: 'Crée la company si absente' },
                                        { method: 'GET', route: '/api/module-vendeur/search?q=', throttle: '—', note: 'Recherche live SIREN/nom — utilisé par VendeurSearchWidget' },
                                        { method: 'GET', route: '/api/module-vendeur/companies-map', throttle: '—', note: 'Markers individuels pour GeographicMap (zoom ≥ 8)' },
                                    ].map(({ method, route, throttle, note }) => (
                                        <div key={route} className="flex items-start gap-3 rounded-md border px-3 py-2">
                                            <Badge variant="outline" className={`shrink-0 text-xs ${method === 'POST' ? 'text-orange-700 border-orange-300' : 'text-blue-700 border-blue-300'}`}>{method}</Badge>
                                            <div className="flex-1 min-w-0">
                                                <code className="text-xs">{route}</code>
                                                <p className="text-xs text-muted-foreground mt-0.5">{note} — Throttle : {throttle}</p>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            </CardContent>
                        </Card>

                        {/* Crons */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Clock className="h-5 w-5 text-primary" />
                                    Automatisation — Crons Module Vendeur
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="space-y-2 text-sm">
                                    {[
                                        ['00h30', 'vendeur:calculate-scores', 'Probabilité de cession — table vendeur_scores (8 critères)'],
                                        ['05h00', 'bodacc:enrich-inpi --limit=5000', 'Âge dirigeant via INPI — quota 10k appels/jour, pauses anti-blocage IP'],
                                        ['06h30', 'ma:watch-rss', 'Presse M&A — 5 flux RSS + extraction entités Claude Haiku 4.5 → ma_news'],
                                        ['07h00', 'listings:scrape --source=all', 'Scrape JAL + Greffe + Transentreprise → table listings'],
                                        ['08h00', 'listings:resolve-sirens --source=all', 'Résolution SIREN différée + recalcul scores vendeur pour SIRENs résolus'],
                                        ['Dim. 09h00', 'listings:cleanup --source=all', 'Vérification 404 URLs actives → marquage inactif'],
                                    ].map(([time, cmd, desc]) => (
                                        <div key={cmd} className="flex items-start gap-3 rounded-md border px-3 py-2">
                                            <span className="w-20 shrink-0 font-mono text-xs font-bold text-muted-foreground">{time}</span>
                                            <div>
                                                <code className="text-xs">{cmd}</code>
                                                <p className="text-xs text-muted-foreground">{desc}</p>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            </CardContent>
                        </Card>

                        {/* Sources à venir */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <TrendingUp className="h-5 w-5 text-primary" />
                                    Sources à venir — amélioration du signal pré-cession
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="grid gap-3 md:grid-cols-3">
                                    {[
                                        {
                                            color: 'border-green-200 bg-green-50/50',
                                            badgeColor: 'text-green-700 bg-green-100',
                                            title: 'Veille presse M&A (RSS)',
                                            badge: '✅ Opérationnel',
                                            desc: '5 sources : La Tribune + Google News M&A + Google News OPA/Bourse + Google News PME/ETI + Maddyness. Extraction d\'entités via Claude Haiku 4.5 — Phase B : secteur, is_pme, pays_acheteur. 140 articles, 52 SIREN résolus, ~2€/mois.',
                                        },
                                        {
                                            color: 'border-purple-200 bg-purple-50/50',
                                            badgeColor: 'text-purple-700 bg-purple-100',
                                            title: 'SIRENE Historique — Événements',
                                            badge: 'Effort moyen',
                                            desc: 'Endpoint SIRENE pour l\'historique des modifications (InseeConnector existant). Permettrait de détecter les passages en activité réduite (effectifs → 0) et les changements d\'adresse non publiés au BODACC.',
                                        },
                                        {
                                            color: 'border-red-200 bg-red-50/50',
                                            badgeColor: 'text-red-700 bg-red-100',
                                            title: 'Journal Officiel (DILA) — Impasse',
                                            badge: '❌ Impasse confirmée',
                                            desc: 'Investigation menée (2026-05-25) : l\'API PISTE retourne uniquement des textes gouvernementaux. Les AGE et dissolutions de PME ne transitent jamais par le JORF — elles vont en JAL (déjà couvert) puis au BODACC (déjà couvert). Source définitivement exclue.',
                                        },
                                    ].map(item => (
                                        <div key={item.title} className={`rounded border p-3 space-y-2 ${item.color}`}>
                                            <div className="flex items-start justify-between gap-2">
                                                <p className="text-sm font-medium">{item.title}</p>
                                                <span className={`inline-block text-xs font-medium px-2 py-0.5 rounded shrink-0 ${item.badgeColor}`}>{item.badge}</span>
                                            </div>
                                            <p className="text-xs text-muted-foreground">{item.desc}</p>
                                        </div>
                                    ))}
                                </div>
                            </CardContent>
                        </Card>

                    </div>
                )}

                {/* Footer */}
                <div className="text-center text-sm text-muted-foreground pb-8 pt-4">
                    <p>Module Vendeur • Version 1.7.x • Mai 2026</p>
                    <p className="text-xs mt-1">
                        184 583 entreprises surveillées • 9 pages • 5 sources de données • Carte Annonces (cercles par dept) • Cron 00h30
                    </p>
                </div>

            </div>
        </AppSidebarLayout>
    );
}
