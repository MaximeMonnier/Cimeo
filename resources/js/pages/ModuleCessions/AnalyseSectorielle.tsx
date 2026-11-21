import DepartementMapCessions, {
    CarteData,
} from '@/components/module-cessions/DepartementMapCessions';
import SecteurBarChart, {
    SecteurData,
    getFamilleColor,
} from '@/components/module-cessions/SecteurBarChart';
import SecteurLineChart, {
    MensuelData,
} from '@/components/module-cessions/SecteurLineChart';
import SourcesMethodologie from '@/components/module-cessions/SourcesMethodologie';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { familleAxisTick, familleColor, familleLabel } from '@/utils/nafUtils';
import { router } from '@inertiajs/react';
import { useState } from 'react';
import {
    Bar,
    BarChart,
    Cell,
    LabelList,
    ReferenceLine,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';

type NafCodeRow = {
    code: string;
    label: string;
    famille: string;
    count: number;
    pct: number;
};

// « apport » retiré : les apports de fonds (fonds apporté au capital contre des parts)
// ne sont pas des ventes — ils sont désormais exclus du périmètre côté repository.
// « indetermine » ajouté : la catégorie BODACC « Autre achat, apport, attribution » ne
// tranche pas (≈ 13 600 annonces/an) ; la ranger en « vente » serait faux, la masquer
// serait malhonnête.
type TypeActe = '' | 'vente' | 'location_gerance' | 'indetermine';

const TYPE_ACTE_OPTIONS: { value: TypeActe; label: string; title?: string }[] =
    [
        { value: '', label: 'Tous types' },
        { value: 'vente', label: 'Vente / achat' },
        {
            value: 'location_gerance',
            label: 'Location gérance',
            title: 'Achat par le locataire-gérant',
        },
        {
            value: 'indetermine',
            label: 'Non déterminé',
            title: 'Catégorie BODACC « Autre achat, apport, attribution » — la source ne précise pas la nature de l’opération',
        },
    ];

/** Formate un montant en € / k€ / M€ (compact, pour cellules de tableau). */
function formatPrix(value: number): string {
    if (value >= 1_000_000)
        return (
            (value / 1_000_000).toLocaleString('fr-FR', {
                maximumFractionDigits: 1,
            }) + ' M€'
        );
    if (value >= 1_000)
        return Math.round(value / 1_000).toLocaleString('fr-FR') + ' k€';
    return value.toLocaleString('fr-FR') + ' €';
}

function VariationBadge({ value }: { value: number | null }) {
    if (value === null)
        return <span className="text-xs text-muted-foreground">—</span>;
    const positive = value >= 0;
    return (
        <span
            className={`text-xs font-medium ${positive ? 'text-green-600' : 'text-red-600'}`}
        >
            {positive ? '+' : ''}
            {value}%
        </span>
    );
}

// Types locaux

type AgeDirigeants = {
    global: {
        age_moyen: number | null;
        age_moins_45: number;
        age_45_54: number;
        age_55_64: number;
        age_65_plus: number;
        avec_age: number;
    };
    par_famille: {
        famille: string;
        age_moyen: number;
        age_senior: number;
        avec_age: number;
        pct_senior: number;
    }[];
    couverture_pct: number;
};

// Types page

interface AnalyseSectoriellePage {
    secteurs: { data: SecteurData[] };
    mensuel: { data: MensuelData[] };
    carte: { data: CarteData[] };
    naf_codes: { data: NafCodeRow[] };
    age_dirigeants: AgeDirigeants;
    /** Années sélectionnables, calculées côté serveur (0 = toutes). */
    available_years: number[];
    /** Familles réellement visées : un slug parent en désigne plusieurs (éclatements). */
    famille_slugs: string[];
    filters: {
        year: number;
        type_acte: TypeActe;
        famille: string | null;
        departement: string | null;
        date_min: string;
        date_max: string;
        cession_type: 'judiciaire' | 'amiable' | null;
    };
}

// ⚠️ Pas de liste d'années figée ici : la chaîne `taches:enchainer procedures` alimente
// l'année en cours, qu'une constante `[2022…2025]` rendrait invisible. La liste arrive du
// serveur via la prop `available_years` (CessionsRepository::selectableYears()).
type Year = number;

export default function AnalyseSectorielle({
    secteurs,
    mensuel,
    carte,
    naf_codes,
    age_dirigeants,
    available_years,
    famille_slugs,
    filters: initialFilters,
}: AnalyseSectoriellePage) {
    const [year, setYear] = useState<Year>((initialFilters.year as Year) ?? 0);
    const [typeActe, setTypeActe] = useState<TypeActe>(
        initialFilters.type_acte,
    );
    const [cessionType, setCessionType] = useState<
        'judiciaire' | 'amiable' | ''
    >((initialFilters.cession_type as 'judiciaire' | 'amiable') ?? '');
    const [selectedFamille, setSelectedFamille] = useState<string | null>(
        initialFilters.famille,
    );
    const [selectedDept, setSelectedDept] = useState<string | null>(
        initialFilters.departement,
    );
    const [isLoading, setIsLoading] = useState(false);

    const doVisit = (updates?: {
        year?: Year;
        typeActe?: TypeActe;
        cessionType?: 'judiciaire' | 'amiable' | '';
        famille?: string | null;
        dept?: string | null;
    }) => {
        const y = updates?.year !== undefined ? updates.year : year;
        const ta = updates?.typeActe ?? typeActe;
        const ct =
            updates?.cessionType !== undefined
                ? updates.cessionType
                : cessionType;
        const fam =
            updates?.famille !== undefined ? updates.famille : selectedFamille;
        const dept = updates?.dept !== undefined ? updates.dept : selectedDept;

        const params = new URLSearchParams();
        // year=0 signifie "toutes les années" — pas besoin de le passer (défaut serveur)
        if (y > 0) params.set('year', String(y));
        if (ta) params.set('type_acte', ta);
        if (ct) params.set('cession_type', ct);
        if (fam) params.set('famille', fam);
        if (dept) params.set('departement', dept);

        const qs = params.toString();
        const url =
            '/module-cessions/analyse-sectorielle' + (qs ? '?' + qs : '');

        router.visit(url, {
            only: [
                'secteurs',
                'mensuel',
                'carte',
                'naf_codes',
                'age_dirigeants',
                'famille_slugs',
                'filters',
            ],
            preserveState: true,
            preserveScroll: true,
            onStart: () => setIsLoading(true),
            onFinish: () => setIsLoading(false),
        });
    };

    // Handlers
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

    // ⚠️ `secteurs` décrit TOUJOURS le marché entier : c'est lui qui alimente le graphe à barres,
    //    lequel sert de SÉLECTEUR de secteur — le filtrer supprimerait les barres sur lesquelles on
    //    clique. Annoncer « Total : 191 364 » sous un filtre actif faisait mentir l'écran face à une
    //    carte à 3 782. Le total du secteur se DÉRIVE des mêmes lignes, sans requête ni prop en plus.
    const totalFiltre = famille_slugs.length
        ? (secteurs.data ?? [])
              .filter((d) => famille_slugs.includes(d.famille))
              .reduce((s, d) => s + d.count, 0)
        : null;

    return (
        <AppSidebarLayout>
            <div className="flex flex-col gap-0 p-6">
                {/* ── Header ─────────────────────────────────────────────────── */}
                <div className="mb-6 flex flex-wrap items-center gap-4">
                    <div>
                        <p className="mb-1 text-xs text-muted-foreground">
                            Module Cessions &rsaquo; Analyse Sectorielle
                        </p>
                        <h1 className="text-2xl font-bold">
                            Analyse Sectorielle —{' '}
                            {year === 0
                                ? `${available_years[1]}–${available_years[available_years.length - 1]}`
                                : year}
                        </h1>
                        <p className="mt-0.5 text-sm text-muted-foreground">
                            Répartition des cessions de fonds par secteur NAF
                        </p>
                    </div>

                    {/* Sélecteur d'année */}
                    <div className="ml-auto flex overflow-hidden rounded-lg border">
                        {available_years.map((y) => (
                            <button
                                key={y}
                                onClick={() => {
                                    setYear(y);
                                    setSelectedFamille(null);
                                    setSelectedDept(null);
                                    doVisit({
                                        year: y,
                                        famille: null,
                                        dept: null,
                                    });
                                }}
                                className={`px-3 py-1.5 text-sm font-medium transition-colors ${
                                    year === y
                                        ? 'bg-primary text-primary-foreground'
                                        : 'text-muted-foreground hover:bg-muted'
                                }`}
                            >
                                {y === 0 ? 'Toutes' : y}
                            </button>
                        ))}
                    </div>

                    {/* Radios type d'acte */}
                    <div className="flex flex-wrap items-center gap-1">
                        <span className="mr-1 text-xs text-muted-foreground">
                            Type d'acte :
                        </span>
                        {TYPE_ACTE_OPTIONS.map((opt) => (
                            <label
                                key={opt.value}
                                title={opt.title}
                                className={`flex cursor-pointer items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs transition-colors select-none ${
                                    typeActe === opt.value
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'border-border text-muted-foreground hover:border-foreground/40 hover:text-foreground'
                                }`}
                            >
                                <input
                                    type="radio"
                                    name="type_acte"
                                    value={opt.value}
                                    checked={typeActe === opt.value}
                                    onChange={() => {
                                        setTypeActe(opt.value);
                                        doVisit({ typeActe: opt.value });
                                    }}
                                    className="sr-only"
                                />
                                {opt.label}
                            </label>
                        ))}
                    </div>

                    {/* Filtre cession_type */}
                    <div className="flex flex-wrap items-center gap-1">
                        <span className="mr-1 text-xs text-muted-foreground">
                            Cession :
                        </span>
                        {(
                            [
                                { value: '' as const, label: 'Toutes' },
                                {
                                    value: 'judiciaire' as const,
                                    label: 'Judiciaire',
                                },
                                { value: 'amiable' as const, label: 'Amiable' },
                            ] as const
                        ).map((opt) => (
                            <label
                                key={opt.value}
                                className={`flex cursor-pointer items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs transition-colors select-none ${
                                    cessionType === opt.value
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'border-border text-muted-foreground hover:border-foreground/40 hover:text-foreground'
                                }`}
                            >
                                <input
                                    type="radio"
                                    name="cession_type_analyse"
                                    value={opt.value}
                                    checked={cessionType === opt.value}
                                    onChange={() => {
                                        setCessionType(opt.value);
                                        doVisit({ cessionType: opt.value });
                                    }}
                                    className="sr-only"
                                />
                                {opt.label}
                            </label>
                        ))}
                    </div>

                    {/* Filtres « Période (de → à) » retirés (juin 2026) : ils faisaient doublon
                    avec le sélecteur d'année ET sortaient du cache préchauffé par
                    `cessions:warm-analyse` (toute plage libre = clé de cache inédite →
                    chemin froid ~97 s). L'analyse se fait par année. */}
                </div>

                {/* Active filters */}
                {(selectedFamille || selectedDept) && (
                    <div className="mb-4 flex flex-wrap gap-2">
                        {selectedFamille && (
                            <Badge
                                variant="secondary"
                                className="cursor-pointer gap-1"
                                onClick={() => handleSelectFamille(null)}
                            >
                                <span
                                    className="inline-block h-2 w-2 rounded-full"
                                    style={{
                                        background:
                                            getFamilleColor(selectedFamille),
                                    }}
                                />
                                {familleLabel(selectedFamille)}
                                <span className="ml-1 opacity-60">×</span>
                            </Badge>
                        )}
                        {selectedDept && (
                            <Badge
                                variant="secondary"
                                className="cursor-pointer gap-1"
                                onClick={() => handleSelectDept(null)}
                            >
                                Dép. {selectedDept}
                                <span className="ml-1 opacity-60">×</span>
                            </Badge>
                        )}
                        <button
                            onClick={() => {
                                setSelectedFamille(null);
                                setSelectedDept(null);
                                doVisit({ famille: null, dept: null });
                            }}
                            className="text-xs text-muted-foreground underline hover:text-foreground"
                        >
                            Réinitialiser les filtres
                        </button>
                    </div>
                )}

                {/* ── Row 1 : Bar chart + Carte ──────────────────────────────── */}
                <div className="mb-4 grid grid-cols-1 gap-4 lg:grid-cols-5">
                    <Card className="lg:col-span-2">
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium">
                                Top secteurs
                                {isLoading && (
                                    <span className="ml-2 text-xs font-normal text-muted-foreground">
                                        Chargement…
                                    </span>
                                )}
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
                                    <div className="flex h-80 items-center justify-center text-sm text-muted-foreground">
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
                                        — filtré sur{' '}
                                        {familleLabel(selectedFamille)}
                                    </span>
                                )}
                                {selectedDept && (
                                    <Badge
                                        variant="outline"
                                        className="ml-2 text-xs font-normal"
                                    >
                                        Dép. {selectedDept} sélectionné
                                    </Badge>
                                )}
                                {isLoading && (
                                    <span className="ml-2 text-xs font-normal text-muted-foreground">
                                        Chargement…
                                    </span>
                                )}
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
                                    — {familleLabel(selectedFamille)}
                                </span>
                            )}
                            {isLoading && (
                                <span className="ml-2 text-xs font-normal text-muted-foreground">
                                    Chargement…
                                </span>
                            )}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="pt-0">
                        {(mensuel.data ?? []).length > 0 ? (
                            <SecteurLineChart
                                data={mensuel.data}
                                // Les familles RÉSOLUES, pas `selectedFamille` : un slug parent n'existe
                                // dans aucune ligne depuis les éclatements, la courbe s'ouvrait vide.
                                selectedFamilles={
                                    selectedFamille ? famille_slugs : []
                                }
                            />
                        ) : (
                            !isLoading && (
                                <div className="flex h-64 items-center justify-center text-sm text-muted-foreground">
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
                                    {totalFiltre === null ? (
                                        <>
                                            Total :{' '}
                                            {total.toLocaleString('fr-FR')}{' '}
                                            cessions
                                        </>
                                    ) : (
                                        <>
                                            Secteur :{' '}
                                            <strong>
                                                {totalFiltre.toLocaleString(
                                                    'fr-FR',
                                                )}
                                            </strong>{' '}
                                            cessions
                                            {' · '}marché entier :{' '}
                                            {total.toLocaleString('fr-FR')}
                                        </>
                                    )}
                                </span>
                            )}
                        </div>
                    </CardHeader>
                    <CardContent className="pt-0">
                        {(secteurs.data ?? []).length === 0 && !isLoading ? (
                            <div className="py-8 text-center text-sm text-muted-foreground">
                                Aucune donnée
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b text-left">
                                            <th className="pr-4 pb-2 font-medium text-muted-foreground">
                                                Secteur
                                            </th>
                                            <th className="pr-4 pb-2 text-right font-medium text-muted-foreground">
                                                Volume
                                            </th>
                                            <th
                                                className="pr-4 pb-2 text-right font-medium text-muted-foreground"
                                                title="Part du marché entier — le tableau reste la répartition de tous les secteurs, même sous un filtre."
                                            >
                                                % marché
                                            </th>
                                            <th className="pr-4 pb-2 font-medium text-muted-foreground">
                                                Top département
                                            </th>
                                            <th className="pr-4 pb-2 text-right font-medium text-muted-foreground">
                                                Capital moy.
                                            </th>
                                            <th
                                                className="pr-4 pb-2 text-right font-medium text-muted-foreground"
                                                title="Prix de cession médian : la moitié des cessions du secteur se font en dessous. Préféré à la moyenne, écrasée par quelques opérations à plusieurs dizaines de M€."
                                            >
                                                Prix médian
                                            </th>
                                            <th className="pr-4 pb-2 text-right font-medium text-muted-foreground">
                                                INPI %
                                            </th>
                                            <th className="pr-4 pb-2 text-right font-medium text-muted-foreground">
                                                Opp. Reprise
                                            </th>
                                            <th className="pr-4 pb-2 text-right font-medium text-muted-foreground">
                                                Score moy.
                                            </th>
                                            <th className="pb-2 text-right font-medium text-muted-foreground">
                                                Var. mensuelle
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {[...(secteurs.data ?? [])]
                                            .sort((a, b) => b.count - a.count)
                                            .map((row) => {
                                                const isSelected =
                                                    selectedFamille ===
                                                    row.famille;
                                                const isDimmed =
                                                    selectedFamille &&
                                                    !isSelected;
                                                const capitalMoy =
                                                    row.capital_moyen;
                                                const capitalStr =
                                                    capitalMoy == null
                                                        ? '—'
                                                        : capitalMoy >=
                                                            1_000_000
                                                          ? (
                                                                capitalMoy /
                                                                1_000_000
                                                            ).toLocaleString(
                                                                'fr-FR',
                                                                {
                                                                    maximumFractionDigits: 1,
                                                                },
                                                            ) + ' M€'
                                                          : capitalMoy >= 1_000
                                                            ? Math.round(
                                                                  capitalMoy /
                                                                      1_000,
                                                              ).toLocaleString(
                                                                  'fr-FR',
                                                              ) + ' k€'
                                                            : capitalMoy.toLocaleString(
                                                                  'fr-FR',
                                                              ) + ' €';
                                                return (
                                                    <tr
                                                        key={row.famille}
                                                        className={`cursor-pointer border-b transition-colors last:border-0 hover:bg-muted/40 ${
                                                            isDimmed
                                                                ? 'opacity-40'
                                                                : ''
                                                        } ${isSelected ? 'bg-muted/60' : ''}`}
                                                        onClick={() =>
                                                            handleSelectFamille(
                                                                isSelected
                                                                    ? null
                                                                    : row.famille,
                                                            )
                                                        }
                                                    >
                                                        <td className="py-2.5 pr-4">
                                                            <div className="flex items-center gap-2">
                                                                <span
                                                                    className="inline-block h-2.5 w-2.5 flex-shrink-0 rounded-full"
                                                                    style={{
                                                                        background:
                                                                            getFamilleColor(
                                                                                row.famille,
                                                                            ),
                                                                    }}
                                                                />
                                                                <span
                                                                    className={
                                                                        isSelected
                                                                            ? 'font-medium'
                                                                            : ''
                                                                    }
                                                                >
                                                                    {familleLabel(
                                                                        row.famille,
                                                                    )}
                                                                </span>
                                                            </div>
                                                        </td>
                                                        <td className="py-2.5 pr-4 text-right tabular-nums">
                                                            {row.count.toLocaleString(
                                                                'fr-FR',
                                                            )}
                                                            {((row.judiciaire_cnt ??
                                                                0) > 0 ||
                                                                (row.amiable_cnt ??
                                                                    0) > 0) && (
                                                                <div className="mt-0.5 flex justify-end gap-1">
                                                                    {(row.judiciaire_cnt ??
                                                                        0) >
                                                                        0 && (
                                                                        <span className="text-xs text-red-600 tabular-nums">
                                                                            {
                                                                                row.judiciaire_cnt
                                                                            }
                                                                            J
                                                                        </span>
                                                                    )}
                                                                    {(row.amiable_cnt ??
                                                                        0) >
                                                                        0 && (
                                                                        <span className="text-xs text-green-600 tabular-nums">
                                                                            {
                                                                                row.amiable_cnt
                                                                            }
                                                                            A
                                                                        </span>
                                                                    )}
                                                                </div>
                                                            )}
                                                        </td>
                                                        <td className="py-2.5 pr-4 text-right text-muted-foreground tabular-nums">
                                                            {row.pct}%
                                                        </td>
                                                        <td className="py-2.5 pr-4">
                                                            {row.top_departement ? (
                                                                <button
                                                                    className="text-xs text-primary hover:underline"
                                                                    onClick={(
                                                                        e,
                                                                    ) => {
                                                                        e.stopPropagation();
                                                                        handleSelectDept(
                                                                            selectedDept ===
                                                                                row.top_departement
                                                                                ? null
                                                                                : row.top_departement,
                                                                        );
                                                                    }}
                                                                >
                                                                    Dép.{' '}
                                                                    {
                                                                        row.top_departement
                                                                    }
                                                                </button>
                                                            ) : (
                                                                <span className="text-muted-foreground">
                                                                    —
                                                                </span>
                                                            )}
                                                        </td>
                                                        <td className="py-2.5 pr-4 text-right text-xs text-muted-foreground tabular-nums">
                                                            {capitalStr}
                                                        </td>
                                                        <td className="py-2.5 pr-4 text-right text-xs tabular-nums">
                                                            {row.prix_median !=
                                                            null ? (
                                                                <>
                                                                    <span className="font-medium text-green-700 dark:text-green-400">
                                                                        {formatPrix(
                                                                            row.prix_median,
                                                                        )}
                                                                    </span>
                                                                    {row.prix_moyen !=
                                                                        null && (
                                                                        <div
                                                                            className="text-[10px] text-muted-foreground/70"
                                                                            title="Prix moyen — sensible aux valeurs extrêmes ; un écart fort avec la médiane signale des cessions atypiques."
                                                                        >
                                                                            moy.{' '}
                                                                            {formatPrix(
                                                                                row.prix_moyen,
                                                                            )}
                                                                        </div>
                                                                    )}
                                                                </>
                                                            ) : (
                                                                <span className="text-muted-foreground/40">
                                                                    —
                                                                </span>
                                                            )}
                                                        </td>
                                                        <td className="py-2.5 pr-4 text-right">
                                                            {row.inpi_pct !=
                                                            null ? (
                                                                <div className="flex items-center justify-end gap-1.5">
                                                                    <div className="h-1.5 w-12 overflow-hidden rounded-full bg-muted">
                                                                        <div
                                                                            className="h-full rounded-full bg-purple-400"
                                                                            style={{
                                                                                width: `${row.inpi_pct}%`,
                                                                            }}
                                                                        />
                                                                    </div>
                                                                    <span className="text-xs font-medium text-purple-700 tabular-nums">
                                                                        {
                                                                            row.inpi_pct
                                                                        }
                                                                        %
                                                                    </span>
                                                                </div>
                                                            ) : (
                                                                <span className="text-xs text-muted-foreground">
                                                                    —
                                                                </span>
                                                            )}
                                                        </td>
                                                        <td className="py-2.5 pr-4 text-right">
                                                            {row.reprise_sector_filter ? (
                                                                <a
                                                                    href={`/opportunites?naf_search=${row.reprise_sector_filter}`}
                                                                    onClick={(
                                                                        e,
                                                                    ) =>
                                                                        e.stopPropagation()
                                                                    }
                                                                    className="inline-flex items-center gap-1"
                                                                >
                                                                    {(row.reprise_count ??
                                                                        0) >
                                                                    0 ? (
                                                                        <Badge className="border-green-200 bg-green-100 text-xs text-green-800 tabular-nums hover:bg-green-200">
                                                                            {
                                                                                row.reprise_count
                                                                            }
                                                                        </Badge>
                                                                    ) : (
                                                                        <span className="text-xs text-muted-foreground">
                                                                            0
                                                                        </span>
                                                                    )}
                                                                </a>
                                                            ) : (
                                                                <span className="text-xs text-muted-foreground">
                                                                    {row.reprise_count ??
                                                                        0}
                                                                </span>
                                                            )}
                                                        </td>
                                                        <td className="py-2.5 pr-4 text-right">
                                                            {row.reprise_avg_score !=
                                                            null ? (
                                                                <span className="text-xs font-medium tabular-nums">
                                                                    {
                                                                        row.reprise_avg_score
                                                                    }
                                                                    <span className="font-normal text-muted-foreground">
                                                                        /100
                                                                    </span>
                                                                </span>
                                                            ) : (
                                                                <span className="text-xs text-muted-foreground">
                                                                    —
                                                                </span>
                                                            )}
                                                        </td>
                                                        <td className="py-2.5 text-right">
                                                            <VariationBadge
                                                                value={
                                                                    row.variation_mensuelle
                                                                }
                                                            />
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
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <CardTitle className="flex items-center gap-2 text-sm font-medium">
                                {selectedFamille ? (
                                    <>
                                        <span
                                            className="inline-block h-2.5 w-2.5 flex-shrink-0 rounded-full"
                                            style={{
                                                background:
                                                    familleColor(
                                                        selectedFamille,
                                                    ),
                                            }}
                                        />
                                        Codes NAF —{' '}
                                        {familleLabel(selectedFamille)}
                                    </>
                                ) : (
                                    'Top codes NAF (toutes familles)'
                                )}
                                {isLoading && (
                                    <span className="ml-2 text-xs font-normal text-muted-foreground">
                                        Chargement…
                                    </span>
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
                            <div className="py-6 text-center text-sm text-muted-foreground">
                                Aucune donnée
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b text-left">
                                            <th className="w-24 pb-2 font-medium text-muted-foreground">
                                                Code NAF
                                            </th>
                                            <th className="pb-2 font-medium text-muted-foreground">
                                                Activité
                                            </th>
                                            {!selectedFamille && (
                                                <th className="pb-2 font-medium text-muted-foreground">
                                                    Famille
                                                </th>
                                            )}
                                            <th className="pr-4 pb-2 text-right font-medium text-muted-foreground">
                                                Volume
                                            </th>
                                            <th className="pb-2 text-right font-medium text-muted-foreground">
                                                % du groupe
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {(naf_codes.data ?? []).map((row) => {
                                            const color = familleColor(
                                                row.famille,
                                            );
                                            const barWidth = Math.min(
                                                100,
                                                row.pct *
                                                    (selectedFamille ? 2 : 5),
                                            );
                                            return (
                                                <tr
                                                    key={row.code}
                                                    className="border-b transition-colors last:border-0 hover:bg-muted/30"
                                                >
                                                    <td className="py-2 pr-3">
                                                        <code className="rounded bg-muted px-1.5 py-0.5 font-mono text-xs text-foreground">
                                                            {row.code}
                                                        </code>
                                                    </td>
                                                    <td className="py-2 pr-4">
                                                        <span className="text-sm">
                                                            {row.label}
                                                        </span>
                                                    </td>
                                                    {!selectedFamille && (
                                                        <td className="py-2 pr-4">
                                                            <button
                                                                className="flex items-center gap-1.5 text-xs hover:underline"
                                                                onClick={() =>
                                                                    handleSelectFamille(
                                                                        row.famille,
                                                                    )
                                                                }
                                                            >
                                                                <span
                                                                    className="inline-block h-2 w-2 flex-shrink-0 rounded-full"
                                                                    style={{
                                                                        background:
                                                                            familleColor(
                                                                                row.famille,
                                                                            ),
                                                                    }}
                                                                />
                                                                {familleLabel(
                                                                    row.famille,
                                                                )}
                                                            </button>
                                                        </td>
                                                    )}
                                                    <td className="py-2 pr-4 text-right font-medium tabular-nums">
                                                        {row.count.toLocaleString(
                                                            'fr-FR',
                                                        )}
                                                    </td>
                                                    <td className="py-2 text-right">
                                                        <div className="flex items-center justify-end gap-2">
                                                            <div className="h-1.5 w-20 overflow-hidden rounded-full bg-muted">
                                                                <div
                                                                    className="h-full rounded-full transition-all"
                                                                    style={{
                                                                        width: `${barWidth}%`,
                                                                        background:
                                                                            color,
                                                                    }}
                                                                />
                                                            </div>
                                                            <span className="w-10 text-right text-xs text-muted-foreground tabular-nums">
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

                {/* Panneau « Âge de l'entreprise au moment de la cession » RETIRÉ (juin 2026).
                Il calculait `date_publication - dateCreationUniteLegale` sur le SIREN de la
                ligne — or ce SIREN est celui de l'ACQUÉREUR (siren_acheteur = siren sur 100 %
                des annonces où l'acheteur est renseigné), et cette société est le plus souvent
                créée POUR l'opération (« Mise en activité d'une société suite à achat »,
                « immatriculation »). L'écrasante tranche 0–4 ans était donc un artefact du mode
                de publication BODACC, pas une réalité de marché — l'indicateur ne mesurait ni
                l'âge du fonds vendu ni l'ancienneté du cédant. */}

                {/* ── Row 6 : Âge des dirigeants ────────────────────────────── */}
                {age_dirigeants && (
                    <Card className="mt-4">
                        <CardHeader className="pb-3">
                            <div className="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <CardTitle className="flex items-center gap-2 text-sm font-medium">
                                        Profil d'âge des repreneurs
                                        {isLoading && (
                                            <span className="text-xs font-normal text-muted-foreground">
                                                Chargement…
                                            </span>
                                        )}
                                    </CardTitle>
                                    <p className="mt-0.5 text-xs text-muted-foreground">
                                        Dirigeant de la société ACQUÉREUSE — le
                                        BODACC publie l'annonce au nom de
                                        l'acheteur. Source : date de naissance
                                        INPI · précision ±1 an
                                        {selectedFamille &&
                                            ` · ${familleLabel(selectedFamille)}`}
                                    </p>
                                </div>
                                {age_dirigeants.couverture_pct > 0 && (
                                    <Badge
                                        variant="outline"
                                        className="text-xs font-normal"
                                    >
                                        {age_dirigeants.couverture_pct}% des
                                        cessions enrichies INPI
                                    </Badge>
                                )}
                            </div>
                        </CardHeader>
                        <CardContent className="pt-0">
                            {age_dirigeants.global.avec_age === 0 &&
                            !isLoading ? (
                                <div className="py-6 text-center text-sm text-muted-foreground">
                                    Aucune donnée — enrichissement INPI requis
                                </div>
                            ) : (
                                <>
                                    {/* ── KPI + distribution globale ───────────────── */}
                                    <div className="mb-6 grid grid-cols-1 items-center gap-6 sm:grid-cols-[auto_1fr]">
                                        {/* Âge moyen */}
                                        <div className="flex min-w-[120px] flex-col items-center justify-center rounded-xl bg-gradient-to-b from-muted/60 to-muted/20 px-8 py-5">
                                            <span className="text-5xl leading-none font-bold tabular-nums">
                                                {age_dirigeants.global
                                                    .age_moyen != null
                                                    ? Math.round(
                                                          age_dirigeants.global
                                                              .age_moyen,
                                                      )
                                                    : '—'}
                                            </span>
                                            <span className="mt-1.5 text-sm text-muted-foreground">
                                                ans en moyenne
                                            </span>
                                            <span className="mt-0.5 text-xs text-muted-foreground/70">
                                                {age_dirigeants.global.avec_age.toLocaleString(
                                                    'fr-FR',
                                                )}{' '}
                                                dirigeants
                                            </span>
                                        </div>

                                        {/* Barres par tranche */}
                                        {(() => {
                                            const g = age_dirigeants.global;
                                            const total = g.avec_age;
                                            const segments = [
                                                {
                                                    label: 'Moins de 45 ans',
                                                    value: g.age_moins_45,
                                                    color: '#3b82f6',
                                                    bg: 'bg-blue-500',
                                                },
                                                {
                                                    label: '45 à 54 ans',
                                                    value: g.age_45_54,
                                                    color: '#6366f1',
                                                    bg: 'bg-indigo-500',
                                                },
                                                {
                                                    label: '55 à 64 ans',
                                                    value: g.age_55_64,
                                                    color: '#f97316',
                                                    bg: 'bg-orange-500',
                                                },
                                                {
                                                    label: '65 ans et plus',
                                                    value: g.age_65_plus,
                                                    color: '#ef4444',
                                                    bg: 'bg-red-500',
                                                },
                                            ];
                                            return (
                                                <div className="space-y-2">
                                                    {segments.map((seg) => {
                                                        const pct =
                                                            total > 0
                                                                ? (seg.value /
                                                                      total) *
                                                                  100
                                                                : 0;
                                                        const pctRound =
                                                            Math.round(pct);
                                                        return (
                                                            <div
                                                                key={seg.label}
                                                                className="flex items-center gap-3"
                                                            >
                                                                <span className="w-30 flex-shrink-0 text-xs text-muted-foreground">
                                                                    {seg.label}
                                                                </span>
                                                                <div className="relative h-6 flex-1 overflow-hidden rounded-md bg-muted/50">
                                                                    <div
                                                                        className="h-full rounded-md transition-all duration-500"
                                                                        style={{
                                                                            width: `${pct}%`,
                                                                            background:
                                                                                seg.color,
                                                                            opacity: 0.88,
                                                                        }}
                                                                    />
                                                                    {pct >=
                                                                        10 && (
                                                                        <span className="absolute inset-0 flex items-center pl-2.5 text-xs font-semibold text-white">
                                                                            {
                                                                                pctRound
                                                                            }
                                                                            %
                                                                        </span>
                                                                    )}
                                                                </div>
                                                                {pct < 10 && (
                                                                    <span
                                                                        className="w-7 flex-shrink-0 text-xs font-semibold tabular-nums"
                                                                        style={{
                                                                            color: seg.color,
                                                                        }}
                                                                    >
                                                                        {
                                                                            pctRound
                                                                        }
                                                                        %
                                                                    </span>
                                                                )}
                                                                {pct >= 10 && (
                                                                    <span className="w-7 flex-shrink-0" />
                                                                )}
                                                                <span className="w-16 flex-shrink-0 text-right text-xs text-muted-foreground tabular-nums">
                                                                    {seg.value.toLocaleString(
                                                                        'fr-FR',
                                                                    )}
                                                                </span>
                                                            </div>
                                                        );
                                                    })}
                                                    {/* Barre empilée résumé */}
                                                    <div className="mt-1 flex h-2 overflow-hidden rounded-full">
                                                        {segments.map((s) => (
                                                            <div
                                                                key={s.label}
                                                                style={{
                                                                    width: `${total > 0 ? (s.value / total) * 100 : 0}%`,
                                                                    background:
                                                                        s.color,
                                                                }}
                                                            />
                                                        ))}
                                                    </div>
                                                </div>
                                            );
                                        })()}
                                    </div>

                                    {/* ── Âge moyen par secteur ────────────────────── */}
                                    {(age_dirigeants.par_famille ?? []).length >
                                        0 &&
                                        (() => {
                                            const sorted = [
                                                ...age_dirigeants.par_famille,
                                            ].sort(
                                                (a, b) =>
                                                    b.age_moyen - a.age_moyen,
                                            );
                                            const ageMoyenGlobal =
                                                age_dirigeants.global
                                                    .age_moyen != null
                                                    ? Math.round(
                                                          age_dirigeants.global
                                                              .age_moyen,
                                                      )
                                                    : null;
                                            const chartH = Math.max(
                                                240,
                                                sorted.length * 38,
                                            );

                                            return (
                                                <>
                                                    <div className="mb-3 flex items-center gap-3">
                                                        <p className="text-xs font-semibold tracking-wide whitespace-nowrap text-muted-foreground uppercase">
                                                            Âge moyen par
                                                            secteur
                                                        </p>
                                                        <div className="flex-1 border-t border-border/40" />
                                                        {ageMoyenGlobal && (
                                                            <span className="flex items-center gap-1 text-xs whitespace-nowrap text-muted-foreground">
                                                                <span className="inline-block w-5 border-t border-dashed border-muted-foreground" />
                                                                Moyenne globale
                                                                (
                                                                {ageMoyenGlobal}{' '}
                                                                ans)
                                                            </span>
                                                        )}
                                                    </div>

                                                    <ResponsiveContainer
                                                        width="100%"
                                                        height={chartH}
                                                    >
                                                        <BarChart
                                                            data={sorted}
                                                            layout="vertical"
                                                            margin={{
                                                                top: 2,
                                                                right: 72,
                                                                left: 4,
                                                                bottom: 2,
                                                            }}
                                                            barCategoryGap="28%"
                                                        >
                                                            <XAxis
                                                                type="number"
                                                                domain={[
                                                                    30, 75,
                                                                ]}
                                                                tick={{
                                                                    fontSize: 10,
                                                                    fill: 'hsl(var(--muted-foreground))',
                                                                }}
                                                                tickLine={false}
                                                                axisLine={false}
                                                                tickFormatter={(
                                                                    v,
                                                                ) => `${v}`}
                                                            />
                                                            <YAxis
                                                                type="category"
                                                                dataKey="famille"
                                                                tickFormatter={
                                                                    familleAxisTick
                                                                }
                                                                tick={{
                                                                    fontSize: 10.5,
                                                                    fill: 'hsl(var(--muted-foreground))',
                                                                }}
                                                                width={148}
                                                                tickLine={false}
                                                                axisLine={false}
                                                            />
                                                            <Tooltip
                                                                cursor={{
                                                                    fill: 'hsl(var(--muted))',
                                                                    opacity: 0.5,
                                                                    radius: 4,
                                                                }}
                                                                content={({
                                                                    payload,
                                                                    label,
                                                                }) => {
                                                                    if (
                                                                        !payload?.length
                                                                    )
                                                                        return null;
                                                                    const r =
                                                                        payload[0]
                                                                            .payload as (typeof sorted)[0];
                                                                    return (
                                                                        <div className="space-y-0.5 rounded-md border border-border bg-popover px-3 py-2 text-xs shadow-md">
                                                                            <p className="mb-1 font-semibold">
                                                                                {familleLabel(
                                                                                    String(
                                                                                        label,
                                                                                    ),
                                                                                )}
                                                                            </p>
                                                                            <p>
                                                                                Âge
                                                                                moyen
                                                                                :{' '}
                                                                                <strong>
                                                                                    {
                                                                                        r.age_moyen
                                                                                    }{' '}
                                                                                    ans
                                                                                </strong>
                                                                            </p>
                                                                            <p>
                                                                                Dirigeants
                                                                                ≥
                                                                                55
                                                                                ans
                                                                                :{' '}
                                                                                <strong className="text-orange-600">
                                                                                    {
                                                                                        r.pct_senior
                                                                                    }

                                                                                    %
                                                                                </strong>{' '}
                                                                                (
                                                                                {r.age_senior.toLocaleString(
                                                                                    'fr-FR',
                                                                                )}

                                                                                )
                                                                            </p>
                                                                            <p className="pt-0.5 text-muted-foreground">
                                                                                {r.avec_age.toLocaleString(
                                                                                    'fr-FR',
                                                                                )}{' '}
                                                                                dirigeants
                                                                                avec
                                                                                données
                                                                            </p>
                                                                        </div>
                                                                    );
                                                                }}
                                                            />
                                                            {ageMoyenGlobal && (
                                                                <ReferenceLine
                                                                    x={
                                                                        ageMoyenGlobal
                                                                    }
                                                                    stroke="hsl(var(--muted-foreground))"
                                                                    strokeDasharray="4 3"
                                                                    strokeWidth={
                                                                        1.5
                                                                    }
                                                                />
                                                            )}
                                                            <Bar
                                                                dataKey="age_moyen"
                                                                radius={[
                                                                    0, 4, 4, 0,
                                                                ]}
                                                                maxBarSize={22}
                                                            >
                                                                {sorted.map(
                                                                    (row) => (
                                                                        <Cell
                                                                            key={
                                                                                row.famille
                                                                            }
                                                                            fill={familleColor(
                                                                                row.famille,
                                                                            )}
                                                                            fillOpacity={
                                                                                0.85
                                                                            }
                                                                        />
                                                                    ),
                                                                )}
                                                                <LabelList
                                                                    dataKey="age_moyen"
                                                                    position="right"
                                                                    formatter={(
                                                                        v: unknown,
                                                                    ) =>
                                                                        `${Math.round(v as number)} ans`
                                                                    }
                                                                    style={{
                                                                        fontSize: 11,
                                                                        fontWeight: 600,
                                                                    }}
                                                                />
                                                            </Bar>
                                                        </BarChart>
                                                    </ResponsiveContainer>

                                                    {/* % seniors par secteur */}
                                                    <div className="mt-4 grid grid-cols-2 gap-1.5 sm:grid-cols-3 lg:grid-cols-4">
                                                        {[...sorted]
                                                            .sort(
                                                                (a, b) =>
                                                                    b.pct_senior -
                                                                    a.pct_senior,
                                                            )
                                                            .map((row) => (
                                                                <div
                                                                    key={
                                                                        row.famille
                                                                    }
                                                                    className="flex items-center gap-2 rounded-lg bg-muted/30 px-2.5 py-1.5"
                                                                >
                                                                    <span
                                                                        className="inline-block h-2 w-2 flex-shrink-0 rounded-full"
                                                                        style={{
                                                                            background:
                                                                                familleColor(
                                                                                    row.famille,
                                                                                ),
                                                                        }}
                                                                    />
                                                                    <span className="min-w-0 flex-1 truncate text-xs text-muted-foreground">
                                                                        {familleLabel(
                                                                            row.famille,
                                                                        )}
                                                                    </span>
                                                                    <span
                                                                        className={`flex-shrink-0 text-xs font-semibold tabular-nums ${
                                                                            row.pct_senior >=
                                                                            60
                                                                                ? 'text-red-600'
                                                                                : row.pct_senior >=
                                                                                    45
                                                                                  ? 'text-orange-600'
                                                                                  : 'text-muted-foreground'
                                                                        }`}
                                                                    >
                                                                        {
                                                                            row.pct_senior
                                                                        }
                                                                        %
                                                                    </span>
                                                                </div>
                                                            ))}
                                                    </div>
                                                    <p className="mt-2 text-right text-xs text-muted-foreground">
                                                        % de dirigeants ≥ 55 ans
                                                        par secteur
                                                    </p>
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
