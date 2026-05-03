import { router } from '@inertiajs/react';
import { useState } from 'react';
import { BarChart, Bar, XAxis, YAxis, Tooltip, ResponsiveContainer, Cell, ReferenceLine, LabelList } from 'recharts';
import { Badge } from '@/components/ui/badge';
import SourcesMethodologie from '@/components/module-cessions/SourcesMethodologie';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import SecteurBarChart, { SecteurData, getFamilleColor } from '@/components/module-cessions/SecteurBarChart';
import SecteurLineChart, { MensuelData } from '@/components/module-cessions/SecteurLineChart';
import DepartementMapCessions, { CarteData } from '@/components/module-cessions/DepartementMapCessions';
import { familleColor } from '@/utils/nafUtils';

type NafCodeRow = {
    code: string;
    label: string;
    famille: string;
    count: number;
    pct: number;
};

type TypeActe = '' | 'vente' | 'location_gerance' | 'apport';

const TYPE_ACTE_OPTIONS: { value: TypeActe; label: string; title?: string }[] = [
    { value: '',               label: 'Tous types' },
    { value: 'vente',         label: 'Vente / achat' },
    { value: 'location_gerance', label: 'Location gérance', title: 'Achat par locataire-gérant' },
    { value: 'apport',        label: 'Apport de fonds' },
];

function VariationBadge({ value }: { value: number | null }) {
    if (value === null) return <span className="text-muted-foreground text-xs">—</span>;
    const positive = value >= 0;
    return (
        <span className={`text-xs font-medium ${positive ? 'text-green-600' : 'text-red-600'}`}>
            {positive ? '+' : ''}{value}%
        </span>
    );
}

// ─── Types locaux ─────────────────────────────────────────────────────────────

type AgeBucket = { bucket: number; label: string; count: number };

type AgeDirigeants = {
    global: {
        age_moyen: number | null;
        age_moins_45: number;
        age_45_54: number;
        age_55_64: number;
        age_65_plus: number;
        avec_age: number;
    };
    par_famille: { famille: string; age_moyen: number; age_senior: number; avec_age: number; pct_senior: number }[];
    couverture_pct: number;
};

// ─── Types page ──────────────────────────────────────────────────────────────

interface AnalyseSectoriellePage {
    secteurs:        { data: SecteurData[] };
    mensuel:         { data: MensuelData[] };
    carte:           { data: CarteData[] };
    naf_codes:       { data: NafCodeRow[] };
    age:             { data: AgeBucket[] };
    age_dirigeants:  AgeDirigeants;
    filters: {
        year: number; type_acte: TypeActe;
        famille: string | null; departement: string | null;
        date_min: string; date_max: string;
        cession_type: 'judiciaire' | 'amiable' | null;
    };
}

const YEARS = [0, 2022, 2023, 2024, 2025] as const;
type Year = typeof YEARS[number];

