import { useCallback, useEffect, useState } from 'react';
import { BarChart, Bar, XAxis, YAxis, Tooltip, ResponsiveContainer, Cell } from 'recharts';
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

type AcquereurRow = {
    nom: string;
    siren: string;
    type_personne: 'pm' | 'pp';
    count: number;
    top_departement: string | null;
    nb_departements: number;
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

export default function AnalyseSectorielle() {
    const [year, setYear] = useState<2024 | 2025>(2025);
    const [typeActe, setTypeActe] = useState<TypeActe>('');
    const [selectedFamille, setSelectedFamille] = useState<string | null>(null);
    const [selectedDept, setSelectedDept] = useState<string | null>(null);
    const [dateMin, setDateMin] = useState('');
    const [dateMax, setDateMax] = useState('');

    const [secteursData, setSecteursData] = useState<SecteurData[]>([]);
    const [mensuelData, setMensuelData] = useState<MensuelData[]>([]);
    const [carteData, setCarteData] = useState<CarteData[]>([]);
    const [nafCodesData, setNafCodesData] = useState<NafCodeRow[]>([]);
    const [acqueureursData, setAcqueureursData] = useState<AcquereurRow[]>([]);

    type SignauxStats = {
        total_cessions: number;
        avec_signal: number;
        pct_avec_signal: number;
        signal_admin: number; pct_admin: number;
        signal_capital: number; pct_capital: number;
        signal_siege: number; pct_siege: number;
    };
    type SignalActif = {
        siren: string;
        nom: string;
        derniere_modification: string;
        code_naf: string | null;
        famille: string | null;
        departement: string | null;
        nb_modifications: number;
    };
    const [signauxStats, setSignauxStats] = useState<SignauxStats | null>(null);
    const [signauxActifs, setSignauxActifs] = useState<SignalActif[]>([]);
    const [loadingSignaux, setLoadingSignaux] = useState(false);

    type AgeBucket = { bucket: number; label: string; count: number };
    const [ageData, setAgeData] = useState<AgeBucket[]>([]);
    const [loadingAge, setLoadingAge] = useState(false);

    const [loadingSecteurs, setLoadingSecteurs] = useState(false);
    const [loadingMensuel, setLoadingMensuel] = useState(false);
    const [loadingCarte, setLoadingCarte] = useState(false);
    const [loadingNafCodes, setLoadingNafCodes] = useState(false);
    const [loadingAcquereurs, setLoadingAcquereurs] = useState(false);

    const [errorSecteurs, setErrorSecteurs] = useState<string | null>(null);
    const [errorMensuel, setErrorMensuel] = useState<string | null>(null);
    const [errorCarte, setErrorCarte] = useState<string | null>(null);
    const [errorNafCodes, setErrorNafCodes] = useState<string | null>(null);
    const [errorAcquereurs, setErrorAcquereurs] = useState<string | null>(null);
    const [errorSignaux, setErrorSignaux] = useState<string | null>(null);
    const [errorAge, setErrorAge] = useState<string | null>(null);

    // ── Fetch secteurs ────────────────────────────────────────────────────
    const fetchSecteurs = useCallback((signal?: AbortSignal) => {
        setLoadingSecteurs(true);
        setErrorSecteurs(null);
        const params = new URLSearchParams({ year: String(year) });
        if (dateMin) params.set('date_min', dateMin);
        if (dateMax) params.set('date_max', dateMax);
        if (selectedDept) params.set('departement', selectedDept);
        if (typeActe) params.set('type_acte', typeActe);

        fetch(`/api/module-cessions/analyse/secteurs?${params}`, { signal })
            .then(r => r.json())
            .then(r => setSecteursData(r.data))
            .catch(e => { if (e.name !== 'AbortError') setErrorSecteurs('Impossible de charger les secteurs'); })
            .finally(() => setLoadingSecteurs(false));
    }, [year, dateMin, dateMax, selectedDept, typeActe]);

    // ── Fetch mensuel ─────────────────────────────────────────────────────
    const fetchMensuel = useCallback((signal?: AbortSignal) => {
        setLoadingMensuel(true);
        setErrorMensuel(null);
        const params = new URLSearchParams({ year: String(year) });
        if (dateMin) params.set('date_min', dateMin);
        if (dateMax) params.set('date_max', dateMax);
        if (typeActe) params.set('type_acte', typeActe);

        fetch(`/api/module-cessions/analyse/mensuel?${params}`, { signal })
            .then(r => r.json())
            .then(r => setMensuelData(r.data))
            .catch(e => { if (e.name !== 'AbortError') setErrorMensuel('Impossible de charger l\'évolution mensuelle'); })
            .finally(() => setLoadingMensuel(false));
    }, [year, dateMin, dateMax, typeActe]);

    // ── Fetch âge à la cession ────────────────────────────────────────────
    const fetchAge = useCallback((signal?: AbortSignal) => {
        setLoadingAge(true);
        setErrorAge(null);
        const params = new URLSearchParams({ year: String(year) });
        if (selectedFamille) params.set('famille', selectedFamille);

        fetch(`/api/module-cessions/analyse/age-distribution?${params}`, { signal })
            .then(r => r.json())
            .then(r => setAgeData(r.data))
            .catch(e => { if (e.name !== 'AbortError') setErrorAge('Impossible de charger la distribution par âge'); })
            .finally(() => setLoadingAge(false));
    }, [year, selectedFamille]);

    // ── Fetch signaux pré-cession ─────────────────────────────────────────
    const fetchSignaux = useCallback((signal?: AbortSignal) => {
        setLoadingSignaux(true);
        setErrorSignaux(null);
        const params = new URLSearchParams({ year: String(year) });
        if (selectedFamille) params.set('famille', selectedFamille);

        fetch(`/api/module-cessions/analyse/signaux-precession?${params}`, { signal })
            .then(r => r.json())
            .then(data => {
                setSignauxStats(data.stats ?? null);
                setSignauxActifs(data.signaux_actifs ?? []);
            })
            .catch(e => { if (e.name !== 'AbortError') setErrorSignaux('Impossible de charger les signaux pré-cession'); })
            .finally(() => setLoadingSignaux(false));
    }, [year, selectedFamille]);

    // ── Fetch acquereurs ──────────────────────────────────────────────────
    const fetchAcquereurs = useCallback((signal?: AbortSignal) => {
        setLoadingAcquereurs(true);
        setErrorAcquereurs(null);
        const params = new URLSearchParams({ year: String(year) });
        if (selectedFamille) params.set('famille', selectedFamille);

        fetch(`/api/module-cessions/analyse/acquereurs?${params}`, { signal })
            .then(r => r.json())
            .then(r => setAcqueureursData(r.data))
            .catch(e => { if (e.name !== 'AbortError') setErrorAcquereurs('Impossible de charger les acquéreurs'); })
            .finally(() => setLoadingAcquereurs(false));
    }, [year, selectedFamille]);

    // ── Fetch codes NAF détaillés ─────────────────────────────────────────
    const fetchNafCodes = useCallback((signal?: AbortSignal) => {
        setLoadingNafCodes(true);
        setErrorNafCodes(null);
        const params = new URLSearchParams({ year: String(year) });
        if (selectedFamille) params.set('famille', selectedFamille);

        fetch(`/api/module-cessions/analyse/naf-codes?${params}`, { signal })
            .then(r => r.json())
            .then(r => setNafCodesData(r.data))
            .catch(e => { if (e.name !== 'AbortError') setErrorNafCodes('Impossible de charger les codes NAF'); })
            .finally(() => setLoadingNafCodes(false));
    }, [year, selectedFamille]);

    // ── Fetch carte ───────────────────────────────────────────────────────
    const fetchCarte = useCallback((signal?: AbortSignal) => {
        setLoadingCarte(true);
        setErrorCarte(null);
        const params = new URLSearchParams({ year: String(year) });
        if (dateMin) params.set('date_min', dateMin);
        if (dateMax) params.set('date_max', dateMax);
        if (selectedFamille) params.set('famille', selectedFamille);
        if (typeActe) params.set('type_acte', typeActe);

        fetch(`/api/module-cessions/analyse/carte?${params}`, { signal })
            .then(r => r.json())
            .then(r => setCarteData(r.data))
            .catch(e => { if (e.name !== 'AbortError') setErrorCarte('Impossible de charger la carte'); })
            .finally(() => setLoadingCarte(false));
    }, [year, dateMin, dateMax, selectedFamille, typeActe]);

    // Reset sélections interactives lors du changement d'année
    useEffect(() => {
        setSelectedFamille(null);
        setSelectedDept(null);
        setDateMin('');
        setDateMax('');
        setTypeActe('');
    }, [year]);

    useEffect(() => { const c = new AbortController(); fetchSecteurs(c.signal); return () => c.abort(); }, [fetchSecteurs]);
    useEffect(() => { const c = new AbortController(); fetchMensuel(c.signal); return () => c.abort(); }, [fetchMensuel]);
    useEffect(() => { const c = new AbortController(); fetchCarte(c.signal); return () => c.abort(); }, [fetchCarte]);
    useEffect(() => { const c = new AbortController(); fetchNafCodes(c.signal); return () => c.abort(); }, [fetchNafCodes]);
    useEffect(() => { const c = new AbortController(); fetchAcquereurs(c.signal); return () => c.abort(); }, [fetchAcquereurs]);
    useEffect(() => { const c = new AbortController(); fetchSignaux(c.signal); return () => c.abort(); }, [fetchSignaux]);
    useEffect(() => { const c = new AbortController(); fetchAge(c.signal); return () => c.abort(); }, [fetchAge]);

    // ── Handlers ──────────────────────────────────────────────────────────
    const handleSelectFamille = (famille: string | null) => {
        setSelectedFamille(famille);
        // Réinitialise le dept si on change de secteur (cross-filter)
        if (famille !== selectedFamille) setSelectedDept(null);
    };

    const handleSelectDept = (dept: string | null) => {
        setSelectedDept(dept);
    };

    const total = secteursData.reduce((s, d) => s + d.count, 0);

    return (
        <AppSidebarLayout>
            <div className="flex flex-col gap-0 p-6">
            {/* ── Header ─────────────────────────────────────────────────── */}
            <div className="flex flex-wrap items-center gap-4 mb-6">
                <div>
                    <p className="text-xs text-muted-foreground mb-1">
                        Module Cessions &rsaquo; Analyse Sectorielle
                    </p>
                    <h1 className="text-2xl font-bold">Analyse Sectorielle — {year}</h1>
                    <p className="text-sm text-muted-foreground mt-0.5">
                        Répartition des cessions de fonds par secteur NAF
                    </p>
                </div>

                {/* Sélecteur d'année */}
                <div className="flex rounded-lg border overflow-hidden ml-auto">
                    {([2025, 2024] as const).map(y => (
                        <button
                            key={y}
                            onClick={() => { setYear(y); setSelectedFamille(null); setSelectedDept(null); }}
                            className={`px-3 py-1.5 text-sm font-medium transition-colors ${
                                year === y
                                    ? 'bg-primary text-primary-foreground'
                                    : 'hover:bg-muted text-muted-foreground'
                            }`}
                        >
                            {y}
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
                                onChange={() => setTypeActe(opt.value)}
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
                        onChange={e => setDateMin(e.target.value)}
                        className="text-xs border rounded px-2 py-1 bg-background h-8"
                        placeholder="Début"
                    />
                    <span className="text-muted-foreground text-xs">→</span>
                    <input
                        type="month"
                        value={dateMax}
                        onChange={e => setDateMax(e.target.value)}
                        className="text-xs border rounded px-2 py-1 bg-background h-8"
                        placeholder="Fin"
                    />
                    {(dateMin || dateMax) && (
                        <button
                            onClick={() => { setDateMin(''); setDateMax(''); }}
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
                            onClick={() => setSelectedFamille(null)}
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
                            onClick={() => setSelectedDept(null)}
                        >
                            Dép. {selectedDept}
                            <span className="ml-1 opacity-60">×</span>
                        </Badge>
                    )}
                    <button
                        onClick={() => { setSelectedFamille(null); setSelectedDept(null); }}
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
                            {loadingSecteurs && <span className="ml-2 text-xs text-muted-foreground font-normal">Chargement…</span>}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="pt-0">
                        {errorSecteurs ? (
                            <div className="h-80 flex items-center justify-center text-sm text-red-500">{errorSecteurs}</div>
                        ) : secteursData.length > 0 ? (
                            <SecteurBarChart
                                data={secteursData}
                                selectedFamille={selectedFamille}
                                onSelect={handleSelectFamille}
                            />
                        ) : (
                            !loadingSecteurs && (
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
                            {loadingCarte && <span className="ml-2 text-xs text-muted-foreground font-normal">Chargement…</span>}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="pt-0">
                        {errorCarte ? (
                            <div className="h-80 flex items-center justify-center text-sm text-red-500">{errorCarte}</div>
                        ) : (
                            <DepartementMapCessions
                                data={carteData}
                                selectedFamille={selectedFamille}
                                selectedDept={selectedDept}
                                onSelectDept={handleSelectDept}
                            />
                        )}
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
                        {loadingMensuel && <span className="ml-2 text-xs text-muted-foreground font-normal">Chargement…</span>}
                    </CardTitle>
                </CardHeader>
                <CardContent className="pt-0">
                    {errorMensuel ? (
                        <div className="h-64 flex items-center justify-center text-sm text-red-500">{errorMensuel}</div>
                    ) : mensuelData.length > 0 ? (
                        <SecteurLineChart
                            data={mensuelData}
                            selectedFamille={selectedFamille}
                        />
                    ) : (
                        !loadingMensuel && (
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
                    {errorSecteurs ? (
                        <div className="py-8 text-center text-sm text-red-500">{errorSecteurs}</div>
                    ) : secteursData.length === 0 && !loadingSecteurs ? (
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
                                        <th className="pb-2 font-medium text-muted-foreground text-right pr-4">INPI %</th>
                                        <th className="pb-2 font-medium text-muted-foreground text-right pr-4">Opp. Reprise</th>
                                        <th className="pb-2 font-medium text-muted-foreground text-right pr-4">Score moy.</th>
                                        <th className="pb-2 font-medium text-muted-foreground text-right">Var. mensuelle</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {[...secteursData]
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
                            {loadingNafCodes && (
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
                    {errorNafCodes ? (
                        <div className="py-6 text-center text-sm text-red-500">{errorNafCodes}</div>
                    ) : nafCodesData.length === 0 && !loadingNafCodes ? (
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
                                    {nafCodesData.map((row) => {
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

            {/* ── Row 5 : Acheteurs actifs ──────────────────────────────── */}
            <Card className="mt-4">
                <CardHeader className="pb-2">
                    <div className="flex items-center justify-between flex-wrap gap-2">
                        <div>
                            <CardTitle className="text-sm font-medium flex items-center gap-2">
                                Acheteurs actifs identifiés
                                {loadingAcquereurs && (
                                    <span className="text-xs text-muted-foreground font-normal">Chargement…</span>
                                )}
                            </CardTitle>
                            <p className="text-xs text-muted-foreground mt-0.5">
                                Entreprises et personnes ayant acquis plusieurs fonds de commerce — extraits du BODACC
                                {selectedFamille && ` · filtrés sur ${selectedFamille}`}
                            </p>
                        </div>
                        {acqueureursData.length > 0 && (
                            <span className="text-xs text-muted-foreground">
                                {acqueureursData.length} acheteurs identifiés
                            </span>
                        )}
                    </div>
                </CardHeader>
                <CardContent className="pt-0">
                    {errorAcquereurs ? (
                        <div className="py-6 text-center text-sm text-red-500">{errorAcquereurs}</div>
                    ) : acqueureursData.length === 0 && !loadingAcquereurs ? (
                        <div className="py-6 text-center text-sm text-muted-foreground">Aucune donnée</div>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b text-left">
                                        <th className="pb-2 font-medium text-muted-foreground pr-4">Acquéreur</th>
                                        <th className="pb-2 font-medium text-muted-foreground pr-4">SIREN</th>
                                        <th className="pb-2 font-medium text-muted-foreground text-right pr-4">Acquisitions</th>
                                        <th className="pb-2 font-medium text-muted-foreground text-right pr-4">Dép. principal</th>
                                        <th className="pb-2 font-medium text-muted-foreground text-right">Présence</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {acqueureursData.map((row, idx) => (
                                        <tr key={row.siren || row.nom} className="border-b last:border-0 hover:bg-muted/30 transition-colors">
                                            <td className="py-2.5 pr-4">
                                                <div className="flex items-center gap-2">
                                                    <span className="text-xs text-muted-foreground w-5 text-right tabular-nums">
                                                        {idx + 1}
                                                    </span>
                                                    <span className="font-medium text-sm">{row.nom}</span>
                                                    {row.type_personne === 'pp' && (
                                                        <span className="text-xs text-muted-foreground bg-muted px-1.5 py-0.5 rounded">
                                                            Personne physique
                                                        </span>
                                                    )}
                                                </div>
                                            </td>
                                            <td className="py-2.5 pr-4">
                                                {row.siren ? (
                                                    <a
                                                        href={`/entreprise/${row.siren}`}
                                                        className="text-xs font-mono text-primary hover:underline"
                                                        onClick={e => e.stopPropagation()}
                                                    >
                                                        {row.siren}
                                                    </a>
                                                ) : (
                                                    <span className="text-xs text-muted-foreground">—</span>
                                                )}
                                            </td>
                                            <td className="py-2.5 text-right pr-4">
                                                <span className={`text-sm tabular-nums font-semibold ${
                                                    row.count >= 5 ? 'text-blue-600' :
                                                    row.count >= 3 ? 'text-green-600' : 'text-foreground'
                                                }`}>
                                                    {row.count}
                                                </span>
                                            </td>
                                            <td className="py-2.5 text-right pr-4 text-xs text-muted-foreground tabular-nums">
                                                {row.top_departement ? `Dép. ${row.top_departement}` : '—'}
                                            </td>
                                            <td className="py-2.5 text-right">
                                                <span className="text-xs text-muted-foreground">
                                                    {row.nb_departements > 1
                                                        ? `${row.nb_departements} dép.`
                                                        : 'local'}
                                                </span>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </CardContent>
            </Card>

            {/* ── Row 6 : Signaux pré-cession ───────────────────────────── */}
            <Card className="mt-4">
                <CardHeader className="pb-2">
                    <CardTitle className="text-sm font-medium flex items-center gap-2">
                        Signaux pré-cession
                        {loadingSignaux && <span className="text-xs text-muted-foreground font-normal">Chargement…</span>}
                    </CardTitle>
                    <p className="text-xs text-muted-foreground">
                        Modifications BODACC (changement de direction, capital, siège) survenues dans les 12 mois avant une cession
                        {selectedFamille && ` · ${selectedFamille}`}
                    </p>
                </CardHeader>
                <CardContent className="pt-0 space-y-5">
                    {errorSignaux && (
                        <div className="py-6 text-center text-sm text-red-500">{errorSignaux}</div>
                    )}
                    {/* Stats historiques */}
                    {!errorSignaux && signauxStats && (
                        <div>
                            <p className="text-xs font-medium text-muted-foreground uppercase tracking-wide mb-3">
                                Analyse historique — cessions {year}
                            </p>
                            <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
                                {[
                                    { label: 'Au moins 1 signal', value: signauxStats.avec_signal, pct: signauxStats.pct_avec_signal, color: '#3b82f6' },
                                    { label: 'Changement direction', value: signauxStats.signal_admin, pct: signauxStats.pct_admin, color: '#f59e0b' },
                                    { label: 'Modif. capital', value: signauxStats.signal_capital, pct: signauxStats.pct_capital, color: '#8b5cf6' },
                                    { label: 'Transfert siège', value: signauxStats.signal_siege, pct: signauxStats.pct_siege, color: '#06b6d4' },
                                ].map(s => (
                                    <div key={s.label} className="bg-muted/40 rounded-lg p-3">
                                        <div className="flex items-end justify-between mb-1.5">
                                            <span className="text-xs text-muted-foreground leading-tight">{s.label}</span>
                                            <span className="text-lg font-bold tabular-nums" style={{ color: s.color }}>
                                                {s.pct}%
                                            </span>
                                        </div>
                                        <div className="w-full h-1.5 rounded-full bg-muted overflow-hidden">
                                            <div className="h-full rounded-full" style={{ width: `${s.pct}%`, background: s.color }} />
                                        </div>
                                        <p className="text-xs text-muted-foreground mt-1 tabular-nums">
                                            {s.value.toLocaleString('fr-FR')} / {signauxStats.total_cessions.toLocaleString('fr-FR')} cessions
                                        </p>
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}

                    {/* Vendeurs potentiels (signaux actifs sans cession enregistrée) */}
                    <div>
                        <p className="text-xs font-medium text-muted-foreground uppercase tracking-wide mb-3">
                            Vendeurs potentiels — modifications récentes sans cession enregistrée
                        </p>
                        {signauxActifs.length === 0 && !loadingSignaux ? (
                            <p className="text-sm text-muted-foreground py-4 text-center">Aucun signal actif trouvé</p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b text-left">
                                            <th className="pb-2 font-medium text-muted-foreground pr-4">Entreprise</th>
                                            <th className="pb-2 font-medium text-muted-foreground pr-4">SIREN</th>
                                            <th className="pb-2 font-medium text-muted-foreground pr-4">Secteur</th>
                                            <th className="pb-2 font-medium text-muted-foreground text-right pr-4">Dép.</th>
                                            <th className="pb-2 font-medium text-muted-foreground text-right pr-4">Modifs</th>
                                            <th className="pb-2 font-medium text-muted-foreground text-right">Dernière modif.</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {signauxActifs.map(row => (
                                            <tr key={row.siren} className="border-b last:border-0 hover:bg-muted/30 transition-colors">
                                                <td className="py-2.5 pr-4 font-medium">{row.nom}</td>
                                                <td className="py-2.5 pr-4">
                                                    {row.siren ? (
                                                        <a href={`/entreprise/${row.siren}`} className="text-xs font-mono text-primary hover:underline">
                                                            {row.siren}
                                                        </a>
                                                    ) : <span className="text-muted-foreground text-xs">—</span>}
                                                </td>
                                                <td className="py-2.5 pr-4">
                                                    {row.famille ? (
                                                        <button
                                                            className="flex items-center gap-1.5 text-xs hover:underline"
                                                            onClick={() => handleSelectFamille(row.famille)}
                                                        >
                                                            <span
                                                                className="inline-block w-2 h-2 rounded-full flex-shrink-0"
                                                                style={{ background: familleColor(row.famille!) }}
                                                            />
                                                            {row.famille}
                                                        </button>
                                                    ) : <span className="text-muted-foreground text-xs">—</span>}
                                                </td>
                                                <td className="py-2.5 text-right pr-4 text-xs text-muted-foreground tabular-nums">
                                                    {row.departement ?? '—'}
                                                </td>
                                                <td className="py-2.5 text-right pr-4">
                                                    <span className={`text-xs font-semibold tabular-nums ${row.nb_modifications >= 3 ? 'text-orange-600' : 'text-foreground'}`}>
                                                        {row.nb_modifications}
                                                    </span>
                                                </td>
                                                <td className="py-2.5 text-right text-xs text-muted-foreground tabular-nums">
                                                    {row.derniere_modification
                                                        ? new Date(row.derniere_modification).toLocaleDateString('fr-FR', { day: '2-digit', month: 'short', year: 'numeric' })
                                                        : '—'}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </div>
                </CardContent>
            </Card>

            {/* ── Row 7 : Âge à la cession ──────────────────────────────── */}
            <Card className="mt-4">
                <CardHeader className="pb-2">
                    <CardTitle className="text-sm font-medium flex items-center gap-2">
                        Âge de l'entreprise au moment de la cession
                        {loadingAge && <span className="text-xs text-muted-foreground font-normal">Chargement…</span>}
                    </CardTitle>
                    <p className="text-xs text-muted-foreground">
                        Durée entre la création (SIRENE) et la date de cession publiée au BODACC
                        {selectedFamille && ` · ${selectedFamille}`}
                    </p>
                </CardHeader>
                <CardContent className="pt-0">
                    {errorAge ? (
                        <div className="py-6 text-center text-sm text-red-500">{errorAge}</div>
                    ) : ageData.length === 0 && !loadingAge ? (
                        <div className="py-6 text-center text-sm text-muted-foreground">Aucune donnée</div>
                    ) : (
                        <>
                            <ResponsiveContainer width="100%" height={220}>
                                <BarChart data={ageData} margin={{ top: 4, right: 8, left: 0, bottom: 4 }}>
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
                                        {ageData.map((entry) => (
                                            <Cell
                                                key={entry.bucket}
                                                fill={entry.bucket <= 4 ? '#3b82f6' : entry.bucket <= 14 ? '#6366f1' : '#94a3b8'}
                                            />
                                        ))}
                                    </Bar>
                                </BarChart>
                            </ResponsiveContainer>
                            {ageData.length > 0 && (
                                <p className="text-xs text-muted-foreground mt-2 text-center">
                                    La tranche 0–4 ans concentre généralement la majorité des cessions — beaucoup d'entreprises créées pour être revendues rapidement.
                                </p>
                            )}
                        </>
                    )}
                </CardContent>
            </Card>

            {/* Sources & Méthodologie */}
            <SourcesMethodologie />
            </div>
        </AppSidebarLayout>
    );
}
