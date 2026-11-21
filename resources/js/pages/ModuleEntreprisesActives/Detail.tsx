import { Badge } from '@/components/ui/badge';
import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { cleanText, formatDateShort } from '@/lib/utils';
import type { EntrepriseActiveDetail, EntrepriseActivePresence } from '@/types';
import { NAF_DIVISIONS, familleLabel, nafDivision } from '@/utils/nafUtils';
import { Link } from '@inertiajs/react';
import {
    ArrowLeft,
    Building2,
    Calendar,
    ExternalLink,
    Fingerprint,
    Landmark,
    MapPin,
    Scale,
    Users,
} from 'lucide-react';
import { route } from 'ziggy-js';

interface PageProps {
    entreprise: EntrepriseActiveDetail;
    presence: EntrepriseActivePresence;
    /** URL de retour vers la liste, filtres/tri/page compris — reconstruite côté serveur. */
    back_url: string;
}

/** Une paire libellé / valeur. Rend `—` plutôt que rien : l'absence est une information. */
function Field({
    label,
    value,
    mono = false,
    hint,
}: {
    label: string;
    value: string | null | undefined;
    mono?: boolean;
    hint?: string;
}) {
    return (
        <div>
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd
                className={`mt-0.5 font-medium ${mono ? 'font-mono text-sm' : ''}`}
            >
                {value || <span className="text-muted-foreground">—</span>}
            </dd>
            {hint && (
                <p className="mt-0.5 text-xs text-muted-foreground">{hint}</p>
            )}
        </div>
    );
}

function Section({
    icon: Icon,
    title,
    children,
}: {
    icon: React.ComponentType<{ className?: string }>;
    title: string;
    children: React.ReactNode;
}) {
    return (
        <section className="rounded-lg border bg-card p-5">
            <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold">
                <Icon className="h-4 w-4 text-muted-foreground" />
                {title}
            </h2>
            <dl className="grid gap-4 sm:grid-cols-2">{children}</dl>
        </section>
    );
}

/** Ancienneté en années révolues — dérivée, jamais stockée. */
function anciennete(dateCreation: string | null): string | null {
    if (!dateCreation) return null;
    const t = Date.parse(dateCreation);
    if (Number.isNaN(t)) return null;

    const years = Math.floor((Date.now() - t) / (365.25 * 24 * 3600 * 1000));
    if (years < 0) return null;
    if (years < 1) return "moins d'un an";
    return `${years} an${years > 1 ? 's' : ''}`;
}

