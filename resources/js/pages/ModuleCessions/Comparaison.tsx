import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import SourcesMethodologie from '@/components/module-cessions/SourcesMethodologie';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import {
    BookOpen,
    ChevronDown,
    Download,
    ExternalLink,
    Fingerprint,
    GitCompareArrows,
    Info,
    Loader2,
    RotateCcw,
    TrendingDown,
    TrendingUp,
} from 'lucide-react';
import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import {
    Bar,
    BarChart,
    CartesianGrid,
    Legend,
    Line,
    LineChart,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';

// ─── Types ────────────────────────────────────────────────────────────────────

type ViewMode = '2025' | '2024' | 'compare';

interface SousTypeItem {
    sous_type: string | null;
    label: string;
    count: number;
    pct: number;
}

interface StatsData {
    year: number;
    brut_total: number;
    ajuste_total: number;
    ecart_pct: number;
    ecart_altares: number | null;
    altares_ref: number | null;
    decomposition: SousTypeItem[];
    inpi_enriched: number;
    inpi_pct: number;
}

interface YearKpi {
    year: number;
    total: number;
    altares_ref: number | null;
    ecart_pct: number | null;
    is_partial: boolean;
}

interface KpisData {
    years: Record<number, YearKpi>;
    evolution: number | null;
    note_partiel: string | null;
}

interface MensuelRow {
    mois: string;
    2024: number;
    2025: number;
    label?: string;
}

interface SecteurRow {
    famille: string;
    2024: number;
    2025: number;
    variation: number | null;
}

// ─── Constantes ───────────────────────────────────────────────────────────────

const ALTARES_REF: Record<number, number> = { 2025: 31700, 2024: 31703 };

type CategoryKey = 'cession' | 'location' | 'apport' | 'rectificatif';

const CATEGORIES: { key: CategoryKey; label: string; description: string }[] = [
    { key: 'cession',      label: 'Cessions de fonds',  description: 'vente_fonds, cession_fonds, annonce…' },
    { key: 'location',     label: 'Locations-gérance',  description: 'location, gérance…' },
    { key: 'apport',       label: 'Apports de fonds',   description: 'apport…' },
    { key: 'rectificatif', label: 'Actes rectificatifs', description: 'rectif…' },
];

const FORMES_OPTIONS = ['SARL', 'EURL', 'SAS', 'EI', 'AUTRES'];
const TRANCHES_OPTIONS = [
    { value: '0-9',    label: '0 – 9' },
    { value: '10-49',  label: '10 – 49' },
    { value: '50-249', label: '50 – 249' },
    { value: '+250',   label: '+250' },
    { value: 'NR',     label: 'Non renseigné' },
];

const MONTH_LABELS: Record<string, string> = {
    '01': 'Jan', '02': 'Fév', '03': 'Mar', '04': 'Avr',
    '05': 'Mai', '06': 'Jun', '07': 'Jul', '08': 'Aoû',
    '09': 'Sep', '10': 'Oct', '11': 'Nov', '12': 'Déc',
};

const COLOR_2024 = '#94a3b8';
const COLOR_2025 = '#3b82f6';

// ─── Helpers ──────────────────────────────────────────────────────────────────

function getSousTypeCategory(sousType: string | null): CategoryKey {
    if (!sousType) return 'cession';
    const s = sousType.toLowerCase();
    if (s.includes('rectif')) return 'rectificatif';
    if (s.includes('location') || s.includes('gérance') || s.includes('gerance')) return 'location';
    if (s.includes('apport')) return 'apport';
    return 'cession';
}

function toKey(sousType: string | null): string {
    return sousType ?? '__null__';
}

function fmtN(n: number): string {
    return n.toLocaleString('fr-FR');
}

function EvoBadge({ value }: { value: number | null }) {
    if (value === null) return <span className="text-xs text-muted-foreground">N/D</span>;
    const sign = value > 0 ? '+' : '';
    const cls = value > 0
        ? 'bg-green-100 text-green-800'
        : value < 0
          ? 'bg-red-100 text-red-800'
          : 'bg-gray-100 text-gray-700';
    return <Badge className={`${cls} font-mono text-xs`}>{sign}{value}%</Badge>;
}

function EcartAltaresBadge({ ecart, ref }: { ecart: number; ref: number }) {
    const pct = Math.abs(ecart) / ref * 100;
    const cls = pct < 5
        ? 'bg-green-100 text-green-800 border-green-200'
        : pct < 15
          ? 'bg-orange-100 text-orange-800 border-orange-200'
          : 'bg-red-100 text-red-800 border-red-200';
    return (
        <Badge className={`${cls} hover:${cls}`}>
            {ecart >= 0 ? '+' : ''}{fmtN(ecart)} vs Altares
        </Badge>
    );
}

// ─── Références de marché ─────────────────────────────────────────────────────

const REFERENCES_MARCHE = [
    {
        source: 'Altares',
        description: 'Filiale française de Dun & Bradstreet, spécialisée dans la data B2B et le scoring de risque. Altares publie chaque année un bilan des cessions de fonds commerciaux à partir des annonces BODACC — la même source que la nôtre. Leur décompte fait référence dans la profession M&A.',
        methodologie: 'Comptage des annonces BODACC de type "cession de fonds", périmètre France entière, hors rectificatifs et locations-gérance.',
        chiffres: [
            { annee: 2024, valeur: 31703, label: '31 703 cessions' },
            { annee: 2025, valeur: 31700, label: '~31 700 (projection)' },
        ],
        fiabilite: 'haute',
        couleur: 'blue',
    },
    {
        source: 'METI / Bpifrance',
        description: 'Le Ministère de l\'Économie (METI) et Bpifrance publient régulièrement des études sur la transmission d\'entreprise. Ces chiffres couvrent un périmètre plus large : cessions de fonds + cessions de parts sociales + donations.',
        methodologie: 'Transmissions d\'entreprises PME (tous modes confondus : fonds + titres). Chiffres annuels estimés à partir d\'enquêtes et de données fiscales.',
        chiffres: [
            { annee: 2023, valeur: 38000, label: '~38 000 transmissions' },
        ],
        fiabilite: 'moyenne',
        couleur: 'purple',
    },
    {
        source: 'BODACC (notre source)',
        description: 'Journal officiel des annonces civiles et commerciales, publié par la Direction de l\'Information Légale et Administrative (DILA). Source primaire de toutes les annonces légales d\'entreprises françaises, incluant cessions, modifications et radiations.',
        methodologie: 'Scraping direct de l\'API BODACC. Notre décompte brut inclut tous les sous-types (cessions, locations-gérance, apports, rectificatifs). L\'ajustement au périmètre Altares exclut les non-cessions.',
        chiffres: [],
        fiabilite: 'source',
        couleur: 'green',
    },
] as const;

function ReferencesMarche() {
    const [open, setOpen] = useState(false);

    const fiabiliteBadge = (f: string) => {
        if (f === 'source')  return <span className="rounded-full bg-green-100 px-2 py-0.5 text-[10px] font-semibold text-green-800">Source primaire</span>;
        if (f === 'haute')   return <span className="rounded-full bg-blue-100 px-2 py-0.5 text-[10px] font-semibold text-blue-800">Fiabilité haute</span>;
        return <span className="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-800">Estimation</span>;
    };

    return (
        <div className="rounded-lg border bg-card overflow-hidden">
            <button
                onClick={() => setOpen(o => !o)}
                className="flex w-full items-center justify-between px-5 py-4 text-left hover:bg-muted/40 transition-colors"
            >
                <div className="flex items-center gap-2.5">
                    <BookOpen className="h-4 w-4 text-primary shrink-0" />
                    <span className="font-semibold text-sm">Références de marché — Sources utilisées pour la comparaison</span>
                    <Info className="h-3.5 w-3.5 text-muted-foreground" />
                </div>
                <ChevronDown className={`h-4 w-4 text-muted-foreground transition-transform ${open ? 'rotate-180' : ''}`} />
            </button>

            {open && (
                <div className="border-t px-5 py-4 space-y-5">
                    <p className="text-sm text-muted-foreground">
                        Cette page compare nos données BODACC à plusieurs référentiels publics. Comprendre leurs périmètres respectifs est indispensable pour interpréter correctement les écarts.
                    </p>

                    <div className="grid gap-4 md:grid-cols-3">
                        {REFERENCES_MARCHE.map(ref => (
                            <div key={ref.source} className={`rounded-lg border p-4 ${
                                ref.couleur === 'blue'   ? 'border-blue-200 bg-blue-50/50' :
                                ref.couleur === 'purple' ? 'border-purple-200 bg-purple-50/50' :
                                                           'border-green-200 bg-green-50/50'
                            }`}>
                                <div className="flex items-start justify-between gap-2 mb-2">
                                    <span className={`font-bold text-sm ${
                                        ref.couleur === 'blue'   ? 'text-blue-900' :
                                        ref.couleur === 'purple' ? 'text-purple-900' :
                                                                   'text-green-900'
                                    }`}>{ref.source}</span>
                                    {fiabiliteBadge(ref.fiabilite)}
                                </div>

                                <p className="text-xs text-muted-foreground mb-3 leading-relaxed">{ref.description}</p>

                                {ref.chiffres.length > 0 && (
                                    <div className="flex flex-wrap gap-2 mb-3">
                                        {ref.chiffres.map(c => (
                                            <div key={c.annee} className="rounded bg-white/70 border px-2.5 py-1.5 text-center">
                                                <div className="text-xs text-muted-foreground">{c.annee}</div>
                                                <div className="text-sm font-bold tabular-nums">{c.label}</div>
                                            </div>
                                        ))}
                                    </div>
                                )}

                                <details className="group">
                                    <summary className="cursor-pointer text-[10px] text-muted-foreground hover:text-foreground flex items-center gap-1">
                                        <ExternalLink className="h-2.5 w-2.5" />
                                        Voir la méthodologie
                                    </summary>
                                    <p className="mt-1.5 text-[10px] text-muted-foreground leading-relaxed border-t pt-1.5 italic">
                                        {ref.methodologie}
                                    </p>
                                </details>
                            </div>
                        ))}
                    </div>

                    <div className="rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-800 flex gap-2">
                        <Info className="h-3.5 w-3.5 shrink-0 mt-0.5" />
                        <span>
                            <strong>Pourquoi des écarts ?</strong> Les périmètres diffèrent (sous-types d'actes inclus), les dates de comptabilisation varient (date de publication vs date d'acte), et certains acteurs corrigent les doublons de manière différente. Un écart inférieur à 5% est considéré comme normal.
                        </span>
                    </div>
                </div>
            )}
        </div>
    );
}

// ─── Types page ──────────────────────────────────────────────────────────────

interface ComparaisonPageProps {
    sous_types:       SousTypeItem[];
    stats:            StatsData | null;
    kpis?:            KpisData | null;
    mensuel_compare?: MensuelRow[] | null;
    secteurs_compare?: SecteurRow[] | null;
    year:             number;
}

// ─── Composant principal ──────────────────────────────────────────────────────

export default function Comparaison({ sous_types, stats, kpis, mensuel_compare, secteurs_compare, year: initialYear }: ComparaisonPageProps) {
    const [mode, setMode] = useState<ViewMode>(String(initialYear) as ViewMode);
    const [isLoading, setIsLoading] = useState(false);

    // ── État réconciliation ───────────────────────────────────────────────────
    const [categories, setCategories] = useState<Record<CategoryKey, boolean>>({
        cession: true, location: true, apport: true, rectificatif: true,
    });
    const [dateMin, setDateMin] = useState('');
    const [dateMax, setDateMax] = useState('');
    const [formes, setFormes]   = useState<string[]>([]);
    const [tranches, setTranches] = useState<string[]>([]);
    const [includedKeys, setIncludedKeys] = useState<Set<string>>(
        () => new Set(sous_types.map(d => toKey(d.sous_type)))
    );
    const debounceTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

    // Réinitialise les clés incluses quand sous_types change (changement d'année)
    useEffect(() => {
        setIncludedKeys(new Set(sous_types.map(d => toKey(d.sous_type))));
        setCategories({ cession: true, location: true, apport: true, rectificatif: true });
        setDateMin(''); setDateMax('');
        setFormes([]); setTranches([]);
    }, [sous_types]);

    // ── Visiteur Inertia pour les stats (débounce 300ms) ─────────────────────

    const scheduleStatsVisit = (updates?: {
        categories?: Record<CategoryKey, boolean>;
        includedKeys?: Set<string>;
        dateMin?: string;
        dateMax?: string;
        formes?: string[];
        tranches?: string[];
    }) => {
        const cats    = updates?.categories   ?? categories;
        const keys    = updates?.includedKeys ?? includedKeys;
        const dMin    = updates?.dateMin      ?? dateMin;
        const dMax    = updates?.dateMax      ?? dateMax;
        const frm     = updates?.formes       ?? formes;
        const trnch   = updates?.tranches     ?? tranches;

        const params = new URLSearchParams({ year: mode === 'compare' ? '2025' : mode });
        const allKeys = new Set(sous_types.map(d => toKey(d.sous_type)));
        const isAllIncluded = [...allKeys].every(k => keys.has(k));
        if (!isAllIncluded) { for (const k of keys) params.append('sous_types[]', k); }
        const actTypes: string[] = [];
        if (cats.cession)  actTypes.push('cession');
        if (cats.location) actTypes.push('location');
        if (cats.apport)   actTypes.push('apport');
        if (actTypes.length < 3) actTypes.forEach(t => params.append('type_acte[]', t));
        if (dMin) params.set('date_min', dMin);
        if (dMax) params.set('date_max', dMax);
        frm.forEach(f   => params.append('formes_juridiques[]', f));
        trnch.forEach(t => params.append('tranches_effectif[]', t));

        if (debounceTimer.current) clearTimeout(debounceTimer.current);
        debounceTimer.current = setTimeout(() => {
            router.visit('/module-cessions/comparaison?' + params.toString(), {
                only: ['stats'],
                preserveState: true,
                onStart:  () => setIsLoading(true),
                onFinish: () => setIsLoading(false),
            });
        }, 300);
    };

    const handleModeChange = (m: ViewMode) => {
        setMode(m);
        if (m === 'compare') {
            router.visit('/module-cessions/comparaison', {
                only: ['kpis', 'mensuel_compare', 'secteurs_compare'],
                preserveState: true,
                onStart:  () => setIsLoading(true),
                onFinish: () => setIsLoading(false),
            });
        } else {
            router.visit(`/module-cessions/comparaison?year=${m}`, {
                only: ['sous_types', 'stats'],
                preserveState: true,
                onStart:  () => setIsLoading(true),
                onFinish: () => setIsLoading(false),
            });
        }
    };

    // ── Helpers filtres ───────────────────────────────────────────────────────

    const toggleCategory = (cat: CategoryKey) => {
        const nextEnabled = !categories[cat];
        const newCategories = { ...categories, [cat]: nextEnabled };
        setCategories(newCategories);
        const keysInCat = sous_types
            .filter(d => getSousTypeCategory(d.sous_type) === cat)
            .map(d => toKey(d.sous_type));
        const newKeys = new Set(includedKeys);
        if (nextEnabled) { keysInCat.forEach(k => newKeys.add(k)); }
        else             { keysInCat.forEach(k => newKeys.delete(k)); }
        setIncludedKeys(newKeys);
        scheduleStatsVisit({ categories: newCategories, includedKeys: newKeys });
    };

    const toggleSousType = (key: string) => {
        const newKeys = new Set(includedKeys);
        if (newKeys.has(key)) newKeys.delete(key); else newKeys.add(key);
        setIncludedKeys(newKeys);
        scheduleStatsVisit({ includedKeys: newKeys });
    };

    const handleFormeToggle = (f: string) => {
        const newFormes = formes.includes(f) ? formes.filter(v => v !== f) : [...formes, f];
        setFormes(newFormes);
        scheduleStatsVisit({ formes: newFormes });
    };

    const handleTrancheToggle = (t: string) => {
        const newTranches = tranches.includes(t) ? tranches.filter(v => v !== t) : [...tranches, t];
        setTranches(newTranches);
        scheduleStatsVisit({ tranches: newTranches });
    };

    const resetAll = () => {
        const newCats = { cession: true, location: true, apport: true, rectificatif: true };
        const newKeys = new Set(sous_types.map(d => toKey(d.sous_type)));
        setCategories(newCats);
        setIncludedKeys(newKeys);
        setDateMin(''); setDateMax('');
        setFormes([]); setTranches([]);
        scheduleStatsVisit({ categories: newCats, includedKeys: newKeys, dateMin: '', dateMax: '', formes: [], tranches: [] });
    };

    const getCategoryState = (cat: CategoryKey): 'all' | 'none' | 'partial' => {
        const keysInCat = sous_types
            .filter(d => getSousTypeCategory(d.sous_type) === cat)
            .map(d => toKey(d.sous_type));
        if (keysInCat.length === 0) return categories[cat] ? 'all' : 'none';
        const included = keysInCat.filter(k => includedKeys.has(k));
        if (included.length === 0) return 'none';
        if (included.length === keysInCat.length) return 'all';
        return 'partial';
    };

    const isAltaresScope = (
        categories.cession && !categories.location &&
        !categories.apport && !categories.rectificatif &&
        formes.length === 0 && tranches.length === 0 && !dateMin && !dateMax
    );

    const exportParams = new URLSearchParams({ year: mode === 'compare' ? '2025' : mode });
    for (const k of includedKeys) exportParams.append('sous_types[]', k);
    if (dateMin) exportParams.set('date_min', dateMin);
    if (dateMax) exportParams.set('date_max', dateMax);
    formes.forEach(f   => exportParams.append('formes_juridiques[]', f));
    tranches.forEach(t => exportParams.append('tranches_effectif[]', t));
    const exportUrl = `/api/module-cessions/comparaison/export?${exportParams}`;

    // ─── Rendu ────────────────────────────────────────────────────────────────

    return (
        <AppSidebarLayout>
            <div className="flex flex-col gap-6 p-6">

                {/* En-tête + sélecteur de mode */}
                <div className="flex items-start justify-between flex-wrap gap-4">
                    <div>
                        <p className="text-xs text-muted-foreground mb-1">
                            Module Cessions &rsaquo; Comparaison Annuelle
                        </p>
                        <h1 className="text-2xl font-bold flex items-center gap-2">
                            <GitCompareArrows className="h-6 w-6 text-primary" />
                            Comparaison Annuelle
                        </h1>
                        <p className="text-sm text-muted-foreground mt-1">
                            {mode === 'compare'
                                ? 'Évolution annuelle des cessions BODACC vs références Altares.'
                                : `Ajustez le périmètre BODACC ${mode} et comparez avec la référence Altares (${fmtN(ALTARES_REF[+mode] ?? 0)} cessions).`
                            }
                        </p>
                    </div>

                    <div className="flex items-center gap-3">
                        {/* Sélecteur d'année / mode */}
                        <div className="flex rounded-lg border overflow-hidden">
                            {(['2025', '2024', 'compare'] as ViewMode[]).map((m) => (
                                <button
                                    key={m}
                                    onClick={() => handleModeChange(m)}
                                    className={`px-3 py-1.5 text-sm font-medium transition-colors ${
                                        mode === m
                                            ? 'bg-primary text-primary-foreground'
                                            : 'hover:bg-muted text-muted-foreground'
                                    }`}
                                >
                                    {m === 'compare' ? '2025 vs 2024' : m}
                                </button>
                            ))}
                        </div>

                        {mode !== 'compare' && (
                            <Button variant="outline" size="sm" onClick={() => window.location.href = exportUrl}>
                                <Download className="h-4 w-4 mr-1.5" />
                                Exporter
                            </Button>
                        )}
                    </div>
                </div>

                {/* Références de marché — toujours visible */}
                <ReferencesMarche />

                {/* ============================================================ */}
                {/* MODE RÉCONCILIATION (2025 ou 2024)                           */}
                {/* ============================================================ */}
                {mode !== 'compare' && (
                    <div className="flex gap-6 items-start">

                        {/* Panneau filtres */}
                        <aside className="w-72 shrink-0 flex flex-col gap-4">
                            <Card>
                                <CardHeader className="pb-3">
                                    <CardTitle className="text-sm font-semibold">Définir le périmètre</CardTitle>
                                </CardHeader>
                                <CardContent className="flex flex-col gap-5">

                                    <div>
                                        <p className="text-xs font-medium text-muted-foreground mb-0.5 uppercase tracking-wide">
                                            Type d'acte
                                        </p>
                                        <p className="text-[10px] text-muted-foreground mb-2 leading-tight">
                                            Filtre par catégorie — sélectionne automatiquement tous les sous-types du groupe dans le tableau ci-dessous.
                                        </p>
                                        <div className="flex flex-col gap-2">
                                            {CATEGORIES.map(cat => {
                                                const state = getCategoryState(cat.key);
                                                return (
                                                    <label key={cat.key} className="flex items-start gap-2 cursor-pointer">
                                                        <input
                                                            type="checkbox"
                                                            className="mt-0.5 h-4 w-4 rounded border-border accent-primary"
                                                            checked={state === 'all'}
                                                            ref={el => { if (el) el.indeterminate = state === 'partial'; }}
                                                            onChange={() => toggleCategory(cat.key)}
                                                        />
                                                        <span className="flex flex-col">
                                                            <span className="text-sm font-medium leading-tight">{cat.label}</span>
                                                            <span className="text-[10px] text-muted-foreground leading-tight">{cat.description}</span>
                                                        </span>
                                                    </label>
                                                );
                                            })}
                                        </div>
                                    </div>

                                    <div>
                                        <p className="text-xs font-medium text-muted-foreground mb-2 uppercase tracking-wide">
                                            Période
                                        </p>
                                        <div className="flex flex-col gap-1.5">
                                            <input
                                                type="month"
                                                value={dateMin}
                                                onChange={e => { setDateMin(e.target.value); scheduleStatsVisit({ dateMin: e.target.value }); }}
                                                className="w-full px-2.5 py-1.5 text-sm border rounded-md bg-background focus:outline-none focus:ring-2 focus:ring-ring"
                                            />
                                            <input
                                                type="month"
                                                value={dateMax}
                                                onChange={e => { setDateMax(e.target.value); scheduleStatsVisit({ dateMax: e.target.value }); }}
                                                className="w-full px-2.5 py-1.5 text-sm border rounded-md bg-background focus:outline-none focus:ring-2 focus:ring-ring"
                                            />
                                        </div>
                                    </div>

                                    <div>
                                        <p className="text-xs font-medium text-muted-foreground mb-2 uppercase tracking-wide">
                                            Forme juridique
                                        </p>
                                        <div className="flex flex-wrap gap-1.5">
                                            {FORMES_OPTIONS.map(f => (
                                                <button
                                                    key={f}
                                                    onClick={() => handleFormeToggle(f)}
                                                    className={`text-xs px-2 py-1 rounded-md border transition-colors ${
                                                        formes.includes(f)
                                                            ? 'bg-primary text-primary-foreground border-primary'
                                                            : 'bg-background hover:bg-muted border-border'
                                                    }`}
                                                >
                                                    {f}
                                                </button>
                                            ))}
                                        </div>
                                    </div>

                                    <div>
                                        <p className="text-xs font-medium text-muted-foreground mb-2 uppercase tracking-wide">
                                            Tranche effectif
                                        </p>
                                        <div className="flex flex-col gap-1.5">
                                            {TRANCHES_OPTIONS.map(t => (
                                                <label key={t.value} className="flex items-center gap-2 cursor-pointer">
                                                    <input
                                                        type="checkbox"
                                                        className="h-4 w-4 rounded border-border accent-primary"
                                                        checked={tranches.includes(t.value)}
                                                        onChange={() => handleTrancheToggle(t.value)}
                                                    />
                                                    <span className="text-sm">{t.label} salariés</span>
                                                </label>
                                            ))}
                                        </div>
                                    </div>

                                    <Button variant="ghost" size="sm" onClick={resetAll} className="w-full text-xs text-muted-foreground">
                                        <RotateCcw className="h-3.5 w-3.5 mr-1.5" />
                                        Réinitialiser
                                    </Button>
                                </CardContent>
                            </Card>
                        </aside>

                        {/* Contenu principal réconciliation */}
                        <div className="flex-1 flex flex-col gap-6 min-w-0">

                            {/* Carte périmètre unique */}
                            <Card className={isAltaresScope ? 'border-green-400/50 bg-green-50/30' : 'border-primary/40 bg-primary/5'}>
                                <CardHeader className="pb-2">
                                    <div className="flex items-center justify-between flex-wrap gap-2">
                                        <div className="flex items-center gap-3">
                                            <CardTitle className="text-sm font-semibold">Périmètre sélectionné</CardTitle>
                                            {isAltaresScope
                                                ? <Badge className="bg-green-100 text-green-800 border-green-200 hover:bg-green-100 text-xs">Périmètre Altares</Badge>
                                                : <Badge variant="outline" className="text-xs">Périmètre personnalisé</Badge>
                                            }
                                        </div>
                                        {stats && !isLoading && (
                                            <span className="text-xs text-muted-foreground">
                                                Données brutes BODACC : <span className="font-semibold tabular-nums">{fmtN(stats.brut_total)}</span> annonces
                                            </span>
                                        )}
                                    </div>
                                </CardHeader>
                                <CardContent className="flex flex-col gap-3">
                                    {isLoading ? (
                                        <div className="flex items-center gap-2 text-muted-foreground py-4">
                                            <Loader2 className="h-5 w-5 animate-spin" />
                                            <span className="text-sm">Calcul en cours…</span>
                                        </div>
                                    ) : stats ? (
                                        <>
                                            <div className="flex items-end gap-4 flex-wrap">
                                                <div>
                                                    <p className="text-xs text-muted-foreground">Total après filtres</p>
                                                    <p className={`text-4xl font-bold tabular-nums ${isAltaresScope ? 'text-green-700' : 'text-primary'}`}>
                                                        {fmtN(stats.ajuste_total)}
                                                    </p>
                                                </div>
                                                {stats.brut_total !== stats.ajuste_total && (
                                                    <div className="flex items-center gap-1.5 text-xs text-muted-foreground mb-1">
                                                        {stats.brut_total > stats.ajuste_total
                                                            ? <TrendingDown className="h-3.5 w-3.5 text-orange-500" />
                                                            : <TrendingUp className="h-3.5 w-3.5 text-blue-500" />
                                                        }
                                                        <span>
                                                            {fmtN(Math.abs(stats.brut_total - stats.ajuste_total))} annonces exclues ({stats.ecart_pct}% vs brut)
                                                        </span>
                                                    </div>
                                                )}
                                            </div>
                                            {stats.altares_ref && stats.ecart_altares !== null && (
                                                <div className="border-t pt-3 flex items-center gap-3 flex-wrap">
                                                    <div className="flex items-center gap-1.5">
                                                        <span className="text-xs text-muted-foreground italic">
                                                            Altares {mode}
                                                        </span>
                                                        <span className="rounded-full bg-blue-100 px-1.5 py-0.5 text-[9px] font-semibold text-blue-700">
                                                            data B2B
                                                        </span>
                                                        <span className="text-xs font-semibold">
                                                            {fmtN(stats.altares_ref)} cessions
                                                        </span>
                                                    </div>
                                                    <EcartAltaresBadge ecart={stats.ecart_altares} ref={stats.altares_ref} />
                                                    <span className="text-xs text-muted-foreground">
                                                        ({Math.abs(stats.ecart_altares / stats.altares_ref * 100).toFixed(1)}% d'écart)
                                                    </span>
                                                </div>
                                            )}
                                            <div className="border-t pt-3 flex items-center gap-2">
                                                <Fingerprint className="h-3.5 w-3.5 text-purple-500 shrink-0" />
                                                <span className="text-xs text-muted-foreground">
                                                    Couverture INPI :
                                                </span>
                                                <span className="text-xs font-semibold text-purple-700 tabular-nums">
                                                    {fmtN(stats.inpi_enriched ?? 0)} enrichis ({stats.inpi_pct ?? 0}%)
                                                </span>
                                                <div className="flex-1 h-1.5 rounded-full bg-muted overflow-hidden ml-1">
                                                    <div
                                                        className="h-full bg-purple-500 rounded-full transition-all duration-700"
                                                        style={{ width: `${stats.inpi_pct ?? 0}%` }}
                                                    />
                                                </div>
                                            </div>
                                        </>
                                    ) : null}
                                </CardContent>
                            </Card>

                            {/* Décomposition par sous-type */}
                            <Card>
                                <CardHeader className="pb-3">
                                    <div>
                                        <CardTitle className="text-sm font-semibold">
                                            Décomposition par sous-type
                                        </CardTitle>
                                        <p className="text-xs text-muted-foreground mt-1">
                                            Valeurs exactes du champ <code className="rounded bg-muted px-1 py-0.5 font-mono text-[10px]">sous_type</code> en base.
                                            Contrairement aux catégories (filtre de gauche), vous pouvez ici inclure/exclure chaque valeur individuellement pour construire un périmètre sur-mesure.
                                        </p>
                                    </div>
                                </CardHeader>
                                <CardContent className="p-0">
                                    {isLoading ? (
                                        <div className="flex items-center justify-center gap-2 py-8 text-muted-foreground">
                                            <Loader2 className="h-5 w-5 animate-spin" />
                                            <span className="text-sm">Chargement…</span>
                                        </div>
                                    ) : (
                                        <Table>
                                            <TableHeader>
                                                <TableRow className="bg-muted/40 hover:bg-muted/40">
                                                    <TableHead className="w-10 pl-4">Inclus</TableHead>
                                                    <TableHead>Sous-type</TableHead>
                                                    <TableHead>Catégorie</TableHead>
                                                    <TableHead className="text-right">Nb annonces</TableHead>
                                                    <TableHead className="text-right">% du total</TableHead>
                                                    <TableHead className="pr-4">Barre</TableHead>
                                                </TableRow>
                                            </TableHeader>
                                            <TableBody>
                                                {sous_types.map(item => {
                                                    const key      = toKey(item.sous_type);
                                                    const included = includedKeys.has(key);
                                                    const cat      = getSousTypeCategory(item.sous_type);
                                                    const catLabel = CATEGORIES.find(c => c.key === cat)?.label ?? cat;
                                                    return (
                                                        <TableRow
                                                            key={key}
                                                            className={`cursor-pointer transition-colors ${!included ? 'opacity-40' : ''}`}
                                                            onClick={() => toggleSousType(key)}
                                                        >
                                                            <TableCell className="pl-4">
                                                                <input
                                                                    type="checkbox"
                                                                    className="h-4 w-4 rounded border-border accent-primary"
                                                                    checked={included}
                                                                    onChange={() => toggleSousType(key)}
                                                                    onClick={e => e.stopPropagation()}
                                                                />
                                                            </TableCell>
                                                            <TableCell className="font-mono text-sm">{item.label}</TableCell>
                                                            <TableCell>
                                                                <span className="text-xs text-muted-foreground">{catLabel}</span>
                                                            </TableCell>
                                                            <TableCell className="text-right font-medium tabular-nums">
                                                                {fmtN(item.count)}
                                                            </TableCell>
                                                            <TableCell className="text-right text-muted-foreground tabular-nums text-sm">
                                                                {item.pct}%
                                                            </TableCell>
                                                            <TableCell className="pr-4 w-36">
                                                                <div className="h-1.5 bg-muted rounded-full overflow-hidden">
                                                                    <div
                                                                        className={`h-full rounded-full transition-all ${included ? 'bg-primary' : 'bg-muted-foreground/30'}`}
                                                                        style={{ width: `${item.pct}%` }}
                                                                    />
                                                                </div>
                                                            </TableCell>
                                                        </TableRow>
                                                    );
                                                })}
                                            </TableBody>
                                        </Table>
                                    )}
                                </CardContent>
                            </Card>
                        </div>
                    </div>
                )}

                {/* ============================================================ */}
                {/* MODE COMPARAISON 2024 vs 2025                                */}
                {/* ============================================================ */}
                {mode === 'compare' && (
                    <>
                        {isLoading ? (
                            <div className="flex h-64 items-center justify-center text-muted-foreground">
                                <Loader2 className="h-6 w-6 animate-spin mr-2" />
                                Chargement…
                            </div>
                        ) : (
                            <>
                                {kpis?.note_partiel && (
                                    <div className="rounded-md border border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-800">
                                        ⚠ {kpis.note_partiel}
                                    </div>
                                )}

                                {/* KPIs */}
                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                    {([2025, 2024] as const).map(y => {
                                        const kpi = kpis?.years[y];
                                        return (
                                            <Card key={y}>
                                                <CardHeader className="pb-2">
                                                    <CardTitle className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                                                        Cessions {y}
                                                        {kpi?.is_partial && (
                                                            <Badge className="bg-amber-100 text-amber-800 text-[10px]">partiel</Badge>
                                                        )}
                                                    </CardTitle>
                                                </CardHeader>
                                                <CardContent>
                                                    <div className={`text-3xl font-bold ${y === 2025 ? 'text-blue-600' : 'text-slate-500'}`}>
                                                        {kpi ? fmtN(kpi.total) : '–'}
                                                    </div>
                                                    {kpi?.altares_ref && (
                                                        <div className="mt-1 text-xs text-muted-foreground">
                                                            Réf. Altares : {fmtN(kpi.altares_ref)}
                                                            {kpi.ecart_pct !== null && (
                                                                <span className="ml-1">(écart {kpi.ecart_pct}%)</span>
                                                            )}
                                                        </div>
                                                    )}
                                                </CardContent>
                                            </Card>
                                        );
                                    })}

                                    <Card>
                                        <CardHeader className="pb-2">
                                            <CardTitle className="text-sm font-medium text-muted-foreground">
                                                Évolution 2024 → 2025
                                            </CardTitle>
                                        </CardHeader>
                                        <CardContent>
                                            <div className="text-3xl font-bold">
                                                <EvoBadge value={kpis?.evolution ?? null} />
                                            </div>
                                            {kpis?.years[2024] && kpis?.years[2025] && (
                                                <div className="mt-1 text-xs text-muted-foreground">
                                                    Δ {kpis.years[2025].total - kpis.years[2024].total > 0 ? '+' : ''}
                                                    {fmtN(kpis.years[2025].total - kpis.years[2024].total)} cessions
                                                </div>
                                            )}
                                        </CardContent>
                                    </Card>

                                    <Card>
                                        <CardHeader className="pb-2">
                                            <CardTitle className="text-sm font-medium text-muted-foreground flex items-center gap-1.5">
                                                Couverture vs Altares
                                                <span className="rounded-full bg-blue-100 px-1.5 py-0.5 text-[9px] font-semibold text-blue-700 normal-case">
                                                    Réf. B2B
                                                </span>
                                            </CardTitle>
                                        </CardHeader>
                                        <CardContent>
                                            <div className="text-3xl font-bold">
                                                {kpis?.years[2025]?.ecart_pct != null
                                                    ? <span className="font-mono">{kpis.years[2025].ecart_pct}%</span>
                                                    : '–'
                                                }
                                            </div>
                                            {kpis?.years[2025]?.altares_ref != null && (
                                                <div className="mt-1 text-xs text-muted-foreground">
                                                    écart vs {fmtN(kpis.years[2025].altares_ref!)} (Altares 2025)
                                                </div>
                                            )}
                                            <p className="mt-2 text-[10px] text-muted-foreground italic leading-tight">
                                                Altares — data B2B leader, même source BODACC
                                            </p>
                                        </CardContent>
                                    </Card>
                                </div>

                                {/* Graphique mensuel */}
                                <Card>
                                    <CardHeader>
                                        <CardTitle>Évolution mensuelle — 2024 vs 2025</CardTitle>
                                    </CardHeader>
                                    <CardContent>
                                        {(mensuel_compare ?? []).every(r => r[2024] === 0) ? (
                                            <div className="flex h-48 items-center justify-center text-center text-sm text-muted-foreground">
                                                Données 2024 non disponibles.<br />
                                                Lancez : <code className="ml-1 rounded bg-muted px-1 py-0.5 font-mono text-xs">
                                                    php artisan bodacc:scan-year 2024 --resume
                                                </code>
                                            </div>
                                        ) : (
                                            <ResponsiveContainer width="100%" height={300}>
                                                <LineChart data={(mensuel_compare ?? []).map(r => ({ ...r, label: MONTH_LABELS[r.mois] ?? r.mois }))}>
                                                    <CartesianGrid strokeDasharray="3 3" stroke="#f0f0f0" />
                                                    <XAxis dataKey="label" tick={{ fontSize: 12 }} />
                                                    <YAxis tick={{ fontSize: 12 }} />
                                                    <Tooltip formatter={(v: number, n: string) => [fmtN(v), `Cessions ${n}`]} />
                                                    <Legend />
                                                    <Line type="monotone" dataKey="2024" name="2024" stroke={COLOR_2024} strokeWidth={2} dot={{ r: 3 }} connectNulls />
                                                    <Line type="monotone" dataKey="2025" name="2025" stroke={COLOR_2025} strokeWidth={2.5} dot={{ r: 3 }} connectNulls />
                                                </LineChart>
                                            </ResponsiveContainer>
                                        )}
                                    </CardContent>
                                </Card>

                                {/* Tableau sectoriel */}
                                <Card>
                                    <CardHeader>
                                        <CardTitle>Comparaison sectorielle</CardTitle>
                                    </CardHeader>
                                    <CardContent>
                                        <ResponsiveContainer width="100%" height={260} className="mb-6">
                                            <BarChart data={secteurs_compare ?? []} layout="vertical" margin={{ left: 120, right: 30, top: 4, bottom: 4 }}>
                                                <CartesianGrid strokeDasharray="3 3" horizontal={false} />
                                                <XAxis type="number" tick={{ fontSize: 11 }} />
                                                <YAxis type="category" dataKey="famille" tick={{ fontSize: 11 }} width={120} />
                                                <Tooltip formatter={(v: number, n: string) => [fmtN(v), `Cessions ${n}`]} />
                                                <Legend />
                                                <Bar dataKey="2024" name="2024" fill={COLOR_2024} radius={[0, 2, 2, 0]} />
                                                <Bar dataKey="2025" name="2025" fill={COLOR_2025} radius={[0, 2, 2, 0]} />
                                            </BarChart>
                                        </ResponsiveContainer>
                                        <div className="overflow-x-auto">
                                            <table className="w-full text-sm">
                                                <thead>
                                                    <tr className="border-b text-left text-xs text-muted-foreground">
                                                        <th className="py-2 pr-4 font-medium">Secteur</th>
                                                        <th className="py-2 pr-4 text-right font-medium" style={{ color: COLOR_2024 }}>2024</th>
                                                        <th className="py-2 pr-4 text-right font-medium" style={{ color: COLOR_2025 }}>2025</th>
                                                        <th className="py-2 text-right font-medium">Évolution</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {(secteurs_compare ?? []).map(row => (
                                                        <tr key={row.famille} className="border-b last:border-0 hover:bg-muted/40">
                                                            <td className="py-2 pr-4 font-medium">{row.famille}</td>
                                                            <td className="py-2 pr-4 text-right tabular-nums text-slate-500">{fmtN(row[2024])}</td>
                                                            <td className="py-2 pr-4 text-right tabular-nums font-semibold text-blue-600">{fmtN(row[2025])}</td>
                                                            <td className="py-2 text-right"><EvoBadge value={row.variation} /></td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>
                                        </div>
                                    </CardContent>
                                </Card>
                            </>
                        )}
                    </>
                )}
                {/* Sources & Méthodologie */}
                <SourcesMethodologie />
            </div>
        </AppSidebarLayout>
    );
}
