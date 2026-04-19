import { router } from '@inertiajs/react';
import { useState } from 'react';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { route } from 'ziggy-js';

// ─── Types ────────────────────────────────────────────────────────────────────

interface AcquereurRow {
    nom: string;
    siren: string;
    type_personne: 'pm' | 'pp';
    count: number;
    top_departement: string | null;
    nb_departements: number;
    in_db: boolean;
}

interface PageProps {
    acquereurs: { data: AcquereurRow[] };
    filters: { year: number; famille: string | null };
    familles: string[];
    year: number;
}

// ─── Page ─────────────────────────────────────────────────────────────────────

export default function Acquereurs({ acquereurs, filters: initialFilters, familles, year: initialYear }: PageProps) {
    const [year,    setYear]    = useState<2024 | 2025>(initialYear as 2024 | 2025);
    const [famille, setFamille] = useState(initialFilters.famille ?? '');

    const doVisit = (updates: { year?: number; famille?: string } = {}) => {
        const y = updates.year    !== undefined ? updates.year    : year;
        const f = updates.famille !== undefined ? updates.famille : famille;

        const params: Record<string, string | number> = { year: y };
        if (f) params.famille = f;

        router.visit(route('module-vendeur.acquereurs'), {
            data: params,
            only: ['acquereurs', 'filters', 'year'],
            preserveState: true,
            preserveScroll: true,
        });
    };

    return (
        <AppSidebarLayout>
            <div className="space-y-6">

                {/* ── En-tête ── */}
                <div className="flex items-start justify-between flex-wrap gap-4">
                    <div>
                        <h1 className="text-3xl font-bold mb-1">Acheteurs actifs</h1>
                        <p className="text-muted-foreground">
                            Entreprises et personnes ayant acquis plusieurs fonds de commerce — extraits du BODACC
                        </p>
                    </div>
                    <div className="flex items-center gap-3 flex-wrap">
                        {/* Filtre famille */}
                        <select
                            value={famille}
                            onChange={e => { setFamille(e.target.value); doVisit({ famille: e.target.value }); }}
                            className="text-sm border rounded-md px-3 py-1.5 bg-background h-9"
                        >
                            <option value="">Tous les secteurs</option>
                            {familles.map(f => <option key={f} value={f}>{f}</option>)}
                        </select>

                        {/* Sélecteur d'année */}
                        <div className="flex items-center gap-1 rounded-lg border bg-muted p-1">
                            {([2025, 2024] as const).map(y => (
                                <button
                                    key={y}
                                    onClick={() => { setYear(y); doVisit({ year: y }); }}
                                    className={`rounded-md px-4 py-1 text-sm font-medium transition-colors ${
                                        year === y
                                            ? 'bg-background text-foreground shadow-sm'
                                            : 'text-muted-foreground hover:text-foreground'
                                    }`}
                                >
                                    {y}
                                </button>
                            ))}
                        </div>
                    </div>
                </div>

                {/* ── Table ── */}
                <div className="rounded-lg border bg-card shadow-sm overflow-hidden">
                    <div className="flex items-center justify-between px-4 py-3 border-b bg-muted/20">
                        <span className="text-sm font-medium">
                            Top acquéreurs — {year}
                            {famille && <span className="text-muted-foreground font-normal"> · {famille}</span>}
                        </span>
                        {acquereurs.data.length > 0 && (
                            <span className="text-xs text-muted-foreground">
                                {acquereurs.data.length} acheteurs identifiés
                            </span>
                        )}
                    </div>

                    {acquereurs.data.length === 0 ? (
                        <div className="py-12 text-center text-sm text-muted-foreground">Aucune donnée</div>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead className="border-b bg-muted/10">
                                    <tr>
                                        <th className="py-3 px-4 text-left font-medium text-muted-foreground">Acquéreur</th>
                                        <th className="py-3 px-4 text-left font-medium text-muted-foreground">SIREN</th>
                                        <th className="py-3 px-4 text-right font-medium text-muted-foreground">Acquisitions</th>
                                        <th className="py-3 px-4 text-right font-medium text-muted-foreground">Dép. principal</th>
                                        <th className="py-3 px-4 text-right font-medium text-muted-foreground">Présence</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {acquereurs.data.map((row, idx) => (
                                        <tr
                                            key={row.siren || row.nom}
                                            className={`border-b last:border-0 transition-colors ${row.siren ? 'cursor-pointer hover:bg-muted/30 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset' : ''}`}
                                            role={row.siren ? 'link' : undefined}
                                            tabIndex={row.siren ? 0 : undefined}
                                            onClick={() => row.siren && router.visit(`/entreprise/${row.siren}`)}
                                            onKeyDown={(event) => {
                                                if (!row.siren) return;
                                                if (event.key === 'Enter' || event.key === ' ') {
                                                    event.preventDefault();
                                                    router.visit(`/entreprise/${row.siren}`);
                                                }
                                            }}
                                        >
                                            <td className="py-3 px-4">
                                                <div className="flex items-center gap-2">
                                                    <span className="text-xs text-muted-foreground w-5 text-right tabular-nums shrink-0">{idx + 1}</span>
                                                    <span className="font-medium">{row.nom}</span>
                                                    {row.type_personne === 'pp' && (
                                                        <span className="text-xs text-muted-foreground bg-muted px-1.5 py-0.5 rounded">
                                                            Pers. physique
                                                        </span>
                                                    )}
                                                </div>
                                            </td>
                                            <td className="py-3 px-4">
                                                {row.siren ? (
                                                    <a
                                                        href={`/entreprise/${row.siren}`}
                                                        className="text-xs font-mono text-primary hover:underline"
                                                        onClick={event => {
                                                            event.preventDefault();
                                                            event.stopPropagation();
                                                            router.visit(`/entreprise/${row.siren}`);
                                                        }}
                                                    >
                                                        {row.siren}
                                                    </a>
                                                ) : (
                                                    <span className="text-xs text-muted-foreground">—</span>
                                                )}
                                            </td>
                                            <td className="py-3 px-4 text-right">
                                                <span className={`font-semibold tabular-nums ${
                                                    row.count >= 5 ? 'text-blue-600' :
                                                    row.count >= 3 ? 'text-green-600' : 'text-foreground'
                                                }`}>
                                                    {row.count}
                                                </span>
                                            </td>
                                            <td className="py-3 px-4 text-right text-xs text-muted-foreground tabular-nums">
                                                {row.top_departement ? `Dép. ${row.top_departement}` : '—'}
                                            </td>
                                            <td className="py-3 px-4 text-right">
                                                <span className="text-xs text-muted-foreground">
                                                    {row.nb_departements > 1 ? `${row.nb_departements} dép.` : 'local'}
                                                </span>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </div>

            </div>
        </AppSidebarLayout>
    );
}
