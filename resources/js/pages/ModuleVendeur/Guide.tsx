import AppSidebarLayout from '@/layouts/app-sidebar-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

export default function Guide() {
    return (
        <AppSidebarLayout>
            <div className="flex flex-col gap-6 p-6 max-w-3xl mx-auto">
                <div>
                    <p className="text-xs text-muted-foreground mb-1">Module Vendeur &rsaquo; Guide</p>
                    <h1 className="text-2xl font-bold">Guide — Module Vendeur</h1>
                    <p className="text-sm text-muted-foreground mt-0.5">
                        Comment identifier des vendeurs potentiels avant qu'ils cèdent
                    </p>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-sm font-medium">Sources de données</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3 text-sm text-muted-foreground">
                        <div>
                            <p className="font-medium text-foreground mb-1">BODACC — Modifications</p>
                            <p>
                                Les annonces de type <code className="bg-muted px-1 rounded text-xs">modification</code> publiées au BODACC signalent
                                des changements structurels dans l'entreprise : changement de dirigeant, modification du capital social,
                                transfert de siège social ou changement d'activité. Ces événements précèdent souvent une cession dans les 12 à 24 mois.
                            </p>
                        </div>
                        <div>
                            <p className="font-medium text-foreground mb-1">DataInfogreffe — Changements RCS</p>
                            <p>
                                Les changements enregistrés au Registre du Commerce et des Sociétés (source DataInfogreffe) complètent
                                les données BODACC. Ils permettent de détecter notamment les changements de gérant ou de dirigeant
                                qui ne sont pas systématiquement publiés au BODACC.
                            </p>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-sm font-medium">Types de signaux</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-2 text-sm">
                        {[
                            { type: 'direction', couleur: 'blue',   label: 'Changement de direction', desc: "Nouveau gérant, PDG ou administrateur. Signal fort : le cédant prépare sa sortie." },
                            { type: 'capital',   couleur: 'yellow', label: 'Modification du capital', desc: "Augmentation ou réduction du capital social. Peut signaler une restructuration avant cession." },
                            { type: 'siege',     couleur: 'orange', label: 'Changement de siège',     desc: "Transfert du siège social. Souvent lié à une réorganisation géographique avant vente." },
                            { type: 'activite',  couleur: 'purple', label: "Changement d'activité",   desc: "Modification de l'objet social ou du code NAF. Signale une réorientation stratégique." },
                        ].map(s => (
                            <div key={s.type} className="flex gap-3">
                                <div className={`mt-0.5 w-3 h-3 rounded-full flex-shrink-0 bg-${s.couleur}-500`} />
                                <div>
                                    <span className="font-medium">{s.label}</span>
                                    <p className="text-muted-foreground text-xs mt-0.5">{s.desc}</p>
                                </div>
                            </div>
                        ))}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-sm font-medium">Âge du dirigeant — signal de succession</CardTitle>
                    </CardHeader>
                    <CardContent className="text-sm text-muted-foreground space-y-2">
                        <p>
                            L'âge du dirigeant est calculé depuis le champ <code className="bg-muted px-1 rounded text-xs">date_naissance_dirigeant</code> enrichi
                            via l'API INPI (format <code className="bg-muted px-1 rounded text-xs">YYYY-MM</code>).
                        </p>
                        <p>
                            Un dirigeant âgé de <strong className="text-orange-600">55 ans ou plus</strong> est mis en évidence (badge orange).
                            Statistiquement, cette tranche d'âge concentre la majorité des cessions de fonds liées à la retraite ou à la succession.
                        </p>
                        <p className="text-xs">
                            Note : l'âge n'est disponible que pour les entreprises ayant été enrichies via INPI
                            (commande <code className="bg-muted px-1 rounded">bodacc:enrich-inpi</code>).
                        </p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-sm font-medium">Croiser avec le Module Reprise</CardTitle>
                    </CardHeader>
                    <CardContent className="text-sm text-muted-foreground space-y-2">
                        <p>
                            Le filtre <strong>"Croisé Module Reprise"</strong> dans la page Vendeurs potentiels limite les résultats
                            aux entreprises qui ont également un score M&A calculé dans le Module Reprise (table <code className="bg-muted px-1 rounded text-xs">opportunity_scores</code>).
                        </p>
                        <p>
                            Ces entreprises cumulent deux signaux forts :
                        </p>
                        <ul className="list-disc list-inside space-y-1 text-xs">
                            <li>Une procédure collective détectée dans le BODACC (Module Reprise)</li>
                            <li>Des modifications structurelles récentes sans cession enregistrée (Module Vendeur)</li>
                        </ul>
                        <p>
                            Ce croisement identifie les opportunités les plus urgentes — des entreprises en difficulté
                            qui montrent également des signaux actifs de réorganisation.
                        </p>
                    </CardContent>
                </Card>
            </div>
        </AppSidebarLayout>
    );
}
