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
                                <p className="font-medium text-foreground mb-1">Scoring automatique après synchronisation</p>
                                <p>
                                    La commande <code className="bg-muted px-1 rounded text-xs">bodacc:sync-vendeurs</code> crée les{' '}
                                    <code className="bg-muted px-1 rounded text-xs">companies</code> manquantes depuis les SIRENs BODACC.
                                    Depuis mai 2026, elle <strong>calcule automatiquement un score vendeur</strong> pour les nouveaux SIRENs créés
                                    (max 500/run via{' '}
                                    <code className="bg-muted px-1 rounded text-xs">VendeurScorer</code>) — sans attendre le cron quotidien de 00h30.
                                </p>
                            </div>
                            <div>
                                <p className="font-medium text-foreground mb-1">Annonces légales — JAL + Greffe + Transentreprise</p>
                                <p>
                                    Trois sources d'annonces de cession sont agrégées chaque jour à 07h dans la table{' '}
                                    <code className="bg-muted px-1 rounded text-xs">listings</code> :{' '}
                                    <strong className="text-blue-700">JAL</strong> (annonces-legales.fr, ~81% SIREN),{' '}
                                    <strong className="text-violet-700">Greffe</strong> (lelegaliste.fr, <strong>~97% SIREN</strong> — actes officiels des greffes)
                                    et{' '}
                                    <strong className="text-emerald-700">Transentreprise</strong> (portail CCI/CMA — flux RSS, 0% SIREN).
                                    Total : <strong>333 annonces actives</strong> (JAL 100 + Greffe 149 + Transentreprise 84).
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

                    {/* Annonces légales — JAL + Greffe + Transentreprise */}
                    <div className="rounded-lg border bg-card p-5 shadow-sm">
                        <h2 className="text-sm font-semibold mb-3">Annonces légales — JAL + Greffe + Transentreprise</h2>
                        <div className="space-y-3 text-sm text-muted-foreground">
                            <p>
                                Trois sources sont agrégées chaque jour à <strong>07h00</strong> dans la table{' '}
                                <code className="bg-muted px-1 rounded text-xs">listings</code> :{' '}
                                <strong>333 annonces actives</strong> au total.
                            </p>
                            <div className="space-y-2 text-xs">
                                <div className="flex gap-2 items-start">
                                    <span className="inline-block shrink-0 rounded-full border border-blue-200 bg-blue-100 px-2 py-0.5 text-blue-700 font-medium">JAL</span>
                                    <span>
                                        <strong>annonces-legales.fr</strong> — ~70 Journaux d'Annonces Légales agrégés.
                                        En France, toute cession de fonds de commerce doit être publiée dans un JAL avant la transaction (obligation légale).
                                        Le texte contient le nom réel de l'entreprise + souvent le SIREN direct.{' '}
                                        <strong>Taux résolution SIREN : ~81%</strong> — 68% par extraction directe du texte (confiance 100%),
                                        13% via Annuaire Entreprises (confiance 70%). 100 annonces actives.
                                    </span>
                                </div>
                                <div className="flex gap-2 items-start">
                                    <span className="inline-block shrink-0 rounded-full border border-violet-200 bg-violet-100 px-2 py-0.5 text-violet-700 font-medium">Greffe</span>
                                    <span>
                                        <strong>lelegaliste.fr</strong> — JAL habilité par l'État, spécialisé actes de greffe.
                                        Chaque acte de cession de fonds de commerce contient le SIREN du cédant par obligation légale (art. L141-12 Code de commerce).{' '}
                                        <strong>Taux résolution SIREN : 97%</strong> — extraction directe depuis le texte de l'acte (confiance 100%).
                                        149 annonces actives. Données de droit public, librement réutilisables.
                                    </span>
                                </div>
                                <div className="flex gap-2 items-start">
                                    <span className="inline-block shrink-0 rounded-full border border-emerald-200 bg-emerald-100 px-2 py-0.5 text-emerald-700 font-medium">Transentreprise</span>
                                    <span>
                                        Portail national CCI/CMA — flux RSS de cédants actifs (secteur, département, prix, motif).
                                        Limitation : le titre RSS contient le secteur + région, pas le nom réel → 0% de SIREN résolu.
                                        Chaque card affiche un lien "Voir l'annonce originale". 84 annonces actives.
                                    </span>
                                </div>
                            </div>
                            <div className="rounded bg-muted/50 border p-2 text-xs space-y-1">
                                <p className="font-medium text-foreground">Pipeline automatique (3 crons) :</p>
                                <ol className="space-y-0.5 list-decimal list-inside">
                                    <li><strong>07h00</strong> — <code>listings:scrape --source=all</code> — scrape JAL + Greffe + Transentreprise, extraction SIREN directe</li>
                                    <li><strong>08h00</strong> — <code>listings:resolve-sirens</code> — résolution différée pour les annonces sans SIREN via Annuaire Entreprises (300 ms/appel, 200 max/run) + <strong>recalcul automatique du score vendeur</strong> pour les SIRENs nouvellement résolus (critère +20 pts <em>ListingDetected</em>)</li>
                                    <li><strong>Dim. 09h00</strong> — <code>listings:cleanup</code> — vérification HTTP 404 des URLs actives → marquage inactif si annonce retirée</li>
                                </ol>
                            </div>
                            <div className="rounded bg-amber-50/60 border border-amber-200 p-2 text-xs space-y-0.5 text-amber-900">
                                <p className="font-medium">Déduplication JAL / Greffe :</p>
                                <p>
                                    Si un même SIREN apparaît dans plusieurs sources (JAL <em>et</em> Greffe), une seule annonce est affichée
                                    — la meilleure source est sélectionnée par ordre de priorité : <strong>Greffe</strong> &gt; <strong>JAL</strong> &gt; Transentreprise.
                                    Les annonces Transentreprise sans SIREN (0% résolution) sont toujours incluses car elles n'ont pas de doublons.
                                    Implémentation : <code>ROW_NUMBER() OVER (PARTITION BY siren)</code> dans <code>VendeurRepository::getListings()</code>.
                                </p>
                            </div>
                            <p className="text-xs">
                                Quand le SIREN est résolu, la colonne{' '}
                                <code className="bg-muted px-1 rounded text-xs">listing_detected_at</code> est mise à jour
                                sur la table <code className="bg-muted px-1 rounded text-xs">companies</code>,
                                permettant de croiser les cédants déclarés avec les vendeurs potentiels détectés par signaux BODACC.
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
                    <div className="space-y-3 text-xs text-amber-900">
                        <div className="flex gap-2">
                            <span className="font-semibold shrink-0">JAL (annonces-legales.fr)</span>
                            <span>
                                Les annonces légales de cession de fonds de commerce sont des données de droit public,
                                publiées dans des journaux habilités par l'État.
                                Leur réutilisation est autorisée. Chaque annonce affiche un lien vers la source originale.
                            </span>
                        </div>
                        <div className="flex gap-2">
                            <span className="font-semibold shrink-0">Greffe (lelegaliste.fr)</span>
                            <span>
                                Les actes de cession de fonds de commerce publiés dans les JAL habilités sont des données de droit public
                                (obligation légale art. L141-12 Code de commerce). Leur réutilisation est autorisée.
                                Chaque annonce affiche un lien vers l'acte original sur lelegaliste.fr.
                            </span>
                        </div>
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

                {/* Section : Fiche vendeur — ce qu'elle affiche */}
                <div className="rounded-lg border bg-card p-5 shadow-sm">
                    <h2 className="text-sm font-semibold mb-3">Fiche vendeur — données et enrichissements disponibles</h2>
                    <div className="space-y-3 text-sm text-muted-foreground">
                        <p>
                            La fiche d'un vendeur potentiel agrège toutes les données disponibles en un seul écran.
                            Les sections suivantes s'affichent conditionnellement selon les données présentes.
                        </p>
                        <div className="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                            <div className="rounded border border-red-200 bg-red-50/40 p-3 space-y-1">
                                <p className="font-medium text-red-800">Annonce de cession officielle</p>
                                <p>Affiché si le SIREN est présent dans la table <code className="bg-white/60 px-1 rounded">listings</code> (JAL ou Greffe).
                                Affiche titre, source, date, prix demandé et lien vers l'annonce originale.
                                Signal le plus fort — la vente est explicitement déclarée.</p>
                            </div>
                            <div className="rounded border border-orange-200 bg-orange-50/40 p-3 space-y-1">
                                <p className="font-medium text-orange-800">Dissolution amiable déclarée</p>
                                <p>Détectée dans les modifications BODACC (mots-clés "dissolution", "liquidation amiable" dans les 36 derniers mois).
                                Affiche la date de publication et le motif extrait du BODACC.</p>
                            </div>
                            <div className="rounded border border-blue-200 bg-blue-50/40 p-3 space-y-1">
                                <p className="font-medium text-blue-800">Données financières</p>
                                <p>3 derniers exercices connus depuis{' '}
                                <code className="bg-white/60 px-1 rounded">financial_data</code> (sources INPI Open Data + DataInfogreffe).
                                Affiche CA, résultat net, tendance annuelle.
                                Couverture : ~50 000 entreprises vendeurs.</p>
                            </div>
                            <div className="rounded border border-violet-200 bg-violet-50/40 p-3 space-y-1">
                                <p className="font-medium text-violet-800">Couverture presse M&A</p>
                                <p>Affiché si le SIREN du vendeur est présent dans{' '}
                                <code className="bg-white/60 px-1 rounded">ma_news</code> (articles pertinents avec SIREN résolu).
                                Affiche jusqu'à 5 mentions presse récentes : source, titre, date, type d'opération, montant si connu, acheteur.
                                Lien "Voir toute la veille M&A →" vers la page PresseMA.</p>
                            </div>
                            <div className="rounded border border-gray-200 bg-gray-50/40 p-3 space-y-1">
                                <p className="font-medium text-gray-700">Vérification manuelle</p>
                                <p>Si aucune annonce officielle n'est détectée, 4 liens s'affichent en bas de page :
                                annonces-legales.fr, lelegaliste.fr, BODACC (par SIREN), Transentreprise — pour vérifier manuellement.</p>
                            </div>
                        </div>
                        <div className="rounded bg-muted/50 border p-2 text-xs space-y-1">
                            <p className="font-medium text-foreground">Boutons d'enrichissement disponibles sur chaque fiche :</p>
                            <div className="grid grid-cols-2 gap-x-4 gap-y-0.5">
                                <span>• <strong>Annuaire</strong> — adresse, effectifs, NAF (gratuit)</span>
                                <span>• <strong>INPI</strong> — capital, dirigeant, date naissance (gratuit)</span>
                                <span>• <strong>Infogreffe</strong> — comptes annuels CA/résultat (gratuit)</span>
                                <span>• <strong>Recalcul score</strong> — recalcule le score vendeur immédiatement</span>
                            </div>
                        </div>
                    </div>
                </div>

                {/* Section : Sources à venir */}
                <div className="rounded-lg border bg-card p-5 shadow-sm">
                    <h2 className="text-sm font-semibold mb-4">Sources à venir — amélioration du signal pré-cession</h2>
                    <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div className="rounded border border-green-200 bg-green-50/50 p-3 space-y-1">
                            <p className="text-sm font-medium">Veille presse M&A (RSS) ✅</p>
                            <p className="text-xs text-muted-foreground">
                                5 sources : La Tribune + Google News M&A + Google News OPA/Bourse + Google News PME/ETI + Maddyness (startups).
                                Extraction d'entités via Claude Haiku 4.5 — acheteur, cible, montant, type d'opération
                                + <strong>Phase B</strong> : secteur, is_pme, pays_acheteur (badge PME vert, indicateur 🌍 achat étranger).
                                Résolution SIREN auto via <code className="bg-white/60 px-1 rounded">SirenResolverService</code>.
                                Quand le SIREN est résolu, la card violette <strong>"Couverture presse M&A"</strong> apparaît dans la fiche vendeur.
                                Résultats : 140 articles, 49 % pertinents, 52 SIREN résolus. Coût : ~2 €/mois. Cron 06h30.{' '}
                                <a href="/module-vendeur/presse-ma" className="underline text-green-700">Voir le feed →</a>
                            </p>
                            <span className="inline-block text-xs font-medium text-green-700 bg-green-100 px-2 py-0.5 rounded">✅ Opérationnel</span>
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
                        <div className="rounded border border-red-200 bg-red-50/50 p-3 space-y-1">
                            <p className="text-sm font-medium">Journal Officiel (DILA) — ❌ Impasse</p>
                            <p className="text-xs text-muted-foreground">
                                Investigation menée (2026-05-25) : l'API PISTE{' '}
                                (<code className="bg-white/60 px-1 rounded">fond: 'JORF'</code>) retourne uniquement des textes gouvernementaux (décrets, arrêtés).
                                Les AGE et dissolutions de PME ne transitent jamais par le JORF — elles vont en JAL (déjà couvert) puis au BODACC (déjà couvert).
                                Source définitivement exclue.
                            </p>
                            <span className="inline-block text-xs font-medium text-red-700 bg-red-100 px-2 py-0.5 rounded">Impasse confirmée</span>
                        </div>
                    </div>
                </div>

            </div>
        </AppSidebarLayout>
    );
}
