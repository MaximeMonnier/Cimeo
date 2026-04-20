import AppSidebarLayout from '@/layouts/app-sidebar-layout';

export default function Guide() {
    return (
        <AppSidebarLayout>
            <div className="space-y-6">

                {/* ── En-tête ── */}
                <div>
                    <h1 className="text-3xl font-bold mb-1">Guide — Module Vendeur</h1>
                    <p className="text-muted-foreground">
                        Comment identifier des vendeurs potentiels avant qu'ils cèdent
                    </p>
                </div>

                <div className="grid grid-cols-1 lg:grid-cols-2 gap-6 max-w-5xl">

                    {/* Sources de données */}
                    <div className="rounded-lg border bg-card p-5 shadow-sm">
                        <h2 className="text-sm font-semibold mb-3">Sources de données</h2>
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
                        </div>
                    </div>

                    {/* Types de signaux */}
                    <div className="rounded-lg border bg-card p-5 shadow-sm">
                        <h2 className="text-sm font-semibold mb-3">Types de signaux</h2>
                        <div className="space-y-3">
                            {[
                                { type: 'direction', color: 'bg-blue-500',   label: 'Changement de direction', desc: "Nouveau gérant, PDG ou administrateur. Signal fort : le cédant prépare sa sortie." },
                                { type: 'capital',   color: 'bg-yellow-500', label: 'Modification du capital', desc: "Augmentation ou réduction du capital social. Peut signaler une restructuration avant cession." },
                                { type: 'siege',     color: 'bg-orange-500', label: 'Changement de siège',     desc: "Transfert du siège social. Souvent lié à une réorganisation géographique avant vente." },
                                { type: 'activite',  color: 'bg-purple-500', label: "Changement d'activité",   desc: "Modification de l'objet social ou du code NAF. Signale une réorientation stratégique." },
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
                    </div>

                    {/* Âge du dirigeant */}
                    <div className="rounded-lg border bg-card p-5 shadow-sm">
                        <h2 className="text-sm font-semibold mb-3">Âge du dirigeant — signal de succession</h2>
                        <div className="space-y-3 text-sm text-muted-foreground">
                            <p>
                                L'âge du dirigeant est calculé depuis le champ{' '}
                                <code className="bg-muted px-1 rounded text-xs">date_naissance_dirigeant</code> enrichi
                                via l'API INPI (format <code className="bg-muted px-1 rounded text-xs">YYYY-MM</code>).
                            </p>
                            <p>
                                Un dirigeant âgé de{' '}
                                <strong className="text-orange-600">55 ans ou plus</strong> est mis en évidence (badge orange).
                                Statistiquement, cette tranche d'âge concentre la majorité des cessions liées à la retraite ou à la succession.
                            </p>
                            <p className="text-xs">
                                Note : l'âge n'est disponible que pour les entreprises enrichies via INPI
                                (commande <code className="bg-muted px-1 rounded">bodacc:enrich-inpi</code>).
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
            </div>
        </AppSidebarLayout>
    );
}
