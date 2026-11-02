import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useCsrfToken } from '@/hooks/useCsrfToken';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { getLevelBadgeClass } from '@/lib/utils';
import { nafLabel } from '@/utils/nafUtils';
import { router } from '@inertiajs/react';
import {
    Activity,
    AlertTriangle,
    ArrowLeft,
    Building2,
    Calendar,
    CheckCircle2,
    Database,
    Euro,
    FileDown,
    FileText,
    Fingerprint,
    Gavel,
    Loader2,
    MapPin,
    Star,
    TrendingUp,
    User,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';

// Mapping départements

const DEPARTEMENTS: Record<string, string> = {
    '01': 'Ain',
    '02': 'Aisne',
    '03': 'Allier',
    '04': 'Alpes-de-Haute-Provence',
    '05': 'Hautes-Alpes',
    '06': 'Alpes-Maritimes',
    '07': 'Ardèche',
    '08': 'Ardennes',
    '09': 'Ariège',
    '10': 'Aube',
    '11': 'Aude',
    '12': 'Aveyron',
    '13': 'Bouches-du-Rhône',
    '14': 'Calvados',
    '15': 'Cantal',
    '16': 'Charente',
    '17': 'Charente-Maritime',
    '18': 'Cher',
    '19': 'Corrèze',
    '21': "Côte-d'Or",
    '22': "Côtes-d'Armor",
    '23': 'Creuse',
    '24': 'Dordogne',
    '25': 'Doubs',
    '26': 'Drôme',
    '27': 'Eure',
    '28': 'Eure-et-Loir',
    '29': 'Finistère',
    '20': 'Corse (2A/2B)',
    '2A': 'Corse-du-Sud',
    '2B': 'Haute-Corse',
    '30': 'Gard',
    '31': 'Haute-Garonne',
    '32': 'Gers',
    '33': 'Gironde',
    '34': 'Hérault',
    '35': 'Ille-et-Vilaine',
    '36': 'Indre',
    '37': 'Indre-et-Loire',
    '38': 'Isère',
    '39': 'Jura',
    '40': 'Landes',
    '41': 'Loir-et-Cher',
    '42': 'Loire',
    '43': 'Haute-Loire',
    '44': 'Loire-Atlantique',
    '45': 'Loiret',
    '46': 'Lot',
    '47': 'Lot-et-Garonne',
    '48': 'Lozère',
    '49': 'Maine-et-Loire',
    '50': 'Manche',
    '51': 'Marne',
    '52': 'Haute-Marne',
    '53': 'Mayenne',
    '54': 'Meurthe-et-Moselle',
    '55': 'Meuse',
    '56': 'Morbihan',
    '57': 'Moselle',
    '58': 'Nièvre',
    '59': 'Nord',
    '60': 'Oise',
    '61': 'Orne',
    '62': 'Pas-de-Calais',
    '63': 'Puy-de-Dôme',
    '64': 'Pyrénées-Atlantiques',
    '65': 'Hautes-Pyrénées',
    '66': 'Pyrénées-Orientales',
    '67': 'Bas-Rhin',
    '68': 'Haut-Rhin',
    '69': 'Rhône',
    '70': 'Haute-Saône',
    '71': 'Saône-et-Loire',
    '72': 'Sarthe',
    '73': 'Savoie',
    '74': 'Haute-Savoie',
    '75': 'Paris',
    '76': 'Seine-Maritime',
    '77': 'Seine-et-Marne',
    '78': 'Yvelines',
    '79': 'Deux-Sèvres',
    '80': 'Somme',
    '81': 'Tarn',
    '82': 'Tarn-et-Garonne',
    '83': 'Var',
    '84': 'Vaucluse',
    '85': 'Vendée',
    '86': 'Vienne',
    '87': 'Haute-Vienne',
    '88': 'Vosges',
    '89': 'Yonne',
    '90': 'Territoire de Belfort',
    '91': 'Essonne',
    '92': 'Hauts-de-Seine',
    '93': 'Seine-Saint-Denis',
    '94': 'Val-de-Marne',
    '95': "Val-d'Oise",
    '971': 'Guadeloupe',
    '972': 'Martinique',
    '973': 'Guyane',
    '974': 'La Réunion',
    '976': 'Mayotte',
};

// Types

interface Cession {
    siren: string;
    raison_sociale: string | null;
    type_annonce: string;
    cession_type: 'judiciaire' | 'amiable' | 'unknown' | null;
    sous_type: string | null;
    date_signal: string | null;
    code_naf: string | null;
    tranche_effectif: string | null;
    code_postal: string | null;
    adresse_siege: string | null;
    forme_juridique: string | null;
    capital_social: number | null;
    nom_dirigeant: string | null;
    fonction_dirigeant: string | null;
    date_naissance_dirigeant: string | null;
    nb_etablissements: number | null;
    inpi_has_bilans_pdf: boolean;
    is_enriched: boolean;
    is_inpi_enriched: boolean;
    tribunal: string | null;
    numero_annonce: string | null;
    company_id: number | null;
    opportunity_score: number | null;
    opportunity_level: string | null;
    source: string;
    prix_cession: number | null;
    siren_acheteur: string | null;
    nom_acheteur: string | null;
    date_creation_entreprise: string | null;
}

interface Annonce {
    scan_year: number;
    type_annonce: string;
    cession_type: string | null;
    sous_type: string | null;
    date_publication: string | null;
    numero_annonce: string | null;
    tribunal: string | null;
}

interface FinancialRow {
    fiscal_year: number;
    revenue: number | null;
    profit: number | null;
    total_assets: number | null;
    equity: number | null;
    employees: number | null;
    source: string;
}

interface RcsChange {
    type_changement: string;
    ancien_dirigeant: string | null;
    nouveau_dirigeant: string | null;
    date_changement: string | null;
    greffe: string | null;
}

type SignalCouleur = 'blue' | 'yellow' | 'orange' | 'purple' | 'gray';

interface Signal {
    source: 'bodacc' | 'rcs';
    date: string | null;
    mois_avant: number | null;
    type: string;
    label: string;
    couleur: SignalCouleur;
    // bodacc
    numero_annonce?: string | null;
    detail?: string | null;
    // rcs
    type_changement?: string | null;
    ancien_dirigeant?: string | null;
    nouveau_dirigeant?: string | null;
    greffe?: string | null;
}

interface SignauxData {
    bodacc: Signal[];
    rcs: Signal[];
    total: number;
    par_type: { label: string; couleur: SignalCouleur; count: number }[];
}

interface PageProps {
    cession: Cession;
    annonces: Annonce[];
    rcs_changes: RcsChange[];
    signaux: SignauxData;
    financial_data: FinancialRow[];
}

// Helpers

function formatDate(date: string | null): string {
    if (!date) return '—';
    const d = new Date(date);
    if (isNaN(d.getTime())) return date;
    return d.toLocaleDateString('fr-FR', {
        day: '2-digit',
        month: 'long',
        year: 'numeric',
    });
}

function calcAge(
    dateStr: string | null,
): { age: number; label: string } | null {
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

function formatMontant(val: number | null): string {
    if (val == null) return '—';
    const abs = Math.abs(val);
    const sign = val < 0 ? '−' : '';
    if (abs >= 1_000_000)
        return (
            sign +
            (abs / 1_000_000).toLocaleString('fr-FR', {
                maximumFractionDigits: 2,
            }) +
            ' M€'
        );
    if (abs >= 1_000)
        return (
            sign +
            (abs / 1_000).toLocaleString('fr-FR', {
                maximumFractionDigits: 0,
            }) +
            ' k€'
        );
    return sign + abs.toLocaleString('fr-FR') + ' €';
}

function formatCapital(capital: number | null): string {
    if (capital == null) return '—';
    if (capital >= 1_000_000)
        return (
            (capital / 1_000_000).toLocaleString('fr-FR', {
                maximumFractionDigits: 1,
            }) + ' M€'
        );
    if (capital >= 1_000)
        return (
            (capital / 1_000).toLocaleString('fr-FR', {
                maximumFractionDigits: 0,
            }) + ' k€'
        );
    return capital.toLocaleString('fr-FR') + ' €';
}

const TYPE_LABELS: Record<string, { label: string; cls: string }> = {
    cession_fonds: {
        label: 'Cession de fonds',
        cls: 'bg-green-100 text-green-800 border-green-200',
    },
    modification: {
        label: 'Modification',
        cls: 'bg-orange-100 text-orange-800 border-orange-200',
    },
    radiation: {
        label: 'Radiation',
        cls: 'bg-red-100 text-red-800 border-red-200',
    },
};

function TypeBadge({ type }: { type: string }) {
    const cfg = TYPE_LABELS[type] ?? {
        label: type,
        cls: 'bg-gray-100 text-gray-800 border-gray-200',
    };
    return <Badge className={`${cfg.cls} hover:${cfg.cls}`}>{cfg.label}</Badge>;
}

function CessionTypeBadge({ type }: { type: string | null }) {
    if (type === 'judiciaire') {
        return (
            <Badge className="border-red-200 bg-red-100 text-red-700 hover:bg-red-100">
                Judiciaire
            </Badge>
        );
    }
    if (type === 'amiable') {
        return (
            <Badge className="border-green-200 bg-green-100 text-green-700 hover:bg-green-100">
                Amiable
            </Badge>
        );
    }
    return null;
}

const COULEUR_CLASSES: Record<
    SignalCouleur,
    { badge: string; dot: string; line: string }
> = {
    blue: {
        badge: 'bg-blue-100 text-blue-700 border-blue-200',
        dot: 'bg-blue-500',
        line: 'border-blue-200',
    },
    yellow: {
        badge: 'bg-yellow-100 text-yellow-700 border-yellow-200',
        dot: 'bg-yellow-500',
        line: 'border-yellow-200',
    },
    orange: {
        badge: 'bg-orange-100 text-orange-700 border-orange-200',
        dot: 'bg-orange-500',
        line: 'border-orange-200',
    },
    purple: {
        badge: 'bg-purple-100 text-purple-700 border-purple-200',
        dot: 'bg-purple-500',
        line: 'border-purple-200',
    },
    gray: {
        badge: 'bg-gray-100 text-gray-600 border-gray-200',
        dot: 'bg-gray-400',
        line: 'border-gray-200',
    },
};

function SignauxSection({ signaux }: { signaux: SignauxData }) {
    const tous: Signal[] = [...signaux.bodacc, ...signaux.rcs].sort((a, b) => {
        if (!a.date) return 1;
        if (!b.date) return -1;
        return b.date.localeCompare(a.date);
    });

    const niveau =
        signaux.total === 0
            ? null
            : signaux.total >= 4
              ? 'eleve'
              : signaux.total >= 2
                ? 'moyen'
                : 'faible';

    return (
        <Card>
            <CardHeader className="pb-3">
                <CardTitle className="flex items-center gap-2 text-base">
                    <Activity className="h-4 w-4 text-muted-foreground" />
                    Signaux pré-cession
                    {signaux.total > 0 && (
                        <span className="ml-auto text-xs font-normal text-muted-foreground">
                            {signaux.total} signal{signaux.total > 1 ? 'x' : ''}{' '}
                            sur 24 mois
                        </span>
                    )}
                </CardTitle>
            </CardHeader>
            <CardContent>
                {signaux.total === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Aucun signal détecté dans les 24 mois précédant la
                        cession.
                    </p>
                ) : (
                    <div className="flex flex-col gap-4">
                        {/* Résumé par type */}
                        <div className="flex flex-wrap items-center gap-2">
                            {niveau === 'eleve' && (
                                <div className="flex items-center gap-1.5 rounded-md border border-red-200 bg-red-50 px-2.5 py-1 text-xs font-medium text-red-700">
                                    <AlertTriangle className="h-3.5 w-3.5" />
                                    Activité élevée
                                </div>
                            )}
                            {signaux.par_type.map((t, i) => (
                                <span
                                    key={i}
                                    className={`inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-xs font-medium ${COULEUR_CLASSES[t.couleur].badge}`}
                                >
                                    {t.label}
                                    <span className="ml-0.5 font-bold">
                                        ×{t.count}
                                    </span>
                                </span>
                            ))}
                        </div>

                        {/* Timeline */}
                        <div className="relative">
                            <div className="absolute top-0 bottom-0 left-2 w-px bg-border" />
                            <div className="flex flex-col gap-0">
                                {tous.map((s, i) => {
                                    const cls = COULEUR_CLASSES[s.couleur];
                                    return (
                                        <div
                                            key={i}
                                            className="relative flex gap-4 pb-4 last:pb-0"
                                        >
                                            <div
                                                className={`relative z-10 mt-1 h-4 w-4 shrink-0 rounded-full border-2 border-background ${cls.dot}`}
                                            />
                                            <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span
                                                        className={`inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-medium ${cls.badge}`}
                                                    >
                                                        {s.label}
                                                    </span>
                                                    <span className="text-xs text-muted-foreground">
                                                        {s.mois_avant != null
                                                            ? s.mois_avant === 0
                                                                ? 'Le mois même'
                                                                : `−${s.mois_avant} mois`
                                                            : ''}
                                                    </span>
                                                    <span className="ml-auto text-xs text-muted-foreground/70">
                                                        {formatDate(s.date)}
                                                    </span>
                                                </div>

                                                {/* Détail dirigeant RCS */}
                                                {s.source === 'rcs' &&
                                                    (s.ancien_dirigeant ||
                                                        s.nouveau_dirigeant) && (
                                                        <p className="mt-0.5 text-xs text-muted-foreground">
                                                            {s.ancien_dirigeant && (
                                                                <>
                                                                    Sortant :{' '}
                                                                    <span className="font-medium">
                                                                        {
                                                                            s.ancien_dirigeant
                                                                        }
                                                                    </span>
                                                                </>
                                                            )}
                                                            {s.ancien_dirigeant &&
                                                                s.nouveau_dirigeant &&
                                                                ' → '}
                                                            {s.nouveau_dirigeant && (
                                                                <>
                                                                    Entrant :{' '}
                                                                    <span className="font-medium">
                                                                        {
                                                                            s.nouveau_dirigeant
                                                                        }
                                                                    </span>
                                                                </>
                                                            )}
                                                        </p>
                                                    )}

                                                {/* Greffe */}
                                                {s.source === 'rcs' &&
                                                    s.greffe && (
                                                        <p className="text-[11px] text-muted-foreground/60">
                                                            Greffe : {s.greffe}
                                                        </p>
                                                    )}

                                                {/* Source badge */}
                                                <span
                                                    className={`text-[10px] font-medium ${s.source === 'bodacc' ? 'text-violet-500' : 'text-sky-500'}`}
                                                >
                                                    {s.source === 'bodacc'
                                                        ? 'BODACC'
                                                        : 'DataInfogreffe'}
                                                </span>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        </div>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}

function InfoRow({ label, value }: { label: string; value: ReactNode }) {
    return (
        <div className="flex items-start justify-between gap-4 border-b py-2 last:border-0">
            <span className="shrink-0 text-sm text-muted-foreground">
                {label}
            </span>
            <span className="text-right text-sm font-medium">{value}</span>
        </div>
    );
}

// Composant principal

export default function CessionDetail({
    cession,
    annonces,
    rcs_changes,
    signaux,
    financial_data,
}: PageProps) {
    const hasOpportunity =
        cession.opportunity_score !== null &&
        cession.opportunity_level !== null;
    const hasInpiData = cession.is_inpi_enriched;
    const showHistory = annonces.length > 1;

    const csrf = useCsrfToken;
    const [enriching, setEnriching] = useState<'sirene' | 'inpi' | null>(null);
    const [feedback, setFeedback] = useState<{
        ok: boolean;
        msg: string;
    } | null>(null);

    const enrich = async (type: 'sirene' | 'inpi') => {
        setEnriching(type);
        setFeedback(null);
        try {
            const res = await fetch(
                `/api/module-cessions/cessions/${cession.siren}/enrich/${type}`,
                {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrf(),
                        'Content-Type': 'application/json',
                    },
                },
            );
            const data = await res.json();
            if (res.ok) {
                setFeedback({
                    ok: true,
                    msg: data.message ?? 'Enrichissement réussi.',
                });
                router.reload({ only: ['cession'] });
            } else {
                setFeedback({
                    ok: false,
                    msg: data.message ?? "Erreur lors de l'enrichissement.",
                });
            }
        } catch {
            setFeedback({ ok: false, msg: 'Erreur réseau.' });
        } finally {
            setEnriching(null);
        }
    };

    const handleExportPdf = () => {
        const date = new Date().toISOString().slice(0, 10);
        const slug = (cession.raison_sociale ?? cession.siren)
            .replace(/[^a-zA-Z0-9À-ÿ]/g, '_')
            .replace(/_+/g, '_')
            .toUpperCase();
        const filename = `Cimeo_${cession.siren}_${slug}_${date}`;
        const prev = document.title;
        document.title = filename;
        let done = false;
        const restore = () => {
            if (done) return;
            done = true;
            document.title = prev;
            window.removeEventListener('afterprint', restore);
        };
        window.addEventListener('afterprint', restore);
        setTimeout(restore, 30000);
        window.print();
    };

    return (
        <AppSidebarLayout>
            <div className="mx-auto flex max-w-5xl flex-col gap-6 p-6">
                {/* Fil d'ariane + retour */}
                <div className="flex items-center gap-2 print:hidden">
                    <a
                        href="/module-cessions/entreprises"
                        className="flex items-center gap-1.5 text-sm text-muted-foreground transition-colors hover:text-foreground"
                    >
                        <ArrowLeft className="h-4 w-4" />
                        Entreprises détectées
                    </a>
                    <span className="text-muted-foreground/50">/</span>
                    <span className="truncate text-sm font-medium text-foreground">
                        {cession.raison_sociale ?? cession.siren}
                    </span>
                </div>

                {/* En-tête */}
                <div className="space-y-3">
                    {/* Header print-only */}
                    <div className="hidden items-center gap-3 border-b pb-4 print:flex">
                        <div>
                            <h1 className="text-2xl font-bold">
                                {cession.raison_sociale ?? '—'}
                            </h1>
                            <p className="font-mono text-sm text-muted-foreground">
                                SIREN : {cession.siren}
                            </p>
                        </div>
                    </div>

                    <div className="flex items-start gap-4 print:hidden">
                        <div className="flex-1">
                            <h1 className="flex items-center gap-2 text-2xl font-bold">
                                <Building2 className="h-6 w-6 shrink-0 text-primary" />
                                {cession.raison_sociale ?? '—'}
                            </h1>
                            <p className="mt-0.5 font-mono text-sm text-muted-foreground">
                                SIREN : {cession.siren}
                            </p>
                        </div>
                        <div className="flex flex-wrap items-center gap-2 pt-1">
                            <TypeBadge type={cession.type_annonce} />
                            <CessionTypeBadge type={cession.cession_type} />
                            {cession.inpi_has_bilans_pdf && (
                                <span className="inline-flex items-center gap-0.5 rounded-full border border-blue-200 bg-blue-50 px-2 py-0.5 text-xs font-medium text-blue-700">
                                    <FileText className="h-3 w-3" />
                                    Bilans PDF
                                </span>
                            )}
                        </div>
                    </div>

                    {/* Boutons d'enrichissement */}
                    <div className="flex flex-wrap items-center gap-2 print:hidden">
                        <span className="text-xs font-medium text-muted-foreground">
                            Enrichir :
                        </span>

                        <button
                            onClick={() => enrich('sirene')}
                            disabled={!!enriching}
                            title="Raison sociale, NAF, effectif (gratuit)"
                            className="flex cursor-pointer items-center gap-1.5 rounded-md border px-3 py-1.5 text-xs font-medium transition-colors hover:border-emerald-200 hover:bg-emerald-50 hover:text-emerald-700 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {enriching === 'sirene' ? (
                                <Loader2 className="h-3 w-3 animate-spin" />
                            ) : cession.is_enriched ? (
                                <CheckCircle2 className="h-3 w-3 text-green-500" />
                            ) : (
                                <Database className="h-3 w-3" />
                            )}
                            SIRENE
                        </button>

                        <button
                            onClick={() => enrich('inpi')}
                            disabled={!!enriching}
                            title="Capital, dirigeant, bilans PDF (gratuit)"
                            className="flex cursor-pointer items-center gap-1.5 rounded-md border px-3 py-1.5 text-xs font-medium transition-colors hover:border-purple-200 hover:bg-purple-50 hover:text-purple-700 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {enriching === 'inpi' ? (
                                <Loader2 className="h-3 w-3 animate-spin" />
                            ) : cession.is_inpi_enriched ? (
                                <CheckCircle2 className="h-3 w-3 text-green-500" />
                            ) : (
                                <Fingerprint className="h-3 w-3" />
                            )}
                            INPI
                        </button>

                        {/* Séparateur + Export PDF */}
                        <div className="mx-1 h-5 w-px bg-border" />
                        <button
                            onClick={handleExportPdf}
                            title="Exporter la fiche en PDF"
                            className="flex cursor-pointer items-center gap-1.5 rounded-md border px-3 py-1.5 text-xs font-medium transition-colors hover:bg-muted"
                        >
                            <FileDown className="h-3 w-3" />
                            Exporter PDF
                        </button>
                    </div>

                    {/* Feedback */}
                    {feedback && (
                        <div
                            className={`rounded-md px-3 py-2 text-sm print:hidden ${
                                feedback.ok
                                    ? 'border border-green-200 bg-green-50 text-green-700'
                                    : 'border border-red-200 bg-red-50 text-red-700'
                            }`}
                        >
                            {feedback.msg}
                        </div>
                    )}

                    <div className="flex items-center gap-1.5 text-sm text-muted-foreground">
                        <Calendar className="h-4 w-4" />
                        Annonce du {formatDate(cession.date_signal)}
                        {cession.source === 'DataInfogreffe' ? (
                            <span className="ml-2 text-xs font-medium text-sky-600">
                                · DataInfogreffe
                            </span>
                        ) : (
                            <span className="ml-2 text-xs font-medium text-violet-600">
                                · BODACC
                            </span>
                        )}
                    </div>
                </div>

                {/* Grille principale */}
                <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                    {/* Informations légales */}
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Building2 className="h-4 w-4 text-muted-foreground" />
                                Informations légales
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <InfoRow
                                label="Forme juridique"
                                value={cession.forme_juridique ?? '—'}
                            />
                            <InfoRow
                                label="Activité (NAF)"
                                value={
                                    cession.code_naf ? (
                                        <span className="text-right">
                                            {nafLabel(cession.code_naf)}
                                            <span className="ml-1.5 font-mono text-xs text-muted-foreground">
                                                ({cession.code_naf})
                                            </span>
                                        </span>
                                    ) : (
                                        '—'
                                    )
                                }
                            />
                            <InfoRow
                                label="Tranche effectif"
                                value={cession.tranche_effectif ?? '—'}
                            />
                            {cession.nb_etablissements != null && (
                                <InfoRow
                                    label="Établissements"
                                    value={`${cession.nb_etablissements}`}
                                />
                            )}
                        </CardContent>
                    </Card>

                    {/* Dirigeant & Capital */}
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="flex items-center gap-2 text-base">
                                <User className="h-4 w-4 text-muted-foreground" />
                                Dirigeant & Capital
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            {cession.nom_dirigeant ? (
                                <>
                                    <InfoRow
                                        label="Nom"
                                        value={cession.nom_dirigeant}
                                    />
                                    <InfoRow
                                        label="Fonction"
                                        value={
                                            cession.fonction_dirigeant ?? '—'
                                        }
                                    />
                                    {(() => {
                                        const age = calcAge(
                                            cession.date_naissance_dirigeant,
                                        );
                                        if (!age) return null;
                                        return (
                                            <InfoRow
                                                label="Âge"
                                                value={
                                                    <span>
                                                        {age.label}
                                                        <span className="ml-1.5 font-mono text-xs text-muted-foreground">
                                                            (né{' '}
                                                            {
                                                                cession.date_naissance_dirigeant
                                                            }
                                                            )
                                                        </span>
                                                    </span>
                                                }
                                            />
                                        );
                                    })()}
                                </>
                            ) : (
                                <p className="py-2 text-sm text-muted-foreground">
                                    Pas de données dirigeant — enrichissement
                                    INPI requis.
                                </p>
                            )}
                            <InfoRow
                                label="Capital social"
                                value={formatCapital(cession.capital_social)}
                            />
                            {!hasInpiData && (
                                <p className="mt-2 text-xs text-muted-foreground/70">
                                    Capital et dirigeant disponibles après
                                    enrichissement INPI.
                                </p>
                            )}
                        </CardContent>
                    </Card>

                    {/* Transaction */}
                    {(cession.prix_cession ||
                        cession.siren_acheteur ||
                        cession.date_creation_entreprise) && (
                        <Card>
                            <CardHeader className="pb-2">
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <Euro className="h-4 w-4 text-muted-foreground" />
                                    Transaction
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                {cession.prix_cession && (
                                    <InfoRow
                                        label="Prix de cession"
                                        value={
                                            <span className="font-semibold text-green-700 dark:text-green-400">
                                                {new Intl.NumberFormat(
                                                    'fr-FR',
                                                    {
                                                        style: 'currency',
                                                        currency: 'EUR',
                                                        maximumFractionDigits: 0,
                                                    },
                                                ).format(cession.prix_cession)}
                                            </span>
                                        }
                                    />
                                )}
                                {cession.nom_acheteur && (
                                    <InfoRow
                                        label="Acquéreur"
                                        value={cession.nom_acheteur}
                                    />
                                )}
                                {cession.siren_acheteur && (
                                    <InfoRow
                                        label="SIREN acquéreur"
                                        value={
                                            <a
                                                href={`/entreprise/${cession.siren_acheteur}`}
                                                className="font-mono text-xs text-blue-600 hover:underline dark:text-blue-400"
                                                onClick={(e) =>
                                                    e.stopPropagation()
                                                }
                                            >
                                                {cession.siren_acheteur}
                                            </a>
                                        }
                                    />
                                )}
                                {cession.date_creation_entreprise && (
                                    <InfoRow
                                        label="Création entreprise"
                                        value={(() => {
                                            const d = new Date(
                                                cession.date_creation_entreprise,
                                            );
                                            const age = Math.floor(
                                                (Date.now() - d.getTime()) /
                                                    (365.25 * 24 * 3600 * 1000),
                                            );
                                            return `${d.toLocaleDateString('fr-FR')} (${age} ans)`;
                                        })()}
                                    />
                                )}
                            </CardContent>
                        </Card>
                    )}

                    {/* Données financières */}
                    {financial_data.length > 0 && (
                        <Card>
                            <CardHeader className="pb-2">
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <TrendingUp className="h-4 w-4 text-muted-foreground" />
                                    Données financières
                                    <span className="ml-auto text-xs font-normal text-muted-foreground">
                                        source : {financial_data[0].source}
                                    </span>
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead>
                                            <tr className="border-b text-xs text-muted-foreground">
                                                <th className="pb-2 text-left font-medium">
                                                    Année
                                                </th>
                                                <th className="pb-2 text-right font-medium">
                                                    Chiffre d'affaires
                                                </th>
                                                <th className="pb-2 text-right font-medium">
                                                    Résultat
                                                </th>
                                                <th className="pb-2 text-right font-medium">
                                                    Total bilan
                                                </th>
                                                <th className="pb-2 text-right font-medium">
                                                    Capitaux propres
                                                </th>
                                                <th className="pb-2 text-right font-medium">
                                                    Effectif
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {financial_data.map((row) => (
                                                <tr
                                                    key={row.fiscal_year}
                                                    className="border-b last:border-0"
                                                >
                                                    <td className="py-2 font-medium">
                                                        {row.fiscal_year}
                                                    </td>
                                                    <td className="py-2 text-right">
                                                        {formatMontant(
                                                            row.revenue,
                                                        )}
                                                    </td>
                                                    <td
                                                        className={`py-2 text-right font-medium ${row.profit != null && row.profit < 0 ? 'text-red-600' : row.profit != null ? 'text-green-700' : ''}`}
                                                    >
                                                        {formatMontant(
                                                            row.profit,
                                                        )}
                                                    </td>
                                                    <td className="py-2 text-right text-muted-foreground">
                                                        {formatMontant(
                                                            row.total_assets,
                                                        )}
                                                    </td>
                                                    <td
                                                        className={`py-2 text-right text-muted-foreground ${row.equity != null && row.equity < 0 ? 'text-red-500' : ''}`}
                                                    >
                                                        {formatMontant(
                                                            row.equity,
                                                        )}
                                                    </td>
                                                    <td className="py-2 text-right text-muted-foreground">
                                                        {row.employees != null
                                                            ? row.employees.toLocaleString(
                                                                  'fr-FR',
                                                              )
                                                            : '—'}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </CardContent>
                        </Card>
                    )}

                    {/* Signal BODACC */}
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Gavel className="h-4 w-4 text-muted-foreground" />
                                Signal BODACC
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <InfoRow
                                label="Type d'acte"
                                value={
                                    TYPE_LABELS[cession.type_annonce]?.label ??
                                    cession.type_annonce
                                }
                            />
                            {cession.sous_type && (
                                <InfoRow
                                    label="Sous-type"
                                    value={cession.sous_type}
                                />
                            )}
                            {cession.cession_type &&
                                cession.cession_type !== 'unknown' && (
                                    <InfoRow
                                        label="Nature"
                                        value={
                                            <CessionTypeBadge
                                                type={cession.cession_type}
                                            />
                                        }
                                    />
                                )}
                            {cession.tribunal && (
                                <InfoRow
                                    label="Tribunal"
                                    value={cession.tribunal}
                                />
                            )}
                            {cession.numero_annonce && (
                                <InfoRow
                                    label="N° annonce"
                                    value={
                                        <span className="font-mono text-xs">
                                            {cession.numero_annonce}
                                        </span>
                                    }
                                />
                            )}
                        </CardContent>
                    </Card>

                    {/* Localisation */}
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="flex items-center gap-2 text-base">
                                <MapPin className="h-4 w-4 text-muted-foreground" />
                                Localisation
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            {cession.adresse_siege && (
                                <InfoRow
                                    label="Adresse"
                                    value={cession.adresse_siege}
                                />
                            )}
                            {cession.code_postal &&
                                (() => {
                                    const deptCode =
                                        cession.code_postal.startsWith('97')
                                            ? cession.code_postal.slice(0, 3)
                                            : cession.code_postal.slice(0, 2);
                                    const deptName = DEPARTEMENTS[deptCode];
                                    return (
                                        <>
                                            <InfoRow
                                                label="Code postal"
                                                value={cession.code_postal}
                                            />
                                            <InfoRow
                                                label="Département"
                                                value={
                                                    deptName
                                                        ? `${deptName} (${deptCode})`
                                                        : deptCode
                                                }
                                            />
                                        </>
                                    );
                                })()}
                            {!cession.code_postal && !cession.adresse_siege && (
                                <p className="py-2 text-sm text-muted-foreground">
                                    Aucune donnée de localisation disponible.
                                </p>
                            )}
                        </CardContent>
                    </Card>
                </div>

                {/* Croisement Module Reprise */}
                {hasOpportunity && (
                    <Card className="border-amber-200 bg-amber-50/50 dark:border-amber-900 dark:bg-amber-950/20">
                        <CardContent className="pt-6">
                            <div className="flex flex-wrap items-center justify-between gap-4">
                                <div className="flex items-center gap-3">
                                    <div className="rounded-full bg-amber-100 p-2 dark:bg-amber-900/50">
                                        <TrendingUp className="h-5 w-5 text-amber-600 dark:text-amber-400" />
                                    </div>
                                    <div>
                                        <p className="text-sm font-semibold text-amber-900 dark:text-amber-200">
                                            Dossier suivi dans le Module Reprise
                                        </p>
                                        <p className="mt-0.5 text-xs text-amber-700 dark:text-amber-400">
                                            Cette entreprise est également
                                            qualifiée comme reprise M&amp;A.
                                        </p>
                                    </div>
                                </div>
                                <div className="flex items-center gap-3">
                                    <span
                                        className={`inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm font-semibold ${getLevelBadgeClass(cession.opportunity_level!)}`}
                                    >
                                        <Star className="h-3.5 w-3.5" />
                                        Score M&amp;A :{' '}
                                        {cession.opportunity_score}/100
                                    </span>
                                    <a
                                        href={`/entreprise/${cession.siren}`}
                                        className="inline-flex items-center gap-1.5 rounded-md bg-amber-600 px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-amber-700"
                                    >
                                        Voir la fiche reprise
                                        <ArrowLeft className="h-3.5 w-3.5 rotate-180" />
                                    </a>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {/* Historique des annonces */}
                {showHistory && (
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Calendar className="h-4 w-4 text-muted-foreground" />
                                Historique BODACC ({annonces.length} annonces)
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="divide-y">
                                {annonces.map((a, i) => (
                                    <div
                                        key={i}
                                        className="flex flex-wrap items-start gap-4 py-3"
                                    >
                                        <div className="w-24 shrink-0">
                                            <span className="text-xs text-muted-foreground">
                                                {formatDate(a.date_publication)}
                                            </span>
                                        </div>
                                        <div className="flex flex-1 flex-col gap-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <TypeBadge
                                                    type={a.type_annonce}
                                                />
                                                <CessionTypeBadge
                                                    type={a.cession_type}
                                                />
                                                {a.sous_type && (
                                                    <span className="text-xs text-muted-foreground">
                                                        {a.sous_type}
                                                    </span>
                                                )}
                                            </div>
                                            {a.tribunal && (
                                                <span className="text-xs text-muted-foreground">
                                                    Tribunal : {a.tribunal}
                                                </span>
                                            )}
                                            {a.numero_annonce && (
                                                <span className="font-mono text-xs text-muted-foreground/70">
                                                    #{a.numero_annonce} ·{' '}
                                                    {a.scan_year}
                                                </span>
                                            )}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </CardContent>
                    </Card>
                )}

                {/* Signaux pré-cession */}
                <SignauxSection signaux={signaux} />

                {/* Changements RCS */}
                {rcs_changes.length > 0 && (
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="flex items-center gap-2 text-base">
                                <FileText className="h-4 w-4 text-muted-foreground" />
                                Changements RCS ({rcs_changes.length})
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="divide-y">
                                {rcs_changes.map((r, i) => (
                                    <div
                                        key={i}
                                        className="flex flex-wrap items-start gap-4 py-3"
                                    >
                                        <div className="w-24 shrink-0">
                                            <span className="text-xs text-muted-foreground">
                                                {formatDate(r.date_changement)}
                                            </span>
                                        </div>
                                        <div className="flex flex-1 flex-col gap-0.5">
                                            <span className="text-sm font-medium">
                                                {r.type_changement}
                                            </span>
                                            {r.ancien_dirigeant && (
                                                <span className="text-xs text-muted-foreground">
                                                    Ancien :{' '}
                                                    {r.ancien_dirigeant}
                                                </span>
                                            )}
                                            {r.nouveau_dirigeant && (
                                                <span className="text-xs text-muted-foreground">
                                                    Nouveau :{' '}
                                                    {r.nouveau_dirigeant}
                                                </span>
                                            )}
                                            {r.greffe && (
                                                <span className="text-xs text-muted-foreground/70">
                                                    Greffe : {r.greffe}
                                                </span>
                                            )}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppSidebarLayout>
    );
}
