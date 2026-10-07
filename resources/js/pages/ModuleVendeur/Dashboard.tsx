import VendeurSearchWidget from '@/components/module-vendeur/VendeurSearchWidget';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { getAgeZone, getLevelBadgeClass } from '@/lib/utils';
import { nafLabel } from '@/utils/nafUtils';
import { router } from '@inertiajs/react';
import {
    Activity,
    AlertCircle,
    ArrowRight,
    Briefcase,
    FileText,
    Newspaper,
    ShoppingBag,
    Star,
    TrendingUp,
    Users,
    Zap,
} from 'lucide-react';
import { route } from 'ziggy-js';

// Types

interface VendeurStats {
    total_vendeurs: number;
    avec_changement_direction: number;
    avec_modification_capital: number;
    avec_changement_siege: number;
    nb_acquereurs: number;
    pct_direction: number;
    pct_capital: number;
    pct_siege: number;
    nb_scores: number;
    nb_tres_probable: number;
    // Signaux de cession explicites
    nb_annonces_actives: number;
    nb_en_vente: number;
    nb_presse_ma: number;
}

interface VendeurRow {
    siren: string;
    raison_sociale: string | null;
    code_naf: string | null;
    date_naissance_dirigeant: string | null;
    nom_dirigeant: string | null;
    code_postal: string | null;
    nb_signaux: number;
    dernier_signal: string | null;
    opportunity_score: number | null;
    opportunity_level: string | null;
    company_id: number | null;
    vendeur_score: number | null;
    vendeur_level: string | null;
}

interface PageProps {
    stats: VendeurStats;
    top_vendeurs: VendeurRow[];
}

// Helpers

function calcAge(dateStr: string | null): number | null {
    if (!dateStr) return null;
    try {
        const parts = dateStr.substring(0, 7).split('-');
        if (parts.length < 2) return null;
        const birth = new Date(parseInt(parts[0]), parseInt(parts[1]) - 1, 1);
        const now = new Date();
        const age =
            now.getFullYear() -
            birth.getFullYear() -
            (now <
            new Date(now.getFullYear(), birth.getMonth(), birth.getDate())
                ? 1
                : 0);
        return age < 18 || age > 110 ? null : age;
    } catch {
        return null;
    }
}

function fmt(n: number): string {
    return n.toLocaleString('fr-FR');
}

// Page

