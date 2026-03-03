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
    BookOpen,
    CheckCircle2,
    Code,
    Database,
    FileSearch,
    FileText,
    GitBranch,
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
import { useState } from 'react';

export default function ModuleCessionsGuide() {
    const [activeTab, setActiveTab] = useState<'fonctionnement' | 'technique'>(
        'fonctionnement'
    );

    return (
        <AppSidebarLayout>
            <div className="max-w-6xl mx-auto space-y-6">

                {/* Header */}
                <div>
                    <h1 className="text-3xl font-bold mb-2">
                        Guide — Module Détection Cessions 2025
                    </h1>
                    <p className="text-muted-foreground mb-4">
                        Documentation complète du scan BODACC A & B, import RCS et enrichissement SIRENE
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
                                            <li>• DataInfogreffe — Import CSV (RCS)</li>
                                            <li>• SIRENE INSEE — Enrichissement identité</li>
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
                            <CardContent className="space-y-3">
                                <p className="text-sm text-muted-foreground">
                                    DataInfogreffe publie des exports CSV des actes RCS (Registre du Commerce et des Sociétés).
                                    Ces fichiers contiennent les changements de dirigeants non disponibles en temps réel via BODACC.
                                </p>
                                <div className="grid gap-3 md:grid-cols-2">
                                    <div className="rounded-lg border bg-muted/50 p-3">
                                        <p className="text-xs font-semibold mb-1">Colonnes attendues dans le CSV</p>
                                        <ul className="text-xs text-muted-foreground space-y-0.5 font-mono">
                                            <li>siren, raison_sociale</li>
                                            <li>type_changement</li>
                                            <li>ancien_dirigeant, nouveau_dirigeant</li>
                                            <li>date_changement, date_depot_greffe</li>
                                            <li>greffe</li>
                                        </ul>
                                    </div>
                                    <div className="rounded-lg border bg-muted/50 p-3">
                                        <p className="text-xs font-semibold mb-1">Traçabilité</p>
                                        <p className="text-xs text-muted-foreground">
                                            Chaque import crée un enregistrement dans <span className="font-mono">csv_imports</span> avec
                                            statut, nb lignes traitées/ignorées/erreurs. Chaque ligne RCS est liée à son import via
                                            <span className="font-mono"> import_batch_id</span>.
                                        </p>
                                    </div>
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
                                </Accordion>
                            </CardContent>
                        </Card>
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
                                        desc: 'Traçabilité des imports CSV DataInfogreffe.',
                                        cols: [
                                            'filename, source',
                                            'status — pending | processing | done | failed',
                                            'total_rows, processed_rows, skipped_rows, error_rows',
                                            'imported_at',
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
                                        methods: ['index() → KPIs globaux', 'monthly() → 12 mois × 3 séries (1 requête DB)', 'scanJobs() → état des jobs 2025'],
                                        note: 'Une seule requête GROUP BY pour les données mensuelles. Pas de SQL brut, uniquement Eloquent.',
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
                                        path: '/api/module-cessions/stats',
                                        desc: 'KPIs globaux : total, cessions, modifs, radiations, RCS, enrichissement SIRENE',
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
                                        path: '/module-cessions/guide',
                                        desc: 'Cette page de documentation',
                                        color: 'blue',
                                    },
                                ].map(({ method, path, desc, color }) => (
                                    <div key={path} className="flex items-start gap-3 rounded-lg border p-3">
                                        <span className={`shrink-0 rounded px-1.5 py-0.5 text-xs font-bold font-mono
                                            ${color === 'green' ? 'bg-green-100 text-green-700' : 'bg-blue-100 text-blue-700'}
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
                                            casts: ['date_publication → date', 'date_creation_entreprise → date', 'bodacc_raw → array', 'sirene_raw → array', 'enriched_at → datetime'],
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
                                            casts: ['imported_at → datetime', 'total_rows / processed_rows / skipped_rows / error_rows → integer', 'rcsChanges() → hasMany(RcsChange2025)'],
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
                                    <p className="text-muted-foreground">// Logique resumeFrom()</p>
                                    <p>$job = BodaccScanJob::where('scan_year', 2025)</p>
                                    <p className="pl-4">-{'>'}}where('type_annonce', $type)</p>
                                    <p className="pl-4">-{'>'}}whereNotIn('status', ['done'])-{'>'}}first();</p>
                                    <p className="mt-1">return $job ? $job-{'>'}}last_page_processed + 1 : 1;</p>
                                </div>
                                <div className="rounded-lg border border-green-200 bg-green-50 p-3 flex items-start gap-2">
                                    <CheckCircle2 className="h-4 w-4 text-green-600 mt-0.5 shrink-0" />
                                    <p className="text-xs text-green-800">
                                        Les jobs avec <code className="bg-green-100 rounded px-1 font-mono">status = 'done'</code> sont ignorés
                                        au prochain lancement — le type est considéré comme complet. Pour forcer un re-scan complet,
                                        supprimez le job en base ou passez son statut à <code className="bg-green-100 rounded px-1 font-mono">pending</code>.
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
