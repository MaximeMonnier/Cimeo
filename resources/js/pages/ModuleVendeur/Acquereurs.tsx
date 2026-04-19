import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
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
            <div className="flex flex-col gap-6 p-6 max-w-5xl mx-auto">
                {/* Header */}
                <div className="flex flex-wrap items-center gap-4">
                    <div>
                        <p className="text-xs text-muted-foreground mb-1">Module Vendeur &rsaquo; Acheteurs actifs</p>
                        <h1 className="text-2xl font-bold">Acheteurs actifs</h1>
                        <p className="text-sm text-muted-foreground mt-0.5">
                            Entreprises et personnes ayant acquis plusieurs fonds de commerce — extraits du BODACC
                        </p>
                    </div>

                    {/* Sélecteur d'année */}
                    <div className="flex rounded-lg border overflow-hidden ml-auto">
                        {([2025, 2024] as const).map(y => (
                            <button
                                key={y}
                                onClick={() => { setYear(y); doVisit({ year: y }); }}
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

                    {/* Filtre famille */}
                    <select
                        value={famille}
                        onChange={e => { setFamille(e.target.value); doVisit({ famille: e.target.value }); }}
                        className="text-sm border rounded px-2 py-1.5 bg-background h-8"
                    >
                        <option value="">Tous les secteurs</option>
                        {familles.map(f => (
                            <option key={f} value={f}>{f}</option>
                        ))}
                    </select>
                </div>

                {/* Table */}
                <Card>
                    <CardHeader className="pb-2">
                        <div className="flex items-center justify-between flex-wrap gap-2">
                            <CardTitle className="text-sm font-medium">
                                Top acquéreurs — {year}
                                {famille && <span className="text-muted-foreground font-normal"> · {famille}</span>}
                            </CardTitle>
                            {acquereurs.data.length > 0 && (
                                <span className="text-xs text-muted-foreground">
                                    {acquereurs.data.length} acheteurs identifiés
                                </span>
                            )}
                        </div>
                    </CardHeader>
                    <CardContent className="pt-0">
                        {acquereurs.data.length === 0 ? (
                            <div className="py-8 text-center text-sm text-muted-foreground">Aucune donnée</div>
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
                                        {acquereurs.data.map((row, idx) => (
                                            <tr
                                                key={row.siren || row.nom}
                                                className={`border-b last:border-0 hover:bg-muted/30 transition-colors ${row.siren ? 'cursor-pointer' : ''}`}
                                                onClick={() => row.siren && window.location.assign(`/entreprise/${row.siren}`)}
                                            >
                                                <td className="py-2.5 pr-4">
                                                    <div className="flex items-center gap-2">
                                                        <span className="text-xs text-muted-foreground w-5 text-right tabular-nums">{idx + 1}</span>
                                                        <span className="font-medium text-sm">{row.nom}</span>
                                                        {row.type_personne === 'pp' && (
                                                            <span className="text-xs text-muted-foreground bg-muted px-1.5 py-0.5 rounded">
                                                                Pers. physique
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
                                                        {row.nb_departements > 1 ? `${row.nb_departements} dép.` : 'local'}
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
            </div>
        </AppSidebarLayout>
    );
}
