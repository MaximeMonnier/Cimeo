import {
    VendeurScoreCard,
    type VendeurScoreData,
} from '@/components/module-vendeur/VendeurScoreCard';
import { Badge } from '@/components/ui/badge';
import { useCsrfToken } from '@/hooks/useCsrfToken';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { getLevelBadgeClass } from '@/lib/utils';
import { nafLabel } from '@/utils/nafUtils';
import { router } from '@inertiajs/react';
import {
    Activity,
    AlertTriangle,
    ArrowLeft,
    ArrowRight,
    Building2,
    CheckCircle2,
    ExternalLink,
    FileDown,
    FileWarning,
    Fingerprint,
    Globe2,
    Loader2,
    MapPin,
    Newspaper,
    RefreshCw,
    ShieldAlert,
    Star,
    TrendingDown,
    TrendingUp,
    User,
    Users,
} from 'lucide-react';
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
    vendeur_score: number | null;
    vendeur_level: string | null;
    vendeur_confidence: string | null;
    vendeur_details: VendeurScoreData['criteria'] | null;
    vendeur_recommendation: string | null;
    valuation_median: number | null;
    date_creation_entreprise: string | null;
    dernier_exercice: number | null;
    signaux: SignalItem[];
    has_plan_cession: boolean;
    listing_detected: {
        source: string;
        titre: string;
        date_publication: string | null;
        prix_demande: number | null;
        siren_confidence: number;
        url: string;
    } | null;
    dissolution_detail: {
        date_publication: string;
        descriptif: string | null;
    } | null;
    financial_history: Array<{
        fiscal_year: number;
        revenue: number | null;
        profit: number | null;
        source: string;
    }>;
    ma_news_mentions: Array<{
        id: number;
        source: string;
        titre: string;
        url: string;
        date_publication: string;
        type_operation: string | null;
        montant_euros: number | null;
        acheteur: string | null;
        secteur: string | null;
        is_pme: boolean | null;
    }>;
}