export default function Dashboard({ stats, top_vendeurs }: PageProps) {
    return (
        <AppSidebarLayout>
            <div className="space-y-6">
                {/* ── En-tête ── */}
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="mb-1 text-3xl font-bold">
                            Module Vendeur
                        </h1>
                        <p className="text-muted-foreground">
                            Identification proactive de vendeurs potentiels —
                            signaux pré-cession sur 24 mois
                        </p>
                    </div>
                </div>

                {/* ── Moteur de recherche ── */}
                <VendeurSearchWidget />

                {/* ── KPIs Signaux BODACC ── */}
                <div>
                    <h2 className="mb-3 text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                        Vue d'ensemble — Signaux BODACC
                    </h2>
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                        <div className="rounded-lg border bg-card p-5 shadow-sm">
                            <div className="mb-3 flex items-center gap-3">
                                <div className="rounded-full bg-blue-500/10 p-2.5">
                                    <Users className="h-5 w-5 text-blue-500" />
                                </div>
                                <p className="text-sm font-medium text-muted-foreground">
                                    Vendeurs potentiels
                                </p>
                            </div>
                            <p className="text-3xl font-bold text-blue-600 tabular-nums">
                                {fmt(stats.total_vendeurs)}
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                modifications sans cession (24 mois)
                            </p>
                        </div>

                        <div className="rounded-lg border bg-card p-5 shadow-sm">
                            <div className="mb-3 flex items-center gap-3">
                                <div className="rounded-full bg-orange-500/10 p-2.5">
                                    <Activity className="h-5 w-5 text-orange-500" />
                                </div>
                                <p className="text-sm font-medium text-muted-foreground">
                                    Chgt. direction
                                </p>
                            </div>
                            <p className="text-3xl font-bold text-orange-600 tabular-nums">
                                {stats.pct_direction}%
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {fmt(stats.avec_changement_direction)}{' '}
                                entreprises
                            </p>
                        </div>

                        <div className="rounded-lg border bg-card p-5 shadow-sm">
                            <div className="mb-3 flex items-center gap-3">
                                <div className="rounded-full bg-yellow-500/10 p-2.5">
                                    <TrendingUp className="h-5 w-5 text-yellow-500" />
                                </div>
                                <p className="text-sm font-medium text-muted-foreground">
                                    Modif. capital
                                </p>
                            </div>
                            <p className="text-3xl font-bold text-yellow-600 tabular-nums">
                                {stats.pct_capital}%
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {fmt(stats.avec_modification_capital)}{' '}
                                entreprises
                            </p>
                        </div>

                        <div className="rounded-lg border bg-card p-5 shadow-sm">
                            <div className="mb-3 flex items-center gap-3">
                                <div className="rounded-full bg-green-500/10 p-2.5">
                                    <Briefcase className="h-5 w-5 text-green-500" />
                                </div>
                                <p className="text-sm font-medium text-muted-foreground">
                                    Acheteurs identifiés
                                </p>
                            </div>
                            <p className="text-3xl font-bold text-green-600 tabular-nums">
                                {fmt(stats.nb_acquereurs)}
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                acquéreurs actifs (2024–2025)
                            </p>
                        </div>

                        <div className="rounded-lg border bg-card p-5 shadow-sm">
                            <div className="mb-3 flex items-center gap-3">
                                <div className="rounded-full bg-emerald-500/10 p-2.5">
                                    <Zap className="h-5 w-5 text-emerald-500" />
                                </div>
                                <p className="text-sm font-medium text-muted-foreground">
                                    Très probables
                                </p>
                            </div>
                            <p className="text-3xl font-bold text-emerald-600 tabular-nums">
                                {fmt(stats.nb_tres_probable)}
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {stats.nb_scores > 0
                                    ? `sur ${fmt(stats.nb_scores)} scorés`
                                    : 'calcul en cours…'}
                            </p>
                        </div>
                    </div>
                </div>

                {/* ── KPIs Signaux Explicites ── */}
                <div>
                    <h2 className="mb-3 text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                        Signaux de cession explicites
                    </h2>
                    <div className="grid gap-4 sm:grid-cols-3">
                        {/* Annonces de cession */}
                        <button
                            className="group rounded-lg border bg-card p-5 text-left shadow-sm transition-colors hover:bg-muted/30"
                            onClick={() =>
                                router.visit(route('module-vendeur.annonces'))
                            }
                        >
                            <div className="mb-3 flex items-center gap-3">
                                <div className="rounded-full bg-red-500/10 p-2.5">
                                    <FileText className="h-5 w-5 text-red-500" />
                                </div>
                                <p className="text-sm font-medium text-muted-foreground">
                                    Annonces de cession
                                </p>
                                <ArrowRight className="ml-auto h-3.5 w-3.5 text-muted-foreground opacity-0 transition-opacity group-hover:opacity-100" />
                            </div>
                            <p className="text-3xl font-bold text-red-600 tabular-nums">
                                {fmt(stats.nb_annonces_actives)}
                            </p>
                            <div className="mt-1 flex flex-wrap items-center gap-2">
                                <p className="text-xs text-muted-foreground">
                                    annonces actives (JAL, Greffe,
                                    Transentreprise)
                                </p>
                            </div>
                            {stats.nb_en_vente > 0 && (
                                <p className="mt-1.5 inline-block rounded bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700">
                                    {fmt(stats.nb_en_vente)} avec SIREN
                                    identifié
                                </p>
                            )}
                        </button>

                        {/* En vente officiellement */}
                        <button
                            className="group rounded-lg border bg-card p-5 text-left shadow-sm transition-colors hover:bg-muted/30"
                            onClick={() =>
                                router.visit(route('module-vendeur.vendeurs'), {
                                    data: { has_listing: '1' },
                                })
                            }
                        >
                            <div className="mb-3 flex items-center gap-3">
                                <div className="rounded-full bg-purple-500/10 p-2.5">
                                    <ShoppingBag className="h-5 w-5 text-purple-500" />
                                </div>
                                <p className="text-sm font-medium text-muted-foreground">
                                    En vente officiellement
                                </p>
                                <ArrowRight className="ml-auto h-3.5 w-3.5 text-muted-foreground opacity-0 transition-opacity group-hover:opacity-100" />
                            </div>
                            <p className="text-3xl font-bold text-purple-600 tabular-nums">
                                {fmt(stats.nb_en_vente)}
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                vendeurs avec annonce JAL ou Greffe résolue
                            </p>
                            <p className="mt-1.5 text-xs text-muted-foreground">
                                Signal le plus fort — confirmation légale de
                                mise en vente
                            </p>
                        </button>

                        {/* Presse M&A */}
                        <button
                            className="group rounded-lg border bg-card p-5 text-left shadow-sm transition-colors hover:bg-muted/30"
                            onClick={() =>
                                router.visit(route('module-vendeur.presse-ma'))
                            }
                        >
                            <div className="mb-3 flex items-center gap-3">
                                <div className="rounded-full bg-violet-500/10 p-2.5">
                                    <Newspaper className="h-5 w-5 text-violet-500" />
                                </div>
                                <p className="text-sm font-medium text-muted-foreground">
                                    Articles presse M&A
                                </p>
                                <ArrowRight className="ml-auto h-3.5 w-3.5 text-muted-foreground opacity-0 transition-opacity group-hover:opacity-100" />
                            </div>
                            <p className="text-3xl font-bold text-violet-600 tabular-nums">
                                {fmt(stats.nb_presse_ma)}
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                articles pertinents (La Tribune, Google News,
                                Maddyness)
                            </p>
                        </button>
                    </div>
                </div>

                {/* ── Signaux détaillés ── */}
                <div>
                    <h2 className="mb-3 text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                        Répartition des signaux BODACC
                    </h2>
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        {[
                            {
                                label: 'Changement direction',
                                pct: stats.pct_direction,
                                count: stats.avec_changement_direction,
                                color: '#3b82f6',
                                bg: 'bg-blue-500',
                            },
                            {
                                label: 'Modification capital',
                                pct: stats.pct_capital,
                                count: stats.avec_modification_capital,
                                color: '#eab308',
                                bg: 'bg-yellow-500',
                            },
                            {
                                label: 'Changement de siège',
                                pct: stats.pct_siege,
                                count: stats.avec_changement_siege,
                                color: '#f97316',
                                bg: 'bg-orange-500',
                            },
                        ].map((s) => (
                            <div
                                key={s.label}
                                className="rounded-lg border bg-card p-5 shadow-sm"
                            >
                                <div className="mb-2 flex items-end justify-between">
                                    <span className="text-sm text-muted-foreground">
                                        {s.label}
                                    </span>
                                    <span
                                        className="text-2xl font-bold tabular-nums"
                                        style={{ color: s.color }}
                                    >
                                        {s.pct}%
                                    </span>
                                </div>
                                <div className="h-1.5 w-full overflow-hidden rounded-full bg-muted">
                                    <div
                                        className={`h-full rounded-full ${s.bg}`}
                                        style={{ width: `${s.pct}%` }}
                                    />
                                </div>
                                <p className="mt-2 text-xs text-muted-foreground tabular-nums">
                                    {fmt(s.count)} / {fmt(stats.total_vendeurs)}{' '}
                                    entreprises
                                </p>
                            </div>
                        ))}
                    </div>
                </div>

                {/* ── Top vendeurs ── */}
                <Card>
                    <CardHeader>
                        <div className="flex items-center justify-between">
                            <div>
                                <CardTitle className="flex items-center gap-2">
                                    <Star className="h-5 w-5 text-primary" />
                                    Top 10 Vendeurs Potentiels
                                </CardTitle>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Entreprises avec le plus de signaux
                                    pré-cession sur 24 mois
                                </p>
                            </div>
                            <button
                                onClick={() =>
                                    router.visit(
                                        route('module-vendeur.vendeurs'),
                                    )
                                }
                                className="flex items-center gap-1 text-sm text-primary hover:underline"
                            >
                                Voir tous
                                <ArrowRight className="h-4 w-4" />
                            </button>
                        </div>
                    </CardHeader>
                    <CardContent>
                        {top_vendeurs.length === 0 ? (
                            <div className="py-8 text-center text-muted-foreground">
                                <AlertCircle className="mx-auto mb-2 h-12 w-12 opacity-50" />
                                <p>Aucun vendeur potentiel trouvé</p>
                            </div>
                        ) : (
                            <div className="space-y-2">
                                {top_vendeurs.map((row, idx) => {
                                    const age = calcAge(
                                        row.date_naissance_dirigeant,
                                    );
                                    return (
                                        <div
                                            key={row.siren}
                                            className="flex cursor-pointer items-center justify-between rounded-lg border bg-card p-3 transition-colors hover:bg-muted/50"
                                            onClick={() =>
                                                router.visit(
                                                    route(
                                                        'module-vendeur.vendeur-detail',
                                                        { siren: row.siren },
                                                    ),
                                                )
                                            }
                                            role="link"
                                            tabIndex={0}
                                            onKeyDown={(e) => {
                                                if (
                                                    e.key === 'Enter' ||
                                                    e.key === ' '
                                                ) {
                                                    e.preventDefault();
                                                    router.visit(
                                                        route(
                                                            'module-vendeur.vendeur-detail',
                                                            {
                                                                siren: row.siren,
                                                            },
                                                        ),
                                                    );
                                                }
                                            }}
                                        >
                                            {/* Gauche : rang + nom + infos */}
                                            <div className="flex min-w-0 flex-1 items-center gap-3">
                                                <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-primary/10 text-sm font-bold text-primary">
                                                    {idx + 1}
                                                </div>
                                                <div className="min-w-0 flex-1">
                                                    <div className="truncate font-semibold">
                                                        {row.raison_sociale ??
                                                            row.siren}
                                                    </div>
                                                    <div className="mt-0.5 flex flex-wrap items-center gap-2">
                                                        <span className="font-mono text-xs text-muted-foreground">
                                                            {row.siren}
                                                        </span>
                                                        {row.code_naf && (
                                                            <span className="text-xs text-muted-foreground">
                                                                ·{' '}
                                                                {nafLabel(
                                                                    row.code_naf,
                                                                )}
                                                            </span>
                                                        )}
                                                        {row.code_postal && (
                                                            <span className="text-xs text-muted-foreground">
                                                                · Dép.{' '}
                                                                {
                                                                    row.code_postal
                                                                }
                                                            </span>
                                                        )}
                                                    </div>
                                                </div>
                                            </div>

                                            {/* Droite : âge + score ou signaux */}
                                            <div className="flex shrink-0 items-center gap-2">
                                                {age !== null && (
                                                    <span
                                                        title={
                                                            getAgeZone(age)
                                                                ?.label ||
                                                            undefined
                                                        }
                                                        className={`rounded-full border px-2 py-0.5 text-xs tabular-nums ${getAgeZone(age)?.className}`}
                                                    >
                                                        {age} ans
                                                    </span>
                                                )}
                                                {row.vendeur_score !== null &&
                                                row.vendeur_level ? (
                                                    <div
                                                        className={`rounded-full border px-2.5 py-0.5 text-xs font-medium ${
                                                            row.vendeur_level ===
                                                            'tres_probable'
                                                                ? 'border-green-300 bg-green-100 text-green-700'
                                                                : row.vendeur_level ===
                                                                    'probable'
                                                                  ? 'border-blue-200 bg-blue-100 text-blue-700'
                                                                  : row.vendeur_level ===
                                                                      'possible'
                                                                    ? 'border-yellow-200 bg-yellow-100 text-yellow-700'
                                                                    : 'border-gray-200 bg-gray-100 text-gray-600'
                                                        }`}
                                                    >
                                                        {row.vendeur_score}/100
                                                    </div>
                                                ) : row.opportunity_score !==
                                                  null ? (
                                                    <div
                                                        className={`rounded-full border px-3 py-1 text-xs font-medium ${row.opportunity_level ? getLevelBadgeClass(row.opportunity_level) : 'border-gray-200 bg-gray-100 text-gray-600'}`}
                                                    >
                                                        {row.opportunity_level ??
                                                            'N/A'}
                                                    </div>
                                                ) : null}
                                                <div className="min-w-[2.5rem] text-right">
                                                    <div
                                                        className={`text-2xl font-bold tabular-nums ${row.nb_signaux >= 3 ? 'text-orange-600' : ''}`}
                                                    >
                                                        {row.nb_signaux}
                                                    </div>
                                                    <div className="text-xs text-muted-foreground">
                                                        signal
                                                        {row.nb_signaux > 1
                                                            ? 'x'
                                                            : ''}
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        )}
                    </CardContent>
                </Card>

                {/* ── Liens rapides ── */}
                <div>
                    <h2 className="mb-3 text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                        Accès rapide
                    </h2>
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <button
                            className="rounded-lg border bg-card p-5 text-left shadow-sm transition-colors hover:bg-muted/30"
                            onClick={() =>
                                router.visit(route('module-vendeur.vendeurs'))
                            }
                        >
                            <div className="mb-2 flex items-center gap-3">
                                <div className="rounded-full bg-blue-500/10 p-2">
                                    <Users className="h-4 w-4 text-blue-500" />
                                </div>
                                <span className="font-medium">
                                    Vendeurs potentiels
                                </span>
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Filtrez par secteur, département, âge du
                                dirigeant
                            </p>
                        </button>
                        <button
                            className="rounded-lg border bg-card p-5 text-left shadow-sm transition-colors hover:bg-muted/30"
                            onClick={() =>
                                router.visit(route('module-vendeur.acquereurs'))
                            }
                        >
                            <div className="mb-2 flex items-center gap-3">
                                <div className="rounded-full bg-green-500/10 p-2">
                                    <Briefcase className="h-4 w-4 text-green-500" />
                                </div>
                                <span className="font-medium">
                                    Acheteurs actifs
                                </span>
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Entreprises et personnes ayant acquis plusieurs
                                fonds
                            </p>
                        </button>
                        <button
                            className="rounded-lg border bg-card p-5 text-left shadow-sm transition-colors hover:bg-muted/30"
                            onClick={() =>
                                router.visit(route('module-vendeur.annonces'))
                            }
                        >
                            <div className="mb-2 flex items-center gap-3">
                                <div className="rounded-full bg-red-500/10 p-2">
                                    <FileText className="h-4 w-4 text-red-500" />
                                </div>
                                <span className="font-medium">
                                    Annonces de cession
                                </span>
                            </div>
                            <p className="text-xs text-muted-foreground">
                                JAL, Greffes, BODACC plans de cession
                            </p>
                        </button>
                        <button
                            className="rounded-lg border bg-card p-5 text-left shadow-sm transition-colors hover:bg-muted/30"
                            onClick={() =>
                                router.visit(route('module-vendeur.presse-ma'))
                            }
                        >
                            <div className="mb-2 flex items-center gap-3">
                                <div className="rounded-full bg-violet-500/10 p-2">
                                    <Newspaper className="h-4 w-4 text-violet-500" />
                                </div>
                                <span className="font-medium">
                                    Veille Presse
                                </span>
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Veille grandes opérations — La Tribune, Google
                                News
                            </p>
                        </button>
                    </div>
                </div>
            </div>
        </AppSidebarLayout>
    );
}
