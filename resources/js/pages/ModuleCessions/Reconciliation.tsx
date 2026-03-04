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
    Loader2,
    RotateCcw,
    Scale,
    TrendingDown,
    TrendingUp,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';

// ─── Types ────────────────────────────────────────────────────────────────────

interface SousTypeItem {
    sous_type: string | null;
    label: string;
    count: number;
    pct: number;
}

interface StatsData {
    brut_total: number;
    ajuste_total: number;
    ecart_pct: number;
    ecart_altares: number;
    altares_ref: number;
    decomposition: SousTypeItem[];
}

// ─── Constantes ───────────────────────────────────────────────────────────────

const ALTARES_REF = 31700;

// Catégories d'analyse — pour les checkboxes de périmètre
type CategoryKey = 'cession' | 'location' | 'apport' | 'rectificatif';

const CATEGORIES: { key: CategoryKey; label: string; description: string }[] = [
    { key: 'cession',       label: 'Cessions de fonds',    description: 'vente_fonds, cession_fonds, annonce…' },
    { key: 'location',      label: 'Locations-gérance',    description: 'location, gérance…' },
    { key: 'apport',        label: 'Apports de fonds',     description: 'apport…' },
    { key: 'rectificatif',  label: 'Actes rectificatifs',  description: 'rectif…' },
];

const FORMES_OPTIONS = ['SARL', 'EURL', 'SAS', 'EI', 'AUTRES'];

const TRANCHES_OPTIONS = [
    { value: '0-9',    label: '0 – 9' },
    { value: '10-49',  label: '10 – 49' },
    { value: '50-249', label: '50 – 249' },
    { value: '+250',   label: '+250' },
    { value: 'NR',     label: 'Non renseigné' },
];

// Mappage sous_type → catégorie (front-end, basé sur le contenu du libellé)
function getSousTypeCategory(sousType: string | null): CategoryKey {
    if (!sousType) return 'cession';
    const s = sousType.toLowerCase();
    if (s.includes('rectif')) return 'rectificatif';
    if (s.includes('location') || s.includes('gérance') || s.includes('gerance')) return 'location';
    if (s.includes('apport')) return 'apport';
    return 'cession';
}

// Clé interne pour null → '__null__', sinon valeur brute
function toKey(sousType: string | null): string {
    return sousType ?? '__null__';
}

// ─── Helpers UI ───────────────────────────────────────────────────────────────

function EcartAltaresBadge({ ecart }: { ecart: number }) {
    const pct = Math.abs(ecart) / ALTARES_REF * 100;
    const color = pct < 5
        ? 'bg-green-100 text-green-800 border-green-200'
        : pct < 15
            ? 'bg-orange-100 text-orange-800 border-orange-200'
            : 'bg-red-100 text-red-800 border-red-200';

    return (
        <Badge className={`${color} hover:${color}`}>
            {ecart >= 0 ? '+' : ''}{ecart.toLocaleString('fr-FR')} vs Altares
        </Badge>
    );
}

function StatCard({
    title,
    value,
    badge,
    subline,
    highlight = false,
}: {
    title: string;
    value: number;
    badge?: React.ReactNode;
    subline?: React.ReactNode;
    highlight?: boolean;
}) {
    return (
        <Card className={highlight ? 'border-primary/40 bg-primary/5' : ''}>
            <CardContent className="pt-5 pb-4">
                <div className="flex items-start justify-between mb-1">
                    <span className="text-xs font-medium text-muted-foreground uppercase tracking-wide">{title}</span>
                    {badge}
                </div>
                <p className={`text-3xl font-bold tabular-nums ${highlight ? 'text-primary' : ''}`}>
                    {value.toLocaleString('fr-FR')}
                </p>
                {subline && <div className="mt-2 text-xs text-muted-foreground">{subline}</div>}
            </CardContent>
        </Card>
    );
}

// ─── Composant principal ──────────────────────────────────────────────────────

