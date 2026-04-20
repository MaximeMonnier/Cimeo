import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { ArrowLeft, Building2, Calendar, Globe, ShoppingCart } from 'lucide-react';

// ─── Types ────────────────────────────────────────────────────────────────────

interface AcquisitionItem {
    date_publication: string | null;
    cedant_siren: string | null;
    cedant_raison_sociale: string | null;
    departement: string | null;
    naf_famille: string | null;
    code_naf: string | null;
}

interface AcquereurIdentity {
    nom: string;
    siren: string;
    type_personne: string;
    in_db: boolean;
}

interface AcquereurStats {
    total: number;
    premiere_acquisition: string | null;
    derniere_acquisition: string | null;
    nb_departements: number;
    top_secteur: string | null;
}

interface AcquereurDetailData {
    identity: AcquereurIdentity;
    stats: AcquereurStats;
    acquisitions: AcquisitionItem[];
}

interface PageProps {
    acquereur: AcquereurDetailData;
}

// ─── Helpers ──────────────────────────────────────────────────────────────────

function formatDate(date: string | null): string {
    if (!date) return '—';
    const d = new Date(date);
    if (isNaN(d.getTime())) return date;
    return d.toLocaleDateString('fr-FR', { day: '2-digit', month: 'long', year: 'numeric' });
}

function StatCard({ icon, label, value }: { icon: React.ReactNode; label: string; value: string | number }) {
    return (
        <div className="rounded-lg border bg-card p-4 flex items-center gap-3">
            <div className="rounded-full bg-muted p-2 text-muted-foreground">{icon}</div>
            <div>
                <p className="text-xs text-muted-foreground">{label}</p>
                <p className="text-lg font-semibold">{value}</p>
            </div>
        </div>
    );
}

// ─── Composant principal ──────────────────────────────────────────────────────

export default function AcquereurDetail({ acquereur }: PageProps) {
    const { identity, stats, acquisitions } = acquereur;
    const isPm = identity.type_personne === 'pm';

    return (
        <AppSidebarLayout>
            <div className="flex flex-col gap-6 p-6 max-w-5xl mx-auto">

                {/* Fil d'ariane */}
                <div className="flex items-center gap-2">
                    <a
                        href="/module-vendeur/acquereurs"
                        className="flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground transition-colors"
                    >
                        <ArrowLeft className="h-4 w-4" />
                        Acheteurs actifs
                    </a>
                    <span className="text-muted-foreground/50">/</span>
                    <span className="text-sm text-foreground font-medium truncate">
                        {identity.nom}
                    </span>
                </div>

                {/* En-tête */}
                <div className="space-y-2">
                    <div className="flex items-start gap-4">
                        <div className="flex-1">
                            <h1 className="text-2xl font-bold flex items-center gap-2">
                                <Building2 className="h-6 w-6 text-primary shrink-0" />
                                {identity.nom}
                            </h1>
                            <p className="text-sm text-muted-foreground mt-0.5 font-mono">
                                SIREN : {identity.siren}
                            </p>
                        </div>
                        <Badge variant="outline" className="mt-1">
                            {isPm ? 'Société' : 'Particulier'}
                        </Badge>
                    </div>

                    {/* Bandeau si société connue dans le Module Reprise */}
                    {identity.in_db && (
                        <div className="flex items-center justify-between rounded-md border border-amber-200 bg-amber-50/50 px-4 py-2.5 dark:bg-amber-950/20 dark:border-amber-900">
                            <span className="text-sm text-amber-800 dark:text-amber-200">
                                Cette société est également suivie dans le Module Reprise.
                            </span>
                            <a
                                href={`/entreprise/${identity.siren}`}
                                className="text-sm font-medium text-amber-700 hover:text-amber-900 underline underline-offset-2 dark:text-amber-400"
                            >
                                Voir la fiche →
                            </a>
                        </div>
                    )}
                </div>

                {/* KPIs */}
                <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
                    <StatCard
                        icon={<ShoppingCart className="h-4 w-4" />}
                        label="Acquisitions"
                        value={stats.total}
                    />
                    <StatCard
                        icon={<Calendar className="h-4 w-4" />}
                        label="Première acquisition"
                        value={formatDate(stats.premiere_acquisition)}
                    />
                    <StatCard
                        icon={<Calendar className="h-4 w-4" />}
                        label="Dernière acquisition"
                        value={formatDate(stats.derniere_acquisition)}
                    />
                    <StatCard
                        icon={<Globe className="h-4 w-4" />}
                        label="Départements"
                        value={`${stats.nb_departements} présent${stats.nb_departements > 1 ? 's' : ''}`}
                    />
                </div>

                {/* Secteur principal */}
                {stats.top_secteur && (
                    <Card>
                        <CardContent className="pt-4">
                            <div className="flex items-center gap-3">
                                <span className="text-sm text-muted-foreground">Secteur principal :</span>
                                <Badge variant="secondary" className="text-sm font-medium">
                                    {stats.top_secteur}
                                </Badge>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {/* Historique des acquisitions */}
                <Card>
                    <CardHeader className="pb-2">
                        <CardTitle className="text-base flex items-center gap-2">
                            <ShoppingCart className="h-4 w-4 text-muted-foreground" />
                            Historique des acquisitions ({acquisitions.length})
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        {acquisitions.length === 0 ? (
                            <p className="text-sm text-muted-foreground py-2">
                                Aucune acquisition trouvée pour ce SIREN.
                            </p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b text-muted-foreground text-xs">
                                            <th className="text-left font-medium py-2 pr-4">Date</th>
                                            <th className="text-left font-medium py-2 pr-4">Cédant</th>
                                            <th className="text-left font-medium py-2 pr-4">Département</th>
                                            <th className="text-left font-medium py-2">Secteur</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {acquisitions.map((a, i) => (
                                            <tr key={i} className="hover:bg-muted/30 transition-colors">
                                                <td className="py-2.5 pr-4 text-muted-foreground whitespace-nowrap text-xs">
                                                    {formatDate(a.date_publication)}
                                                </td>
                                                <td className="py-2.5 pr-4">
                                                    {a.cedant_siren ? (
                                                        <a
                                                            href={`/entreprise/${a.cedant_siren}`}
                                                            className="font-medium hover:underline hover:text-primary"
                                                        >
                                                            {a.cedant_raison_sociale ?? a.cedant_siren}
                                                        </a>
                                                    ) : (
                                                        <span className="text-muted-foreground">—</span>
                                                    )}
                                                    {a.cedant_siren && (
                                                        <span className="ml-1.5 text-[11px] font-mono text-muted-foreground/60">
                                                            {a.cedant_siren}
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="py-2.5 pr-4 text-muted-foreground text-xs">
                                                    {a.departement ?? '—'}
                                                </td>
                                                <td className="py-2.5">
                                                    {a.naf_famille ? (
                                                        <Badge variant="outline" className="text-xs font-normal">
                                                            {a.naf_famille}
                                                        </Badge>
                                                    ) : (
                                                        <span className="text-muted-foreground text-xs">—</span>
                                                    )}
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
