import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { nafLabel } from '@/utils/nafUtils';
import { useCsrfToken } from '@/hooks/useCsrfToken';
import { router } from '@inertiajs/react';
import { useState } from 'react';
import { ArrowLeft, Building2, CheckCircle2, Fingerprint, Globe2, Loader2, MapPin, ShoppingCart, TrendingUp, User } from 'lucide-react';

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
    inpi_enriched_at: string | null;
    annuaire_enriched: boolean;
    raison_sociale_db: string | null;
    effectifs: number | null;
    naf_code: string | null;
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

function formatDateShort(date: string | null): string {
    if (!date) return '—';
    const d = new Date(date);
    if (isNaN(d.getTime())) return date;
    return d.toLocaleDateString('fr-FR', { month: 'short', year: 'numeric' });
}

function InfoRow({ label, value }: { label: string; value: React.ReactNode }) {
    return (
        <div className="flex justify-between items-start gap-4 py-2 border-b last:border-0">
            <span className="text-sm text-muted-foreground shrink-0">{label}</span>
            <span className="text-sm font-medium text-right">{value}</span>
        </div>
    );
}

// ─── Enrichment button ────────────────────────────────────────────────────────

type EnrichType = 'annuaire' | 'inpi';

function EnrichButton({
    type,
    siren,
    done,
    label,
    icon,
    onDone,
    onError,
}: {
    type: EnrichType;
    siren: string;
    done: boolean;
    label: string;
    icon: React.ReactNode;
    onDone: (msg: string) => void;
    onError: (msg: string) => void;
}) {
    const csrf = useCsrfToken;
    const [loading, setLoading] = useState(false);

    const run = async () => {
        setLoading(true);
        try {
            const res = await fetch(`/api/module-vendeur/acquereurs/${siren}/enrich/${type}`, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf(), 'Content-Type': 'application/json' },
            });
            const data = await res.json();
            if (res.ok) {
                onDone(data.message ?? 'Enrichissement réussi.');
                router.reload({ only: ['acquereur'] });
            } else {
                onError(data.message ?? 'Erreur lors de l\'enrichissement.');
            }
        } catch {
            onError('Erreur réseau.');
        } finally {
            setLoading(false);
        }
    };

    return (
        <button
            onClick={run}
            disabled={loading}
            title={label}
            className="flex cursor-pointer items-center gap-1.5 rounded-md border px-3 py-1.5 text-xs font-medium transition-colors hover:bg-muted disabled:opacity-50 disabled:cursor-not-allowed"
        >
            {loading ? (
                <Loader2 className="h-3 w-3 animate-spin" />
            ) : done ? (
                <CheckCircle2 className="h-3 w-3 text-green-500" />
            ) : (
                icon
            )}
            {label}
        </button>
    );
}

// ─── Composant principal ──────────────────────────────────────────────────────

