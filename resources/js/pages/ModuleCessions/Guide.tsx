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
    AlertTriangle,
    ArrowRight,
    BookOpen,
    CheckCircle2,
    Code,
    Database,
    FileSearch,
    FileText,
    Fingerprint,
    GitBranch,
    HelpCircle,
    Layers,
    RefreshCw,
    Search,
    Server,
    ShieldCheck,
    Terminal,
    TrendingDown,
    Upload,
    Users,
    Zap,
} from 'lucide-react';
import { useState, useEffect } from 'react';

export default function ModuleCessionsGuide() {
    const [activeTab, setActiveTab] = useState<'fonctionnement' | 'technique'>(
        'fonctionnement'
    );

    const [guideStats, setGuideStats] = useState<{
        total_cessions: number;
        enriched_sirene_pct: number;
        enriched_inpi_pct: number;
        enriched_inpi: number;
        derniere_synchro: string | null;
        nb_cessions_2025: number;
    } | null>(null);

    useEffect(() => {
        fetch('/api/module-cessions/stats/guide', {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then(r => r.json())
            .then(setGuideStats)
            .catch(() => {});
    }, []);

    return (
        <AppSidebarLayout>
            <div className="max-w-6xl mx-auto space-y-6">

                {/* Header */}
                <div>
                    <h1 className="text-3xl font-bold mb-2">
                        Guide — Module Détection Cessions
                    </h1>
                    <p className="text-muted-foreground mb-4">
                        Documentation complète du scan BODACC A &amp; B, import RCS, enrichissement SIRENE/INPI et analyse sectorielle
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
                            <Search className="h-4 w-4" />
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

                        {/* BLOC 1 — Hero section */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <FileSearch className="h-5 w-5 text-primary" />
                                    Comment fonctionne la détection de cessions ?
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                <p className="text-sm leading-relaxed">
                                    Cette plateforme surveille automatiquement le{' '}
                                    <strong>BODACC</strong> (Bulletin Officiel des Annonces Civiles
                                    et Commerciales), la source officielle française où toutes les
                                    cessions de fonds de commerce doivent légalement être publiées.
                                </p>
                                <p className="text-sm leading-relaxed text-muted-foreground">
                                    Chaque jour, les nouvelles annonces sont scannées, analysées et
                                    enrichies avec des données complémentaires (SIRENE, INPI) pour
                                    construire une base de données des opportunités de cession en
                                    France.
                                </p>
                            </CardContent>
                        </Card>

                        {/* BLOC 2 — D'où viennent les données ? */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Database className="h-5 w-5 text-primary" />
                                    D&rsquo;où viennent les données ?
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">

                                    {/* BODACC */}
                                    <div className="rounded-lg border p-4 space-y-3">
                                        <div className="flex items-start justify-between gap-2 flex-wrap">
                                            <div className="flex items-center gap-2">
                                                <div className="rounded bg-blue-100 p-1.5">
                                                    <FileSearch className="h-4 w-4 text-blue-600" />
                                                </div>
                                                <p className="font-semibold text-sm">BODACC</p>
                                            </div>
                                            <Badge className="bg-blue-100 text-blue-800 hover:bg-blue-100 text-xs shrink-0">
                                                Données officielles
                                            </Badge>
                                        </div>
                                        <p className="text-xs text-muted-foreground">
                                            Le Journal Officiel des entreprises. Toute cession de
                                            fonds de commerce doit y être publiée légalement sous
                                            15 jours.
                                        </p>
                                        <div className="text-xs space-y-1">
                                            <p className="font-medium">Ce qu&rsquo;on extrait :</p>
                                            <ul className="text-muted-foreground space-y-0.5">
                                                <li>• Nom vendeur, activité, localisation</li>
                                                <li>• Date, acheteur (SIREN + dénomination)</li>
                                                <li>• Prix de cession déclaré (quand publié)</li>
                                                <li>• Catégorie de vente (vente, apport, location-gérance…)</li>
                                            </ul>
                                        </div>
                                        <div className="flex items-center gap-1.5 rounded bg-green-50 border border-green-200 px-2 py-1">
                                            <CheckCircle2 className="h-3 w-3 text-green-600 shrink-0" />
                                            <span className="text-xs text-green-800">100% — source légale obligatoire</span>
                                        </div>
                                        <p className="text-xs text-muted-foreground italic border-t pt-2">
                                            ⚠ Couvre ~10-15% du marché total (les cessions
                                            off-market ne sont pas publiées).
                                        </p>
                                    </div>

                                    {/* SIRENE */}
                                    <div className="rounded-lg border p-4 space-y-3">
                                        <div className="flex items-start justify-between gap-2 flex-wrap">
                                            <div className="flex items-center gap-2">
                                                <div className="rounded bg-purple-100 p-1.5">
                                                    <Database className="h-4 w-4 text-purple-600" />
                                                </div>
                                                <p className="font-semibold text-sm">SIRENE</p>
                                            </div>
                                            <Badge className="bg-purple-100 text-purple-800 hover:bg-purple-100 text-xs shrink-0">
                                                INSEE — Enrichissement
                                            </Badge>
                                        </div>
                                        <p className="text-xs text-muted-foreground">
                                            Le registre national des entreprises tenu par l&rsquo;INSEE.
                                        </p>
                                        <div className="text-xs space-y-1">
                                            <p className="font-medium">Ce qu&rsquo;on extrait :</p>
                                            <ul className="text-muted-foreground space-y-0.5">
                                                <li>• Secteur d&rsquo;activité (NAF), effectif</li>
                                                <li>• Date de création, forme juridique</li>
                                            </ul>
                                        </div>
                                        <div className="space-y-1.5">
                                            <div className="flex items-center gap-1.5 rounded bg-green-50 border border-green-200 px-2 py-1">
                                                <CheckCircle2 className="h-3 w-3 text-green-600 shrink-0" />
                                                <span className="text-xs text-green-800">99.8% sur la base totale (toutes annonces)</span>
                                            </div>
                                            <div className="flex items-center gap-1.5 rounded bg-yellow-50 border border-yellow-200 px-2 py-1">
                                                <Zap className="h-3 w-3 text-yellow-600 shrink-0" />
                                                <span className="text-xs text-yellow-800">~60% sur cessions de fonds uniquement</span>
                                            </div>
                                        </div>
                                        <p className="text-xs text-muted-foreground italic border-t pt-2">
                                            Les cessions sans SIREN (actes notariaux) ne peuvent pas être enrichies.
                                        </p>
                                    </div>

                                    {/* INPI RNE */}
                                    <div className="rounded-lg border border-purple-200 p-4 space-y-3">
                                        <div className="flex items-start justify-between gap-2 flex-wrap">
                                            <div className="flex items-center gap-2">
                                                <div className="rounded bg-purple-100 p-1.5">
                                                    <Fingerprint className="h-4 w-4 text-purple-600" />
                                                </div>
                                                <p className="font-semibold text-sm">INPI RNE</p>
                                            </div>
                                            <Badge className="bg-purple-100 text-purple-800 hover:bg-purple-100 text-xs shrink-0">
                                                Enrichissement actif
                                            </Badge>
                                        </div>
                                        <p className="text-xs text-muted-foreground">
                                            Le Registre National des Entreprises de l&rsquo;INPI — données officielles du greffe.
                                        </p>
                                        <div className="text-xs space-y-1">
                                            <p className="font-medium">Ce qu&rsquo;on extrait :</p>
                                            <ul className="text-muted-foreground space-y-0.5">
                                                <li>• Capital social, nom &amp; fonction du dirigeant</li>
                                                <li>• <strong>Date de naissance dirigeant</strong> (format YYYY-MM)</li>
                                                <li>• Forme juridique précise (INPI)</li>
                                                <li>• Nombre d&rsquo;établissements, représentants</li>
                                                <li>• Indicateur bilans PDF disponibles</li>
                                                <li>• <strong>Formalités RNE bulk</strong> importées avr 2026 (ZIP ~15 Go)</li>
                                            </ul>
                                        </div>
                                        <div className="flex items-center gap-1.5 rounded bg-purple-50 border border-purple-200 px-2 py-1">
                                            <CheckCircle2 className="h-3 w-3 text-purple-600 shrink-0" />
                                            <span className="text-xs text-purple-800">
                                                {guideStats ? `${guideStats.enriched_inpi_pct}% des cessions enrichies (${guideStats.enriched_inpi.toLocaleString('fr-FR')} entrées)` : 'Chargement…'}
                                            </span>
                                        </div>
                                        <p className="text-xs text-muted-foreground italic border-t pt-2">
                                            Quota API INPI : 10 000 appels/jour. Idempotent via{' '}
                                            <span className="font-mono">inpi_enriched_at</span>.
                                        </p>
                                    </div>

                                    {/* DataInfogreffe Chiffres Clés */}
                                    <div className="rounded-lg border border-teal-200 p-4 space-y-3">
                                        <div className="flex items-start justify-between gap-2 flex-wrap">
                                            <div className="flex items-center gap-2">
                                                <div className="rounded bg-teal-100 p-1.5">
                                                    <Server className="h-4 w-4 text-teal-600" />
                                                </div>
                                                <p className="font-semibold text-sm">DataInfogreffe</p>
                                            </div>
                                            <Badge className="bg-teal-100 text-teal-800 hover:bg-teal-100 text-xs shrink-0">
                                                Import annuel
                                            </Badge>
                                        </div>
                                        <p className="text-xs text-muted-foreground">
                                            Fichiers CSV "Chiffres Clés" publiés sur opendata.datainfogreffe.fr — données financières des entreprises ayant déposé leurs comptes au greffe.
                                        </p>
                                        <div className="text-xs space-y-1">
                                            <p className="font-medium">Ce qu&rsquo;on extrait :</p>
                                            <ul className="text-muted-foreground space-y-0.5">
                                                <li>• Chiffre d&rsquo;affaires par exercice</li>
                                                <li>• Résultat net</li>
                                                <li>• Effectifs déclarés</li>
                                                <li>• <strong>Mise à jour NAF + effectifs</strong> sur companies (option)</li>
                                            </ul>
                                        </div>
                                        <div className="flex items-center gap-1.5 rounded bg-teal-50 border border-teal-200 px-2 py-1">
                                            <CheckCircle2 className="h-3 w-3 text-teal-600 shrink-0" />
                                            <span className="text-xs text-teal-800">Importé avr 2026 — stock initial intégré</span>
                                        </div>
                                        <p className="text-xs text-muted-foreground italic border-t pt-2">
                                            Procédure annuelle — télécharger "Chiffres Clés N-1" chaque début d&rsquo;année puis relancer scoring + valuation.
                                        </p>
                                    </div>

                                </div>
                            </CardContent>
                        </Card>

                        {/* Vue d'ensemble */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <FileSearch className="h-5 w-5 text-primary" />
                                    Vue d'ensemble
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <p className="text-sm leading-relaxed">
                                    Le module Détection Cessions scanne automatiquement le <strong>BODACC A et B</strong> pour
                                    identifier les entreprises qui cèdent ou modifient leur structure.
                                    Il est complémentaire au module Reprise (procédures collectives) : là où le module Reprise
                                    détecte les entreprises <em>en difficulté</em>, ce module détecte les entreprises
                                    qui <em>cherchent activement à céder</em>.
                                </p>
                                <div className="grid gap-4 md:grid-cols-2 mt-4">
                                    <div className="rounded-lg border bg-muted/50 p-4">
                                        <h3 className="font-semibold mb-2 flex items-center gap-2 text-sm">
                                            <Database className="h-4 w-4 text-primary" />
                                            Sources intégrées
                                        </h3>
                                        <ul className="text-sm space-y-1 text-muted-foreground">
                                            <li>• BODACC A — API DILA officielle</li>
                                            <li>• BODACC B — Modifications & Radiations</li>
                                            <li>• DataInfogreffe — Import CSV (RCS changements)</li>
                                            <li>• DataInfogreffe — Chiffres Clés (financiers annuels)</li>
                                            <li>• SIRENE INSEE — Enrichissement identité</li>
                                            <li>• INPI RNE API — Capital, dirigeant, bilans</li>
                                            <li>• INPI Open Data — Formalités bulk (date naissance, capital)</li>
                                            <li>• INPI Open Data — Comptes annuels bulk (CA, résultat, bilan)</li>
                                        </ul>
                                    </div>
                                    <div className="rounded-lg border bg-muted/50 p-4">
                                        <h3 className="font-semibold mb-2 flex items-center gap-2 text-sm">
                                            <Zap className="h-4 w-4 text-primary" />
                                            Ce qui est détecté
                                        </h3>
                                        <ul className="text-sm space-y-1 text-muted-foreground">
                                            <li>• Cessions et ventes de fonds de commerce</li>
                                            <li>• Locations-gérance et apports de fonds</li>
                                            <li>• Changements de dirigeants (succession)</li>
                                            <li>• Radiations et dissolutions anticipées</li>
                                        </ul>
                                    </div>
                                </div>
                                <div className="rounded-lg border border-blue-200 bg-blue-50 p-3 flex items-start gap-2">
                                    <AlertCircle className="h-4 w-4 text-blue-600 mt-0.5 shrink-0" />
                                    <p className="text-sm text-blue-800">
                                        <strong>Hors périmètre de ce module :</strong> les procédures collectives
                                        (liquidation, redressement, sauvegarde) sont traitées par le module Reprise
                                        via <code className="bg-blue-100 px-1 rounded font-mono text-xs">bodacc:scan</code>.
                                    </p>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Flux de traitement */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <GitBranch className="h-5 w-5 text-primary" />
                                    Flux de traitement
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="space-y-3">
                                    {[
                                        {
                                            step: '1',
                                            title: 'Scan paginé BODACC',
                                            desc: "L'API DILA est interrogée page par page pour l'année cible. Chaque page est checkpointée dans bodacc_scan_jobs pour permettre la reprise sans reprendre de zéro.",
                                            badge: 'API DILA',
                                            color: 'blue',
                                        },
                                        {
                                            step: '2',
                                            title: 'Parse & classification',
                                            desc: "Chaque annonce brute est parsée : extraction du SIREN, mapping familleavis → enum (cession_fonds | modification | radiation), extraction adresse, tribunal, date.",
                                            badge: 'BodaccScanService',
                                            color: 'purple',
                                        },
                                        {
                                            step: '3',
                                            title: 'Upsert bodacc_scan_2025',
                                            desc: "Insertion ou mise à jour dans la table bodacc_scan_2025. Clé unique (siren, type_annonce, date_publication) — aucun doublon possible même en relançant le scan.",
                                            badge: 'MySQL',
                                            color: 'green',
                                        },
                                        {
                                            step: '4',
                                            title: 'Enrichissement SIRENE',
                                            desc: "Pour chaque SIREN unique, l'API INSEE est appelée pour enrichir code NAF, tranche effectif, forme juridique, date de création. Un seul appel par SIREN (idempotent via enriched_at).",
                                            badge: 'API INSEE',
                                            color: 'orange',
                                        },
                                        {
                                            step: '5',
                                            title: 'Import CSV DataInfogreffe',
                                            desc: "Les changements de dirigeants issus des exports DataInfogreffe sont importés manuellement dans rcs_changes_2025, liés à un csv_imports pour traçabilité complète.",
                                            badge: 'Manuel',
                                            color: 'gray',
                                        },
                                        {
                                            step: '6',
                                            title: 'Enrichissement INPI RNE',
                                            desc: "Pour chaque cession_fonds avec SIREN, l'API INPI RNE est appelée pour enrichir capital social, dirigeant, forme juridique, nb établissements et disponibilité des bilans PDF. Idempotent via inpi_enriched_at. Quota : 10 000 appels/jour.",
                                            badge: 'API INPI',
                                            color: 'purple',
                                        },
                                        {
                                            step: '7',
                                            title: 'Données financières bulk (annuel)',
                                            desc: "Deux sources bulk importées annuellement sans quota API : INPI Open Data Comptes annuels (stock_*.json → financial_data) et DataInfogreffe Chiffres Clés (CSV → financial_data + companies). Ces données alimentent la card \"Données financières\" dans CessionDetail et la colonne CA dans le tableau Entreprises.",
                                            badge: 'INPI / DataInfogreffe',
                                            color: 'orange',
                                        },
                                    ].map(({ step, title, desc, badge, color }) => (
                                        <div key={step} className="flex gap-4 items-start">
                                            <div className={`shrink-0 w-8 h-8 rounded-full flex items-center justify-center text-sm font-bold
                                                ${color === 'blue'   ? 'bg-blue-100 text-blue-700'   : ''}
                                                ${color === 'purple' ? 'bg-purple-100 text-purple-700' : ''}
                                                ${color === 'green'  ? 'bg-green-100 text-green-700'  : ''}
                                                ${color === 'orange' ? 'bg-orange-100 text-orange-700' : ''}
                                                ${color === 'gray'   ? 'bg-gray-100 text-gray-600'    : ''}
                                            `}>
                                                {step}
                                            </div>
                                            <div className="flex-1 min-w-0">
                                                <div className="flex items-center gap-2 mb-0.5 flex-wrap">
                                                    <span className="font-medium text-sm">{title}</span>
                                                    <Badge variant="outline" className="text-xs">{badge}</Badge>
                                                </div>
                                                <p className="text-sm text-muted-foreground">{desc}</p>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            </CardContent>
                        </Card>

                        {/* Types d'annonces */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Layers className="h-5 w-5 text-primary" />
                                    Types d'annonces détectées
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="grid gap-4 md:grid-cols-3">
                                    <div className="rounded-lg border p-4">
                                        <div className="flex items-center gap-2 mb-2">
                                            <div className="rounded bg-blue-100 p-1.5">
                                                <TrendingDown className="h-4 w-4 text-blue-600" />
                                            </div>
                                            <div>
                                                <p className="font-semibold text-sm">BODACC A</p>
                                                <p className="text-xs text-muted-foreground">Cessions de fonds</p>
                                            </div>
                                        </div>
                                        <ul className="text-xs text-muted-foreground space-y-1">
                                            <li className="flex items-center gap-1"><CheckCircle2 className="h-3 w-3 text-green-500" /> Vente de fonds de commerce</li>
                                            <li className="flex items-center gap-1"><CheckCircle2 className="h-3 w-3 text-green-500" /> Cession de fonds</li>
                                            <li className="flex items-center gap-1"><CheckCircle2 className="h-3 w-3 text-green-500" /> Location-gérance</li>
                                            <li className="flex items-center gap-1"><CheckCircle2 className="h-3 w-3 text-green-500" /> Apport de fonds</li>
                                        </ul>
                                        <p className="mt-2 text-xs">
                                            <span className="font-mono bg-muted rounded px-1">familleavis</span> = "Ventes et cessions"
                                        </p>
                                    </div>
                                    <div className="rounded-lg border p-4">
                                        <div className="flex items-center gap-2 mb-2">
                                            <div className="rounded bg-yellow-100 p-1.5">
                                                <Users className="h-4 w-4 text-yellow-600" />
                                            </div>
                                            <div>
                                                <p className="font-semibold text-sm">BODACC B — Modifs</p>
                                                <p className="text-xs text-muted-foreground">Changements de structure</p>
                                            </div>
                                        </div>
                                        <ul className="text-xs text-muted-foreground space-y-1">
                                            <li className="flex items-center gap-1"><CheckCircle2 className="h-3 w-3 text-green-500" /> Changement de gérant</li>
                                            <li className="flex items-center gap-1"><CheckCircle2 className="h-3 w-3 text-green-500" /> Nomination de dirigeant</li>
                                            <li className="flex items-center gap-1"><CheckCircle2 className="h-3 w-3 text-green-500" /> Changement d'associé</li>
                                            <li className="flex items-center gap-1"><CheckCircle2 className="h-3 w-3 text-green-500" /> Modification de capital</li>
                                        </ul>
                                        <p className="mt-2 text-xs">
                                            <span className="font-mono bg-muted rounded px-1">familleavis</span> = "Créations et modifications diverses"
                                        </p>
                                    </div>
                                    <div className="rounded-lg border p-4">
                                        <div className="flex items-center gap-2 mb-2">
                                            <div className="rounded bg-red-100 p-1.5">
                                                <FileText className="h-4 w-4 text-red-600" />
                                            </div>
                                            <div>
                                                <p className="font-semibold text-sm">BODACC B — Radiations</p>
                                                <p className="text-xs text-muted-foreground">Fins d'activité</p>
                                            </div>
                                        </div>
                                        <ul className="text-xs text-muted-foreground space-y-1">
                                            <li className="flex items-center gap-1"><CheckCircle2 className="h-3 w-3 text-green-500" /> Radiation du RCS</li>
                                            <li className="flex items-center gap-1"><CheckCircle2 className="h-3 w-3 text-green-500" /> Dissolution anticipée</li>
                                            <li className="flex items-center gap-1"><CheckCircle2 className="h-3 w-3 text-green-500" /> Dissolution clôturée</li>
                                        </ul>
                                        <p className="mt-2 text-xs">
                                            <span className="font-mono bg-muted rounded px-1">familleavis</span> = "Radiations"
                                        </p>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Import CSV DataInfogreffe */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Upload className="h-5 w-5 text-primary" />
                                    Import CSV DataInfogreffe
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <p className="text-sm text-muted-foreground">
                                    DataInfogreffe publie des exports CSV des actes RCS (Registre du Commerce et des Sociétés).
                                    Ces fichiers contiennent les changements de dirigeants, de capital et dissolutions non disponibles
                                    en temps réel via BODACC. L'import se fait via un <strong>wizard en 3 étapes</strong> accessible
                                    depuis <a href="/module-cessions/import" className="text-primary underline underline-offset-2">Import CSV RCS</a> dans la sidebar.
                                </p>

                                {/* 3 étapes */}
                                <div className="space-y-2">
                                    {[
                                        {
                                            n: '1',
                                            title: 'Upload & Analyse',
                                            desc: 'Le fichier CSV est lu en streaming (aucune écriture en base). Le séparateur est auto-détecté (;  ,  \\t). Les colonnes sont mappées automatiquement. L\'analyse retourne : total lignes, signaux détectés, lignes ignorées, doublons déjà en base + aperçu des 10 premières lignes filtrées.',
                                            color: 'blue',
                                        },
                                        {
                                            n: '2',
                                            title: 'Prévisualisation & Confirmation',
                                            desc: 'Affichage du résumé (4 compteurs), du mapping de colonnes modifiable par l\'utilisateur, et des 10 premières lignes détectées. Aucun enregistrement ne se produit avant validation explicite.',
                                            color: 'purple',
                                        },
                                        {
                                            n: '3',
                                            title: 'Import background & Rapport',
                                            desc: 'Un Job Laravel (ProcessCsvImportJob) traite le fichier en arrière-plan. Upsert par lots de 100 sur (siren, date_changement, type_changement). Barre de progression live (polling 2s). Rapport final : importées / ignorées / erreurs. Rollback disponible pour annuler l\'intégralité de l\'import.',
                                            color: 'green',
                                        },
                                    ].map(({ n, title, desc, color }) => (
                                        <div key={n} className="flex gap-3 items-start">
                                            <div className={`shrink-0 w-7 h-7 rounded-full flex items-center justify-center text-xs font-bold
                                                ${color === 'blue'   ? 'bg-blue-100 text-blue-700'     : ''}
                                                ${color === 'purple' ? 'bg-purple-100 text-purple-700'  : ''}
                                                ${color === 'green'  ? 'bg-green-100 text-green-700'    : ''}
                                            `}>{n}</div>
                                            <div>
                                                <p className="text-sm font-medium">{title}</p>
                                                <p className="text-xs text-muted-foreground mt-0.5">{desc}</p>
                                            </div>
                                        </div>
                                    ))}
                                </div>

                                {/* Types de signaux + Mapping */}
                                <div className="grid gap-3 md:grid-cols-2">
                                    <div className="rounded-lg border bg-muted/50 p-3">
                                        <p className="text-xs font-semibold mb-2">Types retenus comme signal</p>
                                        <ul className="text-xs text-muted-foreground space-y-0.5 font-mono">
                                            <li className="flex items-center gap-1"><CheckCircle2 className="h-3 w-3 text-green-500 shrink-0" /> changement_gerant</li>
                                            <li className="flex items-center gap-1"><CheckCircle2 className="h-3 w-3 text-green-500 shrink-0" /> nomination_dirigeant</li>
                                            <li className="flex items-center gap-1"><CheckCircle2 className="h-3 w-3 text-green-500 shrink-0" /> changement_associe</li>
                                            <li className="flex items-center gap-1"><CheckCircle2 className="h-3 w-3 text-green-500 shrink-0" /> modification_capital</li>
                                            <li className="flex items-center gap-1"><CheckCircle2 className="h-3 w-3 text-green-500 shrink-0" /> dissolution</li>
                                            <li className="flex items-center gap-1"><CheckCircle2 className="h-3 w-3 text-green-500 shrink-0" /> mise_en_liquidation</li>
                                        </ul>
                                        <p className="text-xs text-muted-foreground mt-2 border-t pt-2">
                                            Conditions supplémentaires : SIREN 9 chiffres valide + année 2025.
                                        </p>
                                    </div>
                                    <div className="rounded-lg border bg-muted/50 p-3">
                                        <p className="text-xs font-semibold mb-2">Mapping flexible des colonnes CSV</p>
                                        <ul className="text-xs text-muted-foreground space-y-0.5 font-mono">
                                            <li><span className="text-foreground">siren</span> ← siren, SIREN, numero_siren</li>
                                            <li><span className="text-foreground">type_changement</span> ← type, nature, type_acte</li>
                                            <li><span className="text-foreground">date_changement</span> ← date, date_effet</li>
                                            <li><span className="text-foreground">raison_sociale</span> ← denomination, nom</li>
                                            <li><span className="text-foreground">ancien_dirigeant</span> ← ancien_gerant</li>
                                            <li><span className="text-foreground">greffe</span> ← tribunal</li>
                                        </ul>
                                        <p className="text-xs text-muted-foreground mt-2 border-t pt-2">
                                            Modifiable manuellement avant confirmation (étape 2).
                                        </p>
                                    </div>
                                </div>

                                <div className="grid gap-3 md:grid-cols-2">
                                    <div className="rounded-lg border bg-muted/50 p-3">
                                        <p className="text-xs font-semibold mb-1">Traçabilité complète</p>
                                        <p className="text-xs text-muted-foreground">
                                            Chaque import crée une entrée <span className="font-mono">csv_imports</span> (statut, compteurs, <span className="font-mono">error_details</span> JSON).
                                            Chaque ligne importée est liée via <span className="font-mono">import_batch_id</span>.
                                            L'historique des imports est visible en bas de la page.
                                        </p>
                                    </div>
                                    <div className="rounded-lg border bg-muted/50 p-3">
                                        <p className="text-xs font-semibold mb-1">Rollback</p>
                                        <p className="text-xs text-muted-foreground">
                                            Un import terminé peut être annulé en un clic.
                                            Le rollback supprime toutes les lignes <span className="font-mono">rcs_changes_2025</span> ayant
                                            ce <span className="font-mono">import_batch_id</span> et passe le statut à <span className="font-mono">rolled_back</span>.
                                        </p>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Tableau Entreprises */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <FileText className="h-5 w-5 text-primary" />
                                    Tableau Entreprises — Filtres et enrichissement
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <p className="text-sm text-muted-foreground">
                                    La page <a href="/module-cessions/entreprises" className="text-primary underline underline-offset-2">Entreprises</a> liste
                                    toutes les cessions détectées avec filtres avancés et export CSV enrichi.
                                </p>
                                <div className="grid gap-3 md:grid-cols-3">
                                    <div className="rounded-lg border bg-muted/50 p-3 space-y-2">
                                        <p className="text-xs font-semibold">Filtre cession_type</p>
                                        <p className="text-xs text-muted-foreground">
                                            Distingue les cessions <strong>judiciaires</strong> (plan de cession ordonné par un tribunal —
                                            souvent plus urgentes) des cessions <strong>amiables</strong> (transaction libre entre parties).
                                            Filtre sélectionnable dans l'interface ; les deux sont incluses par défaut.
                                        </p>
                                    </div>
                                    <div className="rounded-lg border bg-muted/50 p-3 space-y-2">
                                        <p className="text-xs font-semibold">Badges d'enrichissement</p>
                                        <p className="text-xs text-muted-foreground">
                                            Chaque ligne affiche trois badges visuels indiquant l'état d'enrichissement :
                                        </p>
                                        <ul className="text-xs text-muted-foreground space-y-0.5 font-mono">
                                            <li><span className="text-foreground">SIR</span> — enrichi SIRENE (NAF, effectif, date création)</li>
                                            <li><span className="text-foreground">RNE</span> — enrichi INPI (capital, dirigeant, forme juridique)</li>
                                            <li><span className="text-foreground">PDF</span> — bilans PDF disponibles (inpi_has_bilans_pdf)</li>
                                        </ul>
                                    </div>
                                    <div className="rounded-lg border bg-muted/50 p-3 space-y-2">
                                        <p className="text-xs font-semibold">Export CSV enrichi</p>
                                        <p className="text-xs text-muted-foreground">
                                            Le fichier CSV exporté inclut, en plus des données BODACC de base,
                                            le <strong>cession_type</strong> (judiciaire/amiable), le <strong>score M&amp;A</strong>
                                            et le <strong>niveau</strong> (excellent/good/medium/low) calculés par le module Reprise
                                            pour le même SIREN, quand ils existent.
                                        </p>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Analyse avancée */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <TrendingDown className="h-5 w-5 text-primary" />
                                    Analyse avancée — Intelligence de marché
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-5">
                                <p className="text-sm text-muted-foreground">
                                    La page <a href="/module-cessions/analyse-sectorielle" className="text-primary underline underline-offset-2">Analyse Sectorielle</a> est
                                    organisée en <strong>7 panels</strong> : répartition par famille NAF, carte département, évolution mensuelle,
                                    tableau détail secteurs (avec capital moyen), drilldown codes NAF, histogramme âge à la cession,
                                    et <strong>âge des dirigeants</strong> (KPI moyen, tranches, répartition par famille). Chaque panel supporte les filtres
                                    année, famille NAF, département, plage de dates et <strong>type de cession</strong> (judiciaire / amiable).
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    Les panels <strong>acheteurs actifs</strong> et <strong>signaux pré-cession</strong> ont été migrés dans le{' '}
                                    <a href="/module-vendeur" className="text-primary underline underline-offset-2">Module Vendeur</a> (avr 2026),
                                    qui propose une analyse dédiée avec filtres avancés et fiches détail.
                                </p>

                                {/* Familles NAF */}
                                <div className="rounded-lg border p-4 space-y-2">
                                    <div className="flex items-center gap-2">
                                        <div className="rounded bg-indigo-100 p-1.5">
                                            <Layers className="h-4 w-4 text-indigo-600" />
                                        </div>
                                        <p className="font-semibold text-sm">14 familles sectorielles</p>
                                        <Badge variant="outline" className="text-xs">config/naf.php</Badge>
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        Les codes NAF (732 sous-classes) sont regroupés en 14 familles M&amp;A, du plus spécifique au plus général.
                                        La classification (<code className="bg-muted rounded px-1">config/naf.php</code> + <code className="bg-muted rounded px-1">nafUtils.ts</code>)
                                        est la source de vérité unique côté PHP et TypeScript. Le tableau détail affiche pour chaque famille :
                                        volume, % du total, capital moyen (INPI) et répartition judiciaire/amiable.
                                    </p>
                                    <div className="grid grid-cols-2 gap-1 text-xs font-mono mt-1">
                                        {[
                                            ['Restauration & CHR', '#f59e0b'],
                                            ['Commerce alimentaire', '#0ea5e9'],
                                            ['Commerce non alimentaire', '#6366f1'],
                                            ['Commerce & Distribution', '#a855f7'],
                                            ['Artisanat & Services', '#8b5cf6'],
                                            ['BTP & Construction', '#f97316'],
                                            ['Santé & Pharmacie', '#ec4899'],
                                            ['Transport & Logistique', '#06b6d4'],
                                            ['Immobilier', '#eab308'],
                                            ['Tech & Numérique', '#3b82f6'],
                                            ['Conseil & Services B2B', '#14b8a6'],
                                            ['Industrie & Fabrication', '#78716c'],
                                            ['Finance & Assurance', '#22c55e'],
                                            ['Autres / Non classé', '#94a3b8'],
                                        ].map(([label, color]) => (
                                            <div key={label} className="flex items-center gap-1.5">
                                                <span className="inline-block w-2.5 h-2.5 rounded-full shrink-0" style={{ background: color }} />
                                                <span className="text-muted-foreground truncate">{label}</span>
                                            </div>
                                        ))}
                                    </div>
                                </div>

                                {/* Prix de cession */}
                                <div className="rounded-lg border p-4 space-y-2">
                                    <div className="flex items-center gap-2">
                                        <div className="rounded bg-green-100 p-1.5">
                                            <TrendingDown className="h-4 w-4 text-green-600" />
                                        </div>
                                        <p className="font-semibold text-sm">Prix de cession déclarés</p>
                                        <Badge variant="outline" className="text-xs">BODACC — ~75% couverture</Badge>
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        Le prix de cession est extrait du champ <code className="bg-muted rounded px-1">origineFonds</code> de chaque annonce BODACC
                                        (format : "80 000,00 euros"). Environ 75% des cessions publient ce prix.
                                        Il est stocké dans la colonne <code className="bg-muted rounded px-1">prix_cession</code> de <code className="bg-muted rounded px-1">bodacc_scan</code>.
                                    </p>
                                    <ul className="text-xs text-muted-foreground space-y-0.5 mt-1">
                                        <li className="flex items-center gap-1"><CheckCircle2 className="h-3 w-3 text-green-500 shrink-0" /> Filtrable dans la liste Entreprises (prix min / prix max)</li>
                                        <li className="flex items-center gap-1"><CheckCircle2 className="h-3 w-3 text-green-500 shrink-0" /> Volume total déclaré visible dans la page Synthèse Marché</li>
                                        <li className="flex items-center gap-1"><CheckCircle2 className="h-3 w-3 text-green-500 shrink-0" /> Top 10 acquéreurs par volume déclaré dans la page Synthèse</li>
                                        <li className="flex items-center gap-1"><CheckCircle2 className="h-3 w-3 text-green-500 shrink-0" /> Répartition par tranche (&lt;100k, 100k–500k, 500k–2M, &gt;2M)</li>
                                    </ul>
                                </div>

                                {/* Acheteurs & vendeurs — Module Vendeur */}
                                <div className="rounded-lg border border-dashed p-4 space-y-2">
                                    <div className="flex items-center gap-2">
                                        <div className="rounded bg-blue-100 p-1.5">
                                            <Users className="h-4 w-4 text-blue-600" />
                                        </div>
                                        <p className="font-semibold text-sm">Acheteurs actifs & Vendeurs potentiels</p>
                                        <Badge variant="outline" className="text-xs">→ Module Vendeur</Badge>
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        Ces analyses ont été migrées dans le{' '}
                                        <a href="/module-vendeur" className="text-primary underline underline-offset-2">Module Vendeur</a> (avr 2026)
                                        avec des fonctionnalités étendues : fiches détail acquéreur (historique acquisitions, département principal),
                                        liste vendeurs potentiels filtrée par famille/département/âge dirigeant/nb signaux,
                                        et signaux pré-cession classifiés (direction, capital, siège, activité).
                                    </p>
                                </div>

                                {/* Âge à la cession */}
                                <div className="rounded-lg border p-4 space-y-2">
                                    <div className="flex items-center gap-2">
                                        <div className="rounded bg-teal-100 p-1.5">
                                            <RefreshCw className="h-4 w-4 text-teal-600" />
                                        </div>
                                        <p className="font-semibold text-sm">Âge de l'entreprise à la cession</p>
                                        <Badge variant="outline" className="text-xs">SIRENE — 100% couverture</Badge>
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        Calcul de la durée entre <code className="bg-muted rounded px-1">dateCreationUniteLegale</code> (SIRENE)
                                        et <code className="bg-muted rounded px-1">date_publication</code> BODACC.
                                        Histogramme par tranches de 5 ans — 100% de couverture sur les 90 000+ cessions.
                                    </p>
                                    <div className="flex items-start gap-1.5 rounded bg-blue-50 border border-blue-200 px-2 py-1.5 mt-1">
                                        <AlertCircle className="h-3.5 w-3.5 text-blue-600 mt-0.5 shrink-0" />
                                        <p className="text-xs text-blue-800">
                                            <strong>Insight clé :</strong> la tranche 0–4 ans concentre la majorité des cessions —
                                            beaucoup d'entreprises sont créées spécifiquement pour être revendues rapidement
                                            (holding acquisition, transformation juridique, passage de main familial).
                                        </p>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Comparaison annuelle */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <GitBranch className="h-5 w-5 text-primary" />
                                    Comparaison annuelle — Références de marché
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <p className="text-sm text-muted-foreground">
                                    La page <a href="/module-cessions/comparaison" className="text-primary underline underline-offset-2">Comparaison</a> croise
                                    les données BODACC avec des références de marché externes pour contextualiser les volumes détectés.
                                </p>
                                <div className="grid gap-3 md:grid-cols-2">
                                    <div className="rounded-lg border bg-muted/50 p-3 space-y-2">
                                        <p className="text-xs font-semibold">Références de marché intégrées</p>
                                        <ul className="text-xs text-muted-foreground space-y-1">
                                            <li className="flex items-center gap-1"><CheckCircle2 className="h-3 w-3 text-green-500 shrink-0" /><strong>Altares</strong> — baromètre annuel des transmissions d'entreprises</li>
                                            <li className="flex items-center gap-1"><CheckCircle2 className="h-3 w-3 text-green-500 shrink-0" /><strong>METI</strong> — données ministérielles sur les cessions PME</li>
                                            <li className="flex items-center gap-1"><CheckCircle2 className="h-3 w-3 text-green-500 shrink-0" /><strong>Bpifrance</strong> — étude transmission/reprise annuelle</li>
                                        </ul>
                                        <p className="text-xs text-muted-foreground italic border-t pt-2">
                                            Ces chiffres sont saisis manuellement — ils représentent l'estimation du marché total,
                                            permettant de calculer le taux de couverture BODACC (~10-15%).
                                        </p>
                                    </div>
                                    <div className="rounded-lg border bg-muted/50 p-3 space-y-2">
                                        <p className="text-xs font-semibold">Mode Comparaison N vs N-1</p>
                                        <p className="text-xs text-muted-foreground">
                                            Activez le mode compare pour charger en parallèle les données de l'année précédente :
                                            KPIs côte à côte, courbe mensuelle N vs N-1, et tableau sectoriel comparatif.
                                            Les données comparatives sont chargées en <strong>lazy props Inertia</strong> — uniquement
                                            quand le mode est activé (<code className="bg-muted rounded px-1 font-mono">only: ['kpis', 'mensuel_compare', 'secteurs_compare']</code>).
                                        </p>
                                    </div>
                                </div>
                                <div className="rounded-lg border bg-muted/50 p-3 space-y-2">
                                    <p className="text-xs font-semibold">Réconciliation des données</p>
                                    <p className="text-xs text-muted-foreground">
                                        La section réconciliation compare en temps réel les comptages BODACC selon différents filtres
                                        (type d'acte, département, famille NAF). Elle se met à jour avec un debounce de 300ms via
                                        <code className="bg-muted rounded px-1 mx-1 font-mono">only: ['stats']</code> sans remount du composant.
                                    </p>
                                </div>
                            </CardContent>
                        </Card>

                        {/* FAQ */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <BookOpen className="h-5 w-5 text-primary" />
                                    Questions fréquentes
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <Accordion type="single" collapsible className="w-full">
                                    <AccordionItem value="q1">
                                        <AccordionTrigger className="text-sm">
                                            Quelle est la différence avec le module Reprise ?
                                        </AccordionTrigger>
                                        <AccordionContent className="text-sm text-muted-foreground">
                                            Le module Reprise scanne les <strong>procédures collectives</strong> (liquidation,
                                            redressement, sauvegarde) via des mots-clés BODACC. Ce module scanne les
                                            <strong> actes commerciaux volontaires</strong> (cessions, modifications de structure,
                                            radiations) qui signalent une entreprise en transition — potentiellement acquérable
                                            avant une procédure.
                                        </AccordionContent>
                                    </AccordionItem>
                                    <AccordionItem value="q2">
                                        <AccordionTrigger className="text-sm">
                                            Le scan peut-il être relancé sans créer de doublons ?
                                        </AccordionTrigger>
                                        <AccordionContent className="text-sm text-muted-foreground">
                                            Oui. La clé unique <span className="font-mono text-xs bg-muted rounded px-1">(siren, type_annonce, date_publication)</span> sur
                                            la table <span className="font-mono text-xs bg-muted rounded px-1">bodacc_scan_2025</span> garantit
                                            l'idempotence. Le système utilise <code>updateOrCreate</code> — relancer ne crée jamais de doublon.
                                        </AccordionContent>
                                    </AccordionItem>
                                    <AccordionItem value="q3">
                                        <AccordionTrigger className="text-sm">
                                            Que se passe-t-il si le scan est interrompu ?
                                        </AccordionTrigger>
                                        <AccordionContent className="text-sm text-muted-foreground">
                                            Chaque page traitée est sauvegardée dans <span className="font-mono text-xs bg-muted rounded px-1">bodacc_scan_jobs.last_page_processed</span>.
                                            Relancer la commande reprend automatiquement depuis la page suivante. Aucune donnée n'est
                                            perdue et aucune page n'est retraitée inutilement.
                                        </AccordionContent>
                                    </AccordionItem>
                                    <AccordionItem value="q4">
                                        <AccordionTrigger className="text-sm">
                                            Comment fonctionne l'enrichissement SIRENE ?
                                        </AccordionTrigger>
                                        <AccordionContent className="text-sm text-muted-foreground">
                                            Pour chaque SIREN unique détecté, l'API INSEE est appelée une seule fois
                                            (vérification via <span className="font-mono text-xs bg-muted rounded px-1">enriched_at IS NOT NULL</span>).
                                            Le résultat enrichit code NAF, tranche effectif, forme juridique et date de création.
                                            Le JSON brut de l'API est conservé dans <span className="font-mono text-xs bg-muted rounded px-1">sirene_raw</span>.
                                            Rate limit respecté : 500ms entre chaque appel.
                                        </AccordionContent>
                                    </AccordionItem>
                                    <AccordionItem value="q4b">
                                        <AccordionTrigger className="text-sm">
                                            Comment fonctionne l&apos;enrichissement INPI ?
                                        </AccordionTrigger>
                                        <AccordionContent className="text-sm text-muted-foreground space-y-2">
                                            <p>
                                                La commande <span className="font-mono text-xs bg-muted rounded px-1">bodacc:enrich-inpi</span> appelle
                                                l&apos;API INPI RNE pour chaque cession de fonds avec un SIREN valide.
                                                Elle est <strong>idempotente</strong> : les entrées déjà enrichies
                                                (<span className="font-mono text-xs bg-muted rounded px-1">inpi_enriched_at IS NOT NULL</span>) sont ignorées
                                                sauf avec <span className="font-mono text-xs bg-muted rounded px-1">--force</span>.
                                            </p>
                                            <p><strong>Ce qui est extrait :</strong></p>
                                            <ul className="list-disc pl-4 space-y-0.5">
                                                <li>Capital social (en €)</li>
                                                <li>Nom et fonction du dirigeant principal</li>
                                                <li>Forme juridique précise (libellé INPI)</li>
                                                <li>Nombre d&apos;établissements et de représentants</li>
                                                <li>Indicateur de disponibilité des bilans PDF</li>
                                            </ul>
                                            <p>
                                                <strong>Quota :</strong> 10 000 appels/jour. Utilisez <span className="font-mono text-xs bg-muted rounded px-1">--limit</span> et{' '}
                                                <span className="font-mono text-xs bg-muted rounded px-1">--offset</span> pour fractionner sur plusieurs jours
                                                ou paralléliser dans plusieurs terminaux.
                                            </p>
                                        </AccordionContent>
                                    </AccordionItem>
                                    <AccordionItem value="q4c">
                                        <AccordionTrigger className="text-sm">
                                            À quoi sert{' '}
                                            <code className="font-mono text-xs bg-muted rounded px-1">inpi_has_bilans_pdf</code>{' '}
                                            ? Peut-on lire les bilans ?
                                        </AccordionTrigger>
                                        <AccordionContent className="text-sm text-muted-foreground space-y-2">
                                            <p>
                                                <strong>Non</strong> — ce flag indique uniquement que des bilans PDF ont été
                                                déposés au greffe, pas leur contenu. Via l&apos;API INPI, on récupère seulement
                                                des <strong>métadonnées</strong> (id, date de dépôt, type de bilan, confidentialité) —
                                                pas les fichiers eux-mêmes.
                                            </p>
                                            <p>
                                                <strong>Ce que ça apporte concrètement :</strong> un signal de sérieux et de
                                                transparence. Une entreprise qui dépose régulièrement ses comptes est plus
                                                fiable. Utile pour le scoring M&A — pas pour extraire un CA.
                                            </p>
                                            <p><strong>Pourquoi ne pas parser les PDFs :</strong></p>
                                            <ul className="list-disc pl-4 space-y-1">
                                                <li>40 000 PDFs = dizaines de Go de stockage</li>
                                                <li>La mise en page varie selon le greffe, le logiciel et l&apos;année — parsing très complexe</li>
                                                <li>La version JSON structurée (bilans saisis) est inaccessible avec notre niveau d&apos;accès INPI</li>
                                            </ul>
                                            <p className="text-xs italic border-t pt-2">
                                                Sur le top 50-100 opportunités (score ≥ 85), un analyste peut télécharger
                                                manuellement le PDF via l&apos;INPI et saisir le CA dans la plateforme.
                                                <strong className="not-italic text-foreground"> inpi_has_bilans_pdf = signal de scoring, pas source de données financières.</strong>
                                            </p>
                                        </AccordionContent>
                                    </AccordionItem>
                                    <AccordionItem value="q5">
                                        <AccordionTrigger className="text-sm">
                                            Combien de temps prend un scan complet de 2025 ?
                                        </AccordionTrigger>
                                        <AccordionContent className="text-sm text-muted-foreground">
                                            Cela dépend du volume d'annonces. Avec le rate limit de 500ms entre pages
                                            et 100 annonces/page, un scan de 10 000 annonces prend ~15 minutes.
                                            L'enrichissement SIRENE ajoute 500ms par SIREN unique. Pour 5 000 SIREN,
                                            comptez ~45 minutes supplémentaires. La commande peut être interrompue
                                            et relancée sans perte.
                                        </AccordionContent>
                                    </AccordionItem>
                                    <AccordionItem value="q6">
                                        <AccordionTrigger className="text-sm">
                                            Comment fonctionne le wizard d'import CSV ?
                                        </AccordionTrigger>
                                        <AccordionContent className="text-sm text-muted-foreground space-y-2">
                                            <p><strong>Étape 1 — Analyse :</strong> Le fichier est uploadé et analysé en mémoire.
                                            Le séparateur est auto-détecté. L'API retourne les stats (total / détectées / ignorées / doublons)
                                            et un aperçu de 10 lignes. <em>Rien n'est écrit en base.</em></p>
                                            <p><strong>Étape 2 — Confirmation :</strong> L'utilisateur vérifie le mapping de colonnes
                                            (modifiable), consulte l'aperçu, puis clique "Confirmer". Sans clic, aucun import ne se produit.</p>
                                            <p><strong>Étape 3 — Import background :</strong> Le fichier est renvoyé au serveur, stocké,
                                            et un Job Laravel est dispatché en arrière-plan. La barre de progression se met à jour
                                            toutes les 2 secondes. Le rapport final affiche importées / ignorées / erreurs,
                                            avec un bouton pour télécharger les erreurs en CSV.</p>
                                        </AccordionContent>
                                    </AccordionItem>
                                    <AccordionItem value="q7">
                                        <AccordionTrigger className="text-sm">
                                            Pourquoi certaines lignes sont-elles ignorées lors de l'import ?
                                        </AccordionTrigger>
                                        <AccordionContent className="text-sm text-muted-foreground">
                                            Une ligne est ignorée si l'une de ces conditions n'est pas remplie :
                                            <ul className="mt-2 space-y-1 list-disc pl-4">
                                                <li>Le <strong>SIREN</strong> n'est pas un nombre de 9 chiffres valide</li>
                                                <li>La <strong>date_changement</strong> est absente ou ne peut pas être parsée</li>
                                                <li>L'<strong>année</strong> du changement n'est pas 2025</li>
                                                <li>Le <strong>type_changement</strong> ne correspond à aucun signal :
                                                    changement_gerant, nomination_dirigeant, changement_associe,
                                                    modification_capital, dissolution, mise_en_liquidation</li>
                                            </ul>
                                        </AccordionContent>
                                    </AccordionItem>
                                    <AccordionItem value="q8">
                                        <AccordionTrigger className="text-sm">
                                            Comment annuler un import (rollback) ?
                                        </AccordionTrigger>
                                        <AccordionContent className="text-sm text-muted-foreground">
                                            Après un import terminé (<span className="font-mono text-xs bg-muted rounded px-1">status = done</span>),
                                            le bouton <strong>Rollback</strong> dans le rapport ou dans l'historique supprime toutes les lignes
                                            de <span className="font-mono text-xs bg-muted rounded px-1">rcs_changes_2025</span> ayant
                                            cet <span className="font-mono text-xs bg-muted rounded px-1">import_batch_id</span>.
                                            Le statut de l'import passe à <span className="font-mono text-xs bg-muted rounded px-1">rolled_back</span>.
                                            L'opération est atomique (transaction SQL) — soit tout est supprimé, soit rien ne l'est.
                                        </AccordionContent>
                                    </AccordionItem>
                                    <AccordionItem value="q9">
                                        <AccordionTrigger className="text-sm">
                                            Un import crée-t-il des doublons si le même fichier est importé deux fois ?
                                        </AccordionTrigger>
                                        <AccordionContent className="text-sm text-muted-foreground">
                                            Non. La clé unique <span className="font-mono text-xs bg-muted rounded px-1">(siren, date_changement, type_changement)</span> sur
                                            <span className="font-mono text-xs bg-muted rounded px-1"> rcs_changes_2025</span> garantit l'idempotence.
                                            Le job utilise <code>updateOrCreate</code> — réimporter le même fichier met à jour les lignes
                                            existantes sans créer de doublons. L'étape d'analyse affiche le compteur de doublons
                                            avant confirmation.
                                        </AccordionContent>
                                    </AccordionItem>
                                    <AccordionItem value="q10">
                                        <AccordionTrigger className="text-sm">
                                            Comment sont identifiés les acheteurs dans le BODACC ?
                                        </AccordionTrigger>
                                        <AccordionContent className="text-sm text-muted-foreground space-y-2">
                                            <p>
                                                Chaque annonce <span className="font-mono text-xs bg-muted rounded px-1">cession_fonds</span> contient
                                                deux champs JSON dans <span className="font-mono text-xs bg-muted rounded px-1">bodacc_raw.fields</span> :
                                            </p>
                                            <ul className="list-disc pl-4 space-y-1">
                                                <li><span className="font-mono text-xs bg-muted rounded px-1">listepersonnes</span> — l'<strong>acheteur</strong> (nouveau propriétaire) : dénomination, SIREN, forme juridique</li>
                                                <li><span className="font-mono text-xs bg-muted rounded px-1">listeprecedentproprietaire</span> — le <strong>vendeur</strong> (ancien propriétaire) : dénomination, SIREN</li>
                                            </ul>
                                            <p>
                                                Ces champs sont des <strong>JSON stringifiés imbriqués</strong> — il faut un double
                                                <code className="font-mono text-xs bg-muted rounded px-1">json_decode</code> pour les exploiter.
                                                La couverture est de 100% sur les 90 000+ annonces.
                                                Le SIREN et la dénomination de l'acheteur sont également dénormalisés
                                                dans les colonnes <code className="font-mono text-xs bg-muted rounded px-1">siren_acheteur</code> et{' '}
                                                <code className="font-mono text-xs bg-muted rounded px-1">nom_acheteur</code> de{' '}
                                                <code className="font-mono text-xs bg-muted rounded px-1">bodacc_scan</code> pour des requêtes rapides (pas de JSON parsing).
                                            </p>
                                        </AccordionContent>
                                    </AccordionItem>
                                    <AccordionItem value="q11">
                                        <AccordionTrigger className="text-sm">
                                            Qu'est-ce qu'un "signal pré-cession" et comment est-il détecté ?
                                        </AccordionTrigger>
                                        <AccordionContent className="text-sm text-muted-foreground space-y-2">
                                            <p>
                                                Un signal pré-cession est une annonce BODACC de type <span className="font-mono text-xs bg-muted rounded px-1">modification</span>
                                                publiée dans les 12 mois précédant une <span className="font-mono text-xs bg-muted rounded px-1">cession_fonds</span> pour le même SIREN.
                                            </p>
                                            <p><strong>Trois types de signaux analysés :</strong></p>
                                            <ul className="list-disc pl-4 space-y-1">
                                                <li><strong>Changement de direction</strong> — descriptif contient "administrat" (nomination, départ de gérant)</li>
                                                <li><strong>Modification de capital</strong> — descriptif contient "capital" (réduction = signal fort de désengagement)</li>
                                                <li><strong>Transfert de siège</strong> — descriptif contient "siège" (préparation à la vente ou restructuration)</li>
                                            </ul>
                                            <p>
                                                La section <strong>"Vendeurs potentiels"</strong> va plus loin : elle liste les entreprises ayant
                                                au moins une modification récente (12 derniers mois) <em>sans</em> cession enregistrée depuis 2024 —
                                                ce sont des cibles de prospection proactive, avant publication de l'annonce officielle.
                                            </p>
                                        </AccordionContent>
                                    </AccordionItem>
                                </Accordion>
                            </CardContent>
                        </Card>

                        {/* BLOC 3 — Comment lire les données ? */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <HelpCircle className="h-5 w-5 text-primary" />
                                    Comment lire les données ?
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <Accordion type="single" collapsible className="w-full">
                                    <AccordionItem value="lire-q1">
                                        <AccordionTrigger className="text-sm">
                                            Que représente le nombre total de cessions affiché ?
                                        </AccordionTrigger>
                                        <AccordionContent className="text-sm text-muted-foreground">
                                            C&rsquo;est le nombre d&rsquo;annonces de cession de fonds publiées
                                            au BODACC (hors rectificatifs et annulations). Chaque annonce
                                            correspond à une entreprise qui a officiellement vendu son fonds
                                            de commerce.
                                        </AccordionContent>
                                    </AccordionItem>
                                    <AccordionItem value="lire-q2">
                                        <AccordionTrigger className="text-sm">
                                            Pourquoi beaucoup d&rsquo;entreprises apparaissent &ldquo;Non classé&rdquo; dans les secteurs ?
                                        </AccordionTrigger>
                                        <AccordionContent className="text-sm text-muted-foreground space-y-2">
                                            <p>Le taux d&rsquo;enrichissement SIRENE dépend du périmètre mesuré :</p>
                                            <ul className="list-disc pl-4 space-y-1">
                                                <li><strong>99.8%</strong> sur la base totale (toutes les annonces BODACC indexées)</li>
                                                <li><strong>~60%</strong> sur les cessions de fonds uniquement — car une part importante de ces annonces est publiée sans SIREN par les notaires (non obligatoire légalement)</li>
                                            </ul>
                                            <p>
                                                Le &ldquo;Non classé&rdquo; dans les secteurs vient surtout de ces annonces sans SIREN,
                                                pour lesquelles il est impossible de récupérer le code NAF via SIRENE.
                                                Voir la question suivante pour les causes détaillées.
                                            </p>
                                        </AccordionContent>
                                    </AccordionItem>
                                    <AccordionItem value="lire-q2b">
                                        <AccordionTrigger className="text-sm">
                                            Pourquoi 40% des cessions n&rsquo;ont pas de secteur identifié ?
                                        </AccordionTrigger>
                                        <AccordionContent className="text-sm text-muted-foreground space-y-2">
                                            <p>Trois causes se combinent :</p>
                                            <ol className="list-decimal pl-4 space-y-2">
                                                <li>
                                                    <strong>Le BODACC ne contient pas toujours le SIREN.</strong> Les notaires
                                                    ne sont pas légalement obligés de le mentionner. Sans SIREN, impossible
                                                    de croiser avec SIRENE pour obtenir le code NAF (secteur d&rsquo;activité).
                                                </li>
                                                <li>
                                                    <strong>L&rsquo;entreprise est déjà radiée au moment de la publication.</strong> La
                                                    cession a eu lieu, mais l&rsquo;entreprise n&rsquo;existe plus dans le registre
                                                    actif — pas de NAF récupérable.
                                                </li>
                                                <li>
                                                    <strong>Des codes NAF trop génériques.</strong> Certains codes (ex&nbsp;:
                                                    9609Z &ldquo;Autres services&rdquo;, 7490Z &ldquo;Activités spécialisées
                                                    diverses&rdquo;) ne correspondent à aucun secteur précis dans notre
                                                    classification.
                                                </li>
                                            </ol>
                                            <p className="text-xs border-t pt-2 text-muted-foreground/80 italic">
                                                Ce n&rsquo;est pas un bug — c&rsquo;est une limite structurelle de la source BODACC.
                                                Descendre sous 20% de non-classé est l&rsquo;objectif réaliste à terme,
                                                notamment via la recherche par dénomination quand le SIREN est absent.
                                            </p>
                                        </AccordionContent>
                                    </AccordionItem>
                                    <AccordionItem value="lire-q3">
                                        <AccordionTrigger className="text-sm">
                                            Pourquoi les données de novembre-décembre semblent plus faibles ?
                                        </AccordionTrigger>
                                        <AccordionContent className="text-sm text-muted-foreground space-y-2">
                                            <p>
                                                C&rsquo;est un <strong>artefact de publication</strong>, pas une réalité du marché.
                                                Le BODACC publie les actes avec un délai légal de 2 à 4 semaines. Concrètement :
                                            </p>
                                            <ul className="list-disc pl-4 space-y-1">
                                                <li>Les cessions signées en <strong>novembre</strong> apparaissent en décembre/janvier</li>
                                                <li>Les cessions de <strong>décembre</strong> apparaîtront en janvier/février de l&rsquo;année suivante</li>
                                            </ul>
                                            <p>
                                                Les données de décembre sont donc <strong>structurellement incomplètes</strong> —
                                                elles ne reflètent que les actes signés très tôt dans le mois.
                                                Une chute de -90% en décembre est normale et attendue, pas un problème technique.
                                            </p>
                                        </AccordionContent>
                                    </AccordionItem>
                                    <AccordionItem value="lire-q4">
                                        <AccordionTrigger className="text-sm">
                                            Est-ce que cette plateforme couvre tout le marché des cessions ?
                                        </AccordionTrigger>
                                        <AccordionContent className="text-sm text-muted-foreground">
                                            Non — et c&rsquo;est important de le savoir. Le BODACC ne couvre
                                            que les cessions publiées officiellement, soit environ{' '}
                                            <strong>10 à 15% du marché total</strong>. 70 à 80% des
                                            transactions TPE/PME se font &ldquo;off-market&rdquo; via des
                                            réseaux d&rsquo;intermédiaires (experts-comptables, notaires,
                                            agents). La plateforme enrichit progressivement sa couverture
                                            avec d&rsquo;autres signaux (RCS DataInfogreffe, etc.).
                                        </AccordionContent>
                                    </AccordionItem>
                                    <AccordionItem value="lire-q5">
                                        <AccordionTrigger className="text-sm">
                                            Que signifie le score M&amp;A ?
                                        </AccordionTrigger>
                                        <AccordionContent className="text-sm text-muted-foreground">
                                            Un score de 0 à 100 calculé automatiquement combinant
                                            plusieurs signaux : ancienneté de l&rsquo;entreprise, âge du
                                            dirigeant, secteur d&rsquo;activité, santé financière estimée
                                            et correspondance avec les critères acheteurs. Un score{' '}
                                            <strong>≥ 75</strong> indique une opportunité prioritaire
                                            à investiguer.
                                        </AccordionContent>
                                    </AccordionItem>
                                </Accordion>
                            </CardContent>
                        </Card>

                        {/* BLOC 4 — Limites et transparence */}
                        <Card className="border-yellow-200">
                            <CardHeader className="bg-yellow-50/50 rounded-t-lg">
                                <CardTitle className="flex items-center gap-2 text-yellow-900">
                                    <AlertTriangle className="h-5 w-5 text-yellow-600" />
                                    Ce que cette plateforme ne fait pas (encore)
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="bg-yellow-50/30 pt-4 space-y-2">
                                {[
                                    "Elle ne remplace pas une analyse de terrain. Les données sont des signaux, pas des certitudes. Chaque opportunité doit être vérifiée directement.",
                                    "Elle ne couvre pas les cessions off-market (réseaux professionnels, mandats confidentiels).",
                                    "Les données financières (CA, résultat) ne sont pas encore disponibles automatiquement pour toutes les entreprises.",
                                    "Les données BODACC ont un délai de publication de 2 à 4 semaines.",
                                ].map((item, i) => (
                                    <div key={i} className="flex items-start gap-2 text-sm text-yellow-900">
                                        <ArrowRight className="h-4 w-4 text-yellow-600 shrink-0 mt-0.5" />
                                        <span>{item}</span>
                                    </div>
                                ))}
                            </CardContent>
                        </Card>

                        {/* BLOC 5 — Stats dynamiques (footer) */}
                        {guideStats && (
                            <div className="rounded-lg border bg-muted/30 p-4">
                                <div className="flex items-center gap-2 mb-3">
                                    <RefreshCw className="h-4 w-4 text-muted-foreground" />
                                    <span className="text-sm font-medium text-muted-foreground">
                                        État de la base de données
                                    </span>
                                </div>
                                <div className="grid gap-4 sm:grid-cols-4 text-sm">
                                    <div>
                                        <p className="text-xs text-muted-foreground mb-1">
                                            Dernière synchronisation BODACC
                                        </p>
                                        <p className="font-medium">
                                            {guideStats.derniere_synchro
                                                ? new Date(guideStats.derniere_synchro + 'T00:00:00')
                                                      .toLocaleDateString('fr-FR', {
                                                          day: '2-digit',
                                                          month: 'long',
                                                          year: 'numeric',
                                                      })
                                                : '—'}
                                        </p>
                                    </div>
                                    <div>
                                        <p className="text-xs text-muted-foreground mb-1">
                                            Enrichissement SIRENE
                                        </p>
                                        <p className="font-medium">{guideStats.enriched_sirene_pct}%</p>
                                    </div>
                                    <div>
                                        <p className="text-xs text-muted-foreground mb-1">
                                            Enrichissement INPI
                                        </p>
                                        <p className="font-medium text-purple-700">
                                            {guideStats.enriched_inpi_pct ?? 0}%
                                            <span className="text-xs font-normal text-muted-foreground ml-1">
                                                ({(guideStats.enriched_inpi ?? 0).toLocaleString('fr-FR')})
                                            </span>
                                        </p>
                                    </div>
                                    <div>
                                        <p className="text-xs text-muted-foreground mb-1">
                                            Cessions 2025 détectées
                                        </p>
                                        <p className="font-medium">
                                            {guideStats.nb_cessions_2025.toLocaleString('fr-FR')}
                                        </p>
                                    </div>
                                </div>
                            </div>
                        )}

                    </div>
                )}

                {/* ============================================================ */}
                {/* ONGLET 2 — RÉFÉRENCE TECHNIQUE                                */}
                {/* ============================================================ */}
                {activeTab === 'technique' && (
                    <div className="space-y-6">

                        {/* Commandes Artisan */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Terminal className="h-5 w-5 text-primary" />
                                    Commandes Artisan
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                {[
                                    {
                                        cmd: 'php artisan bodacc:scan-year 2025 --dry-run',
                                        desc: 'Test sans écriture — lit les données BODACC et affiche les stats sans insérer en base.',
                                    },
                                    {
                                        cmd: 'php artisan bodacc:scan-year 2025 --type=bodacc_a',
                                        desc: 'Scan BODACC A uniquement (cessions/ventes de fonds). Idéal pour cibler les cessions.',
                                    },
                                    {
                                        cmd: 'php artisan bodacc:scan-year 2025 --type=bodacc_b_modif',
                                        desc: 'Scan BODACC B modifications (changements de dirigeants, capital, associés).',
                                    },
                                    {
                                        cmd: 'php artisan bodacc:scan-year 2025 --type=bodacc_b_rad',
                                        desc: 'Scan BODACC B radiations (dissolutions, radiations du RCS).',
                                    },
                                    {
                                        cmd: 'php artisan bodacc:scan-year 2025',
                                        desc: 'Scan complet (tous types). Reprend automatiquement depuis le dernier checkpoint si interrompu.',
                                    },
                                    {
                                        cmd: 'php artisan bodacc:scan-year 2025 --batch-size=50',
                                        desc: 'Taille de page API personnalisée (défaut 100, max 100). Utile pour les connexions instables.',
                                    },
                                    {
                                        cmd: 'php artisan bodacc:enrich-inpi --year=2025',
                                        desc: 'Enrichit les cessions de fonds (type_annonce = cession_fonds) avec les données INPI RNE : capital social, dirigeant, forme juridique, nb établissements, bilans PDF. Idempotent via inpi_enriched_at.',
                                    },
                                    {
                                        cmd: 'php artisan bodacc:enrich-inpi --year=2025 --limit=500',
                                        desc: 'Limite le nombre d\'entrées traitées par lancement (utile pour respecter le quota 10 000/jour).',
                                    },
                                    {
                                        cmd: 'php artisan bodacc:enrich-inpi --year=2025 --offset=500 --limit=500',
                                        desc: 'Reprise depuis l\'entrée 500 — permet de paralléliser ou de continuer après une interruption.',
                                    },
                                    {
                                        cmd: 'php artisan bodacc:enrich-inpi --year=2025 --force',
                                        desc: 'Force le ré-enrichissement même des entrées déjà traitées (ignore inpi_enriched_at).',
                                    },
                                    {
                                        cmd: 'php artisan bodacc:enrich-inpi --year=2025 --dry-run',
                                        desc: 'Test sans écriture — simule l\'enrichissement et affiche les stats sans modifier la base.',
                                    },
                                    {
                                        cmd: 'php artisan cessions:classify',
                                        desc: 'Classifie les cessions de la table bodacc_scan par famille NAF (à partir du code NAF SIRENE). À relancer après chaque enrichissement SIRENE massif pour mettre à jour les familles.',
                                    },
                                ].map(({ cmd, desc }) => (
                                    <div key={cmd} className="rounded-lg border bg-muted/40 p-3">
                                        <code className="text-xs font-mono block mb-1 text-primary">{cmd}</code>
                                        <p className="text-xs text-muted-foreground">{desc}</p>
                                    </div>
                                ))}
                                <div className="rounded-lg border border-amber-200 bg-amber-50 p-3 flex items-start gap-2">
                                    <AlertCircle className="h-4 w-4 text-amber-600 mt-0.5 shrink-0" />
                                    <p className="text-xs text-amber-800">
                                        Toutes ces commandes doivent être lancées via Docker :
                                        <code className="block mt-1 bg-amber-100 rounded px-2 py-1 font-mono">
                                            docker-compose exec app php artisan bodacc:scan-year 2025
                                        </code>
                                    </p>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Tables de base de données */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Database className="h-5 w-5 text-primary" />
                                    Tables en base de données
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                {[
                                    {
                                        table: 'bodacc_scan_2025',
                                        desc: 'Table principale des annonces BODACC scannées. Chaque ligne = une annonce unique (siren × type × date).',
                                        cols: [
                                            'siren (char 9) — SIREN de l\'entreprise',
                                            'type_annonce — cession_fonds | modification | radiation',
                                            'sous_type — typeavis brut de l\'API BODACC',
                                            'date_publication — date de parution',
                                            'tribunal — greffe ou tribunal compétent',
                                            'bodacc_raw (json) — payload brut de l\'API',
                                            'sirene_raw (json) — réponse brute INSEE',
                                            'enriched_at — date d\'enrichissement SIRENE',
                                            'capital_social — capital (INPI RNE)',
                                            'nom_dirigeant / fonction_dirigeant (INPI)',
                                            'forme_juridique_inpi — libellé précis INPI',
                                            'nb_etablissements / nb_representants (INPI)',
                                            'inpi_has_bilans_pdf — bilans PDF dispo (0/1)',
                                            'inpi_raw (json) — réponse brute INPI',
                                            'inpi_enriched_at — date enrichissement INPI',
                                        ],
                                    },
                                    {
                                        table: 'rcs_changes_2025',
                                        desc: 'Changements de dirigeants importés depuis les exports CSV DataInfogreffe.',
                                        cols: [
                                            'siren (char 9)',
                                            'type_changement — nature du changement',
                                            'ancien_dirigeant / nouveau_dirigeant',
                                            'date_changement, date_depot_greffe',
                                            'greffe — greffe d\'enregistrement',
                                            'raw_data (json) — ligne CSV brute',
                                            'import_batch_id (FK → csv_imports)',
                                        ],
                                    },
                                    {
                                        table: 'bodacc_scan_jobs',
                                        desc: 'État des jobs de scan par année et type. Permet la reprise sur interruption.',
                                        cols: [
                                            'scan_year — année scannée',
                                            'type_annonce — bodacc_a | bodacc_b_modif | bodacc_b_rad',
                                            'status — pending | running | done | failed',
                                            'last_page_processed — checkpoint de reprise',
                                            'total_pages / total_records_found',
                                            'started_at / completed_at / error_message',
                                        ],
                                    },
                                    {
                                        table: 'csv_imports',
                                        desc: 'Traçabilité des imports CSV DataInfogreffe. Un enregistrement par fichier importé.',
                                        cols: [
                                            'filename, source',
                                            'status — pending | processing | done | failed | rolled_back',
                                            'total_rows — lignes signal détectées',
                                            'processed_rows — lignes importées avec succès',
                                            'skipped_rows — lignes ignorées (hors périmètre)',
                                            'error_rows — lignes en erreur',
                                            'error_details (json) — détail des erreurs',
                                            'imported_at — timestamp de fin d\'import',
                                        ],
                                    },
                                ].map(({ table, desc, cols }) => (
                                    <div key={table} className="rounded-lg border p-4">
                                        <div className="flex items-center gap-2 mb-1">
                                            <code className="text-sm font-mono font-semibold text-primary">{table}</code>
                                        </div>
                                        <p className="text-xs text-muted-foreground mb-2">{desc}</p>
                                        <ul className="text-xs text-muted-foreground grid md:grid-cols-2 gap-x-4 gap-y-0.5">
                                            {cols.map(c => (
                                                <li key={c} className="flex items-start gap-1">
                                                    <ArrowRight className="h-3 w-3 mt-0.5 shrink-0 text-muted-foreground/50" />
                                                    <span className="font-mono">{c}</span>
                                                </li>
                                            ))}
                                        </ul>
                                    </div>
                                ))}
                            </CardContent>
                        </Card>

                        {/* Architecture */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Layers className="h-5 w-5 text-primary" />
                                    Architecture des services
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                {[
                                    {
                                        file: 'app/Services/BodaccScanService.php',
                                        role: 'Service principal',
                                        methods: ['scanYear(year, type, dryRun)', 'fetchBodaccPage(type, page, dateMin, dateMax)', 'parseAnnonce(raw)', 'upsertAnnonce(parsed)', 'enrichWithSirene(siren)', 'saveCheckpoint / resumeFrom'],
                                        note: 'Compose BodaccConnector + InseeService + InseeConnector. Ne modifie aucun service existant.',
                                    },
                                    {
                                        file: 'app/Http/Integrations/Bodacc/GetBodaccScanPage.php',
                                        role: 'Requête Saloon',
                                        methods: ['resolveEndpoint() → /records/1.0/search/', 'defaultQuery() → dataset, q, rows, start, refine.familleavis'],
                                        note: 'Distincte de GetBodaccAnnouncements pour supporter le filtre par familleavis sans modifier le connecteur existant.',
                                    },
                                    {
                                        file: 'app/Console/Commands/BodaccScanYearCommand.php',
                                        role: 'Commande Artisan',
                                        methods: ['bodacc:scan-year {year}', '--type=all|bodacc_a|bodacc_b_modif|bodacc_b_rad', '--dry-run, --resume, --batch-size'],
                                        note: 'Nommée bodacc:scan-year pour éviter le conflit avec la commande bodacc:scan existante.',
                                    },
                                    {
                                        file: 'app/Http/Controllers/ModuleCessions/StatsController.php',
                                        role: 'Controller API',
                                        methods: ['vueEnsemble() → KPIs cross-module Reprise + Cessions + intersection (cache 10 min)', 'index() → KPIs globaux', 'monthly() → 12 mois × 3 séries (1 requête DB)', 'scanJobs() → état des jobs 2025'],
                                        note: 'Une seule requête GROUP BY pour les données mensuelles. vueEnsemble() agrège Module Reprise + Module Cessions + signaux récents en un seul appel.',
                                    },
                                    {
                                        file: 'app/Console/Commands/EnrichInpiCommand.php',
                                        role: 'Commande Artisan',
                                        methods: ['bodacc:enrich-inpi {--year=2025}', '--limit, --offset, --force, --dry-run'],
                                        note: 'Appelle l\'API INPI RNE par SIREN. Idempotent via inpi_enriched_at. Respecte le quota 10 000/jour. JSON brut conservé dans inpi_raw.',
                                    },
                                    {
                                        file: 'app/Http/Controllers/ModuleCessions/CsvImportController.php',
                                        role: 'Controller Import CSV',
                                        methods: ['analyze(Request) → analyse streaming, 0 écriture DB', 'import(Request) → stocke fichier + dispatch Job', 'status(id) → polling progression', 'rollback(id) → supprime lignes + status rolled_back', 'history() → liste des imports'],
                                        note: 'Les méthodes buildMapping(), mapRow() et isSignalRow() sont static pour être réutilisées par le Job sans instancier le Controller.',
                                    },
                                    {
                                        file: 'app/Jobs/ProcessCsvImportJob.php',
                                        role: 'Job background',
                                        methods: ['handle() → 2 passes : comptage puis import', 'countSignalRows() → passe 1 streaming', 'processRows() → passe 2 upsert par lots de 100', 'flushBatch() → updateOrCreate + gestion erreurs'],
                                        note: 'timeout = 0 (pas de limite). Nettoyage automatique du fichier temporaire après traitement. Met à jour processed_rows toutes les 100 lignes.',
                                    },
                                    {
                                        file: 'app/Repository/CessionsRepository.php',
                                        role: 'Repository',
                                        methods: ['getSecteurs(filters)', 'getMensuel(filters, codes)', 'getCarte(filters)', 'getNafCodes(filters, famille)', 'getAcquereurs(filters)', 'getAgeDistribution(filters)', 'getAgeDirigeants(filters)', 'getSignauxParSiren(siren, date)', 'getTopAcquereursByVolume(year, top)', 'buildFilteredQuery(filters) → [bodaccQuery, rcsQuery]', 'attachOpportunityData(rows)'],
                                        note: 'Toutes les requêtes complexes Module Cessions passent ici. getTopAcquereursByVolume() utilise les colonnes siren_acheteur/prix_cession — plus efficace que le JSON parsing. Agrégation en une passe (Pattern 6 PATTERNS.md).',
                                    },
                                    {
                                        file: 'app/Http/Controllers/ModuleCessions/AnalyseSectorielleController.php',
                                        role: 'Controller Inertia',
                                        methods: ['page(CessionAnalyseRequest) → Inertia::render (6 props synchrones)', 'extractFilters(request) → tableau normalisé des filtres'],
                                        note: 'Utilise ApiResponds. Les 6 props (secteurs, carte, mensuel, nafCodes, age, ageDirigeants) sont toutes synchrones. Les anciens panels acquereurs/signaux ont été migrés vers VendeurController.',
                                    },
                                ].map(({ file, role, methods, note }) => (
                                    <div key={file} className="rounded-lg border p-4">
                                        <div className="flex items-start justify-between gap-2 mb-2 flex-wrap">
                                            <code className="text-xs font-mono text-primary">{file}</code>
                                            <Badge variant="outline" className="text-xs shrink-0">{role}</Badge>
                                        </div>
                                        <ul className="text-xs text-muted-foreground mb-2 space-y-0.5">
                                            {methods.map(m => (
                                                <li key={m} className="flex items-center gap-1">
                                                    <ArrowRight className="h-3 w-3 shrink-0 text-muted-foreground/50" />
                                                    <code>{m}</code>
                                                </li>
                                            ))}
                                        </ul>
                                        <p className="text-xs text-muted-foreground italic border-t pt-2">{note}</p>
                                    </div>
                                ))}
                            </CardContent>
                        </Card>

                        {/* API Endpoints */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Server className="h-5 w-5 text-primary" />
                                    Endpoints API
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-2">
                                {[
                                    {
                                        method: 'GET',
                                        path: '/module-cessions',
                                        desc: 'Page Inertia du dashboard',
                                        color: 'green',
                                    },
                                    {
                                        method: 'GET',
                                        path: '/api/module-cessions/vue-ensemble',
                                        desc: 'KPIs cross-module : Module Reprise (scores, valorisations) + Module Cessions 2025 + intersection SIREN + signaux récents. Cache 10 min.',
                                        color: 'green',
                                    },
                                    {
                                        method: 'GET',
                                        path: '/api/module-cessions/stats',
                                        desc: 'KPIs globaux : total, cessions, modifs, radiations, RCS, enrichissement SIRENE & INPI',
                                        color: 'green',
                                    },
                                    {
                                        method: 'GET',
                                        path: '/api/module-cessions/stats/monthly',
                                        desc: 'Tableau 12 mois × 3 séries pour le graphique (mois toujours présents, 0 si vide)',
                                        color: 'green',
                                    },
                                    {
                                        method: 'GET',
                                        path: '/api/module-cessions/scan-jobs',
                                        desc: 'État des jobs de scan 2025 (progression, statut, checkpoint)',
                                        color: 'green',
                                    },
                                    {
                                        method: 'GET',
                                        path: '/module-cessions/entreprises',
                                        desc: 'Page Inertia Tableau Entreprises — filtres cession_type, prix_min/prix_max, badges SIR/RNE/PDF, colonne prix cession, partial reload only: [\'entreprises\']',
                                        color: 'blue',
                                    },
                                    {
                                        method: 'GET',
                                        path: '/module-cessions/cessions/{siren}',
                                        desc: 'Fiche individuelle cession — infos légales, dirigeant + âge, signaux pré-cession 24 mois, croisement Module Reprise, enrichissement inline SIRENE+INPI',
                                        color: 'blue',
                                    },
                                    {
                                        method: 'GET',
                                        path: '/module-cessions/comparaison',
                                        desc: 'Page Inertia Comparaison annuelle — lazy props kpis/mensuel_compare/secteurs_compare, réconciliation débounce 300ms',
                                        color: 'blue',
                                    },
                                    {
                                        method: 'GET',
                                        path: '/module-cessions/synthese',
                                        desc: 'Page Inertia Synthèse Marché — props stats (KPIs + volume réel + tranches prix), carte, acquereurs (top 10 par volume), year. Changement d\'année via only: [\'stats\', \'carte\', \'acquereurs\', \'year\']',
                                        color: 'blue',
                                    },
                                    {
                                        method: 'GET',
                                        path: '/module-cessions/analyse-sectorielle',
                                        desc: 'Page Inertia Analyse Sectorielle — 7 panels synchrones (secteurs, carte, mensuel, nafCodes, age, ageDirigeants, filters). Filtres : année, famille NAF, département, date, cession_type.',
                                        color: 'blue',
                                    },
                                    {
                                        method: 'GET',
                                        path: '/module-cessions/import',
                                        desc: 'Page wizard d\'import CSV (Inertia) — upload, prévisualisation, rapport',
                                        color: 'blue',
                                    },
                                    {
                                        method: 'GET',
                                        path: '/module-cessions/guide',
                                        desc: 'Cette page de documentation',
                                        color: 'blue',
                                    },
                                    {
                                        method: 'POST',
                                        path: '/api/module-cessions/csv/analyze',
                                        desc: 'Analyse le CSV en mémoire (streaming). Retourne stats + mapping auto + preview 10 lignes. Aucune écriture en base.',
                                        color: 'orange',
                                    },
                                    {
                                        method: 'POST',
                                        path: '/api/module-cessions/csv/import',
                                        desc: 'Crée un enregistrement csv_imports (pending) et dispatche ProcessCsvImportJob en arrière-plan.',
                                        color: 'orange',
                                    },
                                    {
                                        method: 'GET',
                                        path: '/api/module-cessions/csv/import/{id}/status',
                                        desc: 'Statut live du job : status, processed_rows, total_rows, pct_complete, error_details.',
                                        color: 'green',
                                    },
                                    {
                                        method: 'DELETE',
                                        path: '/api/module-cessions/csv/import/{id}',
                                        desc: 'Rollback atomique : supprime toutes les rcs_changes_2025 liées à cet import + status → rolled_back.',
                                        color: 'red',
                                    },
                                    {
                                        method: 'GET',
                                        path: '/api/module-cessions/csv/history',
                                        desc: 'Liste de tous les imports CSV (ordre anti-chronologique) pour l\'historique en bas de page.',
                                        color: 'green',
                                    },
                                ].map(({ method, path, desc, color }) => (
                                    <div key={path} className="flex items-start gap-3 rounded-lg border p-3">
                                        <span className={`shrink-0 rounded px-1.5 py-0.5 text-xs font-bold font-mono
                                            ${color === 'green'  ? 'bg-green-100 text-green-700'   : ''}
                                            ${color === 'blue'   ? 'bg-blue-100 text-blue-700'     : ''}
                                            ${color === 'orange' ? 'bg-orange-100 text-orange-700' : ''}
                                            ${color === 'red'    ? 'bg-red-100 text-red-700'       : ''}
                                        `}>
                                            {method}
                                        </span>
                                        <div>
                                            <code className="text-xs font-mono">{path}</code>
                                            <p className="text-xs text-muted-foreground mt-0.5">{desc}</p>
                                        </div>
                                    </div>
                                ))}
                            </CardContent>
                        </Card>

                        {/* Modèles Eloquent */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <ShieldCheck className="h-5 w-5 text-primary" />
                                    Modèles Eloquent & relations
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="grid gap-3 md:grid-cols-2">
                                    {[
                                        {
                                            model: 'BodaccScan2025',
                                            table: 'bodacc_scan_2025',
                                            casts: ['date_publication → date', 'date_creation_entreprise → date', 'bodacc_raw → array', 'sirene_raw → array', 'enriched_at → datetime', 'inpi_raw → array', 'inpi_enriched_at → datetime', 'inpi_has_bilans_pdf → boolean'],
                                        },
                                        {
                                            model: 'RcsChange2025',
                                            table: 'rcs_changes_2025',
                                            casts: ['date_changement → date', 'date_depot_greffe → date', 'raw_data → array', 'csvImport() → belongsTo(CsvImport)'],
                                        },
                                        {
                                            model: 'BodaccScanJob',
                                            table: 'bodacc_scan_jobs',
                                            casts: ['scan_year → integer', 'last_page_processed → integer', 'started_at / completed_at → datetime'],
                                        },
                                        {
                                            model: 'CsvImport',
                                            table: 'csv_imports',
                                            casts: ['imported_at → datetime', 'total_rows / processed_rows / skipped_rows / error_rows → integer', 'error_details → array', 'rcsChanges() → hasMany(RcsChange2025)'],
                                        },
                                    ].map(({ model, table, casts }) => (
                                        <div key={model} className="rounded-lg border p-3">
                                            <p className="font-mono font-semibold text-sm text-primary mb-0.5">{model}</p>
                                            <p className="text-xs text-muted-foreground mb-2 font-mono">→ {table}</p>
                                            <ul className="text-xs text-muted-foreground space-y-0.5">
                                                {casts.map(c => (
                                                    <li key={c} className="flex items-start gap-1">
                                                        <ArrowRight className="h-3 w-3 mt-0.5 shrink-0 opacity-40" />
                                                        <span className="font-mono">{c}</span>
                                                    </li>
                                                ))}
                                            </ul>
                                        </div>
                                    ))}
                                </div>
                            </CardContent>
                        </Card>

                        {/* Reprise sur interruption */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <RefreshCw className="h-5 w-5 text-primary" />
                                    Reprise sur interruption — mécanisme de checkpoint
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                <p className="text-sm text-muted-foreground">
                                    Chaque page API traitée est immédiatement sauvegardée dans
                                    <code className="bg-muted rounded px-1 mx-1 text-xs font-mono">bodacc_scan_jobs.last_page_processed</code>.
                                    Relancer la commande reprend depuis <strong>la page suivante</strong> automatiquement.
                                </p>
                                <div className="rounded-lg bg-muted p-3 font-mono text-xs space-y-1">
                                    <p className="text-muted-foreground">// Encodage du checkpoint : month * 1000 + page</p>
                                    <p>saveCheckpoint('bodacc_a', month: 2, page: 5)  // stocke 2005</p>
                                    <p>saveCheckpoint('bodacc_a', month: 3, page: 0)  // stocke 3000 (mars à démarrer)</p>
                                    <p className="mt-1 text-muted-foreground">// Décodage dans resumeFrom()</p>
                                    <p>$month = intdiv($encoded, 1000); // 2005 → mois 2</p>
                                    <p>$page  = $encoded % 1000;         // 2005 → page 5</p>
                                    <p>return ['month' =&gt; $month, 'page' =&gt; $page + 1]; // reprend à page 6</p>
                                </div>
                                <div className="rounded-lg border border-blue-200 bg-blue-50 p-3 flex items-start gap-2">
                                    <AlertCircle className="h-4 w-4 text-blue-600 mt-0.5 shrink-0" />
                                    <p className="text-xs text-blue-800">
                                        Le scan est découpé <strong>mois par mois</strong> (jan → déc) pour contourner la limite de
                                        l'API ODS v1 (max 10 000 résultats par requête). Chaque mois génère ~40 pages de 100,
                                        soit ~400 pages/an — bien en-dessous de la limite de 100 pages par tranche de 10 000.
                                    </p>
                                </div>
                                <div className="rounded-lg border border-green-200 bg-green-50 p-3 flex items-start gap-2">
                                    <CheckCircle2 className="h-4 w-4 text-green-600 mt-0.5 shrink-0" />
                                    <p className="text-xs text-green-800">
                                        Les jobs avec <code className="bg-green-100 rounded px-1 font-mono">status = 'done'</code> sont ignorés
                                        au prochain lancement. Pour forcer un re-scan complet, utilisez le flag
                                        <code className="bg-green-100 rounded px-1 font-mono"> --force</code> qui remet les jobs
                                        <code className="bg-green-100 rounded px-1 font-mono"> done</code> à <code className="bg-green-100 rounded px-1 font-mono">pending</code>.
                                    </p>
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                )}
            </div>
        </AppSidebarLayout>
    );
}
