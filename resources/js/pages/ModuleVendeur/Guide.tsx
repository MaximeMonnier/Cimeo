import AppSidebarLayout from '@/layouts/app-sidebar-layout';

export default function Guide() {
    return (
        <AppSidebarLayout>
            <div className="space-y-6 max-w-5xl">

                {/* ── En-tête ── */}
                <div>
                    <h1 className="text-3xl font-bold mb-1">Guide — Module Vendeur</h1>
                    <p className="text-muted-foreground">
                        Comment identifier des vendeurs potentiels avant qu'ils cèdent
                    </p>
                </div>

                <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">

                    {/* Sources de données */}
                    <div className="rounded-lg border bg-card p-5 shadow-sm">
                        <h2 className="text-sm font-semibold mb-3">Sources de données actives</h2>
                        <div className="space-y-4 text-sm text-muted-foreground">
                            <div>
                                <p className="font-medium text-foreground mb-1">BODACC — Modifications</p>
                                <p>
                                    Les annonces de type <code className="bg-muted px-1 rounded text-xs">modification</code> publiées
                                    au BODACC signalent des changements structurels : changement de dirigeant, modification du capital,
                                    transfert de siège ou changement d'activité. Ces événements précèdent souvent une cession dans les 12 à 24 mois.
                                </p>
                            </div>
                            <div>
                                <p className="font-medium text-foreground mb-1">DataInfogreffe — Changements RCS</p>
                                <p>
                                    Les changements enregistrés au RCS (source DataInfogreffe) complètent les données BODACC.
                                    Ils permettent de détecter les changements de gérant non publiés au BODACC.
                                </p>
                            </div>
                            <div>
                                <p className="font-medium text-foreground mb-1">INPI Formalités — Âge dirigeant</p>
                                <p>
                                    L'import bulk INPI Formalités RNE (avr 2026) a renseigné le champ{' '}
                                    <code className="bg-muted px-1 rounded text-xs">date_naissance_dirigeant</code>{' '}
                                    pour les entreprises avec formalités déposées. Complété en continu par le cron INPI quotidien (05h).
                                </p>
                            </div>
                            <div>
                                <p className="font-medium text-foreground mb-1">Transentreprise — Annonces de cession RSS</p>
                                <p>
                                    Le flux RSS de Transentreprise (portail national CCI/CMA) est consommé chaque jour à 07h
                                    par la commande <code className="bg-muted px-1 rounded text-xs">listings:scrape</code>.
                                    Il expose les annonces publiées par des cédants actifs — secteur, département,
                                    prix demandé, motif de cession. Le SIREN est résolu par rapprochement nom + département
                                    via l'Annuaire Entreprises (score de confiance ≥ 70 %).
                                </p>
                            </div>
                        </div>
                    </div>

                    {/* Types de signaux */}
                    <div className="rounded-lg border bg-card p-5 shadow-sm">
                        <h2 className="text-sm font-semibold mb-3">Types de signaux</h2>
                        <div className="space-y-3">
                            {[
                                { type: 'direction', color: 'bg-blue-500',   label: 'Changement de direction', desc: "Nouveau gérant, PDG ou administrateur. Signal fort : le cédant prépare sa sortie. Précède statistiquement la cession de 6 à 18 mois." },
                                { type: 'capital',   color: 'bg-yellow-500', label: 'Modification du capital', desc: "Augmentation ou réduction du capital social. Peut signaler une restructuration avant cession ou un désengagement financier du fondateur." },
                                { type: 'siege',     color: 'bg-orange-500', label: 'Changement de siège',     desc: "Transfert du siège social. Souvent lié à une réorganisation géographique avant vente ou à un rachat par une holding." },
                                { type: 'activite',  color: 'bg-purple-500', label: "Changement d'activité",   desc: "Modification de l'objet social ou du code NAF. Signale une réorientation stratégique — souvent un pivot avant cession." },
                            ].map(s => (
                                <div key={s.type} className="flex gap-3">
                                    <div className={`mt-1 w-2.5 h-2.5 rounded-full shrink-0 ${s.color}`} />
                                    <div>
                                        <p className="text-sm font-medium">{s.label}</p>
                                        <p className="text-xs text-muted-foreground mt-0.5">{s.desc}</p>
                                    </div>
                                </div>
                            ))}
                        </div>
                        <div className="mt-3 rounded bg-muted/50 border p-2 text-xs text-muted-foreground">
                            Un vendeur potentiel = SIREN avec au moins 1 annonce de type <code>modification</code> dans les 24 derniers mois, sans cession enregistrée pour 2024–2025.
                        </div>
                    </div>

                    {/* Âge du dirigeant */}
                    <div className="rounded-lg border bg-card p-5 shadow-sm">
                        <h2 className="text-sm font-semibold mb-3">Âge du dirigeant — signal de succession</h2>
                        <div className="space-y-3 text-sm text-muted-foreground">
                            <p>
                                L'âge du dirigeant est calculé depuis le champ{' '}
                                <code className="bg-muted px-1 rounded text-xs">date_naissance_dirigeant</code> enrichi
                                via l'API INPI (format <code className="bg-muted px-1 rounded text-xs">YYYY-MM</code>)
                                et l'import bulk Formalités RNE (avr 2026).
                            </p>
                            <p>
                                Un dirigeant âgé de{' '}
                                <strong className="text-orange-600">55 ans ou plus</strong> est mis en évidence (badge orange).
                                Statistiquement, cette tranche d'âge concentre la majorité des cessions liées à la retraite ou à la succession.
                                En France, ~70% des PME cédées le sont pour départ à la retraite du dirigeant.
                            </p>
                            <div className="rounded bg-muted/50 border p-2 text-xs space-y-1">
                                <p className="font-medium text-foreground">Tranches et leur interprétation :</p>
                                <ul className="space-y-0.5">
                                    <li>• <strong>&lt; 45 ans</strong> — cession peu probable sauf opportunité exceptionnelle</li>
                                    <li>• <strong>45–54 ans</strong> — à surveiller (restructuration, pivot sectoriel)</li>
                                    <li>• <strong className="text-orange-600">55–64 ans</strong> — signal fort de succession à 5 ans</li>
                                    <li>• <strong className="text-red-600">65+ ans</strong> — cession imminente probable</li>
                                </ul>
                            </div>
                            <p className="text-xs">
                                Couverture : ~40% des entrées bodacc_scan enrichies INPI disposent de la date de naissance.
                                Cron quotidien à 05h — <code className="bg-muted px-1 rounded">bodacc:enrich-inpi</code>.
                            </p>
                        </div>
                    </div>

                    {/* Annonces RSS Transentreprise */}
                    <div className="rounded-lg border bg-card p-5 shadow-sm">
                        <h2 className="text-sm font-semibold mb-3">Annonces cession RSS — Transentreprise</h2>
                        <div className="space-y-3 text-sm text-muted-foreground">
                            <p>
                                La commande <code className="bg-muted px-1 rounded text-xs">listings:scrape --source=all</code> s'exécute
                                chaque jour à <strong>07h00</strong>. Elle télécharge le flux RSS de Transentreprise,
                                parse chaque annonce et l'insère dans la table{' '}
                                <code className="bg-muted px-1 rounded text-xs">listings</code>.
                            </p>
                            <div className="rounded bg-muted/50 border p-2 text-xs space-y-1">
                                <p className="font-medium text-foreground">Pipeline en 3 étapes :</p>
                                <ol className="space-y-0.5 list-decimal list-inside">
                                    <li><strong>Fetch RSS</strong> — téléchargement du flux XML (timeout 15s)</li>
                                    <li>
                                        <strong>Parse</strong> — extraction depuis l'URL (région, département) et la description HTML
                                        (commune, CA min/max, prix demandé, motif de cession)
                                    </li>
                                    <li>
                                        <strong>Résolution SIREN</strong> — rapprochement nom d'entreprise + département
                                        via l'Annuaire Entreprises. Seuil de confiance : ≥ 70 / 100
                                        (similarité nom 60 pts, commune 30 pts, statut actif 10 pts)
                                    </li>
                                </ol>
                            </div>
                            <p>
                                Quand le SIREN est résolu, la colonne{' '}
                                <code className="bg-muted px-1 rounded text-xs">listing_detected_at</code> est mise à jour
                                sur la table <code className="bg-muted px-1 rounded text-xs">companies</code>,
                                permettant de croiser les cédants déclarés avec les vendeurs potentiels détectés par signaux BODACC.
                            </p>
                            <p className="text-xs">
                                Couverture actuelle : ~6 000+ annonces Transentreprise. Taux de résolution SIREN : variable
                                selon la qualité du nom et la présence de la commune dans la description.
                                La résolution est tentée lors du premier import, puis ignorée si déjà résolue.
                            </p>
                        </div>
                    </div>

                    {/* Croiser avec Module Reprise */}
                    <div className="rounded-lg border bg-card p-5 shadow-sm">
                        <h2 className="text-sm font-semibold mb-3">Croiser avec le Module Reprise</h2>
                        <div className="space-y-3 text-sm text-muted-foreground">
                            <p>
                                Le filtre <strong>"Croisé Module Reprise"</strong> limite les résultats aux entreprises
                                ayant un score M&A calculé (table{' '}
                                <code className="bg-muted px-1 rounded text-xs">opportunity_scores</code>).
                            </p>
                            <p>Ces entreprises cumulent deux signaux forts :</p>
                            <ul className="list-disc list-inside space-y-1 text-xs ml-1">
                                <li>Une procédure collective détectée dans le BODACC (Module Reprise)</li>
                                <li>Des modifications structurelles récentes sans cession enregistrée (Module Vendeur)</li>
                            </ul>
                            <p>
                                Ce croisement identifie les opportunités les plus urgentes — entreprises en difficulté
                                qui montrent également des signaux actifs de réorganisation.
                            </p>
                        </div>
                    </div>

                </div>

                {/* Section : Mentions légales sources */}
                <div className="rounded-lg border border-amber-200 bg-amber-50/60 p-5 shadow-sm">
                    <h2 className="text-sm font-semibold mb-3 text-amber-800">Mentions légales — Sources de données tierces</h2>
                    <div className="space-y-2 text-xs text-amber-900">
                        <div className="flex gap-2">
                            <span className="font-semibold shrink-0">Transentreprise</span>
                            <span>
                                Les flux RSS consommés par la commande <code className="bg-amber-100 px-1 rounded">listings:scrape</code> sont
                                publiés par Transentreprise (portail national CCI/CMA).
                                Leurs CGU précisent que ces flux sont réservés à un{' '}
                                <strong>"usage strictement personnel et privé"</strong>{' '}
                                — toute redistribution commerciale ou rediffusion non autorisée est interdite.
                                Le contenu des annonces ne doit pas être reproduit ; seuls les liens vers les fiches originales
                                doivent être affichés à l'utilisateur.
                            </span>
                        </div>
                    </div>
                </div>

                {/* Section : Sources à venir */}
                <div className="rounded-lg border bg-card p-5 shadow-sm">
                    <h2 className="text-sm font-semibold mb-4">Sources à venir — amélioration du signal pré-cession</h2>
                    <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div className="rounded border border-blue-200 bg-blue-50/50 p-3 space-y-1">
                            <p className="text-sm font-medium">Journal Officiel (DILA)</p>
                            <p className="text-xs text-muted-foreground">
                                Connecteur <code className="bg-white/60 px-1 rounded">DilaConnector</code> déjà codé.
                                Détecte les convocations d'AGE et modifications statutaires publiées au JO —
                                signal pré-cession plus précoce que le BODACC (6 à 18 mois d'avance).
                            </p>
                            <span className="inline-block text-xs font-medium text-blue-700 bg-blue-100 px-2 py-0.5 rounded">Effort quasi nul</span>
                        </div>
                        <div className="rounded border border-purple-200 bg-purple-50/50 p-3 space-y-1">
                            <p className="text-sm font-medium">SIRENE Historique — Événements</p>
                            <p className="text-xs text-muted-foreground">
                                Endpoint SIRENE pour l'historique des modifications (InseeConnector existant).
                                Permettrait de détecter les passages en activité réduite (effectifs → 0)
                                et les changements d'adresse non publiés au BODACC.
                            </p>
                            <span className="inline-block text-xs font-medium text-purple-700 bg-purple-100 px-2 py-0.5 rounded">Effort moyen</span>
                        </div>
                        <div className="rounded border border-green-200 bg-green-50/50 p-3 space-y-1">
                            <p className="text-sm font-medium">DECP — Marchés publics perdus</p>
                            <p className="text-xs text-muted-foreground">
                                Données Essentielles de la Commande Publique (data.gouv.fr).
                                Une PME qui ne renouvelle pas ses marchés publics = signal de fragilisation.
                                Croiser avec les vendeurs potentiels pour prioriser les cibles.
                            </p>
                            <span className="inline-block text-xs font-medium text-green-700 bg-green-100 px-2 py-0.5 rounded">Effort faible</span>
                        </div>
                    </div>
                </div>

            </div>
        </AppSidebarLayout>
    );
}