export default function EntrepriseActiveDetailPage({
    entreprise: e,
    presence,
    back_url,
}: PageProps) {
    const nom = cleanText(e.raison_sociale) ?? e.siren;
    const sousTitre = cleanText(e.enseigne) ?? cleanText(e.sigle);

    // ⚠️ SIRENE ne publie PAS le libellé du code NAF. `NAF_DIVISIONS` ne connaît que la
    // DIVISION (2 premiers chiffres) : on l'affiche comme telle plutôt que de laisser croire
    // à un libellé exact de sous-classe.
    const divisionLabel = e.code_naf
        ? NAF_DIVISIONS[nafDivision(e.code_naf)]
        : null;

    const adresseComplete = [
        cleanText(e.adresse),
        [e.code_postal, cleanText(e.ville)].filter(Boolean).join(' '),
    ]
        .filter(Boolean)
        .join(', ');

    const age = anciennete(e.date_creation);

    return (
        <AppSidebarLayout>
            <div className="space-y-6 p-6">
                {/* ── En-tête ─────────────────────────────────────────────── */}
                <div>
                    <Link
                        href={back_url}
                        className="inline-flex items-center gap-1.5 text-sm text-muted-foreground transition-colors hover:text-foreground"
                    >
                        <ArrowLeft className="h-4 w-4" />
                        Retour à la liste
                    </Link>

                    <div className="mt-3 flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h1 className="text-2xl font-semibold">{nom}</h1>
                            {sousTitre && (
                                <p className="mt-0.5 text-sm text-muted-foreground">
                                    {sousTitre}
                                </p>
                            )}
                            <div className="mt-2 flex flex-wrap gap-1.5">
                                {e.economie_sociale && (
                                    <Badge variant="outline">
                                        Économie sociale et solidaire
                                    </Badge>
                                )}
                                {e.societe_mission && (
                                    <Badge variant="outline">
                                        Société à mission
                                    </Badge>
                                )}
                            </div>
                        </div>
                        <p className="font-mono text-sm text-muted-foreground">
                            {e.siren}
                        </p>
                    </div>
                </div>

                {/* ── Passerelle vers les modules qui qualifient ───────────── */}
                {/* ⚠️ Affichée UNIQUEMENT sur présence avérée en base : `/entreprise/{siren}`
                    synchronise via l'API SIRENE tout SIREN absent de `companies`, un lien posé
                    « au cas où » sur 4,3 M de lignes créerait des lignes et saturerait le quota
                    INSEE. ⚠️ Mention et lien seuls — aucun score, aucun niveau, aucune couleur
                    de santé : ce module ne qualifie pas, il renvoie vers ceux qui le font. */}
                {presence.is_known && (
                    <div className="rounded-lg border bg-muted/30 p-4">
                        <p className="text-sm font-medium">
                            Cette entreprise est déjà suivie sur la plateforme
                        </p>
                        <div className="mt-2 flex flex-wrap gap-x-4 gap-y-1.5 text-sm">
                            {presence.is_target && (
                                <a
                                    href={route('entreprise.show', {
                                        siren: e.siren,
                                    })}
                                    className="inline-flex items-center gap-1 text-primary underline-offset-4 hover:underline"
                                >
                                    Voir sa fiche Reprise
                                    <ArrowLeft className="h-3.5 w-3.5 rotate-180" />
                                </a>
                            )}
                            {presence.is_vendeur && (
                                <a
                                    href={route(
                                        'module-vendeur.vendeur-detail',
                                        { siren: e.siren },
                                    )}
                                    className="inline-flex items-center gap-1 text-primary underline-offset-4 hover:underline"
                                >
                                    Voir sa fiche Vendeur potentiel
                                    <ArrowLeft className="h-3.5 w-3.5 rotate-180" />
                                </a>
                            )}
                            {presence.has_active_listing && (
                                <span className="text-muted-foreground">
                                    Une annonce de cession active la mentionne
                                </span>
                            )}
                            {/* ⚠️ Repli conditionné à `in_companies`, PAS à `is_known` : un SIREN
                                connu par la seule annonce de cession n'a pas de ligne `companies`,
                                et ce lien la ferait créer par synchronisation SIRENE. */}
                            {presence.in_companies &&
                                !presence.is_target &&
                                !presence.is_vendeur && (
                                    <a
                                        href={route('entreprise.show', {
                                            siren: e.siren,
                                        })}
                                        className="inline-flex items-center gap-1 text-primary underline-offset-4 hover:underline"
                                    >
                                        Voir sa fiche entreprise
                                        <ArrowLeft className="h-3.5 w-3.5 rotate-180" />
                                    </a>
                                )}
                        </div>
                    </div>
                )}

                <div className="grid gap-4 lg:grid-cols-2">
                    <Section icon={Fingerprint} title="Identité">
                        <Field label="SIREN" value={e.siren} mono />
                        <Field
                            label="SIRET du siège"
                            value={e.siret}
                            mono
                            hint={
                                e.nic_siege
                                    ? `NIC du siège : ${e.nic_siege}`
                                    : undefined
                            }
                        />
                        <Field
                            label="Raison sociale"
                            value={cleanText(e.raison_sociale)}
                        />
                        <Field label="Sigle" value={cleanText(e.sigle)} />
                        <Field label="Enseigne" value={cleanText(e.enseigne)} />
                    </Section>

                    <Section icon={Scale} title="Statut légal">
                        <Field
                            label="Forme juridique"
                            value={cleanText(e.forme_juridique)}
                            hint={
                                e.categorie_juridique
                                    ? `Catégorie juridique INSEE : ${e.categorie_juridique}`
                                    : undefined
                            }
                        />
                        <Field
                            label="Catégorie d'entreprise"
                            value={e.categorie_entreprise}
                        />
                    </Section>

                    <Section icon={Building2} title="Activité">
                        <Field
                            label="Code NAF"
                            value={e.code_naf}
                            mono
                            // ⚠️ Libellé de DIVISION, pas de sous-classe — SIRENE ne publie
                            // pas le libellé du code exact, et l'inventer serait pire que rien.
                            hint={
                                divisionLabel
                                    ? `${divisionLabel} (division)`
                                    : undefined
                            }
                        />
                        <Field
                            label="Code NAF 2025"
                            value={e.code_naf_25}
                            mono
                        />
                        <Field
                            label="Secteur"
                            value={familleLabel(e.famille)}
                        />
                    </Section>

                    <Section icon={Users} title="Effectif">
                        <Field
                            label="Tranche d'effectif salarié"
                            value={e.effectif_label}
                            // ⚠️ Le millésime accompagne TOUJOURS l'effectif : la tranche est
                            // datée par l'INSEE, une valeur de 2023 lue en 2026 doit le dire.
                            hint={
                                e.annee_effectif
                                    ? `Déclaré au titre de ${e.annee_effectif}`
                                    : undefined
                            }
                        />
                        <Field
                            label="Employeur"
                            value={e.est_employeur ? 'Oui' : 'Non'}
                        />
                    </Section>

                    <Section icon={Calendar} title="Création">
                        <Field
                            label="Date de création"
                            value={formatDateShort(e.date_creation)}
                        />
                        <Field label="Ancienneté" value={age} />
                    </Section>

                    <Section icon={MapPin} title="Siège">
                        <Field label="Adresse" value={cleanText(e.adresse)} />
                        <Field
                            label="Commune"
                            value={
                                [e.code_postal, cleanText(e.ville)]
                                    .filter(Boolean)
                                    .join(' ') || null
                            }
                            hint={
                                e.code_commune
                                    ? `Code commune INSEE : ${e.code_commune}`
                                    : undefined
                            }
                        />
                        <Field label="Département" value={e.departement} />
                        {adresseComplete && (
                            <div className="sm:col-span-2">
                                <a
                                    href={`https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(adresseComplete)}`}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="inline-flex items-center gap-1 text-sm text-primary underline-offset-4 hover:underline"
                                >
                                    Voir sur une carte
                                    <ExternalLink className="h-3.5 w-3.5" />
                                </a>
                            </div>
                        )}
                    </Section>
                </div>

                {/* ── Source et fraîcheur ─────────────────────────────────── */}
                {/* La donnée est un STOCK mensuel, pas un flux : sans ces deux dates,
                    impossible de distinguer « rien de récent » de « pas réimporté ».
                    Même raisonnement que `derniere_maj` sur la liste. */}
                <section className="rounded-lg border bg-card p-5">
                    <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold">
                        <Landmark className="h-4 w-4 text-muted-foreground" />
                        Source et fraîcheur
                    </h2>
                    <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <Field
                            label="Dernière mise à jour INSEE"
                            value={formatDateShort(e.date_derniere_maj)}
                        />
                        <Field
                            label="Stock SIRENE importé le"
                            value={formatDateShort(e.imported_at)}
                        />
                    </dl>
                    <p className="mt-4 text-xs text-muted-foreground">
                        Données issues des fichiers stock SIRENE de l'INSEE
                        (Licence Ouverte 2.0). Ce registre décrit l'identité
                        légale : il ne contient ni chiffre d'affaires, ni
                        dirigeants, ni capital.
                    </p>
                    <div className="mt-3 flex flex-wrap gap-x-4 gap-y-1.5 text-sm">
                        <a
                            href={`https://annuaire-entreprises.data.gouv.fr/entreprise/${e.siren}`}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="inline-flex items-center gap-1 text-primary underline-offset-4 hover:underline"
                        >
                            Annuaire des Entreprises
                            <ExternalLink className="h-3.5 w-3.5" />
                        </a>
                        <a
                            href={`https://data.inpi.fr/entreprises/${e.siren}`}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="inline-flex items-center gap-1 text-primary underline-offset-4 hover:underline"
                        >
                            INPI
                            <ExternalLink className="h-3.5 w-3.5" />
                        </a>
                    </div>
                </section>
            </div>
        </AppSidebarLayout>
    );
}
