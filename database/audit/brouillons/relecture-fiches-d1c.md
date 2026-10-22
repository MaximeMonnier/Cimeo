# Relecture neutre des fiches D1c (#288) — étape 5 de `METHODE.md` et Q10

Relecteur : agent neutre, n'a participé à aucune étape de #288. Relecture du 2026-10-20 au soir, sur
les 8 sections D1c d'`audit-base.md` (arbre de travail), les preuves `database/audit/preuves/*.md`,
les sorties de prod `database/audit/*-prod*.txt` et le code au commit `19a0fee` (l'arbre de travail ne
change que des fichiers d'audit). Lecture seule : aucun fichier du dépôt modifié, base de dev en
`SET SESSION TRANSACTION READ ONLY`, réseau limité à `gh issue list/view`.

## 0. En bref

- **Erreurs** : bodacc_scan 9, bodacc_announcements 8, bodacc_scan_jobs 3, bodacc_sync_queue 0,
  scan_histories 2, procedure_timeline 2, difficulty_reasons 2 (dont un défaut manquant),
  rcs_changes_2025 1 ; plus 5 remarques de forme. Aucun chiffre ne contredit sa sortie de prod :
  les erreurs sont des interprétations ou des attributions trop affirmées.
- **Les plus graves** : (1) `bodacc_scan_jobs` (4) lit « 682967 annonces » comme le total publié par
  l'API, alors que c'est une somme de totaux cumulée sur plusieurs passages (544233 publiées) ;
  (2) `bodacc_scan` (1) donne les dates de la reconstruction en UTC sans le dire, à côté d'une heure
  de Paris, ce qui brouille la chronologie de la cause probable ; (3) `bodacc_scan`, chantier B1 :
  il oublie que le JSON BODACC est la seule source du cédant (`listeprecedentproprietaire`) et du vrai
  numéro d'annonce, qu'aucune sauvegarde n'existe, et il range à tort Synthèse, Analyse sectorielle et
  Admin parmi les lecteurs du JSON ; (4) `difficulty_reasons` n'a pas le défaut des entreprises
  sautées par `chunk(100)`, présent dans ses propres preuves ; (5) `bodacc_announcements` (2) affirme
  que des procédures « n'entrent jamais », ce qui n'est pas mesuré.
- **Faits graves** : tous confirmés par le code et la prod, sauf la cause de l'échec nocturne de
  `vendeur:rebuild-potentiels`, qui reste probable (la fiche le dit).
- **Q10** : le chantier le moins complet est la rétention du JSON brut ; la purge des annonces oublie
  que l'index unique fera échouer l'écrivain au lieu de dupliquer ; les trois suppressions de
  colonnes et de table sont justes, à des détails près.
- **Tickets** : 18 à créer après dédoublonnage (liste au § 4.3), dont 5 à proposer tout de suite
  (fonction cassée ou ticket planifié bloqué). Le brouillon D12 doit dépendre de la correction de
  l'entreprise fantôme, sans quoi il multiplierait par dix les annonces mal rangées.

## 1. Faits graves : verdict

| Fait | Verdict | Preuve relancée |
|---|---|---|
| Scan quotidien qui perd des mots-clés (`upsert` à liste vide) | Vérifié (code, prod, journal de dev) | `sed -n 3971,3976p vendor/laravel/framework/src/Illuminate/Database/Query/Builder.php` → `elseif ($update === []) { return (int) $this->insert($values); }` (Laravel v12.39.0) ; index unique `(scan_history_id, siren)` dans `2026_04_07_000001_…` ; `catch (\Throwable)` autour de toute la boucle (`BodaccScanner.php:87-165`) ; journal de dev : `grep 'Erreur lors du scanAndQueue BODACC' storage/logs/laravel.log \| grep -c 'Duplicate entry'` → `45` ; prod M8 : 64 passages, 49 à un mot-clé, 15 à deux, 549 SIREN en moyenne ; M6 : 24129 identifiants sans ligne. Journal de prod non lu : la cause en prod est déduite (forte). |
| Colonnes SIRENE vidées chaque nuit par le scan | Vérifié (code, prod) | `sed -n 356,383p app/Services/BodaccScanService.php` (20 clés, dont `raison_sociale`, `code_naf`, `tranche_effectif`, `forme_juridique`, `date_creation_entreprise` tirées de champs absents des 1389853 JSON de dev, W1) ; `updateOrCreate` → `fill($values)->save()` ; `whereNull('enriched_at')` l. 420 et 459 ; prod P2 : 207971 lignes, P3b : réécritures chaque soir à 19:0x UTC. |
| Échec nocturne de `vendeur:rebuild-potentiels` | Échec vérifié ; cause (noms > 255) probable, non prouvée | P4a : 10 succès puis 46 échecs ; mesure du matin : `vendeur_potentiels_new` existe, vide, donc arrêt pendant l'`INSERT … SELECT` ; P4c : 3 lignes au nom de plus de 255 caractères ; colonne `string('raison_sociale')` (255) ; `'strict' => true`. Manquent le message d'erreur (log de prod) et le `MAX()` par SIREN (requête P8 proposée). |
| Entreprise fantôme au SIREN vide | Vérifié (code, test, prod) | `sed -n 16,25p app/Services/Insee/InseeService.php` (aucun test du statut) ; `InseeConnector` sans `AlwaysThrowOnErrors` ; `CompanyDto::from()` prend `siren` de l'INSEE et les annonces du BODACC ; `IdentiteInseeTest` fige `siren = ''` ; PM1, PM4, AJ1 en prod. Que l'erreur soit le plus souvent un 429 reste supposé. |
| Raisons hors ENUM | Vérifié (code, prod) | ENUM de `2025_12_07_120002_…` sans `operational_failure` ni `fraud` ; mots-clés `LegifranceService.php:76` et `:101` ; mode strict ; PM8a : 60 `failed` en `Data truncated for column … reason`. |
| `detected_date` jamais écrite | Vérifié (code, prod) | `$fillable` porte `detected_at` et `description`, ni `detected_date` (modèle) ; `LegifranceService.php:186` la passe ; prod 0 sur 47639. |
| 9509 `other` qui sont des procédures | Vérifié (prod) ; « actes de procédure » est le mot juste | PM3 : `other` × famille « Procédures collectives » = 9509 ; natures en dev (dépôts de l'état des créances 6583, interdictions de gérer 605, faillites personnelles 453, plans de cession 396…). |
| Suppression de `rcs_changes_2025` | Vérifiée : table vide, sans écrivain, compteurs à 1 en prod | M6 ; `git grep -n -E "RcsChange2025::\|rcs_changes_2025" -- app routes bootstrap database/seeders` ne montre que des lecteurs. |

Toutes les autres commandes de preuve citées dans les fiches ont été relancées et rendent ce qu'elles
annoncent (dont `sed -n 1510,1514p` et `1458,1464p` de `CessionsRepository.php`, `sed -n '160,176p'`
de `CompanyQualifier.php`, `sed -n '238,240p;396p'` de `BodaccAnnouncementDisplay.tsx`,
`sed -n 202,204p`, `206,228p` et `270,275p` de `BodaccScanService.php`, `sed -n 148p` de
`BodaccScanYearCommand.php`, `sed -n 35,44p` de `ScanBodaccCommand.php`, `sed -n 89p` et
`grep -n -A5 "option('force')"` de `EnrichFromBoampCommand.php`, `sed -n '83p;180p'`
d'`AdminStatusService.php`, les `git grep` des rubriques Écrite par et Lue par).

## 2. Erreurs par fiche

### bodacc_scan (9)

**E1 — Dates de la reconstruction en UTC, sans le dire (Fiabilité (1)).**
- Texte fautif : « La reconstruction des vendeurs potentiels échoue chaque nuit depuis le 2026-09-04 (46 échecs après un dernier succès le 2026-09-03) » et « restent figées au 2026-09-03 ».
- Correction : « La reconstruction des vendeurs potentiels échoue chaque nuit depuis celle du 4 au 5 septembre 2026, pendant son `INSERT … SELECT` (`vendeur_potentiels_new` restée vide) : 46 échecs, dernier succès le 2026-09-04 à 00:45 Paris (`cron_runs` et `rebuilt_at` sont en UTC : 2026-09-03 22:45) » et « restent figées au 2026-09-04 00:45 Paris ».
- Preuve : `sed -n 92,94p bootstrap/app.php` → `dailyAt('00:45') ->timezone('Europe/Paris')` ; `grep -n "'ran_at'" app/Listeners/RecordCronRun.php` → `'ran_at' => now(),` avec `config/app.php:68 'timezone' => 'UTC'` ; mesure du matin : `rebuilt_at` `2026-09-03 22:45:00`, `vendeur_potentiels_new {"lignes":0,…}`. Enjeu : la fiche place la première ligne au nom long « le 2026-09-03 à 21:07 Paris » à côté d'un « dernier succès le 2026-09-03 » ; en heure de Paris, cette ligne précède le dernier succès (00:45 le 4), ce qui est justement l'hypothèse « nom masqué par la raison sociale, puis démasqué par le scan du 4 au soir ».

**E2 — Mécanisme de la réécriture et part déduite (Fiabilité (3)).**
- Texte fautif : « car le scan réécrit chaque nuit les 20 colonnes des annonces du mois courant et du précédent » ; « ont perdu nom, forme juridique et tranche d'effectif » ; « et jusqu'à 4579 SCI sont comptées comme vendeurs faute de forme juridique ».
- Correction : « car, chaque nuit, le scan réécrit les 20 champs de `parseAnnonce()` sur les 10000 annonces les plus récentes de chaque type du mois courant et du précédent » ; « ont perdu nom et forme juridique (mesurés), et tranche d'effectif (déduit du code) » ; « et jusqu'à 4579 SCI sont comptées comme vendeurs faute de forme juridique (causes déduites du code) ».
- Preuve : `sed -n 270,275p app/Services/BodaccScanService.php` (plafond de l'API, P1) ; P2 et P3 ne mesurent que `forme_juridique IS NULL` (et le nom par année) ; preuves § soir P7 : « Cause, déduite du code ».

**E3 — « sans NAF » s'applique à toutes les lignes (Fiabilité (4)).**
- Texte fautif : « affichent « — » comme nom sur 407646 lignes 2022-2023, sans NAF, »
- Correction : « affichent « — » comme nom sur 407646 lignes 2022-2023, et aucun NAF sur 321997 des lignes à réponse d'erreur, »
- Preuve : P2 `erreur_sans_naf` 158208 + 163789 = 321997 (`naf_vide` 2022-2023 : 322069), contre 407646 noms absents.

**E4 — Débit INPI attribué au seul cron (Fiabilité (9)).**
- Texte fautif : « et `bodacc:enrich-inpi` n'avance que de 45 à 850 SIREN par jour (5923 en 29 jours) »
- Correction : « et l'enrichissement INPI (cron `bodacc:enrich-inpi` et boutons des fiches, que la mesure ne sépare pas) n'avance que de 45 à 850 SIREN par jour (5923 en 29 jours) »
- Preuve : P5a compte `inpi_enriched_at` par jour, tous écrivains ; `CessionsEnrichmentController.php:44` et `VendeurEnrichmentController.php:33` l'écrivent aussi ; preuves § soir P5 : « le compte mêle le cron et les boutons des fiches ».

**E5 — Numéro d'annonce de la fiche vendeur (Fiabilité (10)).**
- Texte fautif : « les fiches cession et vendeur affichent « N° annonce A » »
- Correction : « la fiche cession affiche « N° annonce A » et la fiche vendeur « #B » »
- Preuve : `sed -n 710,714p resources/js/pages/ModuleCessions/CessionDetail.tsx` (libellé « N° annonce ») ; `sed -n 422,424p resources/js/pages/ModuleVendeur/VendeurDetail.tsx` → `#{s.numero_annonce}` ; les signaux vendeur sont des modifications, `B` sur toutes les lignes de dev (W1).

**E6 — Part des rectificatifs (Fiabilité (12)).**
- Texte fautif : « gonflé de 7.1 % par les rectificatifs »
- Correction : « dont 7.1 % viennent de rectificatifs et d'annulations (le volume en est gonflé de 7.6 %) »
- Preuve : Q9-6 (dev) : 756413802 / 10654504665 = 7.10 % du volume ; 756413802 / (10654504665 − 756413802) = 7.64 % de plus que le volume sans eux.

**E7 — #192 ne couvre pas la Corse (Fiabilité (14)).**
- Texte fautif : « n'ayant que les clés `01` à `95` — preuves Q4, Q9-8, § soir P2 — #192. »
- Correction : « n'ayant que les clés `01` à `95` — preuves Q4, Q9-8, § soir P2 — #192 pour l'outre-mer ; la Corse (`20`, absente de la carte des cessions) est à ajouter à son cadrage. »
- Preuve : `gh issue view 192` : « regroupent tous les DOM sous « 97 » … chaque DOM a son propre code département », rien sur la Corse.

**E8 — (16) n'est pas un défaut de fiabilité, et contredit le tableau des défauts.**
- Texte fautif : « (16) JSON brut lourd : 7.47 Go en texte (7.15 Go stockés) … — chantier B1 ci-dessous (#199). »
- Correction : retirer (16) de la Fiabilité ; reporter dans le Chantier B1 « 7.47 Go en texte (7.15 Go stockés) ; `inpi_raw` (544.23 Mo) hors chantier » ; et, pour suivre `fiches/defauts-scan-principal.md`, mettre à la place : « (16) Bascule d'année : à partir du 1er janvier 2027, décembre 2026 n'est plus relu et les annonces 2026 pas encore enrichies n'ont plus de cron, les années étant écrites en dur (supposé, non observable avant 2027) — preuves Q5, Q9-23 — #196 ».
- Preuve : gabarit « Fiabilité : <ce qui est faux ou douteux> » et consigne « Pas de défaut sans conséquence » ; `defauts-scan-principal.md` : son défaut 16 est la bascule 2027 (#196), et son § Écarts dit « La taille des JSON et le recouvrement … ne sont pas des défauts : déplacés dans « Chantier B1 » ».

**E9 — Chantier B1 : caches rangés à tort parmi les lecteurs du JSON.**
- Texte fautif : « Synthèse et Analyse sectorielle réchauffées par `cessions:warm-marche` et `cessions:warm-analyse`, page Admin) »
- Correction : « Synthèse, Analyse sectorielle et page Admin seulement par le NAF que la passe B de `bodacc:fix-naf` reprend dans `sirene_raw` : aucune de leurs requêtes ne lit le JSON) »
- Preuve : `git grep -n -E "bodacc_raw|sirene_raw" -- app/Repository/CessionsRepository.php` → lignes 516-552 (`getSignaux`, sans appelant), 619-621 (`getAcquereurs`, sans appelant), 1460-1478 (`buildFilteredQuery`), 1718 (`getSignauxParSiren`) ; rien dans `getSyntheseData`, `getAnalyseData`, `getComparaison*`, que réchauffent `WarmMarcheCommand` et `WarmAnalyseSectorielleCommand` ; `git grep -c -E "bodacc_raw|sirene_raw" -- app/Services/AdminStatusService.php` → aucune ligne.

### bodacc_announcements (8)

**E1 — « n'entrent jamais » n'est pas mesuré (Fiabilité (2)).**
- Texte fautif : « des procédures publiées n'entrent jamais (fiche, chronologie, score) »
- Correction : « une partie des procédures publiées n'entre pas par le scan (fiche, chronologie, score ; part non mesurée, que #292 mesure ; d'autres chemins créent aussi des entreprises) »
- Preuve : chaque annonce repasse dans 7 fenêtres (`--days=7`, `ScanBodaccCommand.php:17`) ; autres écrivains (visite, widget, enrichissement vendeur, § Écrite par) ; la fiche `bodacc_sync_queue` (1) écrit elle-même « supposé : d'autres chemins créent aussi des entreprises ».

**E2 — Borne de date différente des deux autres fiches (Fiabilité (2)).**
- Texte fautif : « 49 des 64 scans depuis le 2026-08-17 »
- Correction : « 49 des 64 passages du 2026-08-18 au 2026-10-20 »
- Preuve : M8 (`WHERE h.created_at >= '2026-08-17 15:00:00'`) : premier passage, 203, le 2026-08-18 ; les fiches `bodacc_sync_queue` et `scan_histories` écrivent « depuis le 2026-08-18 ».

**E3 — La famille d'avis est lue, mais n'est pas un critère (Fiabilité (3)).**
- Texte fautif : « la famille d'avis n'est pas lue »
- Correction : « la famille d'avis n'est pas un critère (son libellé n'entre que dans le texte où sont cherchés les mots-clés, et « Procédures collectives » n'en contient aucun) »
- Preuve : `sed -n 147,154p app/Services/Company/CompanyQualifier.php` → `$fullText = implode(' ', [$type, $typeLib, $familleLib, $content]);` ; mots-clés l. 14-29.

**E4 — Le tri se fait à la lecture, pas à la publication (Fiabilité (3)).**
- Texte fautif : « celles publiées depuis le 2026-03-17 ne sont plus gardées »
- Correction : « celles qu'une synchronisation lit depuis le 2026-03-17, quelle que soit leur date de publication, ne sont plus gardées »
- Preuve : `sed -n 634,637p app/Repository/CompanyRepository.php` (`continue` à l'écriture).

**E5 — Nom « N/A » non mesuré en prod (Fiabilité (1)).**
- Texte fautif : « au SIREN vide et au nom « N/A » (id 7) »
- Correction : « au SIREN vide (id 7 ; nom « N/A » en dev, PM1 ne sort pas le nom) »
- Preuve : `grep -n -A3 "^SELECT 'PM1'" database/audit/complement-annonces.sql` (id, dates, comptes seulement) ; preuves Q8 (dev : `name = 'N/A'`).

**E6 — Attribution des 6346 reprises tirée de la dev (Fiabilité (4)).**
- Texte fautif : « et laissent 6346 entreprises repasser chaque jour dans `enrich:boamp` »
- Correction : « et laissent 6346 entreprises (en dev, celles qui n'ont que des `other` ou des lignes sans catégorie ; composition non mesurée en prod) repasser chaque jour dans `enrich:boamp` »
- Preuve : PM8a ne sort pas la composition ; `procedure_timeline.md` Q5 (dev : « other 6344 · NULL 1 »).

**E7 — Rôle ambigu.**
- Texte fautif : « avant, toutes les familles d'avis, gardées en catégorie `other` »
- Correction : « avant, toutes les familles d'avis, celles hors procédure étant gardées en catégorie `other` »
- Preuve : PM3 (catégories `liquidation`, `judicial_recovery`, `safeguard` créées dès le 2025-12-04 ; `other` du 2025-11-30 au 2026-03-08).

**E8 — Chantier : les doublons recoupent la purge.**
- Texte fautif : « des 31 lignes sans catégorie ni contenu et des 294 doublons »
- Correction : « des 31 lignes sans catégorie ni contenu et des 294 lignes en double (une par groupe, en gardant le plus petit `id` ; en dev, 206 de ces groupes sont des `other` déjà dans la purge, 88 des procédures) »
- Preuve : PM2 (294 groupes, 294 lignes en trop) ; `bodacc_announcements.md` § soir PM2 (dev : 80 `liquidation`, 8 `judicial_recovery`, 206 `other`).

### bodacc_scan_jobs (3)

**E1 — 682967 n'est pas le total publié (Fiabilité (4)).**
- Texte fautif : « « 682967 annonces » (total annoncé par l'API) »
- Correction : « « 682967 annonces » (somme des totaux annoncés par l'API à chaque passage, 25 % de plus que les 544233 modifications publiées en 2025) »
- Preuve : `grep -n "increment('total_records_found'" app/Services/BodaccScanService.php` → l. 137 (ajoute `nhits` à chaque première page de mois, passage après passage) ; API 2025, modifications : 544233 (`bodacc_scan.md` Q7) ; 682967 / 544233 = 1.255 ; `bodacc_scan.md` Q7 : « ils cumulent plusieurs passages et ne mesurent pas la couverture ». Même erreur dans `defauts-scan.md`, n° 8 (« 682967 annoncées »).

**E2 — La remise à zéro de `--force` ne passe pas par `scanYear()` (Écrite par).**
- Texte fautif : « tous deux par `BodaccScanService::scanYear()` »
- Correction : « tous deux par `BodaccScanService::scanYear()`, sauf la remise à zéro de `--force`, faite par la commande »
- Preuve : `sed -n 196,201p app/Console/Commands/BodaccScanYearCommand.php` (`BodaccScanJob::where(…)->update([… 'total_pages' => null, 'total_records_found' => 0])`).

**E3 — `updated_at` avance même en cas d'échec (Fiabilité (5)).**
- Texte fautif : « seul `updated_at` avançant »
- Correction : « seul `updated_at` avançant, même quand la passe échoue (restauration en `finally`) »
- Preuve : `sed -n 219,228p app/Services/BodaccScanService.php` (`BodaccScanJob::whereKey(…)->update($snapshot)` dans le `finally`, qui ajoute `updated_at`).

### bodacc_sync_queue (0)

Aucune erreur de fait : chiffres (M5, M6, M8), code et rattachement vérifiés. Une remarque de forme
(§ 5, F4).

### scan_histories (2)

**E1 — La cause supposée ne dit pas comment le schéma est arrivé en prod (Fiabilité (1)).**
- Texte fautif : « (supposé : ajouté par MySQL 5.7, qui tournait en dev à la création de la table, le 2025-12-04) »
- Correction : « (supposé : ajouté par MySQL 5.7, qui tournait en dev à la création de la table le 2025-12-04, puis passé en prod avec le dump de la base locale, `DEPLOY.md`) »
- Preuve : `scan_histories.md` Q1 (`docker-compose.prod.yml` créé le 2025-12-21 en `mysql:8.0`, première ligne de prod le 2025-12-04, « la prod a reçu ce schéma avec un dump de la base locale », supposé).

**E2 — Durées nulles comptées comme renseignées (Couverture).**
- Texte fautif : « toutes les colonnes à 100 % sauf `completed_at` (228 sur 266) et `error_message` (0) »
- Correction : « toutes les colonnes à 100 % sauf `completed_at` (228 sur 266) et `error_message` (0) ; `duration` vaut 0 sur 24 passages, tous sans fin »
- Preuve : M3 `duree_nulle` 16 + 2 + 6 = 24 (mois 2025-12, 2026-01, 2026-03).

### procedure_timeline (2)

**E1 — Attribution du retard au `chunk()` (Fiabilité (2)).**
- Texte fautif : « 192 ont attendu un à trois passages et 8 ne sont toujours pas traitées (non mesuré en prod) »
- Correction : « 192 ont attendu un à trois passages et 8 ne sont toujours pas traitées (non mesuré en prod ; que tout ce retard vienne du `chunk()` est supposé) »
- Preuve : `procedure_timeline.md` Q3 : « que tout ce délai vienne de là est supposé ».

**E2 — Absence de l'événement mesurée en dev seulement (Fiabilité (1)).**
- Texte fautif : « ont reçu depuis une procédure collective, absente de leur chronologie »
- Correction : « ont reçu depuis une procédure collective, que leur chronologie n'a pas lue (absence de l'événement mesurée en dev : 1812 procédures, preuves Q5) »
- Preuve : AJ3 ne compare que des dates ; `procedure_timeline.md` Q5 (dev : 1812 procédures sans l'événement de leur catégorie).

### difficulty_reasons (2)

**E1 — Le 2026-09-18 est la limite de conservation, pas le début (Fiabilité (2)).**
- Texte fautif : « 66 depuis le 2026-09-18 »
- Correction : « 66 journaux conservés, dont le plus ancien, du 2026-09-18, marque la limite de conservation de `logs:purge` : le début des échecs est inconnu »
- Preuve : `sed -n 519,520p bootstrap/app.php` (`logs:purge --days=30 --execute`, dimanche 04:30 : purge du 2026-10-18, borne au 2026-09-18) ; `difficulty_reasons.md` § soir PM8b : « que les échecs soient plus anciens est supposé ».

**E2 — Défaut manquant : `enrich:legifrance` saute aussi des entreprises.**
- Texte à ajouter en fin de Fiabilité : « ; (8) Entreprises sautées : comme `enrich:boamp`, `enrich:legifrance` parcourt par `chunk(100)` un ensemble que chaque succès réduit ; en dev, des 373 entreprises apparues le 2026-10-13, 157 n'ont été analysées qu'au deuxième ou au troisième passage (non mesuré en prod ; attribution au `chunk()` supposée) — `sed -n 89p app/Console/Commands/EnrichFromLegifranceCommand.php`, preuves Q5 — ticket à créer, avec le défaut (2) de `procedure_timeline` »
- Preuve : `sed -n 89p app/Console/Commands/EnrichFromLegifranceCommand.php` → `$query->chunk(100, …)`, sur le filtre `whereDoesntHave(… 'success')` des l. 46-51 ; `difficulty_reasons.md` Q5 : « 2026-10-13 216 · 2026-10-16 61 · 2026-10-19 96 ».

### rcs_changes_2025 (1)

**E1 — Une relation déclarée n'est pas un lecteur (Lue par).**
- Texte fautif : « page Admin (compte, `AdminStatusService`), relation `CsvImport::rcsChanges()` »
- Correction : « page Admin (compte, `AdminStatusService`) ; relation `CsvImport::rcsChanges()` déclarée mais jamais appelée »
- Preuve : `rcs_changes_2025.md` Q2 : `git grep -n -e '->rcsChanges' -e "'rcsChanges'" -- app resources routes` → vide.

## 3. Q10 : ce que casse chaque chantier B1

Recherche faite sur `app`, `routes`, `bootstrap`, `config`, `database` (migrations, seeders,
fabriques), `resources/js`, `tests`, les `Cache::remember`, les commandes `*:warm`, les crons de
`bootstrap/app.php`, `RebuildVendeurPotentielsCommand`, `AdminStatusService` et `deploy.sh`.

### 3.1 Purge restreinte de `bodacc_announcements`

Juste et vérifié : graphe Analytics (`AnalyticsRepository::getTimelineData`, cache 5400 s réchauffé
toutes les 30 min par `analytics:warm`) ; jeu « plan de cession » et ses trois caches de 1800 s, sans
réchauffage (`VendeurRepository.php:1250`, `:1268`, `:1670`, plus `checkHasPlanCession` sans cache) ;
tribunal et RG de `CompanyEnrichmentController` ; sélection `whereHas` des deux enrichisseurs ;
1861 événements et 6 raisons sans source ; scores au seul recalcul forcé ; valorisation à 01:00 ;
aucune clé étrangère vers la table ; aucune sauvegarde ; l'écrivain ne recrée pas les `other`. Ni
`RebuildVendeurPotentielsCommand`, ni `AdminStatusService` (libellés seulement), ni seeder, ni
fabrique ne lisent la table ; les tests ne font que simuler l'API.

Oublié :
1. L'index unique change le comportement de l'écrivain. `updateOrCreate` par la relation
   (`CompanyRepository.php:642`) lit puis insère, sans transaction ni verrou
   (`sed -n 596,660p app/Repository/CompanyRepository.php | grep -c -E "transaction|lock"` → 0) :
   deux synchronisations du même SIREN qui se croisent (scan de 11:00, visite `/entreprise/{siren}`,
   `SyncCompanyJob`) lèveront l'erreur 1062 au lieu d'écrire un doublon. La visite n'attrape que les
   erreurs HTTP (`sed -n 87,100p app/Http/Controllers/Company/CompanyController.php`,
   `catch (RequestException|FatalRequestException …)`) : page d'erreur 500 ; le scan passe le SIREN
   en `failed`. À prévoir avec l'index (pas `insertOrIgnore`, qui change aussi les autres erreurs
   strictes en avertissements, `CLAUDE.md`).
2. Ordre avec la chronologie : requalifier les 9509 en procédures (ticket 9 du § 4.3) avant de
   corriger l'extraction des événements (ticket 6) fera produire, au recalcul (ticket 8), un
   « Jugement de … » par acte (défaut (3) de `procedure_timeline`). Ordre : 6, puis 9, puis la purge.
3. Une partie des 9509 et des lignes « plan de cession » est chez l'entreprise au SIREN vide (en dev,
   119 lignes `other` « plan de cession » chez elle, `bodacc_announcements.md` Q10) : à requalifier
   et à rendre à leur SIREN (ticket 1), pas seulement à requalifier.
4. Ce qui reste aux 6489 entreprises qui sortent de la sélection (dev) : 170 chronologies,
   2 raisons et 2269 valorisations anciennes de non-cibles, que `valuation:calculate --only-targets`
   ne refait pas et que rien ne supprime : à trancher avec la purge.
5. Exécution : une migration tournerait pendant la coupure de `deploy.sh` (étape 5, après le
   `down`) ; une commande, hors 11:00-11:45, 13:00, 14:00 et du `companies:purge` du 1er du mois à
   03:30, qui supprime aussi par cascade.
6. Aucun test ne couvre l'index ni la purge : en ajouter un (deux annonces de même `external_id`
   pour une entreprise).

### 3.2 Purge de `bodacc_sync_queue`

Juste et vérifié : seuls `BodaccScanner` et `ScanBodaccCommand` écrivent et relisent la table, et
seulement pour le passage courant (`forScan`) ; tuile Admin par `fetchTableCounts()` (cache 600 s,
`admin:warm-status`) ; clé étrangère de la file vers `scan_histories`, que la purge ne touche pas ;
ADR-003 ; cron à `->timezone('Europe/Paris')` hors 11:00-11:45 ; préalable D12. Aucun test, cache
`*:warm` ni écran ne lit les lignes passées.

Oublié :
1. `AdminStatusService::buildCrons()` (l. 428-451) liste les crons en dur : le nouveau n'y
   apparaîtra pas (`monitor:cron-digest` le verra, il lit `$schedule->events()`,
   `CronDigestCommand.php:52`).
2. Une mise en œuvre sans nouvelle commande existe : `Prunable` sur `BodaccSyncQueue` et un
   `model:prune` planifié (choix, pas une casse).

### 3.3 Suppression des trois colonnes vides de `procedure_timeline`

Juste et complet. `git grep -n -E "procedure_type|related_officer_id|source_url" -- app resources/js tests`
ne rend, pour cette table, que les trois lignes du `$fillable` ; les autres occurrences sont des
colonnes homonymes (`companies.procedure_type`, `company_officers`, `financial_data`) ;
`CompanyEnrichmentController` ne renvoie que des champs nommés ; les tests n'insèrent que
`company_id`, `event_type`, `event_date`. Seule précision utile : la clé à retirer d'abord s'appelle
`procedure_timeline_related_officer_id_foreign` (`dropForeign` avant `dropColumn`).

### 3.4 Suppression de `difficulty_reasons.source_url`

Juste et complet : aucun écrivain, aucun lecteur (`git grep -n source_url -- app resources/js tests`
ne vise que d'autres modèles), absente du `$fillable`, de la fiche et des tests ; `detected_date`
gardée par #298, qui ne touche que le modèle (la fiche lit déjà la colonne).

### 3.5 Suppression de `rcs_changes_2025`

Juste pour l'essentiel (lecteurs PHP, page Entreprises, fiche cession, compte de `StatsController`,
ligne du `UNION` d'`AdminStatusService` à retirer avec la table ; `deploy.sh` fait `down`, migre,
puis relance `scheduler` et `queue`, donc aucun ancien code ne lit la table supprimée).

Oublié (à nommer pour que la livraison compile et que rien ne reste mort) :
1. Clés JSON qui disparaissent : `rcs_changes` de `/api/module-cessions/stats`
   (`StatsController.php:61`, sans appelant front) et `rcs` du tableau `signaux`
   (`CessionsRepository.php:1778`), lu par `SignauxSection` (`...signaux.rcs`).
2. Signature de `CessionsRepository::buildFilteredQuery()`, qui rend `[$bodaccQuery, $rcsQuery]` à
   ses deux appelants (`EntreprisesController.php:59` et `:140`).
3. Types front : `CessionDetail.tsx` (interface `RcsChange` l. 115, `source: 'bodacc' | 'rcs'`
   l. 126, prop `rcs_changes` l. 152 et 348, branches `s.source === 'rcs'` l. 305 et 314) et
   `Entreprises.tsx` (`source: 'BODACC' | 'DataInfogreffe'` l. 62) ; à contrôler par
   `docker compose exec -T node npm run types`.
4. Branche morte `cession.source === 'DataInfogreffe'` (`CessionDetail.tsx:510`), jamais vraie :
   `bodacc_scan.source` vaut `bodacc_<année>`.

### 3.6 Rétention du JSON brut de `bodacc_scan`

Juste : les écrivains (`bodacc:scan-year`, `bodacc:enrich-sirene`, `bodacc:reenrich-cession-naf`,
bouton SIRENE), la plupart des lecteurs de `bodacc_raw` et de `sirene_raw`, les préalables (a) à (f).

Faux : Synthèse, Analyse sectorielle et Admin ne lisent pas le JSON (E9).

Oublié :
1. Deux clés à extraire avant de vider `bodacc_raw`, absentes de la liste (d) :
   `listeprecedentproprietaire`, seule source du cédant d'une cession (défaut (11) de la fiche,
   ticket 11 du § 4.3, #200 et #197), et `numeroannonce`, seul vrai numéro d'annonce (défaut (10)).
   Sans elles, ces correctifs n'ont plus de source.
2. Effet sur les scores vendeur de (e) : passer de `LOWER(bodacc_raw) LIKE` à une colonne change le
   classement des signaux du recalcul à la demande (+22.3 % de « direction » en dev, Q9-12) et peut
   changer qui reçoit les 12 points de dissolution : prévoir `vendeur:calculate-scores --force`, puis
   une reconstruction de `vendeur_potentiels`.
3. Modèles : `BodaccScan` (`bodacc_raw` dans `$fillable`, casts `array` de `bodacc_raw` et
   `sirene_raw`) et `BodaccScan2025` (même table).
4. Tests : `tests/Unit/Services/BodaccScanServiceTest.php:324` (`assertNotNull($record->sirene_raw)`)
   et `:344`, `tests/Feature/Scoring/ScorersGoldenTest.php:325`,
   `tests/Feature/Scoring/VendeurScoresHorsScorerTest.php:37`, `tests/Support/BodaccPayload.php`.
5. Écrivain oublié : `bodacc:backfill` (manuel, par `scanYear()`) écrit `bodacc_raw` comme le cron.
6. Code mort qui lit le JSON : `CessionsRepository::getSignaux()` (l. 516-552) et `getAcquereurs()`
   (l. 619-621), sans appelant (`git grep -n -E "getSignaux\(|getAcquereurs\(" -- app routes resources tests`
   ne rend que leurs définitions) : à supprimer, sinon ils casseraient au premier appel.
7. Requêtes d'audit versionnées qui lisent le JSON : `complement-bodacc-scan.sql` (P2, P4c, P7) et
   `complement-bodacc.sql` (mesure 1).
8. Préalables absents :
   - aucune sauvegarde de la prod (#125 abandonnée) : `sirene_raw` ne se relit qu'à l'API, au débit
     des crons (~1677 SIREN par heure, donc des semaines), `bodacc_raw` qu'en rescannant, sous le
     plafond de 10000 annonces par mois (#297) ;
   - vider une colonne ne rend pas la place au disque sans reconstruire la table (14 Go :
     `OPTIMIZE TABLE` ou `ALTER TABLE … FORCE`, autant d'espace libre, verrou de métadonnées) ;
   - exécution par lots, hors 21:00-21:20 (scan), 23:30-06:00 (enrichissements SIRENE, scores et
     reconstruction vendeur 00:30-00:45, INPI 05:00, `fix-naf` 06:00) et 16:00
     (`reenrich-cession-naf`) ;
   - ordre avec #297 : son rattrapage (environ 4 fois plus de lignes) écrirait autant de JSON ;
     décider la rétention avant (son corps le prévoit), ce que la fiche ne dit pas.
9. `inpi_raw` (544.23 Mo), lu par la fiche cession et la passe C de `fix-naf` : dire qu'il est hors
   chantier.

## 4. Rattachements et doublons

### 4.1 Les issues citées couvrent-elles le défaut ?

Lues : #192, #194, #196, #197, #198, #199, #200, #202, #204, #292, #296, #297, #298.

| Défaut | Issue citée | Couvre ? |
|---|---|---|
| bodacc_scan (1) | #296 | Oui, c'est son objet ; sa cause y est « non vérifiée » : y ajouter la cause probable et la requête P8. |
| bodacc_scan (2) | #297 | Oui ; y ajouter janvier à juillet 2026 et les jours de plus de 10000 annonces. |
| bodacc_scan (8), (9) | #194 | En partie : il traduit `RoleDirigeant::CODES` et vise le débit INPI, pas les lecteurs de `bodacc_scan`, qui n'appellent pas `RoleDirigeant`. À étendre. |
| bodacc_scan (11) | #200 | Pour les pages Cessions seulement (« données fausses, SIREN de l'acquéreur ») ; l'exclusion vendeur est un ticket à part. |
| bodacc_scan (14) | #192 | Outre-mer seulement ; Corse à ajouter (E7). |
| bodacc_scan, défaut 16 du tableau | #196 | Oui (années en dur, crons compris). |
| L1 (Entreprises) | #200, #196 | Oui ; l'export sans limite est aussi listé dans #204. |
| L3 (Admin : NAF, crons) | #200 | Non : « Revoir partie admin » est une note de design ; ce sont des comptes faux, à mettre avec N11. |
| L4 (vue d'ensemble Cessions) | « nouveau ticket » | Faux : #204 le liste mot pour mot (« La vue d'ensemble du Module Cessions se calcule dans la requête HTTP … sans commande de réchauffage ») ; le pourcentage relève de #200. |
| L8 | #194 | En partie (âge du dirigeant). |
| L9 (98x) | #192 | Oui pour 98x ; l'export sans code postal : ligne d'`AMELIORATIONS.md`. |
| L10 | nouveau | Oui, rien ne le couvre (#296, Hors périmètre : « aucune issue ne la prévoit encore »). |
| annonces (1) | #192 | La cause oui ; mais c'est une fonction cassée qui abîme les données chaque jour, dans une issue « à cadrer » de phase D : à découper en ticket immédiat, reprise des 102033 annonces comprise (`CLAUDE.md`, « fonction cassée »). |
| annonces (2) | nouveau (N1) | Oui, ni #297 (Hors périmètre : `bodacc:scan`) ni #292 (« Corriger un écart … hors périmètre »). |
| annonces (4), (8) ; chronologie (7) ; raisons (7) | #199 | Oui (chantiers B1). |
| annonces (5), (11) | #204 | Oui, (11) mot pour mot. |
| chronologie (1), raisons (3) | « #196 ne couvre pas » | Lecture juste : #196 ne cite que `scoring:calculate`. Même invariant de `CLAUDE.md` (passe `--force` à planifier) : lier N7 à #196. |
| raisons (1) | #298 | Oui. |
| jobs (4) | #297 | Oui. |
| rcs (1) | #199 | Oui pour le correctif ; mais la gravité « fonction cassée » du tableau est trop forte (option qui n'a jamais rien rendu, table jamais remplie) : « option sans effet » ; sinon il faudrait proposer de masquer l'option tout de suite. |

Erreurs dans les tableaux eux-mêmes : `defauts-scan.md` n° 8 (« 682967 annoncées », voir jobs E1) ;
`defauts-scan-principal.md`, T1 : « c'est aussi ce qui démasque les noms trop longs du défaut 1 » est
inversé (le scan démasque, T1 remasquerait ; #296 doit tronquer le nom de toute façon) ;
`defauts-annonces.md` : A1 est « fonction cassée » mais n'est pas dans la liste « à proposer tout de
suite » (N1, N4, N9).

### 4.2 Doublons entre les trois tableaux

| Tickets | Décision |
|---|---|
| N1 (annonces) = D12 (scan n° 1 et 2) | Fusion dans D12 : même défaut, même code. |
| T4 (vrai numéro d'annonce) et T1 | Fusion : même fonction `parseAnnonce()`, même reprise depuis `bodacc_raw`. |
| T2 et T1 | Frontière à fixer : T1 reprend localement depuis `sirene_raw` les 75946 noms vides à réponse valide ; T2 ne garde que le réenrichissement par l'API des 407568 réponses d'erreur. |
| L2 (bouton « Enrichir SIRENE ») et T2 | Fusion : même `enrichWithSirene()`, qui ne rend aucun statut. |
| N11 (Admin) et L3 (Admin) | Fusion : même `AdminStatusService`. |
| Scan n° 9 (rafraîchissement silencieux) et L10 (`cron_runs`) | Fusion : supervision des tâches planifiées. |
| T3 (`cessions:classify`) et #196 | Rattacher à #196 (tâche planifiée manquante), si le module Cessions reste (#200). |
| T6 et #200, T7 et #297 | Rattacher (les tableaux le proposent déjà en option). |
| Jobs n° 5 à 7 et #297 | Rattacher au cadrage de #297 : même service, et son rattrapage réécrit ces lignes. |
| N6 et #198 | Cadrer ensemble : même DTO `BodaccAnnouncementDto`, même relecture des annonces. |
| N7 et #196 | Ticket à part, lié à #196 (même invariant). |
| T4 et N6 | Pas de fusion : tables et écrivains différents ; renvoi croisé. |

### 4.3 Liste finale des tickets à créer, par urgence

À traiter avant tout : #296 (déjà ouverte, module Vendeur figé). Les tickets 1 à 5 sont à proposer
tout de suite (`CLAUDE.md` : fonction cassée, ou ticket planifié bloqué pour le 3).

| # | Titre | Défauts couverts | Gravité |
|---|---|---|---|
| 1 | Rendre à leur entreprise les annonces d'un SIREN dont l'appel INSEE échoue (à découper de #192) | annonces (1) | Fonction cassée, chaque jour (42 à 50 % des annonces créées depuis mai) ; avant ou avec le 2 |
| 2 | D12 — Garder toutes les procédures collectives repérées par le scan BODACC quotidien | file (1), journal (2), annonces (2) | Fonction cassée, chaque jour (environ 9 SIREN sur 10) |
| 3 | Ne plus effacer chaque nuit les champs SIRENE des annonces BODACC, et reprendre noms et numéros d'annonce | bodacc_scan (3), (5), (6), (10), noms vides à réponse valide de (4) | Donnée détruite chaque nuit ; recherche par nom cassée ; bloque le chantier JSON ; lève la cause probable de #296 |
| 4 | Écrire sans échec les raisons « fraude » et « défaillance d'exploitation » | raisons (2) | Fonction cassée, chaque jour (2 entreprises) |
| 5 | Afficher le détail des procédures collectives sur la fiche entreprise | annonces (7) | Fonction cassée (affichage, 114438 procédures), sans attendre #202 |
| 6 | Tirer les événements de la chronologie de la nature du jugement | chronologie (3), (4), (5) | Donnée fausse affichée (fiche, score Reprise) |
| 7 | Ne plus tirer l'insolvabilité de la seule procédure | raisons (5) | Donnée fausse affichée (fiche, score, valorisation) |
| 8 | Recalculer chronologie et raisons quand une procédure arrive, sans sauter d'entreprise | chronologie (1), (2), raisons (3), (4), (8) ajouté | Donnée fausse qui s'accumule chaque jour ; après 6 et 7 ; lié à #196 |
| 9 | Qualifier les annonces BODACC par leur famille d'avis et requalifier les 9509 | annonces (3) | Donnée fausse affichée ; après 6, avant la purge B1 |
| 10 | Réenrichir les annonces 2022-2023 marquées enrichies sur un refus de l'INSEE | bodacc_scan (4), bouton « Enrichir SIRENE » (L2) | Donnée fausse affichée (407568 lignes) |
| 11 | Retirer de la population vendeur les cédants, pas les acquéreurs | bodacc_scan (11), partie vendeur | Donnée fausse affichée (vendeurs, scores) |
| 12 | Dater et borner le badge « Plan de cession » | annonces (6) | Donnée fausse affichée |
| 13 | Lire toutes les annonces BODACC d'une entreprise | annonces (9) | Donnée fausse (effet supposé) |
| 14 | Garder l'identifiant, le numéro et le tribunal des annonces de procédure | annonces (10), chronologie (6) | Donnée fausse affichée ; à cadrer avec #198 |
| 15 | Rendre juste le journal des passages du scan BODACC quotidien | journal (1), (3) | Donnée fausse affichée (Admin) ; après 2 |
| 16 | Rendre justes les comptes et la liste des crons de la page Admin | raisons (6), partie Admin de (2), L3 | Donnée fausse affichée |
| 17 | Rendre visibles les échecs des tâches planifiées | jobs (5), L10 | Interne |
| 18 | Écarter du score vendeur les dates de création SIRENE aberrantes | bodacc_scan (15) | Donnée fausse (score) |

Rattachés sans création : bodacc_scan (7) → #196 ; (12) → #200 ; (13) → #297 ; jobs (1) à (3) →
#297 ; L4 → #204 (et #200) ; (8), (9) → #194 à étendre ; (14) → #192 avec la Corse ; L9 → #192 pour
98x, export dans `AMELIORATIONS.md`.

### 4.4 Brouillon D12 (`issue-d12.md`)

Faits et commandes vérifiés (grep, `sed`, journal de dev à 45 rejets, M6, M8, ADR-003). À reprendre :
1. Dépendance manquante : la phase 2 range chez l'entreprise au SIREN vide les annonces de tout SIREN
   dont l'appel INSEE échoue (`InseeService::fetch()` ne teste pas le statut et Saloon ne lève rien ;
   le `catch` du 429 de `ScanBodaccCommand.php:137` ne voit donc jamais ce cas). Avec dix fois plus de
   SIREN au même rythme de 500 ms, il y en aurait dix fois plus (aujourd'hui 42 à 50 % des lignes
   créées chaque mois). Ajouter le ticket 1 aux Dépendances, ou le ralentissement de la phase 2 au
   premier commit.
2. « Laravel 12 change un `upsert()` à liste vide en `INSERT` simple » : écrire « Laravel (12.39 ici)
   traite un `upsert()` à liste vide comme un `INSERT` simple » ; ce n'est pas un changement de
   version.
3. Calée sur `--delay=2000`, la phase 2 (environ 3 h 15 pour 5856 SIREN) chevaucherait
   `enrich:boamp` (13:00) et `enrich:legifrance` (14:00) : une entreprise synchronisée après leur
   passage attend le lendemain. À dire dans « Reste à trancher ».
4. Hors périmètre à compléter : « Annonces rangées chez l'entreprise au SIREN vide : ticket 1 ».

## 5. Forme

- **F1 — Gabarit de l'en-tête sans « Preuves ».** Les 8 sections ont 11 lignes, rubriques dans
  l'ordre, une fois chacune, sans séparateur de milliers ni ligne `### ` parasite (contrôlé par
  script). Mais la 10e rubrique, « Preuves », n'existe pas dans le gabarit (`sed -n 11,21p audit-base.md`) :
  y ajouter, dans le bloc indenté, `    - Preuves : \`database/audit/preuves/<table>.md\``, sinon
  D1d à D1f ne la reprendront pas.
- **F2 — Phrases trop longues.** La Fiabilité de `bodacc_scan` fait 7991 caractères, son Chantier
  B1 environ 1900, celui de `bodacc_announcements` environ 1700. Réécritures proposées :
  - (1) : « (1) Module Vendeur figé : la reconstruction nocturne des vendeurs potentiels échoue depuis la nuit du 4 au 5 septembre 2026 (46 échecs ; dernier succès le 2026-09-04 à 00:45 Paris), pendant son `INSERT … SELECT`. Cause probable, non prouvée : 3 modifications de la fenêtre de 24 mois ont un nom de plus de 255 caractères (401 au plus) que la reconstruction copie sans le couper dans une colonne de 255, refusé par MySQL en mode strict (il rejette au lieu de tronquer) ; ces noms, tirés de `commercant`, étaient cachés par la raison sociale SIRENE jusqu'à ce que le scan du soir l'efface (défaut (3)) ; message d'erreur à lire dans le log de prod. Les pages Vendeurs, Analyse et Dashboard vendeur et la couche vendeurs de la carte d'accueil montrent l'état du 2026-09-04 — preuves § soir P4 — #296. »
  - (3) : couper en deux phrases, mécanisme puis effet (texte d'E2), et « Effet sur la table des vendeurs du 2026-09-04 : … ».
  - Chantiers B1 : une phrase « touche : … », une phrase « préalables : (a) … », une phrase « n'en fait pas partie : … ».
- **F3 — Jargon à expliquer en quelques mots à la première occurrence** : mode strict (MySQL refuse
  une valeur trop longue ou hors liste au lieu de la tronquer) ; erreur 1062 (doublon refusé par
  l'index unique) ; `upsert` à liste vide (écriture qui devient un simple ajout) ; ENUM (liste fermée
  de valeurs) ; « pagine par décalage » (`offset` : la page suivante saute les lignes sorties de la
  liste) ; regex gloutonne (motif qui prend du premier « { » au dernier « } ») ; cascade de clé
  étrangère (suppression des lignes filles avec la ligne mère) ; `null` JSON ; `COALESCE`.
- **F4 — `bodacc_sync_queue` (1)** : « ou plus haut dans la même page » → « ou présent deux fois
  dans la même page de 100 annonces ».
- **F5 — `difficulty_reasons` (5)** : « donne `insolvency` à 95 % » → « donne `insolvency` avec
  95 % de confiance ».

## 6. Trouvaille hors D1c (pour D1d, #289)

La qualification des entreprises (`CompanyQualifier::qualifyFromBodacc()`) cherche aussi
`liquidation` en sous-chaîne : une « liquidation amiable » d'une modification fait une cible en
`health_status = 'liquidation'`. Indice en dev, cause à départager avec les annonces rangées chez
l'entreprise au SIREN vide : 2788 des 44780 cibles n'ont aucune annonce de la famille « Procédures
collectives », dont 2660 en `liquidation`.
`SELECT COUNT(*), SUM(NOT EXISTS (… a.content LIKE '% | Proc_dures collectives | %')), SUM(c.health_status = 'liquidation' AND NOT EXISTS (…)) FROM companies c WHERE c.is_target = 1 AND c.deleted_at IS NULL;`
→ `44780 2788 2660` (dev, lecture seule). Le correctif D12 ferait entrer dix fois plus de SIREN par ce
chemin.
