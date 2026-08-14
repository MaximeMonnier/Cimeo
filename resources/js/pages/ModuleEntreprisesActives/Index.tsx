import { FilterMultiSelect } from '@/components/common/FilterSelect';
import SortIcon from '@/components/common/SortIcon';
import { CompanyPagination } from '@/components/entreprises/CompanyPagination';
import { Badge } from '@/components/ui/badge';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { cleanText, formatDateShort } from '@/lib/utils';
import type {
    EntrepriseActive,
    EntrepriseActiveSortColumn,
    EntreprisesActivesFilters,
    PaginatedResponse,
} from '@/types';
import { router } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { useRef, useState } from 'react';
import { route } from 'ziggy-js';

/** Option react-select (même convention que Carte.tsx). */
type Opt = { value: string; label: string };

const CATEGORIES: Opt[] = [
    { value: 'PME', label: 'PME' },
    { value: 'ETI', label: 'ETI' },
    { value: 'GE', label: 'Grande entreprise' },
];

/**
 * Tranches d'effectif proposées au filtre.
 * Les bornes sont exprimées dans la même échelle approchée que `effectif_approx`
 * (cf. App\Support\TrancheEffectif) — ce sont des valeurs de tri, pas des effectifs réels.
 */
const EFFECTIFS: { label: string; min?: number; max?: number }[] = [
    { label: 'Tous' },
    { label: '1 à 9 salariés', min: 1, max: 7 },
    { label: '10 à 49 salariés', min: 12, max: 35 },
    { label: '50 à 249 salariés', min: 75, max: 300 },
    { label: '250 salariés et plus', min: 375 },
];

/**
 * Profondeur de pagination maximale — DOIT rester alignée sur la règle `page`
 * de `EntreprisesActivesRequest`.
 *
 * Valeur mesurée : le coût reste linéaire jusqu'ici (page 1 000 = 25 ms,
 * page 2 000 = 55 ms) puis explose (page 10 000 = 3 449 ms, MySQL devant remonter
 * 250 000 lignes pour en rendre 25). Au-delà, la bonne réponse est le filtre,
 * pas la page suivante.
 */
const MAX_PAGE = 2_000;

/** Colonnes du tableau. `col` absent = colonne non triable. */
const COLUMNS: {
    col?: EntrepriseActiveSortColumn;
    label: string;
    className?: string;
}[] = [
    { col: 'raison_sociale', label: 'Entreprise' },
    { label: 'SIREN' },
    { col: 'forme_juridique', label: 'Forme' },
    { col: 'famille', label: 'Secteur' },
    { col: 'ville', label: 'Localisation' },
    { col: 'effectif_approx', label: 'Effectif' },
    { col: 'date_creation', label: 'Création', className: 'whitespace-nowrap' },
];

/**
 * En-tête de colonne triable.
 *
 * Défini au niveau module, PAS dans le corps de la page : un composant créé pendant
 * le rendu est démonté puis remonté à chaque rendu du parent (React le voit comme un
 * type différent). C'est ce que signale `react-hooks/static-components` — la règle
 * échoue sur `ModuleVendeur/Vendeurs.tsx`, ne pas reproduire le motif ici.
 */
function SortTh({
    col,
    label,
    className = '',
    sortBy,
    sortDir,
    onSort,
}: {
    col: string;
    label: string;
    className?: string;
    sortBy: string;
    sortDir: string;
    onSort: (col: string) => void;
}) {
    return (
        <th
            className={`px-4 py-3 font-medium text-muted-foreground ${className}`}
            aria-sort={
                sortBy === col
                    ? sortDir === 'asc'
                        ? 'ascending'
                        : 'descending'
                    : 'none'
            }
        >
            <button
                type="button"
                className="inline-flex items-center transition-colors hover:text-foreground"
                onClick={() => onSort(col)}
            >
                {label}
                <SortIcon col={col} sortBy={sortBy} sortDir={sortDir} />
            </button>
        </th>
    );
}

interface PageProps {
    entreprises: PaginatedResponse<EntrepriseActive>;
    filters: EntreprisesActivesFilters;
    familles: string[];
    departements: string[];
    derniere_maj: string | null;
}

