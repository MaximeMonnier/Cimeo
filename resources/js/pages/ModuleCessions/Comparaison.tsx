import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
    ArrowRight,
    Download,
    GitCompareArrows,
    Loader2,
    RotateCcw,
    Scale,
    TrendingDown,
    TrendingUp,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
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

// ─── Composant principal ──────────────────────────────────────────────────────

export default function Comparaison() {
    const [mode, setMode] = useState<ViewMode>('2025');

    // ── État réconciliation (modes 2025 et 2024) ──────────────────────────────
    const [allSousTypes, setAllSousTypes] = useState<SousTypeItem[]>([]);
    const [sousTypesLoading, setSousTypesLoading] = useState(true);
    const [categories, setCategories] = useState<Record<CategoryKey, boolean>>({
        cession: true, location: true, apport: true, rectificatif: true,
    });
    const [dateMin, setDateMin] = useState('');
    const [dateMax, setDateMax] = useState('');
    const [formes, setFormes]   = useState<string[]>([]);
    const [tranches, setTranches] = useState<string[]>([]);
    const [includedKeys, setIncludedKeys] = useState<Set<string>>(new Set());
    const [stats, setStats]       = useState<StatsData | null>(null);
    const [statsLoading, setStatsLoading] = useState(false);
    const debounceTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

    // ── État comparaison ──────────────────────────────────────────────────────
    const [kpis, setKpis]       = useState<KpisData | null>(null);
    const [mensuel, setMensuel] = useState<MensuelRow[]>([]);
    const [secteurs, setSecteurs] = useState<SecteurRow[]>([]);
    const [compareLoading, setCompareLoading] = useState(false);

    // ── Chargement sous-types selon l'année ───────────────────────────────────
    useEffect(() => {
        if (mode === 'compare') return;
        setSousTypesLoading(true);
        setAllSousTypes([]);
        fetch(`/api/module-cessions/comparaison/sous-types?year=${mode}`, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then(r => r.json())
            .then((data: SousTypeItem[]) => {
                setAllSousTypes(data);
                setIncludedKeys(new Set(data.map(d => toKey(d.sous_type))));
            })
            .finally(() => setSousTypesLoading(false));
        // Reset filtres lors du changement d'année
        setCategories({ cession: true, location: true, apport: true, rectificatif: true });
        setDateMin(''); setDateMax('');
        setFormes([]); setTranches([]);
    }, [mode]);

    // ── Chargement stats réconciliation ──────────────────────────────────────
    const fetchStats = useCallback(() => {
        if (mode === 'compare' || sousTypesLoading) return;
        setStatsLoading(true);

        const params = new URLSearchParams({ year: mode });

        const allKeys = new Set(allSousTypes.map(d => toKey(d.sous_type)));
        const isAllIncluded = [...allKeys].every(k => includedKeys.has(k));
        if (!isAllIncluded) {
            for (const k of includedKeys) params.append('sous_types[]', k);
        }

        const actTypes: string[] = [];
        if (categories.cession) actTypes.push('cession');
        if (categories.location) actTypes.push('location');
        if (categories.apport) actTypes.push('apport');
        if (actTypes.length < 3) {
            actTypes.forEach(t => params.append('type_acte[]', t));
        }

        if (dateMin) params.set('date_min', dateMin);
        if (dateMax) params.set('date_max', dateMax);
        formes.forEach(f   => params.append('formes_juridiques[]', f));
        tranches.forEach(t => params.append('tranches_effectif[]', t));

        fetch(`/api/module-cessions/comparaison/stats?${params}`, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then(r => r.json())
            .then(setStats)
            .finally(() => setStatsLoading(false));
    }, [mode, sousTypesLoading, allSousTypes, includedKeys, categories, dateMin, dateMax, formes, tranches]);

    useEffect(() => {
        if (mode === 'compare') return;
        if (debounceTimer.current) clearTimeout(debounceTimer.current);
        debounceTimer.current = setTimeout(fetchStats, 300);
        return () => { if (debounceTimer.current) clearTimeout(debounceTimer.current); };
    }, [fetchStats, mode]);

    // ── Chargement données comparaison ────────────────────────────────────────
    useEffect(() => {
        if (mode !== 'compare') return;
        setCompareLoading(true);
        Promise.all([
            fetch('/api/module-cessions/comparaison/kpis').then(r => r.json()),
            fetch('/api/module-cessions/comparaison/mensuel').then(r => r.json()),
            fetch('/api/module-cessions/comparaison/secteurs').then(r => r.json()),
        ])
            .then(([k, m, s]) => {
                setKpis(k);
                setMensuel(m);
                setSecteurs(s);
            })
            .catch(e => console.error('Erreur comparaison', e))
            .finally(() => setCompareLoading(false));
    }, [mode]);

    // ── Helpers filtres ───────────────────────────────────────────────────────

    const toggleCategory = (cat: CategoryKey) => {
        const nextEnabled = !categories[cat];
        setCategories(prev => ({ ...prev, [cat]: nextEnabled }));
        const keysInCat = allSousTypes
            .filter(d => getSousTypeCategory(d.sous_type) === cat)
            .map(d => toKey(d.sous_type));
        setIncludedKeys(prev => {
            const next = new Set(prev);
            if (nextEnabled) { keysInCat.forEach(k => next.add(k)); }
            else             { keysInCat.forEach(k => next.delete(k)); }
            return next;
        });
    };

    const toggleSousType = (key: string) => {
        setIncludedKeys(prev => {
            const next = new Set(prev);
            if (next.has(key)) next.delete(key); else next.add(key);
            return next;
        });
    };

    const toggleMulti = (arr: string[], val: string, setter: (v: string[]) => void) => {
        setter(arr.includes(val) ? arr.filter(v => v !== val) : [...arr, val]);
    };

    const resetAll = () => {
        setCategories({ cession: true, location: true, apport: true, rectificatif: true });
        setIncludedKeys(new Set(allSousTypes.map(d => toKey(d.sous_type))));
        setDateMin(''); setDateMax('');
        setFormes([]); setTranches([]);
    };

    const getCategoryState = (cat: CategoryKey): 'all' | 'none' | 'partial' => {
        const keysInCat = allSousTypes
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
                            Module Cessions &rsaquo; Comparaison &amp; Réconciliation
                        </p>
                        <h1 className="text-2xl font-bold flex items-center gap-2">
                            {mode === 'compare'
                                ? <GitCompareArrows className="h-6 w-6 text-primary" />
                                : <Scale className="h-6 w-6 text-primary" />
                            }
                            {mode === 'compare'
                                ? 'Comparaison 2024 vs 2025'
                                : `Réconciliation Altares — ${mode}`
                            }
                        </h1>
                        <p className="text-sm text-muted-foreground mt-1">
                            {mode === 'compare'
                                ? 'Évolution annuelle des cessions BODACC vs références Altares.'
                                : `Comparez votre périmètre BODACC ${mode} avec la référence Altares (${fmtN(ALTARES_REF[+mode] ?? 0)} cessions).`
                            }
                        </p>
                    </div>

                    <div className="flex items-center gap-3">
                        {/* Sélecteur d'année / mode */}
                        <div className="flex rounded-lg border overflow-hidden">
                            {(['2025', '2024', 'compare'] as ViewMode[]).map((m) => (
                                <button
                                    key={m}
                                    onClick={() => setMode(m)}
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
                                        <p className="text-xs font-medium text-muted-foreground mb-2 uppercase tracking-wide">
                                            Type d'acte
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
                                                onChange={e => setDateMin(e.target.value)}
                                                className="w-full px-2.5 py-1.5 text-sm border rounded-md bg-background focus:outline-none focus:ring-2 focus:ring-ring"
                                            />
                                            <input
                                                type="month"
                                                value={dateMax}
                                                onChange={e => setDateMax(e.target.value)}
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
                                                    onClick={() => toggleMulti(formes, f, setFormes)}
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
                                                        onChange={() => toggleMulti(tranches, t.value, setTranches)}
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

                            {/* Comparaison côte à côte */}
                            <div className="grid grid-cols-2 gap-4">
                                <Card>
                                    <CardHeader className="pb-2">
                                        <div className="flex items-center justify-between">
                                            <CardTitle className="text-sm font-semibold">Données brutes BODACC</CardTitle>
                                            <Badge variant="secondary" className="text-xs">Périmètre large</Badge>
                                        </div>
                                    </CardHeader>
                                    <CardContent className="flex flex-col gap-3">
                                        <div>
                                            <p className="text-xs text-muted-foreground">Total cessions (type_annonce)</p>
                                            <p className="text-4xl font-bold tabular-nums">
                                                {stats ? fmtN(stats.brut_total) : '—'}
                                            </p>
                                        </div>
                                        <div className="text-xs text-muted-foreground italic border-t pt-3">
                                            Inclut toutes les ventes, locations-gérance, apports, rectificatifs.
                                        </div>
                                    </CardContent>
                                </Card>

                                <Card className={isAltaresScope ? 'border-green-400/50 bg-green-50/30' : 'border-primary/40 bg-primary/5'}>
                                    <CardHeader className="pb-2">
                                        <div className="flex items-center justify-between">
                                            <CardTitle className="text-sm font-semibold">Périmètre ajusté</CardTitle>
                                            {isAltaresScope
                                                ? <Badge className="bg-green-100 text-green-800 border-green-200 hover:bg-green-100 text-xs">Périmètre Altares</Badge>
                                                : <Badge variant="outline" className="text-xs">Périmètre personnalisé</Badge>
                                            }
                                        </div>
                                    </CardHeader>
                                    <CardContent className="flex flex-col gap-3">
                                        {statsLoading ? (
                                            <div className="flex items-center gap-2 text-muted-foreground py-4">
                                                <Loader2 className="h-5 w-5 animate-spin" />
                                                <span className="text-sm">Calcul en cours…</span>
                                            </div>
                                        ) : stats ? (
                                            <>
                                                <div>
                                                    <p className="text-xs text-muted-foreground">Total après filtres</p>
                                                    <p className={`text-4xl font-bold tabular-nums ${isAltaresScope ? 'text-green-700' : 'text-primary'}`}>
                                                        {fmtN(stats.ajuste_total)}
                                                    </p>
                                                </div>
                                                <div className="flex items-center gap-1.5 text-xs text-muted-foreground">
                                                    {stats.brut_total > stats.ajuste_total
                                                        ? <TrendingDown className="h-3.5 w-3.5 text-orange-500" />
                                                        : <TrendingUp className="h-3.5 w-3.5 text-blue-500" />
                                                    }
                                                    <span>
                                                        {stats.ecart_pct}% d'écart avec les données brutes
                                                        {' '}({fmtN(stats.brut_total - stats.ajuste_total)} annonces exclues)
                                                    </span>
                                                </div>
                                                {stats.altares_ref && stats.ecart_altares !== null && (
                                                    <div className="border-t pt-3 flex flex-col gap-1.5">
                                                        <div className="text-xs text-muted-foreground italic">
                                                            Référence Altares {mode} : <strong>{fmtN(stats.altares_ref)}</strong> cessions
                                                        </div>
                                                        <div className="flex items-center gap-2">
                                                            <EcartAltaresBadge ecart={stats.ecart_altares} ref={stats.altares_ref} />
                                                            <span className="text-xs text-muted-foreground">
                                                                ({Math.abs(stats.ecart_altares / stats.altares_ref * 100).toFixed(1)}%)
                                                            </span>
                                                        </div>
                                                    </div>
                                                )}
                                            </>
                                        ) : null}
                                    </CardContent>
                                </Card>
                            </div>

                            {/* Séparateur */}
                            {stats && !statsLoading && (
                                <div className="flex items-center justify-center gap-6 -my-2">
                                    <div className="flex-1 border-t border-dashed" />
                                    <div className="flex items-center gap-2 text-xs text-muted-foreground bg-background px-3 py-1 rounded-full border">
                                        <ArrowRight className="h-3.5 w-3.5" />
                                        <span>
                                            {fmtN(stats.brut_total - stats.ajuste_total)} annonces exclues ({stats.ecart_pct}%)
                                        </span>
                                    </div>
                                    <div className="flex-1 border-t border-dashed" />
                                </div>
                            )}

                            {/* Décomposition par sous-type */}
                            <Card>
                                <CardHeader className="pb-3">
                                    <CardTitle className="text-sm font-semibold">
                                        Décomposition par sous-type
                                        <span className="ml-2 text-xs font-normal text-muted-foreground">
                                            — cochez/décochez pour affiner le périmètre
                                        </span>
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="p-0">
                                    {sousTypesLoading ? (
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
                                                {allSousTypes.map(item => {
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
                        {compareLoading ? (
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
                                            <CardTitle className="text-sm font-medium text-muted-foreground">
                                                Écart Altares 2025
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
                                                    vs réf. {fmtN(kpis.years[2025].altares_ref!)}
                                                </div>
                                            )}
                                        </CardContent>
                                    </Card>
                                </div>

                                {/* Graphique mensuel */}
                                <Card>
                                    <CardHeader>
                                        <CardTitle>Évolution mensuelle — 2024 vs 2025</CardTitle>
                                    </CardHeader>
                                    <CardContent>
                                        {mensuel.every(r => r[2024] === 0) ? (
                                            <div className="flex h-48 items-center justify-center text-center text-sm text-muted-foreground">
                                                Données 2024 non disponibles.<br />
                                                Lancez : <code className="ml-1 rounded bg-muted px-1 py-0.5 font-mono text-xs">
                                                    php artisan bodacc:scan-year 2024 --resume
                                                </code>
                                            </div>
                                        ) : (
                                            <ResponsiveContainer width="100%" height={300}>
                                                <LineChart data={mensuel.map(r => ({ ...r, label: MONTH_LABELS[r.mois] ?? r.mois }))}>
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
                                            <BarChart data={secteurs} layout="vertical" margin={{ left: 120, right: 30, top: 4, bottom: 4 }}>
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
                                                    {secteurs.map(row => (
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
            </div>
        </AppSidebarLayout>
    );
}
