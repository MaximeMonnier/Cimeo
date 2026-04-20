import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { getLevelBadgeClass } from '@/lib/utils';
import { nafLabel } from '@/utils/nafUtils';
import { useCsrfToken } from '@/hooks/useCsrfToken';
import { router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import {
    Activity,
    AlertTriangle,
    ArrowLeft,
    Building2,
    CheckCircle2,
    Fingerprint,
    Globe2,
    Loader2,
    Star,
    TrendingUp,
    User,
} from 'lucide-react';

// ─── Mapping départements ─────────────────────────────────────────────────────

const DEPARTEMENTS: Record<string, string> = {
    '01': 'Ain', '02': 'Aisne', '03': 'Allier', '04': 'Alpes-de-Haute-Provence',
    '05': 'Hautes-Alpes', '06': 'Alpes-Maritimes', '07': 'Ardèche', '08': 'Ardennes',
    '09': 'Ariège', '10': 'Aube', '11': 'Aude', '12': 'Aveyron',
    '13': 'Bouches-du-Rhône', '14': 'Calvados', '15': 'Cantal', '16': 'Charente',
    '17': 'Charente-Maritime', '18': 'Cher', '19': 'Corrèze', '21': 'Côte-d\'Or',
    '22': 'Côtes-d\'Armor', '23': 'Creuse', '24': 'Dordogne', '25': 'Doubs',
    '26': 'Drôme', '27': 'Eure', '28': 'Eure-et-Loir', '29': 'Finistère',
    '20': 'Corse (2A/2B)', '2A': 'Corse-du-Sud', '2B': 'Haute-Corse', '30': 'Gard', '31': 'Haute-Garonne',
    '32': 'Gers', '33': 'Gironde', '34': 'Hérault', '35': 'Ille-et-Vilaine',
    '36': 'Indre', '37': 'Indre-et-Loire', '38': 'Isère', '39': 'Jura',
    '40': 'Landes', '41': 'Loir-et-Cher', '42': 'Loire', '43': 'Haute-Loire',
    '44': 'Loire-Atlantique', '45': 'Loiret', '46': 'Lot', '47': 'Lot-et-Garonne',
    '48': 'Lozère', '49': 'Maine-et-Loire', '50': 'Manche', '51': 'Marne',
    '52': 'Haute-Marne', '53': 'Mayenne', '54': 'Meurthe-et-Moselle', '55': 'Meuse',
    '56': 'Morbihan', '57': 'Moselle', '58': 'Nièvre', '59': 'Nord',
    '60': 'Oise', '61': 'Orne', '62': 'Pas-de-Calais', '63': 'Puy-de-Dôme',
    '64': 'Pyrénées-Atlantiques', '65': 'Hautes-Pyrénées', '66': 'Pyrénées-Orientales',
    '67': 'Bas-Rhin', '68': 'Haut-Rhin', '69': 'Rhône', '70': 'Haute-Saône',
    '71': 'Saône-et-Loire', '72': 'Sarthe', '73': 'Savoie', '74': 'Haute-Savoie',
    '75': 'Paris', '76': 'Seine-Maritime', '77': 'Seine-et-Marne', '78': 'Yvelines',
    '79': 'Deux-Sèvres', '80': 'Somme', '81': 'Tarn', '82': 'Tarn-et-Garonne',
    '83': 'Var', '84': 'Vaucluse', '85': 'Vendée', '86': 'Vienne',
    '87': 'Haute-Vienne', '88': 'Vosges', '89': 'Yonne', '90': 'Territoire de Belfort',
    '91': 'Essonne', '92': 'Hauts-de-Seine', '93': 'Seine-Saint-Denis', '94': 'Val-de-Marne',
    '95': 'Val-d\'Oise', '971': 'Guadeloupe', '972': 'Martinique', '973': 'Guyane',
    '974': 'La Réunion', '976': 'Mayotte',
};

// ─── Types ────────────────────────────────────────────────────────────────────

type SignalCouleur = 'blue' | 'yellow' | 'orange' | 'purple' | 'gray';

interface SignalItem {
    date: string | null;
    type: string;
    label: string;
    couleur: SignalCouleur;
    numero_annonce: string | null;
    detail: string | null;
}

interface VendeurDetailData {
    siren: string;
    raison_sociale: string | null;
    code_naf: string | null;
    health_status: string | null;
    effectifs: number | null;
    code_postal: string | null;
    nom_dirigeant: string | null;
    fonction_dirigeant: string | null;
    date_naissance_dirigeant: string | null;
    capital_social: number | null;
    forme_juridique: string | null;
    inpi_enriched_at: string | null;
    annuaire_enriched: boolean;
    company_id: number | null;
    opportunity_score: number | null;
    opportunity_level: string | null;
    valuation_median: number | null;
    signaux: SignalItem[];
}

interface PageProps {
    vendeur: VendeurDetailData;
}

// ─── Helpers ──────────────────────────────────────────────────────────────────

function formatDate(date: string | null): string {
    if (!date) return '—';
    const d = new Date(date);
    if (isNaN(d.getTime())) return date;
    return d.toLocaleDateString('fr-FR', { day: '2-digit', month: 'long', year: 'numeric' });
}

function calcAge(dateStr: string | null): { age: number; label: string } | null {
    if (!dateStr) return null;
    const parts = dateStr.split('-').map(Number);
    if (!parts[0]) return null;
    const now = new Date();
    const birthYear = parts[0];
    const birthMonth = parts[1] ?? 1;
    let age = now.getFullYear() - birthYear;
    if (now.getMonth() + 1 < birthMonth) age--;
    if (age < 18 || age > 110) return null;
    return { age, label: parts[1] ? `${age} ans` : `~${age} ans` };
}

function formatCapital(capital: number | null): string {
    if (capital == null) return '—';
    if (capital >= 1_000_000) return (capital / 1_000_000).toLocaleString('fr-FR', { maximumFractionDigits: 1 }) + ' M€';
    if (capital >= 1_000) return (capital / 1_000).toLocaleString('fr-FR', { maximumFractionDigits: 0 }) + ' k€';
    return capital.toLocaleString('fr-FR') + ' €';
}

const HEALTH_LABELS: Record<string, { label: string; cls: string }> = {
    liquidation:          { label: 'Liquidation',           cls: 'bg-red-100 text-red-800 border-red-200' },
    judicial_recovery:    { label: 'Redressement',          cls: 'bg-orange-100 text-orange-800 border-orange-200' },
    collective_procedure: { label: 'Procédure collective',  cls: 'bg-yellow-100 text-yellow-800 border-yellow-200' },
    in_difficulty:        { label: 'En difficulté',         cls: 'bg-amber-100 text-amber-800 border-amber-200' },
    healthy:              { label: 'Saine',                  cls: 'bg-green-100 text-green-800 border-green-200' },
    unknown:              { label: 'Inconnu',                cls: 'bg-gray-100 text-gray-600 border-gray-200' },
};

const COULEUR_CLASSES: Record<SignalCouleur, { badge: string; dot: string }> = {
    blue:   { badge: 'bg-blue-100 text-blue-700 border-blue-200',     dot: 'bg-blue-500' },
    yellow: { badge: 'bg-yellow-100 text-yellow-700 border-yellow-200', dot: 'bg-yellow-500' },
    orange: { badge: 'bg-orange-100 text-orange-700 border-orange-200', dot: 'bg-orange-500' },
    purple: { badge: 'bg-purple-100 text-purple-700 border-purple-200', dot: 'bg-purple-500' },
    gray:   { badge: 'bg-gray-100 text-gray-600 border-gray-200',      dot: 'bg-gray-400' },
};

function InfoRow({ label, value }: { label: string; value: ReactNode }) {
    return (
        <div className="flex justify-between items-start gap-4 py-2 border-b last:border-0">
            <span className="text-sm text-muted-foreground shrink-0">{label}</span>
            <span className="text-sm font-medium text-right">{value}</span>
        </div>
    );
}

// ─── Composant Signaux ────────────────────────────────────────────────────────

function SignauxSection({ signaux }: { signaux: SignalItem[] }) {
    if (signaux.length === 0) {
        return (
            <Card>
                <CardHeader className="pb-3">
                    <CardTitle className="text-base flex items-center gap-2">
                        <Activity className="h-4 w-4 text-muted-foreground" />
                        Signaux BODACC
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <p className="text-sm text-muted-foreground">Aucun signal de modification détecté.</p>
                </CardContent>
            </Card>
        );
    }

    const typeCounts: Record<string, { label: string; couleur: SignalCouleur; count: number }> = {};
    for (const s of signaux) {
        if (!typeCounts[s.type]) {
            typeCounts[s.type] = { label: s.label, couleur: s.couleur, count: 0 };
        }
        typeCounts[s.type].count++;
    }
    const parType = Object.values(typeCounts);
    const niveau = signaux.length >= 4 ? 'eleve' : signaux.length >= 2 ? 'moyen' : 'faible';

    return (
        <Card>
            <CardHeader className="pb-3">
                <CardTitle className="text-base flex items-center gap-2">
                    <Activity className="h-4 w-4 text-muted-foreground" />
                    Signaux BODACC
                    <span className="ml-auto text-xs font-normal text-muted-foreground">
                        {signaux.length} signal{signaux.length > 1 ? 'x' : ''}
                    </span>
                </CardTitle>
            </CardHeader>
            <CardContent>
                <div className="flex flex-col gap-4">
                    <div className="flex items-center gap-2 flex-wrap">
                        {niveau === 'eleve' && (
                            <div className="flex items-center gap-1.5 rounded-md bg-red-50 border border-red-200 px-2.5 py-1 text-xs font-medium text-red-700">
                                <AlertTriangle className="h-3.5 w-3.5" />
                                Activité élevée
                            </div>
                        )}
                        {parType.map((t, i) => (
                            <span
                                key={i}
                                className={`inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-xs font-medium ${COULEUR_CLASSES[t.couleur].badge}`}
                            >
                                {t.label}
                                <span className="ml-0.5 font-bold">×{t.count}</span>
                            </span>
                        ))}
                    </div>

                    <div className="relative">
                        <div className="absolute left-2 top-0 bottom-0 w-px bg-border" />
                        <div className="flex flex-col gap-0">
                            {signaux.map((s, i) => {
                                const cls = COULEUR_CLASSES[s.couleur];
                                return (
                                    <div key={i} className="relative flex gap-4 pb-4 last:pb-0">
                                        <div className={`relative z-10 mt-1 h-4 w-4 shrink-0 rounded-full border-2 border-background ${cls.dot}`} />
                                        <div className="flex flex-col gap-0.5 flex-1 min-w-0">
                                            <div className="flex items-center gap-2 flex-wrap">
                                                <span className={`inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-medium ${cls.badge}`}>
                                                    {s.label}
                                                </span>
                                                <span className="text-xs text-muted-foreground/70 ml-auto">
                                                    {formatDate(s.date)}
                                                </span>
                                            </div>
                                            {s.detail && (
                                                <p className="text-xs text-muted-foreground mt-0.5 truncate" title={s.detail}>
                                                    {s.detail}
                                                </p>
                                            )}
                                            {s.numero_annonce && (
                                                <span className="text-[10px] font-mono text-muted-foreground/50">
                                                    #{s.numero_annonce}
                                                </span>
                                            )}
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                </div>
            </CardContent>
        </Card>
    );
}

// ─── Composant principal ──────────────────────────────────────────────────────

// ─── Enrichment button ────────────────────────────────────────────────────────

type EnrichType = 'annuaire' | 'inpi';

function EnrichBtn({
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
            const res = await fetch(`/api/module-vendeur/vendeurs/${siren}/enrich/${type}`, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf(), 'Content-Type': 'application/json' },
            });
            const data = await res.json();
            if (res.ok) {
                onDone(data.message ?? 'Enrichissement réussi.');
                router.reload({ only: ['vendeur'] });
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

export default function VendeurDetail({ vendeur }: PageProps) {
    const [feedback, setFeedback] = useState<{ ok: boolean; msg: string } | null>(null);

    const hasOpportunity = vendeur.opportunity_score !== null && vendeur.opportunity_level !== null;
    const hasInpiData    = vendeur.inpi_enriched_at !== null;

    const deptCode = vendeur.code_postal
        ? (vendeur.code_postal.startsWith('97') ? vendeur.code_postal.slice(0, 3) : vendeur.code_postal.slice(0, 2))
        : null;
    const deptName = deptCode ? DEPARTEMENTS[deptCode] : null;

    const healthCfg = vendeur.health_status ? (HEALTH_LABELS[vendeur.health_status] ?? HEALTH_LABELS['unknown']) : null;

    return (
        <AppSidebarLayout>
            <div className="flex flex-col gap-6 p-6 max-w-5xl mx-auto">

                {/* Fil d'ariane */}
                <div className="flex items-center gap-2">
                    <a
                        href="/module-vendeur/vendeurs"
                        className="flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground transition-colors"
                    >
                        <ArrowLeft className="h-4 w-4" />
                        Vendeurs potentiels
                    </a>
                    <span className="text-muted-foreground/50">/</span>
                    <span className="text-sm text-foreground font-medium truncate">
                        {vendeur.raison_sociale ?? vendeur.siren}
                    </span>
                </div>

                {/* En-tête */}
                <div className="space-y-3">
                    <div className="flex items-start gap-4">
                        <div className="flex-1">
                            <h1 className="text-2xl font-bold flex items-center gap-2">
                                <Building2 className="h-6 w-6 text-primary shrink-0" />
                                {vendeur.raison_sociale ?? '—'}
                            </h1>
                            <p className="text-sm text-muted-foreground mt-0.5 font-mono">
                                SIREN : {vendeur.siren}
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2 items-center pt-1">
                            {healthCfg && (
                                <Badge className={`${healthCfg.cls} hover:${healthCfg.cls}`}>
                                    {healthCfg.label}
                                </Badge>
                            )}
                            {vendeur.code_naf && (
                                <Badge variant="outline" className="font-mono text-xs">
                                    {vendeur.code_naf}
                                </Badge>
                            )}
                            {deptCode && (
                                <Badge variant="outline" className="text-xs">
                                    {deptName ? `${deptName} (${deptCode})` : deptCode}
                                </Badge>
                            )}
                        </div>
                    </div>

                    {/* Boutons d'enrichissement */}
                    <div className="flex items-center gap-2 flex-wrap">
                        <span className="text-xs text-muted-foreground font-medium">Enrichir :</span>
                        <EnrichBtn
                            type="annuaire"
                            siren={vendeur.siren}
                            done={vendeur.annuaire_enriched}
                            label="Annuaire"
                            icon={<Globe2 className="h-3 w-3" />}
                            onDone={(msg) => setFeedback({ ok: true, msg })}
                            onError={(msg) => setFeedback({ ok: false, msg })}
                        />
                        <EnrichBtn
                            type="inpi"
                            siren={vendeur.siren}
                            done={hasInpiData}
                            label="INPI"
                            icon={<Fingerprint className="h-3 w-3" />}
                            onDone={(msg) => setFeedback({ ok: true, msg })}
                            onError={(msg) => setFeedback({ ok: false, msg })}
                        />
                    </div>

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

                {/* Grille principale */}
                <div className="grid grid-cols-1 md:grid-cols-2 gap-6">

                    {/* Dirigeant & Capital */}
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-base flex items-center gap-2">
                                <User className="h-4 w-4 text-muted-foreground" />
                                Dirigeant & Capital
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            {vendeur.nom_dirigeant ? (
                                <>
                                    <InfoRow label="Nom"      value={vendeur.nom_dirigeant} />
                                    <InfoRow label="Fonction" value={vendeur.fonction_dirigeant ?? '—'} />
                                    {(() => {
                                        const age = calcAge(vendeur.date_naissance_dirigeant);
                                        if (!age) return null;
                                        return (
                                            <InfoRow
                                                label="Âge"
                                                value={
                                                    <span>
                                                        {age.label}
                                                        <span className="ml-1.5 text-xs text-muted-foreground font-mono">
                                                            (né {vendeur.date_naissance_dirigeant})
                                                        </span>
                                                    </span>
                                                }
                                            />
                                        );
                                    })()}
                                </>
                            ) : (
                                <p className="text-sm text-muted-foreground py-2">
                                    Pas de données dirigeant — enrichissement INPI requis.
                                </p>
                            )}
                            <InfoRow label="Capital social"  value={formatCapital(vendeur.capital_social)} />
                            <InfoRow label="Forme juridique" value={vendeur.forme_juridique ?? '—'} />
                            {!hasInpiData && (
                                <p className="text-xs text-muted-foreground/70 mt-2">
                                    Capital et dirigeant disponibles après enrichissement INPI.
                                </p>
                            )}
                        </CardContent>
                    </Card>

                    {/* Informations légales */}
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-base flex items-center gap-2">
                                <Building2 className="h-4 w-4 text-muted-foreground" />
                                Informations légales
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <InfoRow
                                label="Activité (NAF)"
                                value={
                                    vendeur.code_naf ? (
                                        <span className="text-right">
                                            {nafLabel(vendeur.code_naf)}
                                            <span className="ml-1.5 text-xs text-muted-foreground font-mono">({vendeur.code_naf})</span>
                                        </span>
                                    ) : '—'
                                }
                            />
                            <InfoRow label="Effectifs" value={vendeur.effectifs != null ? `${vendeur.effectifs} salariés` : '—'} />
                            {deptCode && (
                                <InfoRow
                                    label="Département"
                                    value={deptName ? `${deptName} (${deptCode})` : deptCode}
                                />
                            )}
                            {vendeur.code_postal && (
                                <InfoRow label="Code postal" value={vendeur.code_postal} />
                            )}
                        </CardContent>
                    </Card>

                    {/* Score M&A */}
                    {hasOpportunity && (
                        <Card>
                            <CardHeader className="pb-2">
                                <CardTitle className="text-base flex items-center gap-2">
                                    <TrendingUp className="h-4 w-4 text-muted-foreground" />
                                    Score M&amp;A
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="flex items-center justify-between">
                                    <span className={`inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm font-semibold ${getLevelBadgeClass(vendeur.opportunity_level!)}`}>
                                        <Star className="h-3.5 w-3.5" />
                                        {vendeur.opportunity_score}/100
                                    </span>
                                    {vendeur.valuation_median != null && (
                                        <span className="text-sm text-muted-foreground">
                                            Valorisation : <span className="font-medium text-foreground">
                                                {(vendeur.valuation_median / 1000).toLocaleString('fr-FR', { maximumFractionDigits: 0 })} k€
                                            </span>
                                        </span>
                                    )}
                                </div>
                                <div className="mt-3">
                                    <a
                                        href={`/entreprise/${vendeur.siren}`}
                                        className="inline-flex items-center gap-1.5 rounded-md bg-amber-600 hover:bg-amber-700 px-4 py-2 text-sm font-medium text-white transition-colors"
                                    >
                                        Voir la fiche reprise
                                        <ArrowLeft className="h-3.5 w-3.5 rotate-180" />
                                    </a>
                                </div>
                            </CardContent>
                        </Card>
                    )}

                </div>

                {/* Signaux BODACC */}
                <SignauxSection signaux={vendeur.signaux} />

            </div>
        </AppSidebarLayout>
    );
}