export default function AcquereurDetail({ acquereur }: PageProps) {
    const { identity, stats, acquisitions } = acquereur;
    const isPm = identity.type_personne === 'pm';

    const [feedback, setFeedback] = useState<{ ok: boolean; msg: string } | null>(null);

    // Secteurs les plus fréquents
    const secteurCounts: Record<string, number> = {};
    for (const a of acquisitions) {
        if (a.naf_famille) {
            secteurCounts[a.naf_famille] = (secteurCounts[a.naf_famille] ?? 0) + 1;
        }
    }
    const topSecteurs = Object.entries(secteurCounts)
        .sort((a, b) => b[1] - a[1])
        .slice(0, 3);

    // Départements les plus fréquents
    const deptCounts: Record<string, number> = {};
    for (const a of acquisitions) {
        if (a.departement) {
            deptCounts[a.departement] = (deptCounts[a.departement] ?? 0) + 1;
        }
    }
    const topDepts = Object.entries(deptCounts)
        .sort((a, b) => b[1] - a[1])
        .slice(0, 4);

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
                <div className="space-y-3">
                    <div className="flex items-start gap-4">
                        <div className="flex-1">
                            <h1 className="text-2xl font-bold flex items-center gap-2">
                                {isPm
                                    ? <Building2 className="h-6 w-6 text-primary shrink-0" />
                                    : <User className="h-6 w-6 text-primary shrink-0" />
                                }
                                {identity.nom}
                            </h1>
                            <p className="text-sm text-muted-foreground mt-0.5 font-mono">
                                SIREN : {identity.siren}
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2 items-center pt-1">
                            <Badge variant="outline">
                                {isPm ? 'Société' : 'Particulier'}
                            </Badge>
                            <Badge className="bg-green-100 text-green-700 border-green-200 hover:bg-green-100">
                                {stats.total} acquisition{stats.total > 1 ? 's' : ''}
                            </Badge>
                        </div>
                    </div>

                    {/* Boutons d'enrichissement */}
                    {identity.siren && (
                        <div className="flex items-center gap-2 flex-wrap">
                            <span className="text-xs text-muted-foreground font-medium">Enrichir :</span>
                            <EnrichButton
                                type="annuaire"
                                siren={identity.siren}
                                done={identity.annuaire_enriched}
                                label="Annuaire"
                                icon={<Globe2 className="h-3 w-3" />}
                                onDone={(msg) => setFeedback({ ok: true, msg })}
                                onError={(msg) => setFeedback({ ok: false, msg })}
                            />
                            <EnrichButton
                                type="inpi"
                                siren={identity.siren}
                                done={identity.inpi_enriched_at !== null}
                                label="INPI"
                                icon={<Fingerprint className="h-3 w-3" />}
                                onDone={(msg) => setFeedback({ ok: true, msg })}
                                onError={(msg) => setFeedback({ ok: false, msg })}
                            />
                            {identity.in_db && (
                                <a
                                    href={`/entreprise/${identity.siren}`}
                                    className="flex items-center gap-1.5 rounded-md border px-3 py-1.5 text-xs font-medium transition-colors hover:bg-amber-50 hover:text-amber-700 hover:border-amber-200"
                                >
                                    Voir fiche reprise →
                                </a>
                            )}
                        </div>
                    )}

                    {/* Feedback */}
                    {feedback && (
                        <div className={`rounded-md px-3 py-2 text-sm ${
                            feedback.ok
                                ? 'bg-green-50 text-green-700 border border-green-200'
                                : 'bg-red-50 text-red-700 border border-red-200'
                        }`}>
                            {feedback.msg}
                        </div>
                    )}

                </div>

                {/* Grille info + activité */}
                <div className="grid grid-cols-1 md:grid-cols-2 gap-6">

                    {/* Informations entreprise — données enrichissement */}
                    {identity.in_db && (
                        <Card>
                            <CardHeader className="pb-2">
                                <CardTitle className="text-base flex items-center gap-2">
                                    <Building2 className="h-4 w-4 text-muted-foreground" />
                                    Informations entreprise
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <InfoRow
                                    label="Raison sociale (DB)"
                                    value={identity.raison_sociale_db ?? <span className="text-muted-foreground">—</span>}
                                />
                                <InfoRow
                                    label="Effectifs"
                                    value={identity.effectifs != null
                                        ? `${identity.effectifs} salariés`
                                        : <span className="text-xs text-muted-foreground/70">Enrichissement Annuaire requis</span>
                                    }
                                />
                                <InfoRow
                                    label="Code NAF"
                                    value={identity.naf_code
                                        ? <span className="font-mono text-xs">{identity.naf_code} — {nafLabel(identity.naf_code)}</span>
                                        : <span className="text-xs text-muted-foreground/70">—</span>
                                    }
                                />
                                {!identity.inpi_enriched_at && (
                                    <p className="text-xs text-muted-foreground/70 mt-2">
                                        Capital social et dirigeants disponibles après enrichissement INPI.
                                    </p>
                                )}
                            </CardContent>
                        </Card>
                    )}

                    {/* Activité d'acquisition */}
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-base flex items-center gap-2">
                                <ShoppingCart className="h-4 w-4 text-muted-foreground" />
                                Activité d'acquisition
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <InfoRow label="Total acquisitions" value={
                                <span className="font-bold text-green-600">{stats.total}</span>
                            } />
                            <InfoRow label="Première acquisition" value={formatDate(stats.premiere_acquisition)} />
                            <InfoRow label="Dernière acquisition" value={formatDate(stats.derniere_acquisition)} />
                            <InfoRow label="Départements actifs" value={`${stats.nb_departements} département${stats.nb_departements > 1 ? 's' : ''}`} />
                        </CardContent>
                    </Card>

                    {/* Profil sectoriel */}
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-base flex items-center gap-2">
                                <TrendingUp className="h-4 w-4 text-muted-foreground" />
                                Profil sectoriel
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            {topSecteurs.length === 0 ? (
                                <p className="text-sm text-muted-foreground py-2">Secteur non renseigné.</p>
                            ) : (
                                <div className="flex flex-col gap-2 pt-1">
                                    {topSecteurs.map(([secteur, count], i) => {
                                        const pct = Math.round((count / stats.total) * 100);
                                        return (
                                            <div key={i}>
                                                <div className="flex items-center justify-between mb-1">
                                                    <span className="text-xs text-muted-foreground truncate max-w-[200px]">{secteur}</span>
                                                    <span className="text-xs font-medium tabular-nums ml-2">{count} ({pct}%)</span>
                                                </div>
                                                <div className="w-full h-1.5 rounded-full bg-muted overflow-hidden">
                                                    <div
                                                        className="h-full rounded-full bg-blue-500"
                                                        style={{ width: `${pct}%` }}
                                                    />
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    {/* Zones géographiques */}
                    {topDepts.length > 0 && (
                        <Card className="md:col-span-2">
                            <CardHeader className="pb-2">
                                <CardTitle className="text-base flex items-center gap-2">
                                    <MapPin className="h-4 w-4 text-muted-foreground" />
                                    Zones géographiques
                                    <span className="ml-auto text-xs font-normal text-muted-foreground">
                                        {stats.nb_departements} département{stats.nb_departements > 1 ? 's' : ''}
                                    </span>
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="flex flex-wrap gap-2">
                                    {topDepts.map(([dept, count], i) => (
                                        <div
                                            key={i}
                                            className={`flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-medium ${
                                                i === 0
                                                    ? 'bg-blue-50 text-blue-700 border-blue-200'
                                                    : 'bg-muted text-muted-foreground border-transparent'
                                            }`}
                                        >
                                            <span>Dép. {dept}</span>
                                            <span className="font-bold">×{count}</span>
                                        </div>
                                    ))}
                                    {stats.nb_departements > 4 && (
                                        <span className="flex items-center text-xs text-muted-foreground px-2">
                                            +{stats.nb_departements - 4} autres
                                        </span>
                                    )}
                                </div>
                            </CardContent>
                        </Card>
                    )}
                </div>

                {/* Historique des acquisitions */}
                <div>
                    <div className="flex items-center justify-between mb-3">
                        <h2 className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                            Historique des acquisitions
                        </h2>
                        <span className="text-xs text-muted-foreground tabular-nums">
                            {acquisitions.length} cession{acquisitions.length > 1 ? 's' : ''}
                        </span>
                    </div>
                    <div className="rounded-lg border bg-card shadow-sm overflow-hidden">
                        {acquisitions.length === 0 ? (
                            <div className="py-12 text-center text-sm text-muted-foreground">
                                Aucune acquisition trouvée pour ce SIREN.
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead className="border-b bg-muted/30">
                                        <tr>
                                            <th className="py-3 px-4 text-left font-medium text-muted-foreground">Date</th>
                                            <th className="py-3 px-4 text-left font-medium text-muted-foreground">Cédant</th>
                                            <th className="py-3 px-4 text-left font-medium text-muted-foreground">Département</th>
                                            <th className="py-3 px-4 text-left font-medium text-muted-foreground">Secteur</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {acquisitions.map((a, i) => (
                                            <tr key={i} className="border-b last:border-0 hover:bg-muted/30 transition-colors">
                                                <td className="py-3 px-4 text-muted-foreground whitespace-nowrap text-xs tabular-nums">
                                                    {formatDateShort(a.date_publication)}
                                                </td>
                                                <td className="py-3 px-4">
                                                    {a.cedant_siren ? (
                                                        <a
                                                            href={`/entreprise/${a.cedant_siren}`}
                                                            className="font-medium hover:underline hover:text-primary"
                                                            onClick={(e) => e.stopPropagation()}
                                                        >
                                                            {a.cedant_raison_sociale ?? a.cedant_siren}
                                                        </a>
                                                    ) : (
                                                        <span className="text-muted-foreground">—</span>
                                                    )}
                                                    {a.cedant_siren && (
                                                        <div className="text-[11px] font-mono text-muted-foreground/60 mt-0.5">
                                                            {a.cedant_siren}
                                                        </div>
                                                    )}
                                                </td>
                                                <td className="py-3 px-4">
                                                    {a.departement ? (
                                                        <span className="inline-flex items-center rounded-full border px-2 py-0.5 text-xs bg-muted text-muted-foreground">
                                                            {a.departement}
                                                        </span>
                                                    ) : (
                                                        <span className="text-muted-foreground text-xs">—</span>
                                                    )}
                                                </td>
                                                <td className="py-3 px-4">
                                                    {a.naf_famille ? (
                                                        <Badge variant="outline" className="text-xs font-normal">
                                                            {a.naf_famille}
                                                        </Badge>
                                                    ) : a.code_naf ? (
                                                        <span className="text-xs font-mono text-muted-foreground">
                                                            {nafLabel(a.code_naf)}
                                                        </span>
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
                    </div>
                </div>

            </div>
        </AppSidebarLayout>
    );
}