export default function EntreprisesActives({
    entreprises,
    filters: initialFilters,
    familles,
    departements,
    derniere_maj,
}: PageProps) {
    const [searchInput, setSearchInput] = useState(initialFilters.search ?? '');
    const [isLoading, setIsLoading] = useState(false);
    const searchTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

    const sortBy = initialFilters.sort_by ?? 'date_creation';
    const sortDir = initialFilters.sort_dir ?? 'desc';

    const familleOptions: Opt[] = familles.map((f) => ({ value: f, label: f }));
    const departementOptions: Opt[] = departements.map((d) => ({
        value: d,
        label: d,
    }));

    /** Navigation Inertia — un seul point d'entrée pour tous les changements de filtre (ADR-001). */
    type VisitParam = string | number | boolean | string[] | undefined;

    const doVisit = (overrides: Record<string, VisitParam> = {}) => {
        const params: Record<string, VisitParam> = {
            search: searchInput || undefined,
            famille: initialFilters.famille?.length
                ? initialFilters.famille
                : undefined,
            departement: initialFilters.departement?.length
                ? initialFilters.departement
                : undefined,
            categorie_entreprise: initialFilters.categorie_entreprise?.length
                ? initialFilters.categorie_entreprise
                : undefined,
            effectif_min: initialFilters.effectif_min || undefined,
            effectif_max: initialFilters.effectif_max || undefined,
            per_page: entreprises.per_page,
            sort_by: sortBy,
            sort_dir: sortDir,
            ...overrides,
        };

        Object.keys(params).forEach(
            (k) => params[k] === undefined && delete params[k],
        );

        router.visit(route('entreprises-actives.index'), {
            data: params,
            only: ['entreprises', 'filters'],
            preserveState: true,
            preserveScroll: true,
            onStart: () => setIsLoading(true),
            onFinish: () => setIsLoading(false),
        });
    };

    const handleSearchChange = (value: string) => {
        setSearchInput(value);
        if (searchTimer.current) clearTimeout(searchTimer.current);
        searchTimer.current = setTimeout(
            () => doVisit({ search: value || undefined, page: 1 }),
            400,
        );
    };

    const toggleSort = (col: string) => {
        const newDir = sortBy === col && sortDir === 'desc' ? 'asc' : 'desc';
        doVisit({ sort_by: col, sort_dir: newDir, page: 1 });
    };

    const resetFilters = () => {
        setSearchInput('');
        router.visit(route('entreprises-actives.index'), {
            only: ['entreprises', 'filters'],
            preserveState: true,
            preserveScroll: true,
        });
    };

    const hasActiveFilters =
        !!searchInput ||
        !!initialFilters.famille?.length ||
        !!initialFilters.departement?.length ||
        !!initialFilters.categorie_entreprise?.length ||
        !!initialFilters.effectif_min ||
        !!initialFilters.effectif_max;

    const currentEffectifLabel =
        EFFECTIFS.find(
            (e) =>
                String(e.min ?? '') ===
                    String(initialFilters.effectif_min ?? '') &&
                String(e.max ?? '') ===
                    String(initialFilters.effectif_max ?? ''),
        )?.label ?? 'Tous';

    const { current_page: page, last_page: lastPage, total } = entreprises;

    // ⚠️ La profondeur de pagination est bornée côté serveur (EntreprisesActivesRequest).
    // Sans ce plafond, le tableau proposait un lien vers la dernière page réelle
    // (172 729 à 25 par page sur 4,3 M de lignes) que la validation refusait ensuite.
    const reachableLastPage = Math.min(lastPage, MAX_PAGE);

    return (
        <AppSidebarLayout>
            <div className="space-y-6 p-6">
                {/* ── En-tête ─────────────────────────────────────────────── */}
                <div>
                    <h1 className="text-2xl font-semibold">
                        Entreprises actives
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Les sociétés commerciales en activité, telles que
                        publiées par l'INSEE.
                        {derniere_maj && (
                            <>
                                {' '}
                                Stock SIRENE importé le{' '}
                                {formatDateShort(derniere_maj)}.
                            </>
                        )}
                    </p>
                </div>

                {/* ── Filtres ─────────────────────────────────────────────── */}
                <div className="rounded-lg border bg-card p-4">
                    <div className="grid gap-3 md:grid-cols-2 lg:grid-cols-4">
                        <div className="lg:col-span-2">
                            <label className="mb-1 block text-xs font-medium text-muted-foreground">
                                Rechercher (nom, sigle, enseigne ou SIREN)
                            </label>
                            <input
                                type="text"
                                value={searchInput}
                                onChange={(e) =>
                                    handleSearchChange(e.target.value)
                                }
                                placeholder="Ex. : boulangerie, 552032534…"
                                className="h-[38px] w-full rounded-md border border-input bg-background px-3 text-sm"
                            />
                        </div>

                        <FilterMultiSelect
                            label="Secteur"
                            options={familleOptions}
                            values={initialFilters.famille ?? []}
                            onChange={(famille) =>
                                doVisit({ famille, page: 1 })
                            }
                            placeholder="Tous les secteurs"
                            emptyMessage="Aucun secteur"
                        />

                        <FilterMultiSelect
                            label="Département"
                            options={departementOptions}
                            values={initialFilters.departement ?? []}
                            onChange={(departement) =>
                                doVisit({ departement, page: 1 })
                            }
                            placeholder="Tous"
                            emptyMessage="Aucun département"
                        />

                        <div>
                            <label className="mb-1 flex items-center gap-1.5 text-xs font-semibold text-foreground">
                                Taille
                            </label>
                            <select
                                value={currentEffectifLabel}
                                onChange={(e) => {
                                    const tranche = EFFECTIFS.find(
                                        (t) => t.label === e.target.value,
                                    );
                                    doVisit({
                                        effectif_min: tranche?.min,
                                        effectif_max: tranche?.max,
                                        page: 1,
                                    });
                                }}
                                className="h-[38px] w-full rounded-md border border-input bg-background px-3 text-sm"
                            >
                                {EFFECTIFS.map((t) => (
                                    <option key={t.label} value={t.label}>
                                        {t.label}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <FilterMultiSelect
                            label="Catégorie"
                            options={CATEGORIES}
                            values={initialFilters.categorie_entreprise ?? []}
                            onChange={(categorie_entreprise) =>
                                doVisit({ categorie_entreprise, page: 1 })
                            }
                            placeholder="Toutes"
                            emptyMessage="Aucune catégorie"
                        />
                    </div>

                    <div className="mt-3 flex items-center justify-between">
                        <p className="text-sm text-muted-foreground">
                            {isLoading ? (
                                <span className="inline-flex items-center gap-2">
                                    <Loader2 className="h-3.5 w-3.5 animate-spin" />{' '}
                                    Chargement…
                                </span>
                            ) : (
                                <>
                                    <strong className="text-foreground">
                                        {total.toLocaleString('fr-FR')}
                                    </strong>{' '}
                                    {total > 1 ? 'entreprises' : 'entreprise'}
                                </>
                            )}
                        </p>
                        {hasActiveFilters && (
                            <button
                                type="button"
                                onClick={resetFilters}
                                className="text-sm text-muted-foreground underline-offset-4 hover:text-foreground hover:underline"
                            >
                                Réinitialiser les filtres
                            </button>
                        )}
                    </div>
                </div>

                {/* ── Tableau ─────────────────────────────────────────────── */}
                <div className="overflow-x-auto rounded-lg border bg-card">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b bg-muted/40">
                            <tr>
                                {COLUMNS.map((c) =>
                                    c.col ? (
                                        <SortTh
                                            key={c.label}
                                            col={c.col}
                                            label={c.label}
                                            className={c.className}
                                            sortBy={sortBy}
                                            sortDir={sortDir}
                                            onSort={toggleSort}
                                        />
                                    ) : (
                                        <th
                                            key={c.label}
                                            className={`px-4 py-3 font-medium text-muted-foreground ${c.className ?? ''}`}
                                        >
                                            {c.label}
                                        </th>
                                    ),
                                )}
                            </tr>
                        </thead>
                        <tbody>
                            {entreprises.data.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={COLUMNS.length}
                                        className="px-4 py-10 text-center text-muted-foreground"
                                    >
                                        Aucune entreprise ne correspond à ces
                                        critères.
                                    </td>
                                </tr>
                            )}

                            {entreprises.data.map((e) => (
                                <tr
                                    key={e.siren}
                                    className="border-b last:border-0 hover:bg-muted/30"
                                >
                                    <td className="px-4 py-3">
                                        <div className="font-medium">
                                            {cleanText(e.raison_sociale) ?? '—'}
                                        </div>
                                        {(e.enseigne || e.sigle) && (
                                            <div className="text-xs text-muted-foreground">
                                                {cleanText(e.enseigne) ??
                                                    cleanText(e.sigle)}
                                            </div>
                                        )}
                                        {(e.economie_sociale ||
                                            e.societe_mission) && (
                                            <div className="mt-1 flex gap-1">
                                                {e.economie_sociale && (
                                                    <Badge
                                                        variant="outline"
                                                        className="text-[10px]"
                                                    >
                                                        ESS
                                                    </Badge>
                                                )}
                                                {e.societe_mission && (
                                                    <Badge
                                                        variant="outline"
                                                        className="text-[10px]"
                                                    >
                                                        Société à mission
                                                    </Badge>
                                                )}
                                            </div>
                                        )}
                                    </td>
                                    <td className="px-4 py-3 font-mono text-xs text-muted-foreground">
                                        {e.siren}
                                    </td>
                                    <td className="px-4 py-3">
                                        {e.forme_juridique ? (
                                            <Badge
                                                variant="secondary"
                                                className="font-normal"
                                            >
                                                {e.forme_juridique}
                                            </Badge>
                                        ) : (
                                            '—'
                                        )}
                                    </td>
                                    <td className="px-4 py-3">
                                        <div>{e.famille ?? '—'}</div>
                                        {e.code_naf && (
                                            <div className="text-xs text-muted-foreground">
                                                {e.code_naf}
                                            </div>
                                        )}
                                    </td>
                                    <td className="px-4 py-3">
                                        <div>{cleanText(e.ville) ?? '—'}</div>
                                        {e.departement && (
                                            <div className="text-xs text-muted-foreground">
                                                {e.code_postal ?? e.departement}
                                            </div>
                                        )}
                                    </td>
                                    <td className="px-4 py-3 whitespace-nowrap">
                                        {/* Le code de tranche n'est pas un nombre de salariés — on affiche le libellé. */}
                                        {e.effectif_label ?? '—'}
                                        {e.categorie_entreprise && (
                                            <div className="text-xs text-muted-foreground">
                                                {e.categorie_entreprise}
                                            </div>
                                        )}
                                    </td>
                                    <td className="px-4 py-3 whitespace-nowrap">
                                        {formatDateShort(e.date_creation) ??
                                            '—'}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                {/* ── Pagination ──────────────────────────────────────────── */}
                {/* `CompanyPagination` est LE composant de pagination du projet
                    (cf. resources/CLAUDE.md) : ne pas recâbler les primitives
                    `ui/pagination`, la génération des numéros de page y est déjà
                    factorisée. */}
                <CompanyPagination
                    pagination={{
                        currentPage: page,
                        lastPage: reachableLastPage,
                        total,
                        perPage: entreprises.per_page,
                    }}
                    onPageChange={(p: number) => doVisit({ page: p })}
                    itemNoun="entreprise"
                    disabled={isLoading}
                    summary={
                        lastPage > MAX_PAGE ? (
                            <span className="text-sm text-muted-foreground">
                                {total.toLocaleString('fr-FR')} entreprises —
                                affichage limité aux{' '}
                                {MAX_PAGE.toLocaleString('fr-FR')} premières
                                pages. Affinez les filtres pour atteindre le
                                reste.
                            </span>
                        ) : undefined
                    }
                />
            </div>
        </AppSidebarLayout>
    );
}