export default function Reconciliation() {
    // ── Données de référence (chargées une fois) ──────────────────────────────
    const [allSousTypes, setAllSousTypes] = useState<SousTypeItem[]>([]);
    const [sousTypesLoading, setSousTypesLoading] = useState(true);

    // ── État des filtres ──────────────────────────────────────────────────────
    const [categories, setCategories] = useState<Record<CategoryKey, boolean>>({
        cession: true, location: true, apport: true, rectificatif: true,
    });
    const [dateMin, setDateMin] = useState('');
    const [dateMax, setDateMax] = useState('');
    const [formes, setFormes]   = useState<string[]>([]);
    const [tranches, setTranches] = useState<string[]>([]);

    // includedKeys : ensemble des clés de sous_types sélectionnés
    // Initialisé à toutes les clés dès que allSousTypes est chargé
    const [includedKeys, setIncludedKeys] = useState<Set<string>>(new Set());

    // ── Stats (recalculées côté serveur) ─────────────────────────────────────
    const [stats, setStats]       = useState<StatsData | null>(null);
    const [statsLoading, setStatsLoading] = useState(false);

    const debounceTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

    // ── Chargement initial des sous-types ────────────────────────────────────
    useEffect(() => {
        fetch('/api/module-cessions/reconciliation/sous-types', {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then(r => r.json())
            .then((data: SousTypeItem[]) => {
                setAllSousTypes(data);
                setIncludedKeys(new Set(data.map(d => toKey(d.sous_type))));
            })
            .finally(() => setSousTypesLoading(false));
    }, []);

    // ── Fetch stats dès que les filtres changent (debounced 300ms) ───────────
    const fetchStats = useCallback(() => {
        if (sousTypesLoading) return;

        setStatsLoading(true);
        const params = new URLSearchParams();

        // Envoyer sous_types[] seulement si ce n'est pas "tout inclus"
        const allKeys = new Set(allSousTypes.map(d => toKey(d.sous_type)));
        const isAllIncluded = [...allKeys].every(k => includedKeys.has(k));
        if (!isAllIncluded) {
            for (const k of includedKeys) params.append('sous_types[]', k);
        }

        // type_acte[] : sous-filtre pour location/apport/cession dans les enregistrements annonce
        // (la DB ne distingue pas ces catégories dans sous_type — info dans bodacc_raw.fields.acte)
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

        fetch(`/api/module-cessions/reconciliation/stats?${params}`, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then(r => r.json())
            .then(setStats)
            .finally(() => setStatsLoading(false));
    }, [sousTypesLoading, allSousTypes, includedKeys, categories, dateMin, dateMax, formes, tranches]);

    useEffect(() => {
        if (debounceTimer.current) clearTimeout(debounceTimer.current);
        debounceTimer.current = setTimeout(fetchStats, 300);
        return () => { if (debounceTimer.current) clearTimeout(debounceTimer.current); };
    }, [fetchStats]);

    // ── Helpers filtres ───────────────────────────────────────────────────────

    const toggleCategory = (cat: CategoryKey) => {
        const nextEnabled = !categories[cat];
        setCategories(prev => ({ ...prev, [cat]: nextEnabled }));

        // Ajouter / retirer les sous_types de cette catégorie
        const keysInCat = allSousTypes
            .filter(d => getSousTypeCategory(d.sous_type) === cat)
            .map(d => toKey(d.sous_type));

        setIncludedKeys(prev => {
            const next = new Set(prev);
            if (nextEnabled) {
                keysInCat.forEach(k => next.add(k));
            } else {
                keysInCat.forEach(k => next.delete(k));
            }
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

    // Périmètre Altares = seulement "cession" actif, sans location/apport/rectif
    const isAltaresScope = (
        categories.cession && !categories.location &&
        !categories.apport && !categories.rectificatif &&
        formes.length === 0 && tranches.length === 0 && !dateMin && !dateMax
    );

    // Badge de catégorie pour la check-box : checked / partial / unchecked
    const getCategoryState = (cat: CategoryKey): 'all' | 'none' | 'partial' => {
        const keysInCat = allSousTypes
            .filter(d => getSousTypeCategory(d.sous_type) === cat)
            .map(d => toKey(d.sous_type));
        // Pour les catégories sans sous_types en DB (location, apport), on se base sur categories[]
        if (keysInCat.length === 0) return categories[cat] ? 'all' : 'none';
        const included = keysInCat.filter(k => includedKeys.has(k));
        if (included.length === 0) return 'none';
        if (included.length === keysInCat.length) return 'all';
        return 'partial';
    };

    // URL d'export avec filtres courants
    const exportParams = new URLSearchParams();
    for (const k of includedKeys) exportParams.append('sous_types[]', k);
    if (dateMin) exportParams.set('date_min', dateMin);
    if (dateMax) exportParams.set('date_max', dateMax);
    formes.forEach(f   => exportParams.append('formes_juridiques[]', f));
    tranches.forEach(t => exportParams.append('tranches_effectif[]', t));
    const exportUrl = `/api/module-cessions/reconciliation/export?${exportParams}`;

    // ─── Render ───────────────────────────────────────────────────────────────
    return (
        <AppSidebarLayout>
            <div className="flex flex-col gap-6 p-6">

                {/* En-tête */}
                <div className="flex items-start justify-between">
                    <div>
                        <p className="text-xs text-muted-foreground mb-1">
                            Module Cessions &rsaquo; Réconciliation Altares
                        </p>
                        <h1 className="text-2xl font-bold flex items-center gap-2">
                            <Scale className="h-6 w-6 text-primary" />
                            Réconciliation Altares
                        </h1>
                        <p className="text-sm text-muted-foreground mt-1">
                            Comparez votre périmètre BODACC avec la référence Altares 2024 (31 700 cessions).
                        </p>
                    </div>
                    <Button variant="outline" size="sm" onClick={() => window.location.href = exportUrl}>
                        <Download className="h-4 w-4 mr-1.5" />
                        Exporter cette sélection
                    </Button>
                </div>

                {/* Layout principal : filtre gauche + contenu droite */}
                <div className="flex gap-6 items-start">

                    {/* ── COMPOSANT 1 : Panneau filtres ─────────────────── */}
                    <aside className="w-72 shrink-0 flex flex-col gap-4">
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="text-sm font-semibold">Définir le périmètre</CardTitle>
                            </CardHeader>
                            <CardContent className="flex flex-col gap-5">

                                {/* Catégories */}
                                <div>
                                    <p className="text-xs font-medium text-muted-foreground mb-2 uppercase tracking-wide">
                                        Type d'acte
                                    </p>
                                    <div className="flex flex-col gap-2">
                                        {CATEGORIES.map(cat => {
                                            const state = getCategoryState(cat.key);
                                            return (
                                                <label
                                                    key={cat.key}
                                                    className="flex items-start gap-2 cursor-pointer group"
                                                >
                                                    <input
                                                        type="checkbox"
                                                        className="mt-0.5 h-4 w-4 rounded border-border accent-primary"
                                                        checked={state === 'all'}
                                                        ref={el => {
                                                            if (el) el.indeterminate = state === 'partial';
                                                        }}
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

                                {/* Période */}
                                <div>
                                    <p className="text-xs font-medium text-muted-foreground mb-2 uppercase tracking-wide">
                                        Période
                                    </p>
                                    <div className="flex flex-col gap-1.5">
                                        <input
                                            type="month"
                                            value={dateMin}
                                            onChange={e => setDateMin(e.target.value)}
                                            placeholder="De"
                                            className="w-full px-2.5 py-1.5 text-sm border rounded-md bg-background focus:outline-none focus:ring-2 focus:ring-ring"
                                        />
                                        <input
                                            type="month"
                                            value={dateMax}
                                            onChange={e => setDateMax(e.target.value)}
                                            placeholder="À"
                                            className="w-full px-2.5 py-1.5 text-sm border rounded-md bg-background focus:outline-none focus:ring-2 focus:ring-ring"
                                        />
                                    </div>
                                </div>

                                {/* Forme juridique */}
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

                                {/* Tranche effectif */}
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

                                {/* Reset */}
                                <Button variant="ghost" size="sm" onClick={resetAll} className="w-full text-xs text-muted-foreground">
                                    <RotateCcw className="h-3.5 w-3.5 mr-1.5" />
                                    Réinitialiser
                                </Button>
                            </CardContent>
                        </Card>
                    </aside>

                    {/* ── Contenu principal ─────────────────────────────── */}
                    <div className="flex-1 flex flex-col gap-6 min-w-0">

                        {/* ── COMPOSANT 2 : Comparaison côte à côte ─────── */}
                        <div className="grid grid-cols-2 gap-4">
                            {/* Colonne gauche — Données brutes (fixe) */}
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
                                            {stats ? stats.brut_total.toLocaleString('fr-FR') : '—'}
                                        </p>
                                    </div>
                                    <div className="text-xs text-muted-foreground italic border-t pt-3">
                                        Inclut toutes les ventes, locations-gérance, apports, rectificatifs.
                                    </div>
                                </CardContent>
                            </Card>

                            {/* Colonne droite — Périmètre ajusté (dynamique) */}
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
                                                    {stats.ajuste_total.toLocaleString('fr-FR')}
                                                </p>
                                            </div>

                                            {/* Écart vs brut */}
                                            <div className="flex items-center gap-1.5 text-xs text-muted-foreground">
                                                {stats.brut_total > stats.ajuste_total
                                                    ? <TrendingDown className="h-3.5 w-3.5 text-orange-500" />
                                                    : <TrendingUp className="h-3.5 w-3.5 text-blue-500" />
                                                }
                                                <span>
                                                    {stats.ecart_pct}% d'écart avec les données brutes
                                                    {' '}({(stats.brut_total - stats.ajuste_total).toLocaleString('fr-FR')} annonces exclues)
                                                </span>
                                            </div>

                                            {/* Ligne de référence Altares */}
                                            <div className="border-t pt-3 flex flex-col gap-1.5">
                                                <div className="text-xs text-muted-foreground italic">
                                                    Référence Altares 2024 : <strong>31 700</strong> cessions
                                                </div>
                                                <div className="flex items-center gap-2">
                                                    <EcartAltaresBadge ecart={stats.ecart_altares} />
                                                    <span className="text-xs text-muted-foreground">
                                                        ({Math.abs(stats.ecart_altares / ALTARES_REF * 100).toFixed(1)}%)
                                                    </span>
                                                </div>
                                            </div>
                                        </>
                                    ) : null}
                                </CardContent>
                            </Card>
                        </div>

                        {/* Flèche de comparaison */}
                        {stats && !statsLoading && (
                            <div className="flex items-center justify-center gap-6 -my-2">
                                <div className="flex-1 border-t border-dashed" />
                                <div className="flex items-center gap-2 text-xs text-muted-foreground bg-background px-3 py-1 rounded-full border">
                                    <ArrowRight className="h-3.5 w-3.5" />
                                    <span>
                                        {(stats.brut_total - stats.ajuste_total).toLocaleString('fr-FR')} annonces exclues
                                        {' '}({stats.ecart_pct}%)
                                    </span>
                                </div>
                                <div className="flex-1 border-t border-dashed" />
                            </div>
                        )}

                        {/* ── COMPOSANT 3 : Décomposition par sous-type ─── */}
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
                                                        <TableCell className="font-mono text-sm">
                                                            {item.label}
                                                        </TableCell>
                                                        <TableCell>
                                                            <span className="text-xs text-muted-foreground">{catLabel}</span>
                                                        </TableCell>
                                                        <TableCell className="text-right font-medium tabular-nums">
                                                            {item.count.toLocaleString('fr-FR')}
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
            </div>
        </AppSidebarLayout>
    );
}