interface PageProps {
    vendeur: VendeurDetailData;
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
): { age: number; label: string; raw: string } | null {
    if (!dateStr) return null;
    const parts = dateStr.split('-').map(Number);
    if (!parts[0]) return null;
    const now = new Date();
    const birthYear = parts[0];
    const birthMonth = parts[1] ?? 1;
    let age = now.getFullYear() - birthYear;
    if (now.getMonth() + 1 < birthMonth) age--;
    if (age < 18 || age > 110) return null;
    return {
        age,
        label: parts[1] ? `${age} ans` : `~${age} ans`,
        raw: dateStr,
    };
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

function formatValuation(v: number): string {
    if (v >= 1_000_000)
        return (
            (v / 1_000_000).toLocaleString('fr-FR', {
                maximumFractionDigits: 1,
            }) + ' M€'
        );
    return (
        (v / 1_000).toLocaleString('fr-FR', { maximumFractionDigits: 0 }) +
        ' k€'
    );
}

function formatRevenue(v: number | null): string {
    if (v == null) return '—';
    const abs = Math.abs(v);
    if (abs >= 1_000_000)
        return (
            (v / 1_000_000).toLocaleString('fr-FR', {
                maximumFractionDigits: 2,
            }) + ' M€'
        );
    if (abs >= 1_000)
        return (
            (v / 1_000).toLocaleString('fr-FR', { maximumFractionDigits: 0 }) +
            ' k€'
        );
    return v.toLocaleString('fr-FR') + ' €';
}

function sourceLabel(source: string): string {
    if (source === 'datainfogreffe') return 'DataInfogreffe';
    if (source === 'infogreffe') return 'Infogreffe';
    if (source === 'pappers') return 'Pappers';
    return 'INPI';
}

function listingSourceLabel(source: string): string {
    if (source === 'jal') return 'JAL';
    if (source === 'greffe') return 'Greffe';
    return source;
}

function formatMontant(n: number | null): string {
    if (n == null) return '';
    if (n >= 1_000_000_000)
        return (
            (n / 1_000_000_000).toLocaleString('fr-FR', {
                maximumFractionDigits: 1,
            }) + ' Md€'
        );
    if (n >= 1_000_000)
        return (
            (n / 1_000_000).toLocaleString('fr-FR', {
                maximumFractionDigits: 0,
            }) + ' M€'
        );
    if (n >= 1_000)
        return (
            (n / 1_000).toLocaleString('fr-FR', { maximumFractionDigits: 0 }) +
            ' k€'
        );
    return n.toLocaleString('fr-FR') + ' €';
}

const SOURCE_LABELS: Record<string, string> = {
    latribune: 'La Tribune',
    google_news_ma: 'Google News M&A',
    google_news_opa: 'Google News OPA',
    google_news_pme: 'Google News PME',
    maddyness: 'Maddyness',
};

const TYPE_OPERATION_LABELS: Record<string, string> = {
    acquisition: 'Acquisition',
    fusion: 'Fusion',
    cession: 'Cession',
    rachat: 'Rachat',
    prise_participation: 'Prise de participation',
    reprise: 'Reprise',
    levee_fonds: 'Levée de fonds',
};

function calcCompanyAge(dateStr: string | null): number | null {
    if (!dateStr) return null;
    try {
        const d = new Date(dateStr);
        if (isNaN(d.getTime())) return null;
        const now = new Date();
        let years = now.getFullYear() - d.getFullYear();
        if (
            now.getMonth() < d.getMonth() ||
            (now.getMonth() === d.getMonth() && now.getDate() < d.getDate())
        )
            years--;
        return years >= 0 ? years : null;
    } catch {
        return null;
    }
}

const HEALTH_STATUS_LABEL: Record<string, string> = {
    liquidation: 'Liquidation judiciaire',
    judicial_recovery: 'Redressement judiciaire',
    collective_procedure: 'Procédure collective',
    in_difficulty: 'En difficulté',
};

const HEALTH_STATUS_BADGE: Record<string, string> = {
    liquidation: 'bg-red-50 text-red-700 border-red-200',
    judicial_recovery: 'bg-orange-50 text-orange-700 border-orange-200',
    collective_procedure: 'bg-yellow-50 text-yellow-700 border-yellow-200',
    in_difficulty: 'bg-amber-50 text-amber-700 border-amber-200',
};

const COULEUR_CLASSES: Record<SignalCouleur, { badge: string; dot: string }> = {
    blue: {
        badge: 'bg-blue-100 text-blue-700 border-blue-200',
        dot: 'bg-blue-500',
    },
    yellow: {
        badge: 'bg-yellow-100 text-yellow-700 border-yellow-200',
        dot: 'bg-yellow-500',
    },
    orange: {
        badge: 'bg-orange-100 text-orange-700 border-orange-200',
        dot: 'bg-orange-500',
    },
    purple: {
        badge: 'bg-purple-100 text-purple-700 border-purple-200',
        dot: 'bg-purple-500',
    },
    gray: {
        badge: 'bg-gray-100 text-gray-600 border-gray-200',
        dot: 'bg-gray-400',
    },
};

// Bouton d'enrichissement

type EnrichType = 'annuaire' | 'inpi' | 'infogreffe';

function EnrichBtn({
    type,
    siren,
    done,
    label,
    icon,
    url,
    onDone,
    onError,
}: {
    type: EnrichType;
    siren: string;
    done: boolean;
    label: string;
    icon: React.ReactNode;
    /** URL optionnelle — remplace le pattern par défaut /enrich/{type} */
    url?: string;
    onDone: (msg: string) => void;
    onError: (msg: string) => void;
}) {
    const csrf = useCsrfToken;
    const [loading, setLoading] = useState(false);

    const endpoint =
        url ?? `/api/module-vendeur/vendeurs/${siren}/enrich/${type}`;

    const run = async () => {
        setLoading(true);
        try {
            const res = await fetch(endpoint, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrf(),
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                },
            });
            const text = await res.text();
            let data: { message?: string } = {};
            try {
                data = JSON.parse(text);
            } catch {
                /* réponse HTML inattendue */
            }

            if (res.ok) {
                onDone(data.message ?? 'Enrichissement réussi.');
                router.reload({ only: ['vendeur'] });
            } else if (res.status === 419) {
                onError('Session expirée. Rechargez la page.');
            } else {
                onError(data.message ?? `Erreur ${res.status}.`);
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
            className="flex cursor-pointer items-center gap-1.5 rounded-md border px-3 py-1.5 text-xs font-medium transition-colors hover:bg-muted disabled:cursor-not-allowed disabled:opacity-50"
        >
            {loading ? (
                <Loader2 className="h-3 w-3 animate-spin" />
            ) : done ? (
                <CheckCircle2 className="h-3 w-3 text-green-500" />
            ) : (
                icon
            )}
            {label}
            {done && <span className="text-[10px] text-green-500">✓</span>}
        </button>
    );
}

// Section Signaux BODACC

function SignauxSection({
    signaux,
    siren,
}: {
    signaux: SignalItem[];
    siren: string;
}) {
    if (signaux.length === 0) {
        return (
            <div className="rounded-lg border bg-card p-6 shadow-sm">
                <div className="mb-4 flex items-center gap-2">
                    <Activity className="h-5 w-5 text-primary" />
                    <h3 className="text-xl font-semibold">Signaux BODACC</h3>
                </div>
                <p className="text-sm text-muted-foreground">
                    Aucun signal de modification détecté.
                </p>
                <a
                    href={`https://www.bodacc.fr/search/?query=${siren}`}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="mt-3 inline-flex items-center gap-1 text-xs text-muted-foreground transition-colors hover:text-foreground"
                >
                    <Globe2 className="h-3 w-3" />
                    Consulter le BODACC officiel
                    <ArrowRight className="h-3 w-3" />
                </a>
            </div>
        );
    }

    const typeCounts: Record<
        string,
        { label: string; couleur: SignalCouleur; count: number }
    > = {};
    for (const s of signaux) {
        if (!typeCounts[s.type])
            typeCounts[s.type] = {
                label: s.label,
                couleur: s.couleur,
                count: 0,
            };
        typeCounts[s.type].count++;
    }
    const parType = Object.values(typeCounts);
    const niveau =
        signaux.length >= 4
            ? 'eleve'
            : signaux.length >= 2
              ? 'moyen'
              : 'faible';

    return (
        <div className="rounded-lg border bg-card p-6 shadow-sm">
            <div className="mb-4 flex items-center gap-2">
                <Activity className="h-5 w-5 text-primary" />
                <h3 className="text-xl font-semibold">Signaux BODACC</h3>
                <span className="ml-auto text-sm text-muted-foreground">
                    {signaux.length} signal{signaux.length > 1 ? 'x' : ''}
                </span>
            </div>

            {/* Résumé par type */}
            <div className="mb-5 flex flex-wrap items-center gap-2">
                {niveau === 'eleve' && (
                    <div className="flex items-center gap-1.5 rounded-md border border-red-200 bg-red-50 px-2.5 py-1 text-xs font-medium text-red-700">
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

            {/* Timeline */}
            <div className="relative">
                <div className="absolute top-0 bottom-0 left-2 w-px bg-border" />
                <div className="flex flex-col">
                    {signaux.map((s, i) => {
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
                                        <span className="ml-auto text-xs text-muted-foreground/70">
                                            {formatDate(s.date)}
                                        </span>
                                    </div>
                                    {s.detail && (
                                        <p
                                            className="mt-0.5 truncate text-xs text-muted-foreground"
                                            title={s.detail}
                                        >
                                            {s.detail}
                                        </p>
                                    )}
                                    {s.numero_annonce && (
                                        <span className="font-mono text-[10px] text-muted-foreground/50">
                                            #{s.numero_annonce}
                                        </span>
                                    )}
                                </div>
                            </div>
                        );
                    })}
                </div>
            </div>

            {/* Lien BODACC officiel */}
            <div className="mt-4 border-t pt-4">
                <a
                    href={`https://www.bodacc.fr/search/?query=${siren}`}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="inline-flex items-center gap-1 text-xs text-muted-foreground transition-colors hover:text-foreground"
                >
                    <Globe2 className="h-3 w-3" />
                    Consulter les annonces officielles sur bodacc.fr
                    <ArrowRight className="h-3 w-3" />
                </a>
            </div>
        </div>
    );
}

// Composant principal

export default function VendeurDetail({ vendeur }: PageProps) {
    const [feedback, setFeedback] = useState<{
        ok: boolean;
        msg: string;
    } | null>(null);

    const hasInpiData = vendeur.inpi_enriched_at !== null;
    const hasOpportunity =
        vendeur.opportunity_score !== null &&
        vendeur.opportunity_level !== null;
    const hasInfogreffeData = vendeur.financial_history.some(
        (y) => y.source === 'infogreffe',
    );

    const vendeurScoreData: VendeurScoreData | null =
        vendeur.vendeur_score !== null && vendeur.vendeur_details
            ? {
                  score: vendeur.vendeur_score,
                  level: vendeur.vendeur_level ?? 'faible',
                  confidence: vendeur.vendeur_confidence ?? 'low',
                  criteria: vendeur.vendeur_details,
                  recommendation: vendeur.vendeur_recommendation ?? '',
              }
            : null;

    const handleExportPdf = () => {
        const date = new Date().toISOString().slice(0, 10);
        const slug = (vendeur.raison_sociale ?? vendeur.siren)
            .replace(/[^a-zA-Z0-9À-ÿ]/g, '_')
            .replace(/_+/g, '_')
            .toUpperCase();
        const filename = `Cimeo_${vendeur.siren}_${slug}_${date}`;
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

    const deptCode = vendeur.code_postal
        ? vendeur.code_postal.startsWith('97')
            ? vendeur.code_postal.slice(0, 3)
            : vendeur.code_postal.slice(0, 2)
        : null;
    const deptName = deptCode ? DEPARTEMENTS[deptCode] : null;

    const age = calcAge(vendeur.date_naissance_dirigeant);
    const companyAge = calcCompanyAge(vendeur.date_creation_entreprise);

    return (
        <AppSidebarLayout>
            <div className="mx-auto flex max-w-5xl flex-col gap-6 p-6">
                {/* Fil d'ariane */}
                <div className="flex items-center gap-2 print:hidden">
                    <a
                        href="/module-vendeur/vendeurs"
                        className="flex items-center gap-1.5 text-sm text-muted-foreground transition-colors hover:text-foreground"
                    >
                        <ArrowLeft className="h-4 w-4" />
                        Vendeurs potentiels
                    </a>
                    <span className="text-muted-foreground/50">/</span>
                    <span className="truncate text-sm font-medium text-foreground">
                        {vendeur.raison_sociale ?? vendeur.siren}
                    </span>
                </div>

                {/* En-tête */}
                <div className="space-y-3">
                    {/* Header print-only */}
                    <div className="hidden items-center gap-3 border-b pb-4 print:flex">
                        <div>
                            <h1 className="text-2xl font-bold">
                                {vendeur.raison_sociale ?? '—'}
                            </h1>
                            <p className="font-mono text-sm text-muted-foreground">
                                SIREN : {vendeur.siren}
                            </p>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-start justify-between gap-4 print:hidden">
                        <div>
                            <h1 className="flex items-center gap-2 text-2xl font-bold">
                                <Building2 className="h-6 w-6 shrink-0 text-primary" />
                                {vendeur.raison_sociale ?? '—'}
                            </h1>
                            <p className="mt-0.5 font-mono text-sm text-muted-foreground">
                                SIREN : {vendeur.siren}
                            </p>
                        </div>
                        {/* Badge vendeur potentiel — symétrique au "Cible identifiée" du Module Reprise */}
                        <span className="inline-flex items-center gap-1.5 rounded-full border border-primary/20 bg-primary/10 px-3 py-1 text-sm font-medium text-primary">
                            <TrendingUp className="h-4 w-4" />
                            Vendeur potentiel
                        </span>
                    </div>

                    {/* Badges secondaires */}
                    <div className="flex flex-wrap gap-2">
                        {vendeur.code_naf && (
                            <Badge
                                variant="outline"
                                className="font-mono text-xs"
                            >
                                {vendeur.code_naf}
                            </Badge>
                        )}
                        {deptCode && (
                            <Badge variant="outline" className="text-xs">
                                {deptName
                                    ? `${deptName} (${deptCode})`
                                    : deptCode}
                            </Badge>
                        )}
                        {vendeur.effectifs != null && (
                            <Badge variant="outline" className="gap-1 text-xs">
                                <Users className="h-3 w-3" />
                                {vendeur.effectifs} emp.
                            </Badge>
                        )}
                        {vendeur.health_status &&
                            HEALTH_STATUS_BADGE[vendeur.health_status] && (
                                <span
                                    className={`inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-xs font-medium ${HEALTH_STATUS_BADGE[vendeur.health_status]}`}
                                >
                                    <AlertTriangle className="h-3 w-3" />
                                    {HEALTH_STATUS_LABEL[vendeur.health_status]}
                                </span>
                            )}
                        {vendeur.has_plan_cession && (
                            <span className="inline-flex items-center gap-1 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700">
                                <Star className="h-3 w-3" />
                                Repreneur recherché
                            </span>
                        )}
                        {vendeur.listing_detected && (
                            <a
                                href={vendeur.listing_detected.url}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="inline-flex items-center gap-1 rounded-full border border-red-200 bg-red-50 px-2.5 py-0.5 text-xs font-medium text-red-700 transition-colors hover:bg-red-100"
                                title={`${listingSourceLabel(vendeur.listing_detected.source)} — ${vendeur.listing_detected.date_publication ?? ''}`}
                            >
                                <ExternalLink className="h-3 w-3" />
                                Annonce de cession (
                                {listingSourceLabel(
                                    vendeur.listing_detected.source,
                                )}
                                )
                            </a>
                        )}
                        {vendeur.dissolution_detail && (
                            <span className="inline-flex items-center gap-1 rounded-full border border-orange-200 bg-orange-50 px-2.5 py-0.5 text-xs font-medium text-orange-700">
                                <ShieldAlert className="h-3 w-3" />
                                Dissolution amiable déclarée
                            </span>
                        )}
                        {vendeur.dernier_exercice !== null &&
                            new Date().getFullYear() -
                                vendeur.dernier_exercice >=
                                2 && (
                                <span className="inline-flex items-center gap-1 rounded-full border border-amber-200 bg-amber-50 px-2.5 py-0.5 text-xs font-medium text-amber-700">
                                    <FileWarning className="h-3 w-3" />
                                    Retard comptable (
                                    {new Date().getFullYear() -
                                        vendeur.dernier_exercice -
                                        1}
                                    + ans)
                                </span>
                            )}
                    </div>

                    {/* Boutons d'enrichissement */}
                    <div className="flex flex-wrap items-center gap-2 print:hidden">
                        <span className="text-xs font-medium text-muted-foreground">
                            Enrichir :
                        </span>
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
                        <EnrichBtn
                            type="infogreffe"
                            siren={vendeur.siren}
                            done={hasInfogreffeData}
                            label="Infogreffe"
                            icon={<Activity className="h-3 w-3" />}
                            onDone={(msg) => setFeedback({ ok: true, msg })}
                            onError={(msg) => setFeedback({ ok: false, msg })}
                        />
                        {/* Recalcul score — bouton distinct, pas d'état "déjà fait" */}
                        <EnrichBtn
                            type="annuaire"
                            siren={vendeur.siren}
                            done={false}
                            label="Recalcul score"
                            icon={<RefreshCw className="h-3 w-3" />}
                            url={`/api/module-vendeur/vendeurs/${vendeur.siren}/recalculate-score`}
                            onDone={(msg) => setFeedback({ ok: true, msg })}
                            onError={(msg) => setFeedback({ ok: false, msg })}
                        />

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

                    {/* Feedback enrichissement */}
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
                </div>

                {/* ── Informations générales (full width, style CompanyInfoCard) ── */}
                <div className="rounded-lg border bg-card p-6 shadow-sm">
                    <div className="mb-4 flex items-center gap-2">
                        <Building2 className="h-5 w-5 text-primary" />
                        <h3 className="text-xl font-semibold">
                            Informations générales
                        </h3>
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <div>
                            <p className="text-sm text-muted-foreground">
                                SIREN
                            </p>
                            <p className="font-mono text-lg font-medium">
                                {vendeur.siren}
                            </p>
                        </div>
                        <div>
                            <p className="text-sm text-muted-foreground">
                                Raison sociale
                            </p>
                            <p className="font-medium">
                                {vendeur.raison_sociale ?? '—'}
                            </p>
                        </div>
                        {vendeur.effectifs != null && (
                            <div>
                                <p className="text-sm text-muted-foreground">
                                    Effectifs
                                </p>
                                <p className="flex items-center gap-1 font-medium">
                                    <Users className="h-4 w-4" />
                                    {vendeur.effectifs} salarié
                                    {vendeur.effectifs > 1 ? 's' : ''}
                                </p>
                            </div>
                        )}
                        {vendeur.forme_juridique && (
                            <div>
                                <p className="text-sm text-muted-foreground">
                                    Forme juridique
                                </p>
                                <p className="font-medium">
                                    {vendeur.forme_juridique}
                                </p>
                            </div>
                        )}
                        {deptCode && (
                            <div>
                                <p className="text-sm text-muted-foreground">
                                    Département
                                </p>
                                <p className="flex items-center gap-1 font-medium">
                                    <MapPin className="h-4 w-4" />
                                    {deptName
                                        ? `${deptName} (${deptCode})`
                                        : deptCode}
                                </p>
                            </div>
                        )}
                        {vendeur.code_postal && (
                            <div>
                                <p className="text-sm text-muted-foreground">
                                    Code postal
                                </p>
                                <p className="font-medium">
                                    {vendeur.code_postal}
                                </p>
                            </div>
                        )}
                        {vendeur.date_creation_entreprise && (
                            <div>
                                <p className="text-sm text-muted-foreground">
                                    Création
                                </p>
                                <p className="font-medium">
                                    {formatDate(
                                        vendeur.date_creation_entreprise,
                                    )}
                                    {companyAge !== null && (
                                        <span className="ml-2 text-sm text-muted-foreground">
                                            ({companyAge} ans)
                                        </span>
                                    )}
                                </p>
                            </div>
                        )}
                        {vendeur.dernier_exercice !== null && (
                            <div>
                                <p className="text-sm text-muted-foreground">
                                    Dernier exercice connu
                                </p>
                                <p className="flex items-center gap-1.5 font-medium">
                                    {vendeur.dernier_exercice}
                                    {new Date().getFullYear() -
                                        vendeur.dernier_exercice >=
                                        2 && (
                                        <span className="inline-flex items-center gap-0.5 rounded border border-amber-200 bg-amber-50 px-1.5 py-0.5 text-[10px] font-medium text-amber-700">
                                            <FileWarning className="h-2.5 w-2.5" />
                                            Retard
                                        </span>
                                    )}
                                </p>
                            </div>
                        )}
                        {vendeur.code_naf && (
                            <div className="sm:col-span-2 lg:col-span-3">
                                <p className="text-sm text-muted-foreground">
                                    Code APE / Label
                                </p>
                                <p className="font-medium">
                                    {nafLabel(vendeur.code_naf)}
                                    <span className="ml-2 font-mono text-sm text-muted-foreground">
                                        ({vendeur.code_naf})
                                    </span>
                                </p>
                            </div>
                        )}
                    </div>
                </div>

                {/* ── Annonce de cession officielle (si détectée dans listings) ── */}
                {vendeur.listing_detected && (
                    <div className="rounded-lg border border-red-200 bg-red-50/50 p-6 shadow-sm">
                        <div className="mb-4 flex items-center justify-between">
                            <div className="flex items-center gap-2">
                                <ExternalLink className="h-5 w-5 text-red-600" />
                                <h3 className="text-xl font-semibold text-red-800">
                                    Annonce de cession officielle
                                </h3>
                            </div>
                            <span className="inline-flex items-center rounded-full border border-red-300 bg-red-100 px-2.5 py-0.5 text-xs font-semibold text-red-700">
                                {listingSourceLabel(
                                    vendeur.listing_detected.source,
                                )}
                            </span>
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            <div className="sm:col-span-2 lg:col-span-3">
                                <p className="text-sm text-muted-foreground">
                                    Titre de l'annonce
                                </p>
                                <p className="font-medium text-gray-800">
                                    {vendeur.listing_detected.titre || '—'}
                                </p>
                            </div>
                            {vendeur.listing_detected.date_publication && (
                                <div>
                                    <p className="text-sm text-muted-foreground">
                                        Date de publication
                                    </p>
                                    <p className="font-medium">
                                        {formatDate(
                                            vendeur.listing_detected
                                                .date_publication,
                                        )}
                                    </p>
                                </div>
                            )}
                            {vendeur.listing_detected.prix_demande != null && (
                                <div>
                                    <p className="text-sm text-muted-foreground">
                                        Prix demandé
                                    </p>
                                    <p className="font-semibold text-red-700">
                                        {formatRevenue(
                                            vendeur.listing_detected
                                                .prix_demande,
                                        )}
                                    </p>
                                </div>
                            )}
                            <div>
                                <p className="text-sm text-muted-foreground">
                                    Confiance SIREN
                                </p>
                                <p className="font-medium">
                                    {vendeur.listing_detected.siren_confidence}%
                                </p>
                            </div>
                        </div>
                        <div className="mt-4">
                            <a
                                href={vendeur.listing_detected.url}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="inline-flex items-center gap-1.5 rounded-md border border-red-300 bg-white px-4 py-2 text-sm font-medium text-red-700 transition-colors hover:bg-red-50"
                            >
                                <ExternalLink className="h-3.5 w-3.5" />
                                Voir l'annonce originale
                            </a>
                        </div>
                    </div>
                )}

                {/* ── Dissolution amiable (si détectée dans BODACC) ── */}
                {vendeur.dissolution_detail && (
                    <div className="rounded-lg border border-orange-200 bg-orange-50/50 p-6 shadow-sm">
                        <div className="mb-4 flex items-center gap-2">
                            <ShieldAlert className="h-5 w-5 text-orange-600" />
                            <h3 className="text-xl font-semibold text-orange-800">
                                Dissolution amiable déclarée
                            </h3>
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <p className="text-sm text-muted-foreground">
                                    Date de publication BODACC
                                </p>
                                <p className="font-medium">
                                    {formatDate(
                                        vendeur.dissolution_detail
                                            .date_publication,
                                    )}
                                </p>
                            </div>
                            {vendeur.dissolution_detail.descriptif && (
                                <div className="sm:col-span-1">
                                    <p className="text-sm text-muted-foreground">
                                        Motif déclaré
                                    </p>
                                    <p className="font-medium capitalize">
                                        {vendeur.dissolution_detail.descriptif}
                                    </p>
                                </div>
                            )}
                        </div>
                        <p className="mt-3 text-xs text-orange-700/70">
                            Source : BODACC (modifications générales) — signale
                            une dissolution sans procédure judiciaire.
                        </p>
                    </div>
                )}

                {/* ── Grille 2 colonnes : Dirigeant + Score M&A (si dispo) ── */}
                <div
                    className={`grid grid-cols-1 gap-6 ${hasOpportunity ? 'md:grid-cols-2' : ''}`}
                >
                    {/* Dirigeant & Capital */}
                    <div className="rounded-lg border bg-card p-6 shadow-sm">
                        <div className="mb-4 flex items-center gap-2">
                            <User className="h-5 w-5 text-primary" />
                            <h3 className="text-xl font-semibold">
                                Dirigeant & Capital
                            </h3>
                        </div>

                        {vendeur.nom_dirigeant ? (
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <p className="text-sm text-muted-foreground">
                                        Nom
                                    </p>
                                    <p className="font-medium">
                                        {vendeur.nom_dirigeant}
                                    </p>
                                </div>
                                {vendeur.fonction_dirigeant && (
                                    <div>
                                        <p className="text-sm text-muted-foreground">
                                            Fonction
                                        </p>
                                        <p className="font-medium">
                                            {vendeur.fonction_dirigeant}
                                        </p>
                                    </div>
                                )}
                                {age && (
                                    <div>
                                        <p className="text-sm text-muted-foreground">
                                            Âge
                                        </p>
                                        <p className="font-medium">
                                            {age.label}
                                            <span className="ml-2 font-mono text-xs text-muted-foreground">
                                                (né {age.raw})
                                            </span>
                                        </p>
                                    </div>
                                )}
                                {vendeur.capital_social != null && (
                                    <div>
                                        <p className="text-sm text-muted-foreground">
                                            Capital social
                                        </p>
                                        <p className="font-medium">
                                            {formatCapital(
                                                vendeur.capital_social,
                                            )}
                                        </p>
                                    </div>
                                )}
                            </div>
                        ) : (
                            <div className="flex flex-col gap-2">
                                <p className="text-sm text-muted-foreground">
                                    Données dirigeant non disponibles.
                                </p>
                                {!hasInpiData && (
                                    <p className="text-xs text-muted-foreground/70">
                                        Enrichissement INPI requis pour accéder
                                        au nom, à la fonction et à l'âge du
                                        dirigeant.
                                    </p>
                                )}
                                {vendeur.capital_social != null && (
                                    <div className="mt-2">
                                        <p className="text-sm text-muted-foreground">
                                            Capital social
                                        </p>
                                        <p className="font-medium">
                                            {formatCapital(
                                                vendeur.capital_social,
                                            )}
                                        </p>
                                    </div>
                                )}
                            </div>
                        )}
                    </div>

                    {/* Score M&A — compact, affiché uniquement si disponible */}
                    {hasOpportunity && (
                        <div className="rounded-lg border bg-card p-6 shadow-sm">
                            <div className="mb-4 flex items-center gap-2">
                                <Star className="h-5 w-5 text-primary" />
                                <h3 className="text-xl font-semibold">
                                    Score M&amp;A
                                </h3>
                            </div>
                            <div className="flex flex-col gap-4">
                                <div className="flex items-center justify-between">
                                    <span
                                        className={`inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm font-semibold ${getLevelBadgeClass(vendeur.opportunity_level!)}`}
                                    >
                                        <Star className="h-3.5 w-3.5" />
                                        {vendeur.opportunity_score}/100
                                    </span>
                                    {vendeur.valuation_median != null && (
                                        <div className="text-right">
                                            <p className="text-xs text-muted-foreground">
                                                Valorisation estimée
                                            </p>
                                            <p className="font-semibold">
                                                {formatValuation(
                                                    vendeur.valuation_median,
                                                )}
                                            </p>
                                        </div>
                                    )}
                                </div>
                                <p className="text-sm text-muted-foreground">
                                    Cette entreprise est également référencée
                                    dans le Module Reprise avec un score de
                                    reprise calculé.
                                </p>
                                <a
                                    href={`/entreprise/${vendeur.siren}`}
                                    className="inline-flex items-center justify-center gap-1.5 rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90"
                                >
                                    Voir la fiche complète
                                    <ArrowRight className="h-3.5 w-3.5" />
                                </a>
                            </div>
                        </div>
                    )}
                </div>

                {/* ── Données financières (si disponibles) ── */}
                {vendeur.financial_history.length > 0 && (
                    <div className="rounded-lg border bg-card p-6 shadow-sm">
                        <div className="mb-4 flex items-center justify-between">
                            <div className="flex items-center gap-2">
                                <Activity className="h-5 w-5 text-primary" />
                                <h3 className="text-xl font-semibold">
                                    Données financières
                                </h3>
                            </div>
                            <span className="text-xs text-muted-foreground">
                                Source :{' '}
                                {sourceLabel(
                                    vendeur.financial_history[0].source,
                                )}
                            </span>
                        </div>

                        {/* Dernière année — highlight */}
                        {(() => {
                            const latest = vendeur.financial_history[0];
                            const prev = vendeur.financial_history[1] ?? null;
                            const revenueEvol =
                                prev?.revenue != null &&
                                latest.revenue != null &&
                                prev.revenue !== 0
                                    ? ((latest.revenue - prev.revenue) /
                                          Math.abs(prev.revenue)) *
                                      100
                                    : null;
                            const profitEvol =
                                prev?.profit != null &&
                                latest.profit != null &&
                                prev.profit !== 0
                                    ? ((latest.profit - prev.profit) /
                                          Math.abs(prev.profit)) *
                                      100
                                    : null;
                            return (
                                <div className="mb-4 grid gap-4 sm:grid-cols-2">
                                    <div className="rounded-md bg-muted/40 p-4">
                                        <p className="text-sm text-muted-foreground">
                                            Chiffre d'affaires{' '}
                                            {latest.fiscal_year}
                                        </p>
                                        <p className="mt-1 text-2xl font-bold">
                                            {formatRevenue(latest.revenue)}
                                        </p>
                                        {revenueEvol !== null && (
                                            <p
                                                className={`mt-1 flex items-center gap-1 text-xs font-medium ${revenueEvol >= 0 ? 'text-emerald-600' : 'text-red-600'}`}
                                            >
                                                {revenueEvol >= 0 ? (
                                                    <TrendingUp className="h-3 w-3" />
                                                ) : (
                                                    <TrendingDown className="h-3 w-3" />
                                                )}
                                                {revenueEvol >= 0 ? '+' : ''}
                                                {revenueEvol.toFixed(1)} % vs{' '}
                                                {prev!.fiscal_year}
                                            </p>
                                        )}
                                    </div>
                                    {latest.profit !== null && (
                                        <div className="rounded-md bg-muted/40 p-4">
                                            <p className="text-sm text-muted-foreground">
                                                Résultat net{' '}
                                                {latest.fiscal_year}
                                            </p>
                                            <p
                                                className={`mt-1 text-2xl font-bold ${latest.profit < 0 ? 'text-red-600' : 'text-emerald-700'}`}
                                            >
                                                {formatRevenue(latest.profit)}
                                            </p>
                                            {profitEvol !== null && (
                                                <p
                                                    className={`mt-1 flex items-center gap-1 text-xs font-medium ${profitEvol >= 0 ? 'text-emerald-600' : 'text-red-600'}`}
                                                >
                                                    {profitEvol >= 0 ? (
                                                        <TrendingUp className="h-3 w-3" />
                                                    ) : (
                                                        <TrendingDown className="h-3 w-3" />
                                                    )}
                                                    {profitEvol >= 0 ? '+' : ''}
                                                    {profitEvol.toFixed(1)} % vs{' '}
                                                    {prev!.fiscal_year}
                                                </p>
                                            )}
                                        </div>
                                    )}
                                </div>
                            );
                        })()}

                        {/* Historique compact des années précédentes */}
                        {vendeur.financial_history.length > 1 && (
                            <div className="border-t pt-4">
                                <p className="mb-2 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                    Historique
                                </p>
                                <div className="space-y-2">
                                    {vendeur.financial_history
                                        .slice(1)
                                        .map((year) => (
                                            <div
                                                key={year.fiscal_year}
                                                className="flex items-center justify-between text-sm"
                                            >
                                                <span className="font-mono text-muted-foreground">
                                                    {year.fiscal_year}
                                                </span>
                                                <span className="font-medium">
                                                    {formatRevenue(
                                                        year.revenue,
                                                    )}
                                                </span>
                                                {year.profit !== null && (
                                                    <span
                                                        className={`text-xs ${year.profit < 0 ? 'text-red-500' : 'text-emerald-600'}`}
                                                    >
                                                        résultat :{' '}
                                                        {formatRevenue(
                                                            year.profit,
                                                        )}
                                                    </span>
                                                )}
                                            </div>
                                        ))}
                                </div>
                            </div>
                        )}
                    </div>
                )}

                {/* ── Couverture presse M&A (si SIREN mentionné dans ma_news) ── */}
                {vendeur.ma_news_mentions.length > 0 && (
                    <div className="rounded-lg border border-violet-200 bg-violet-50/40 p-6 shadow-sm">
                        <div className="mb-4 flex items-center justify-between">
                            <div className="flex items-center gap-2">
                                <Newspaper className="h-5 w-5 text-violet-600" />
                                <h3 className="text-xl font-semibold text-violet-900">
                                    Couverture presse M&amp;A
                                </h3>
                                <span className="ml-1 rounded-full bg-violet-200 px-2 py-0.5 text-xs font-semibold text-violet-800">
                                    {vendeur.ma_news_mentions.length}
                                </span>
                            </div>
                        </div>

                        <div className="space-y-3">
                            {vendeur.ma_news_mentions.map((article) => (
                                <div
                                    key={article.id}
                                    className="rounded-md border border-violet-100 bg-white/70 p-4"
                                >
                                    <div className="mb-1.5 flex flex-wrap items-center gap-1.5">
                                        {/* Badge source */}
                                        <span className="rounded-full bg-violet-100 px-2 py-0.5 text-xs font-medium text-violet-700">
                                            {SOURCE_LABELS[article.source] ??
                                                article.source}
                                        </span>
                                        {/* Type opération */}
                                        {article.type_operation && (
                                            <span className="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-600">
                                                {TYPE_OPERATION_LABELS[
                                                    article.type_operation
                                                ] ?? article.type_operation}
                                            </span>
                                        )}
                                        {/* PME badge */}
                                        {article.is_pme === true && (
                                            <span className="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-700">
                                                PME/ETI
                                            </span>
                                        )}
                                        {/* Montant */}
                                        {article.montant_euros != null && (
                                            <span className="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800">
                                                {formatMontant(
                                                    article.montant_euros,
                                                )}
                                            </span>
                                        )}
                                        {/* Date à droite */}
                                        <span className="ml-auto text-xs text-muted-foreground">
                                            {formatDate(
                                                article.date_publication,
                                            )}
                                        </span>
                                    </div>

                                    {/* Titre cliquable */}
                                    <a
                                        href={article.url}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="line-clamp-2 text-sm font-medium text-violet-900 hover:underline"
                                    >
                                        {article.titre}
                                    </a>

                                    {/* Acheteur + Secteur */}
                                    <div className="mt-1.5 flex flex-wrap gap-3 text-xs text-muted-foreground">
                                        {article.acheteur && (
                                            <span>
                                                Acheteur :{' '}
                                                <span className="font-medium text-gray-700">
                                                    {article.acheteur}
                                                </span>
                                            </span>
                                        )}
                                        {article.secteur && (
                                            <span>
                                                Secteur :{' '}
                                                <span className="font-medium text-gray-700">
                                                    {article.secteur}
                                                </span>
                                            </span>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>

                        {/* Footer — lien vers la veille complète */}
                        <div className="mt-4 border-t border-violet-200 pt-3">
                            <a
                                href={`/module-vendeur/presse-ma?search=${encodeURIComponent(vendeur.raison_sociale ?? vendeur.siren)}`}
                                className="inline-flex items-center gap-1 text-sm font-medium text-violet-700 hover:text-violet-900 hover:underline"
                            >
                                Voir toute la veille M&amp;A
                                <ArrowRight className="h-3.5 w-3.5" />
                            </a>
                        </div>
                    </div>
                )}

                {/* ── Score de probabilité de cession (full width, toujours affiché) ── */}
                <VendeurScoreCard vendeurScore={vendeurScoreData} />

                {/* ── Signaux BODACC (full width) ── */}
                <SignauxSection
                    signaux={vendeur.signaux}
                    siren={vendeur.siren}
                />

                {/* ── Vérification manuelle (si aucune annonce officielle détectée) ── */}
                {!vendeur.listing_detected && (
                    <div className="rounded-lg border bg-muted/30 p-5">
                        <p className="mb-3 text-sm font-medium text-muted-foreground">
                            Aucune annonce de cession détectée automatiquement —
                            vérifier manuellement :
                        </p>
                        <div className="flex flex-wrap gap-2">
                            {vendeur.raison_sociale && (
                                <a
                                    href={`https://www.annonces-legales.fr/recherche/?q=${encodeURIComponent(vendeur.raison_sociale)}`}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="inline-flex items-center gap-1.5 rounded-md border bg-white px-3 py-1.5 text-xs font-medium text-gray-700 transition-colors hover:bg-gray-50"
                                >
                                    <ExternalLink className="h-3 w-3" />
                                    annonces-legales.fr
                                </a>
                            )}
                            {vendeur.raison_sociale && (
                                <a
                                    href={`https://www.lelegaliste.fr/annonces-publiees/cession-de-fonds-de-commerce?q=${encodeURIComponent(vendeur.raison_sociale)}`}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="inline-flex items-center gap-1.5 rounded-md border bg-white px-3 py-1.5 text-xs font-medium text-gray-700 transition-colors hover:bg-gray-50"
                                >
                                    <ExternalLink className="h-3 w-3" />
                                    lelegaliste.fr
                                </a>
                            )}
                            <a
                                href={`https://www.bodacc.fr/annonces/all/?q=${vendeur.siren}`}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="inline-flex items-center gap-1.5 rounded-md border bg-white px-3 py-1.5 text-xs font-medium text-gray-700 transition-colors hover:bg-gray-50"
                            >
                                <ExternalLink className="h-3 w-3" />
                                BODACC ({vendeur.siren})
                            </a>
                            <a
                                href={`https://www.transentreprise.com/recherche?q=${encodeURIComponent(vendeur.raison_sociale ?? vendeur.siren)}`}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="inline-flex items-center gap-1.5 rounded-md border bg-white px-3 py-1.5 text-xs font-medium text-gray-700 transition-colors hover:bg-gray-50"
                            >
                                <ExternalLink className="h-3 w-3" />
                                Transentreprise
                            </a>
                        </div>
                    </div>
                )}
            </div>
        </AppSidebarLayout>
    );
}