export default function AnalyseSectorielle({ secteurs, mensuel, carte, naf_codes, age, age_dirigeants, filters: initialFilters }: AnalyseSectoriellePage) {
    const [year,            setYear]           = useState<Year>((initialFilters.year as Year) ?? 0);
    const [typeActe,        setTypeActe]       = useState<TypeActe>(initialFilters.type_acte);
    const [cessionType,     setCessionType]    = useState<'judiciaire' | 'amiable' | ''>((initialFilters.cession_type as 'judiciaire' | 'amiable') ?? '');
    const [selectedFamille, setSelectedFamille] = useState<string | null>(initialFilters.famille);
    const [selectedDept,    setSelectedDept]   = useState<string | null>(initialFilters.departement);
    const [dateMin,         setDateMin]        = useState(initialFilters.date_min ?? '');
    const [dateMax,         setDateMax]        = useState(initialFilters.date_max ?? '');
    const [isLoading,       setIsLoading]      = useState(false);

    const doVisit = (updates?: { year?: Year; typeActe?: TypeActe; cessionType?: 'judiciaire' | 'amiable' | ''; famille?: string | null; dept?: string | null; dateMin?: string; dateMax?: string }) => {
        const y    = updates?.year        !== undefined ? updates.year : year;
        const ta   = updates?.typeActe    ?? typeActe;
        const ct   = updates?.cessionType !== undefined ? updates.cessionType : cessionType;
        const fam  = updates?.famille     !== undefined ? updates.famille : selectedFamille;
        const dept = updates?.dept        !== undefined ? updates.dept    : selectedDept;
        const dMin = updates?.dateMin     ?? dateMin;
        const dMax = updates?.dateMax     ?? dateMax;

        const params = new URLSearchParams();
        // year=0 signifie "toutes les années" — pas besoin de le passer (défaut serveur)
        if (y > 0) params.set('year', String(y));
        if (ta)   params.set('type_acte',    ta);
        if (ct)   params.set('cession_type', ct);
        if (fam)  params.set('famille',      fam);
        if (dept) params.set('departement',  dept);
        if (dMin) params.set('date_min',     dMin);
        if (dMax) params.set('date_max',     dMax);

        const qs  = params.toString();
        const url = '/module-cessions/analyse-sectorielle' + (qs ? '?' + qs : '');

        router.visit(url, {
            only: ['secteurs', 'mensuel', 'carte', 'naf_codes', 'age', 'age_dirigeants', 'filters'],
            preserveState: true,
            preserveScroll: true,
            onStart:  () => setIsLoading(true),
            onFinish: () => setIsLoading(false),
        });
    };

    // ── Handlers ──────────────────────────────────────────────────────────
    const handleSelectFamille = (famille: string | null) => {
        const newDept = famille !== selectedFamille ? null : selectedDept;
        setSelectedFamille(famille);
        if (famille !== selectedFamille) setSelectedDept(null);
        doVisit({ famille, dept: newDept });
    };

    const handleSelectDept = (dept: string | null) => {
        setSelectedDept(dept);
        doVisit({ dept });
    };

    const total = (secteurs.data ?? []).reduce((s, d) => s + d.count, 0);

    return (
        <AppSidebarLayout>
            <div className="flex flex-col gap-0 p-6">
            {/* ── Header ─────────────────────────────────────────────────── */}
            <div className="flex flex-wrap items-center gap-4 mb-6">
                <div>
                    <p className="text-xs text-muted-foreground mb-1">
                        Module Cessions &rsaquo; Analyse Sectorielle
                    </p>
                    <h1 className="text-2xl font-bold">
                        Analyse Sectorielle — {year === 0 ? '2022–2025' : year}
                    </h1>
                    <p className="text-sm text-muted-foreground mt-0.5">
                        Répartition des cessions de fonds par secteur NAF
                    </p>
                </div>

                {/* Sélecteur d'année */}
                <div className="flex rounded-lg border overflow-hidden ml-auto">
                    {([0, 2022, 2023, 2024, 2025] as const).map(y => (
                        <button
                            key={y}
                            onClick={() => { setYear(y); setSelectedFamille(null); setSelectedDept(null); doVisit({ year: y, famille: null, dept: null }); }}
                            className={`px-3 py-1.5 text-sm font-medium transition-colors ${
                                year === y
                                    ? 'bg-primary text-primary-foreground'
                                    : 'hover:bg-muted text-muted-foreground'
                            }`}
                        >
                            {y === 0 ? 'Toutes' : y}
                        </button>
                    ))}
                </div>

                {/* Radios type d'acte */}
                <div className="flex items-center gap-1 flex-wrap">
                    <span className="text-xs text-muted-foreground mr-1">Type d'acte :</span>
                    {TYPE_ACTE_OPTIONS.map(opt => (
                        <label
                            key={opt.value}
                            title={opt.title}
                            className={`flex items-center gap-1.5 text-xs px-2.5 py-1 rounded-full border cursor-pointer transition-colors select-none ${
                                typeActe === opt.value
                                    ? 'bg-primary text-primary-foreground border-primary'
                                    : 'border-border text-muted-foreground hover:text-foreground hover:border-foreground/40'
                            }`}
                        >
                            <input
                                type="radio"
                                name="type_acte"
                                value={opt.value}
                                checked={typeActe === opt.value}
                                onChange={() => { setTypeActe(opt.value); doVisit({ typeActe: opt.value }); }}
                                className="sr-only"
                            />
                            {opt.label}
                        </label>
                    ))}
                </div>

                {/* Filtre cession_type */}
                <div className="flex items-center gap-1 flex-wrap">
                    <span className="text-xs text-muted-foreground mr-1">Cession :</span>
                    {([
                        { value: '' as const,           label: 'Toutes' },
                        { value: 'judiciaire' as const, label: 'Judiciaire' },
                        { value: 'amiable' as const,    label: 'Amiable' },
                    ] as const).map(opt => (
                        <label
                            key={opt.value}
                            className={`flex items-center gap-1.5 text-xs px-2.5 py-1 rounded-full border cursor-pointer transition-colors select-none ${
                                cessionType === opt.value
                                    ? 'bg-primary text-primary-foreground border-primary'
                                    : 'border-border text-muted-foreground hover:text-foreground hover:border-foreground/40'
                            }`}
                        >
                            <input
                                type="radio"
                                name="cession_type_analyse"
                                value={opt.value}
                                checked={cessionType === opt.value}
                                onChange={() => { setCessionType(opt.value); doVisit({ cessionType: opt.value }); }}
                                className="sr-only"
                            />
                            {opt.label}
                        </label>
                    ))}
                </div>

                {/* Filtres date */}
                <div className="flex items-center gap-2">
                    <label className="text-xs text-muted-foreground">Période :</label>
                    <input
                        type="month"
                        value={dateMin}
                        onChange={e => { setDateMin(e.target.value); doVisit({ dateMin: e.target.value }); }}
                        className="text-xs border rounded px-2 py-1 bg-background h-8"
                        placeholder="Début"
                    />
                    <span className="text-muted-foreground text-xs">→</span>
                    <input
                        type="month"
                        value={dateMax}
                        onChange={e => { setDateMax(e.target.value); doVisit({ dateMax: e.target.value }); }}
                        className="text-xs border rounded px-2 py-1 bg-background h-8"
                        placeholder="Fin"
                    />
                    {(dateMin || dateMax) && (
                        <button
                            onClick={() => { setDateMin(''); setDateMax(''); doVisit({ dateMin: '', dateMax: '' }); }}
                            className="text-xs text-muted-foreground hover:text-foreground underline"
                        >
                            Effacer
                        </button>
                    )}
                </div>
            </div>

            {/* Active filters */}
            {(selectedFamille || selectedDept) && (
                <div className="flex flex-wrap gap-2 mb-4">
                    {selectedFamille && (
                        <Badge
                            variant="secondary"
                            className="gap-1 cursor-pointer"
                            onClick={() => handleSelectFamille(null)}
                        >
                            <span
                                className="inline-block w-2 h-2 rounded-full"
                                style={{ background: getFamilleColor(selectedFamille) }}
                            />
                            {selectedFamille}
                            <span className="ml-1 opacity-60">×</span>
                        </Badge>
                    )}
                    {selectedDept && (
                        <Badge
                            variant="secondary"
                            className="gap-1 cursor-pointer"
                            onClick={() => handleSelectDept(null)}
                        >
                            Dép. {selectedDept}
                            <span className="ml-1 opacity-60">×</span>
                        </Badge>
                    )}
                    <button
                        onClick={() => { setSelectedFamille(null); setSelectedDept(null); doVisit({ famille: null, dept: null }); }}
                        className="text-xs text-muted-foreground hover:text-foreground underline"
                    >
                        Réinitialiser les filtres
                    </button>
                </div>
            )}

            {/* ── Row 1 : Bar chart + Carte ──────────────────────────────── */}
            <div className="grid grid-cols-1 lg:grid-cols-5 gap-4 mb-4">
                <Card className="lg:col-span-2">
                    <CardHeader className="pb-2">
                        <CardTitle className="text-sm font-medium">
                            Top secteurs
                            {isLoading && <span className="ml-2 text-xs text-muted-foreground font-normal">Chargement…</span>}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="pt-0">
                        {(secteurs.data ?? []).length > 0 ? (
                            <SecteurBarChart
                                data={secteurs.data}
                                selectedFamille={selectedFamille}
                                onSelect={handleSelectFamille}
                            />
                        ) : (
                            !isLoading && (
                                <div className="h-80 flex items-center justify-center text-sm text-muted-foreground">
                                    Aucune donnée
                                </div>
                            )
                        )}
                    </CardContent>
                </Card>

                <Card className="lg:col-span-3">
                    <CardHeader className="pb-2">
                        <CardTitle className="text-sm font-medium">
                            Répartition géographique
                            {selectedFamille && (
                                <span className="ml-2 text-xs font-normal text-muted-foreground">
                                    — filtré sur {selectedFamille}
                                </span>
                            )}
                            {selectedDept && (
                                <Badge variant="outline" className="ml-2 text-xs font-normal">
                                    Dép. {selectedDept} sélectionné
                                </Badge>
                            )}
                            {isLoading && <span className="ml-2 text-xs text-muted-foreground font-normal">Chargement…</span>}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="pt-0">
                        <DepartementMapCessions
                            data={carte.data ?? []}
                            selectedFamille={selectedFamille}
                            selectedDept={selectedDept}
                            onSelectDept={handleSelectDept}
                        />
                    </CardContent>
                </Card>
            </div>

            {/* ── Row 2 : Évolution mensuelle ────────────────────────────── */}
            <Card className="mb-4">
                <CardHeader className="pb-2">
                    <CardTitle className="text-sm font-medium">
                        Évolution mensuelle
                        {selectedFamille && (
                            <span className="ml-2 text-xs font-normal text-muted-foreground">
                                — {selectedFamille}
                            </span>
                        )}
                        {isLoading && <span className="ml-2 text-xs text-muted-foreground font-normal">Chargement…</span>}
                    </CardTitle>
                </CardHeader>
                <CardContent className="pt-0">
                    {(mensuel.data ?? []).length > 0 ? (
                        <SecteurLineChart
                            data={mensuel.data}
                            selectedFamille={selectedFamille}
                        />
                    ) : (
                        !isLoading && (
                            <div className="h-64 flex items-center justify-center text-sm text-muted-foreground">
                                Aucune donnée
                            </div>
                        )
                    )}
                </CardContent>
            </Card>

            {/* ── Row 3 : Tableau détail ─────────────────────────────────── */}
            <Card>
                <CardHeader className="pb-2">
                    <div className="flex items-center justify-between">
                        <CardTitle className="text-sm font-medium">
                            Détail par secteur
                        </CardTitle>
                        {total > 0 && (
                            <span className="text-xs text-muted-foreground">
                                Total : {total.toLocaleString('fr-FR')} cessions
                            </span>
                        )}
                    </div>
                </CardHeader>
                <CardContent className="pt-0">
                    {(secteurs.data ?? []).length === 0 && !isLoading ? (
                        <div className="py-8 text-center text-sm text-muted-foreground">Aucune donnée</div>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b text-left">
                                        <th className="pb-2 font-medium text-muted-foreground pr-4">Secteur</th>
                                        <th className="pb-2 font-medium text-muted-foreground text-right pr-4">Volume</th>
                                        <th className="pb-2 font-medium text-muted-foreground text-right pr-4">% total</th>
                                        <th className="pb-2 font-medium text-muted-foreground pr-4">Top département</th>
                                        <th className="pb-2 font-medium text-muted-foreground text-right pr-4">Capital moy.</th>
                                        <th className="pb-2 font-medium text-muted-foreground text-right pr-4">Prix moy.</th>
                                        <th className="pb-2 font-medium text-muted-foreground text-right pr-4">INPI %</th>
                                        <th className="pb-2 font-medium text-muted-foreground text-right pr-4">Opp. Reprise</th>
                                        <th className="pb-2 font-medium text-muted-foreground text-right pr-4">Score moy.</th>
                                        <th className="pb-2 font-medium text-muted-foreground text-right">Var. mensuelle</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {[...(secteurs.data ?? [])]
                                        .sort((a, b) => b.count - a.count)
                                        .map(row => {
                                            const isSelected = selectedFamille === row.famille;
                                            const isDimmed = selectedFamille && !isSelected;
                                            const capitalMoy = row.capital_moyen;
                                            const capitalStr = capitalMoy == null ? '—'
                                                : capitalMoy >= 1_000_000
                                                    ? (capitalMoy / 1_000_000).toLocaleString('fr-FR', { maximumFractionDigits: 1 }) + ' M€'
                                                : capitalMoy >= 1_000
                                                    ? Math.round(capitalMoy / 1_000).toLocaleString('fr-FR') + ' k€'
                                                    : capitalMoy.toLocaleString('fr-FR') + ' €';
                                            return (
                                                <tr
                                                    key={row.famille}
                                                    className={`border-b last:border-0 cursor-pointer transition-colors hover:bg-muted/40 ${
                                                        isDimmed ? 'opacity-40' : ''
                                                    } ${isSelected ? 'bg-muted/60' : ''}`}
                                                    onClick={() => handleSelectFamille(isSelected ? null : row.famille)}
                                                >
                                                    <td className="py-2.5 pr-4">
                                                        <div className="flex items-center gap-2">
                                                            <span
                                                                className="inline-block w-2.5 h-2.5 rounded-full flex-shrink-0"
                                                                style={{ background: getFamilleColor(row.famille) }}
                                                            />
                                                            <span className={isSelected ? 'font-medium' : ''}>
                                                                {row.famille}
                                                            </span>
                                                        </div>
                                                    </td>
                                                    <td className="py-2.5 text-right pr-4 tabular-nums">
                                                        {row.count.toLocaleString('fr-FR')}
                                                        {((row.judiciaire_cnt ?? 0) > 0 || (row.amiable_cnt ?? 0) > 0) && (
                                                            <div className="flex gap-1 justify-end mt-0.5">
                                                                {(row.judiciaire_cnt ?? 0) > 0 && (
                                                                    <span className="text-xs text-red-600 tabular-nums">{row.judiciaire_cnt}J</span>
                                                                )}
                                                                {(row.amiable_cnt ?? 0) > 0 && (
                                                                    <span className="text-xs text-green-600 tabular-nums">{row.amiable_cnt}A</span>
                                                                )}
                                                            </div>
                                                        )}
                                                    </td>
                                                    <td className="py-2.5 text-right pr-4 tabular-nums text-muted-foreground">
                                                        {row.pct}%
                                                    </td>
                                                    <td className="py-2.5 pr-4">
                                                        {row.top_departement ? (
                                                            <button
                                                                className="text-primary hover:underline text-xs"
                                                                onClick={e => {
                                                                    e.stopPropagation();
                                                                    handleSelectDept(
                                                                        selectedDept === row.top_departement
                                                                            ? null
                                                                            : row.top_departement
                                                                    );
                                                                }}
                                                            >
                                                                Dép. {row.top_departement}
                                                            </button>
                                                        ) : (
                                                            <span className="text-muted-foreground">—</span>
                                                        )}
                                                    </td>
                                                    <td className="py-2.5 text-right pr-4 tabular-nums text-muted-foreground text-xs">
                                                        {capitalStr}
                                                    </td>
                                                    <td className="py-2.5 text-right pr-4 tabular-nums text-xs">
                                                        {row.prix_moyen != null ? (
                                                            <span className="text-green-700 dark:text-green-400 font-medium">
                                                                {row.prix_moyen >= 1_000_000
                                                                    ? (row.prix_moyen / 1_000_000).toLocaleString('fr-FR', { maximumFractionDigits: 1 }) + ' M€'
                                                                    : row.prix_moyen >= 1_000
                                                                        ? Math.round(row.prix_moyen / 1_000).toLocaleString('fr-FR') + ' k€'
                                                                        : row.prix_moyen.toLocaleString('fr-FR') + ' €'}
                                                            </span>
                                                        ) : (
                                                            <span className="text-muted-foreground/40">—</span>
                                                        )}
                                                    </td>
                                                    <td className="py-2.5 text-right pr-4">
                                                        {row.inpi_pct != null ? (
                                                            <div className="flex items-center justify-end gap-1.5">
                                                                <div className="w-12 h-1.5 rounded-full bg-muted overflow-hidden">
                                                                    <div
                                                                        className="h-full bg-purple-400 rounded-full"
                                                                        style={{ width: `${row.inpi_pct}%` }}
                                                                    />
                                                                </div>
                                                                <span className="text-xs tabular-nums text-purple-700 font-medium">
                                                                    {row.inpi_pct}%
                                                                </span>
                                                            </div>
                                                        ) : (
                                                            <span className="text-muted-foreground text-xs">—</span>
                                                        )}
                                                    </td>
                                                    <td className="py-2.5 text-right pr-4">
                                                        {row.reprise_sector_filter ? (
                                                            <a
                                                                href={`/opportunites?naf_prefix=${row.reprise_sector_filter}`}
                                                                onClick={e => e.stopPropagation()}
                                                                className="inline-flex items-center gap-1"
                                                            >
                                                                {(row.reprise_count ?? 0) > 0 ? (
                                                                    <Badge className="bg-green-100 text-green-800 border-green-200 hover:bg-green-200 text-xs tabular-nums">
                                                                        {row.reprise_count}
                                                                    </Badge>
                                                                ) : (
                                                                    <span className="text-muted-foreground text-xs">0</span>
                                                                )}
                                                            </a>
                                                        ) : (
                                                            <span className="text-muted-foreground text-xs">
                                                                {row.reprise_count ?? 0}
                                                            </span>
                                                        )}
                                                    </td>
                                                    <td className="py-2.5 text-right pr-4">
                                                        {row.reprise_avg_score != null ? (
                                                            <span className="text-xs tabular-nums font-medium">
                                                                {row.reprise_avg_score}
                                                                <span className="text-muted-foreground font-normal">/100</span>
                                                            </span>
                                                        ) : (
                                                            <span className="text-muted-foreground text-xs">—</span>
                                                        )}
                                                    </td>
                                                    <td className="py-2.5 text-right">
                                                        <VariationBadge value={row.variation_mensuelle} />
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                </tbody>
                            </table>
                        </div>
                    )}
                </CardContent>
            </Card>
            {/* ── Row 4 : Drilldown codes NAF ───────────────────────────── */}
            <Card className="mt-4">
                <CardHeader className="pb-2">
                    <div className="flex items-center justify-between flex-wrap gap-2">
                        <CardTitle className="text-sm font-medium flex items-center gap-2">
                            {selectedFamille ? (
                                <>
                                    <span
                                        className="inline-block w-2.5 h-2.5 rounded-full flex-shrink-0"
                                        style={{ background: familleColor(selectedFamille) }}
                                    />
                                    Codes NAF — {selectedFamille}
                                </>
                            ) : (
                                'Top codes NAF (toutes familles)'
                            )}
                            {isLoading && (
                                <span className="ml-2 text-xs text-muted-foreground font-normal">Chargement…</span>
                            )}
                        </CardTitle>
                        <span className="text-xs text-muted-foreground">
                            {selectedFamille
                                ? 'Cliquez sur une famille dans le tableau pour filtrer'
                                : 'Sélectionnez une famille pour voir le détail'}
                        </span>
                    </div>
                </CardHeader>
                <CardContent className="pt-0">
                    {(naf_codes.data ?? []).length === 0 && !isLoading ? (
                        <div className="py-6 text-center text-sm text-muted-foreground">Aucune donnée</div>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b text-left">
                                        <th className="pb-2 font-medium text-muted-foreground w-24">Code NAF</th>
                                        <th className="pb-2 font-medium text-muted-foreground">Activité</th>
                                        {!selectedFamille && (
                                            <th className="pb-2 font-medium text-muted-foreground">Famille</th>
                                        )}
                                        <th className="pb-2 font-medium text-muted-foreground text-right pr-4">Volume</th>
                                        <th className="pb-2 font-medium text-muted-foreground text-right">% du groupe</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {(naf_codes.data ?? []).map((row) => {
                                        const color = familleColor(row.famille);
                                        const barWidth = Math.min(100, row.pct * (selectedFamille ? 2 : 5));
                                        return (
                                            <tr key={row.code} className="border-b last:border-0 hover:bg-muted/30 transition-colors">
                                                <td className="py-2 pr-3">
                                                    <code className="text-xs bg-muted px-1.5 py-0.5 rounded font-mono text-foreground">
                                                        {row.code}
                                                    </code>
                                                </td>
                                                <td className="py-2 pr-4">
                                                    <span className="text-sm">{row.label}</span>
                                                </td>
                                                {!selectedFamille && (
                                                    <td className="py-2 pr-4">
                                                        <button
                                                            className="flex items-center gap-1.5 text-xs hover:underline"
                                                            onClick={() => handleSelectFamille(row.famille)}
                                                        >
                                                            <span
                                                                className="inline-block w-2 h-2 rounded-full flex-shrink-0"
                                                                style={{ background: familleColor(row.famille) }}
                                                            />
                                                            {row.famille}
                                                        </button>
                                                    </td>
                                                )}
                                                <td className="py-2 text-right pr-4 tabular-nums font-medium">
                                                    {row.count.toLocaleString('fr-FR')}
                                                </td>
                                                <td className="py-2 text-right">
                                                    <div className="flex items-center justify-end gap-2">
                                                        <div className="w-20 h-1.5 rounded-full bg-muted overflow-hidden">
                                                            <div
                                                                className="h-full rounded-full transition-all"
                                                                style={{
                                                                    width: `${barWidth}%`,
                                                                    background: color,
                                                                }}
                                                            />
                                                        </div>
                                                        <span className="text-xs tabular-nums text-muted-foreground w-10 text-right">
                                                            {row.pct}%
                                                        </span>
                                                    </div>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}
                </CardContent>
            </Card>

            {/* ── Row 5 : Âge à la cession ──────────────────────────────── */}
            <Card className="mt-4">
                <CardHeader className="pb-2">
                    <CardTitle className="text-sm font-medium flex items-center gap-2">
                        Âge de l'entreprise au moment de la cession
                        {isLoading && <span className="text-xs text-muted-foreground font-normal">Chargement…</span>}
                    </CardTitle>
                    <p className="text-xs text-muted-foreground">
                        Durée entre la création (SIRENE) et la date de cession publiée au BODACC
                        {selectedFamille && ` · ${selectedFamille}`}
                    </p>
                </CardHeader>
                <CardContent className="pt-0">
                    {(age.data ?? []).length === 0 && !isLoading ? (
                        <div className="py-6 text-center text-sm text-muted-foreground">Aucune donnée</div>
                    ) : (
                        <>
                            <ResponsiveContainer width="100%" height={220}>
                                <BarChart data={age.data ?? []} margin={{ top: 4, right: 8, left: 0, bottom: 4 }}>
                                    <XAxis
                                        dataKey="label"
                                        tick={{ fontSize: 11 }}
                                        interval={0}
                                        angle={-35}
                                        textAnchor="end"
                                        height={52}
                                    />
                                    <YAxis tick={{ fontSize: 11 }} width={40} />
                                    <Tooltip
                                        formatter={(value: number) => [value.toLocaleString('fr-FR'), 'Cessions']}
                                        labelFormatter={(label) => `Tranche : ${label}`}
                                    />
                                    <Bar dataKey="count" radius={[3, 3, 0, 0]}>
                                        {(age.data ?? []).map((entry) => (
                                            <Cell
                                                key={entry.bucket}
                                                fill={entry.bucket <= 4 ? '#3b82f6' : entry.bucket <= 14 ? '#6366f1' : '#94a3b8'}
                                            />
                                        ))}
                                    </Bar>
                                </BarChart>
                            </ResponsiveContainer>
                            {(age.data ?? []).length > 0 && (
                                <p className="text-xs text-muted-foreground mt-2 text-center">
                                    La tranche 0–4 ans concentre généralement la majorité des cessions — beaucoup d'entreprises créées pour être revendues rapidement.
                                </p>
                            )}
                        </>
                    )}
                </CardContent>
            </Card>

            {/* ── Row 6 : Âge des dirigeants ────────────────────────────── */}
            {age_dirigeants && (
            <Card className="mt-4">
                <CardHeader className="pb-3">
                    <div className="flex items-start justify-between flex-wrap gap-2">
                        <div>
                            <CardTitle className="text-sm font-medium flex items-center gap-2">
                                Profil d'âge des dirigeants cédants
                                {isLoading && <span className="text-xs text-muted-foreground font-normal">Chargement…</span>}
                            </CardTitle>
                            <p className="text-xs text-muted-foreground mt-0.5">
                                Source : date de naissance INPI · précision ±1 an
                                {selectedFamille && ` · ${selectedFamille}`}
                            </p>
                        </div>
                        {age_dirigeants.couverture_pct > 0 && (
                            <Badge variant="outline" className="text-xs font-normal">
                                {age_dirigeants.couverture_pct}% des cessions enrichies INPI
                            </Badge>
                        )}
                    </div>
                </CardHeader>
                <CardContent className="pt-0">
                    {age_dirigeants.global.avec_age === 0 && !isLoading ? (
                        <div className="py-6 text-center text-sm text-muted-foreground">
                            Aucune donnée — enrichissement INPI requis
                        </div>
                    ) : (
                        <>
                            {/* ── KPI + distribution globale ───────────────── */}
                            <div className="grid grid-cols-1 sm:grid-cols-[auto_1fr] gap-6 mb-6 items-center">
                                {/* Âge moyen */}
                                <div className="flex flex-col items-center justify-center bg-gradient-to-b from-muted/60 to-muted/20 rounded-xl px-8 py-5 min-w-[120px]">
                                    <span className="text-5xl font-bold tabular-nums leading-none">
                                        {age_dirigeants.global.age_moyen != null
                                            ? Math.round(age_dirigeants.global.age_moyen)
                                            : '—'}
                                    </span>
                                    <span className="text-sm text-muted-foreground mt-1.5">ans en moyenne</span>
                                    <span className="text-xs text-muted-foreground/70 mt-0.5">
                                        {age_dirigeants.global.avec_age.toLocaleString('fr-FR')} dirigeants
                                    </span>
                                </div>

                                {/* Barres par tranche */}
                                {(() => {
                                    const g = age_dirigeants.global;
                                    const total = g.avec_age;
                                    const segments = [
                                        { label: 'Moins de 45 ans', value: g.age_moins_45, color: '#3b82f6', bg: 'bg-blue-500' },
                                        { label: '45 à 54 ans',     value: g.age_45_54,    color: '#6366f1', bg: 'bg-indigo-500' },
                                        { label: '55 à 64 ans',     value: g.age_55_64,    color: '#f97316', bg: 'bg-orange-500' },
                                        { label: '65 ans et plus',  value: g.age_65_plus,  color: '#ef4444', bg: 'bg-red-500' },
                                    ];
                                    return (
                                        <div className="space-y-2">
                                            {segments.map(seg => {
                                                const pct = total > 0 ? (seg.value / total) * 100 : 0;
                                                const pctRound = Math.round(pct);
                                                return (
                                                    <div key={seg.label} className="flex items-center gap-3">
                                                        <span className="text-xs text-muted-foreground w-30 flex-shrink-0">{seg.label}</span>
                                                        <div className="relative flex-1 h-6 bg-muted/50 rounded-md overflow-hidden">
                                                            <div
                                                                className="h-full rounded-md transition-all duration-500"
                                                                style={{ width: `${pct}%`, background: seg.color, opacity: 0.88 }}
                                                            />
                                                            {pct >= 10 && (
                                                                <span className="absolute inset-0 flex items-center pl-2.5 text-xs font-semibold text-white">
                                                                    {pctRound}%
                                                                </span>
                                                            )}
                                                        </div>
                                                        {pct < 10 && (
                                                            <span className="text-xs font-semibold tabular-nums w-7 flex-shrink-0" style={{ color: seg.color }}>
                                                                {pctRound}%
                                                            </span>
                                                        )}
                                                        {pct >= 10 && <span className="w-7 flex-shrink-0" />}
                                                        <span className="text-xs text-muted-foreground w-16 text-right flex-shrink-0 tabular-nums">
                                                            {seg.value.toLocaleString('fr-FR')}
                                                        </span>
                                                    </div>
                                                );
                                            })}
                                            {/* Barre empilée résumé */}
                                            <div className="flex h-2 rounded-full overflow-hidden mt-1">
                                                {segments.map(s => (
                                                    <div
                                                        key={s.label}
                                                        style={{ width: `${total > 0 ? (s.value / total) * 100 : 0}%`, background: s.color }}
                                                    />
                                                ))}
                                            </div>
                                        </div>
                                    );
                                })()}
                            </div>

                            {/* ── Âge moyen par secteur ────────────────────── */}
                            {(age_dirigeants.par_famille ?? []).length > 0 && (() => {
                                const sorted = [...age_dirigeants.par_famille].sort((a, b) => b.age_moyen - a.age_moyen);
                                const ageMoyenGlobal = age_dirigeants.global.age_moyen != null
                                    ? Math.round(age_dirigeants.global.age_moyen)
                                    : null;
                                const chartH = Math.max(240, sorted.length * 38);

                                return (
                                    <>
                                        <div className="flex items-center gap-3 mb-3">
                                            <p className="text-xs font-semibold text-muted-foreground uppercase tracking-wide whitespace-nowrap">
                                                Âge moyen par secteur
                                            </p>
                                            <div className="flex-1 border-t border-border/40" />
                                            {ageMoyenGlobal && (
                                                <span className="text-xs text-muted-foreground whitespace-nowrap flex items-center gap-1">
                                                    <span className="inline-block w-5 border-t border-dashed border-muted-foreground" />
                                                    Moyenne globale ({ageMoyenGlobal} ans)
                                                </span>
                                            )}
                                        </div>

                                        <ResponsiveContainer width="100%" height={chartH}>
                                            <BarChart
                                                data={sorted}
                                                layout="vertical"
                                                margin={{ top: 2, right: 72, left: 4, bottom: 2 }}
                                                barCategoryGap="28%"
                                            >
                                                <XAxis
                                                    type="number"
                                                    domain={[30, 75]}
                                                    tick={{ fontSize: 10, fill: 'hsl(var(--muted-foreground))' }}
                                                    tickLine={false}
                                                    axisLine={false}
                                                    tickFormatter={v => `${v}`}
                                                />
                                                <YAxis
                                                    type="category"
                                                    dataKey="famille"
                                                    tick={{ fontSize: 10.5, fill: 'hsl(var(--muted-foreground))' }}
                                                    width={148}
                                                    tickLine={false}
                                                    axisLine={false}
                                                />
                                                <Tooltip
                                                    cursor={{ fill: 'hsl(var(--muted))', opacity: 0.5, radius: 4 }}
                                                    content={({ payload, label }) => {
                                                        if (!payload?.length) return null;
                                                        const r = payload[0].payload as typeof sorted[0];
                                                        return (
                                                            <div className="bg-popover border border-border rounded-md shadow-md px-3 py-2 text-xs space-y-0.5">
                                                                <p className="font-semibold mb-1">{label}</p>
                                                                <p>Âge moyen : <strong>{r.age_moyen} ans</strong></p>
                                                                <p>Dirigeants ≥ 55 ans : <strong className="text-orange-600">{r.pct_senior}%</strong> ({r.age_senior.toLocaleString('fr-FR')})</p>
                                                                <p className="text-muted-foreground pt-0.5">{r.avec_age.toLocaleString('fr-FR')} dirigeants avec données</p>
                                                            </div>
                                                        );
                                                    }}
                                                />
                                                {ageMoyenGlobal && (
                                                    <ReferenceLine
                                                        x={ageMoyenGlobal}
                                                        stroke="hsl(var(--muted-foreground))"
                                                        strokeDasharray="4 3"
                                                        strokeWidth={1.5}
                                                    />
                                                )}
                                                <Bar dataKey="age_moyen" radius={[0, 4, 4, 0]} maxBarSize={22}>
                                                    {sorted.map(row => (
                                                        <Cell key={row.famille} fill={familleColor(row.famille)} fillOpacity={0.85} />
                                                    ))}
                                                    <LabelList
                                                        dataKey="age_moyen"
                                                        position="right"
                                                        formatter={(v: unknown) => `${Math.round(v as number)} ans`}
                                                        style={{ fontSize: 11, fontWeight: 600 }}
                                                    />
                                                </Bar>
                                            </BarChart>
                                        </ResponsiveContainer>

                                        {/* % seniors par secteur */}
                                        <div className="mt-4 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-1.5">
                                            {[...sorted].sort((a, b) => b.pct_senior - a.pct_senior).map(row => (
                                                <div key={row.famille} className="flex items-center gap-2 bg-muted/30 rounded-lg px-2.5 py-1.5">
                                                    <span
                                                        className="inline-block w-2 h-2 rounded-full flex-shrink-0"
                                                        style={{ background: familleColor(row.famille) }}
                                                    />
                                                    <span className="text-xs text-muted-foreground truncate flex-1 min-w-0">{row.famille}</span>
                                                    <span className={`text-xs font-semibold tabular-nums flex-shrink-0 ${
                                                        row.pct_senior >= 60 ? 'text-red-600' :
                                                        row.pct_senior >= 45 ? 'text-orange-600' :
                                                        'text-muted-foreground'
                                                    }`}>
                                                        {row.pct_senior}%
                                                    </span>
                                                </div>
                                            ))}
                                        </div>
                                        <p className="text-xs text-muted-foreground mt-2 text-right">% de dirigeants ≥ 55 ans par secteur</p>
                                    </>
                                );
                            })()}
                        </>
                    )}
                </CardContent>
            </Card>
            )}

            {/* Sources & Méthodologie */}
            <SourcesMethodologie />
            </div>
        </AppSidebarLayout>
    );
}
