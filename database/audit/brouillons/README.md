# Brouillons de l'audit D1c (#288)

Décision de l'utilisateur du 2026-10-22 : aucune réparation ni création d'issue avant la fin des
audits D1d à D1f ; tout se décide avec la synthèse D1h (#293), par `/kickster:plan-chapitre`. Ces
fichiers gardent le travail déjà fait pour qu'il soit repris tel quel, sans recommencer.

| Fichier | Contenu |
|---|---|
| `D12.md`, `D13.md`, `D14.md` | Brouillons d'issues pour R2, R1 et R3 de `../reparations.md`, au gabarit de la méthode ; faits et critères vérifiés le 2026-10-22 sur dev. Numéros provisoires, non publiés. |
| `relecture-fiches-d1c.md` | Relecture neutre des fiches D1c (2026-10-21) : erreurs corrigées dans `audit-base.md`, ce que casse chaque chantier B1 (§ 3), rattachements et liste des tickets (§ 4). |
| ce fichier, § suivant | Relecture des trois brouillons par l'agent `kickster:revue-plan` (2026-10-22), à appliquer avant publication. |

## Relecture des brouillons (kickster:revue-plan, 2026-10-22)

Tous les critères des brouillons échouent aujourd'hui comme il le faut ; aucun doublon avec #194,
#196, #298. À corriger avant publication :

1. **D13 porte deux livrables** (correctif `InseeService::fetch()` + `enrichWithSirene()`, et
   reprise `bodacc:reattach-announcements`), mis en prod à des moments différents ; taille estimée
   ~450 lignes, pas ~280 (plafond 300). Couper : correctif (mécanique, ~80 lignes), puis reprise
   (décisionnelle, à recouper au-delà de 300 lignes).
2. **D13, règle de reprise incohérente** : l'étape 3 déplace 3329 `other` hors procédures vers une
   entreprise existante, le reste en supprime 21504 de même nature, et le Hors périmètre renvoie
   la purge des `other` à B1 (#199). Une seule règle selon la nature de l'annonce ; l'Après ne
   promet que les SIREN cités par une procédure.
3. **Numérotation** : le chiffre suit l'ordre d'exécution. Avec la coupe du point 1 : D12 correctif
   INSEE, D13 scan quotidien, D14 reprise des annonces, D15 champs SIRENE (vérifier à la création
   que ces numéros sont libres).
4. **D12** : le rattrapage des scans manqués demande du code (fenêtres de dates de `bodacc:scan`)
   absent des Fichiers et de la taille : en faire un ticket à part, après D12 en prod ; ajouter
   `bootstrap/app.php` si le délai devient une option du cron.
5. **Issues à éditer à la création** : #192 (retirer le point INSEE repris, déclarer le correctif ;
   partage `tests/Feature/IdentiteInseeTest.php`), epic #209 (« puis le défaut INSEE de D5 »),
   #297 (même `BodaccScanService.php` : déclarer le correctif INSEE et les champs SIRENE), #292
   (relever la mesure après la reprise des annonces), #199 (les champs SIRENE avant tout chantier
   sur le JSON brut).
6. **Epic** : le correctif INSEE, découpé de #192, se crée avec `--parent 209` ; rattachement des
   autres à décider.
7. **R3 incomplète** : le vrai numéro d'annonce (défaut (10) de `bodacc_scan`) n'est porté par
   aucun brouillon : créer R3 bis, ou couper R3 dans `../reparations.md`.
8. **Préviens-moi** : `.claude/kickster.md` veut qu'une action en production soit lancée par
   l'utilisateur lui-même, et que le déploiement passe par la PR preprod → main mergée par lui :
   écrire « lancée par toi » et ajouter ce merge dans « À la fin ».
9. **D12, critère 1** : il vise un commentaire ; viser le code :
   `git grep -c -E '^\s*\[\]\s*(//.*)?$' -- app/Services/Bodacc/BodaccScanner.php`.
10. **D12** : l'Après « la phase 2 suit le débit que tolère SIRENE » n'a pas de critère (par
    exemple `git grep -c -F 'usleep(500000)' -- app/Console/Commands/ScanBodaccCommand.php`).
11. **D13, critère 5** imprécis : attendre « les comptes de la requête du sort relancée le même
    jour, à l'unité ».
12. **D12** : taille plutôt ~200 lignes (tests avec `MockClient` BODACC et INSEE), sous le plafond.
13. **D12, Préviens-moi** : un scan juste peut montrer moins de 5 mots-clés (le premier mot-clé
    qui trouve un SIREN le garde) ; la preuve est le compte d'erreurs du journal (critère 3).

Dépendances après correction, sans cycle : D14 → #296 à garder (remplir `raison_sociale` cache les
noms trop longs, et le critère de prod de #296 passerait sans son correctif).
