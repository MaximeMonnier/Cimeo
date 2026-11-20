# Comparaison des procédures sur la prod (H7, #392)

Sortie : `database/audit/comparaison-procedures-prod.txt`, lancée le 2026-11-20 après le
déploiement de H1 à H6 (tag `deploy-20261120-111042`), depuis la machine de l'utilisateur :

```bash
ssh <serveur> "docker exec laravel-inertia-app-prod php artisan domaines:comparer procedures --echantillon=2000" > database/audit/comparaison-procedures-prod.txt
```

Échantillon : 2000 entreprises tirées au hasard parmi celles qui ont une annonce de procédure
(`ComparaisonProcedures::cles()`), 0 clé en erreur. Pour chacune, l'« ancien » est ce que l'ancien
code a écrit ; le « nouveau » est ce qu'écrirait le code de `app/Domaines/Procedures/` d'après les
annonces que le BODACC publie pour ce SIREN, dans une transaction annulée (ADR-011, banc de
comparaison). Les exemples cités sont ceux du rapport, relus en dev sur les mêmes entreprises.

Aucun écart ne vient d'un défaut du nouveau code : chacun s'explique par une réparation de
`database/audit/reparations.md` ou par la définition de l'ADR-012 (`DECISIONS.md`) et de
`METIER.md`.

## `is_target` — 935 différents sur 2000

Écart : dans les cinq exemples du rapport, comme dans les 40 d'une comparaison de dev sur 300
entreprises (`--exemples=40`), une cible de l'ancien code qui ne l'est plus. Cause : l'ancien code tenait pour
cible une entreprise d'après les mots du texte de ses annonces, sans lire la famille d'avis ni la
nature du dernier jugement. Exemples : clé 11975, dont la dernière annonce est un « Jugement de
clôture pour insuffisance d'actif » (2025-12-05) ; clé 14310, dont la seule « liquidation » est une
annonce de la famille « Modifications diverses » (liquidation amiable). Réparations R19 (famille
d'avis), R20 (règle de l'annonce la plus récente) et R91 (clôture) ; définition : `METIER.md`,
§ Cible, et ADR-012, « État de procédure » (cible = en procédure).

## `health_status` — 1124 différents sur 2000

Écart : `liquidation` ou `judicial_recovery` de l'ancien code devenus `unknown` (procédure close,
ou sans procédure collective), ou `in_difficulty` (sous plan). Exemples : clés 11975, 3407, 14310,
2390 (`liquidation` → `unknown`) ; clé 347843 (`judicial_recovery` → `in_difficulty`, dernier
jugement « Jugement de plan de redressement »). En dev, aussi `judicial_recovery` →
`liquidation` (clés 352224, 31111) : la base n'a que l'ouverture du redressement, le BODACC publie
ensuite la liquidation, que le scan de l'ancien code n'a pas lue. Cause : mêmes règles que
`is_target`, plus les valeurs de l'ADR-012 (`in_difficulty` sous plan, `unknown` close ou sans
procédure, jamais `healthy`), et les procédures manquées. Réparations R2, R13, R19, R20, R91 ;
définition : `METIER.md`, § Entreprise en difficulté.

## `procedure_date` — 1999 différents sur 2000

Écart : la date diffère presque toujours. Cause : l'ancien code posait la date de parution de
l'annonce ; l'ADR-012 pose la date du jugement qui fixe l'état, quelques jours plus tôt (clé
9912 : parution 2025-12-09, jugement 2025-12-04 ; clé 42655 : 2026-06-11 et 2026-05-26), et la
laisse vide quand la procédure est close (clés 11975, 3407). Définition : ADR-012, « État de
procédure » (`procedure_date`), règle de H3 (#388). La seule ligne identique n'est pas montrée
par le rapport (supposé : jugement et parution le même jour).

## `bodacc_announcements` — 1062 différents sur 2000

Écart : le plus souvent plus d'annonces dans le nouveau code, parfois moins. Plus : l'ancien code
ne lisait que les annonces repérées par son scan, par mot-clé et au plus 50 par SIREN, et
manquait des procédures publiées (clé 9912 : 1 → 2 ; clé 3407 : 3 → 5) ; il ne comptait pas les
annonces de la famille que ses mots-clés laissaient à `is_collective_procedure = 0` (clé 11975 :
« Dépôt de l'état des créances », 5 → 6). Moins : une annonce d'une autre famille que ses mots
avaient marquée procédure (clé 14310, « Modifications diverses » : 1 → 0 ; en dev, clé 18986,
l'entreprise « LA SAUVEGARDE », dont le nom faisait des 54 dépôts des comptes et modifications
autant de procédures : 54 → 0). Réparations R2, R9,
R13 ; définition : ADR-012, « Procédures » (une ligne par annonce de la famille `collective`).

## `procedure_timeline` — 1253 différents sur 2000

Écart : dans les deux sens. Cause : l'ancien code tirait les événements des mots du texte, une
annonce pouvant en donner plusieurs ou aucun, et ne recalculait pas la chronologie à l'arrivée
d'une procédure ; le nouveau donne un événement par jugement, son type tiré de la nature (clé
11975 : 6 → 4, ouverture, conversion, extension, clôture ; clé 347843 : 3 → 2, ouverture et
plan ; clé 42655 : 1 → 2). Réparations R6 et R8 ; définition : ADR-012, « Chronologie et
contact ».

## `difficulty_reasons` — 1709 différents sur 2000

Écart : presque toujours moins de raisons, souvent aucune. Cause : les raisons de l'ancien code
sont surtout déduites du seul type de procédure, sans date (source `bodacc`, extrait
« Liquidation judiciaire | Avis initial | … » pour `insolvency`, « Redressement judiciaire | … »
pour `liquidity_crisis` : clés 11975, 3407, 9912, 9303), ou tirées de « cessation des
paiements », qui définit la procédure. Le nouveau code ne garde qu'une raison qu'une phrase de
l'annonce révèle, datée de sa parution. Réparations R7 et R8 ; définition : ADR-012, « Raisons de
difficulté ».

## `annonces_siren_invalide` — 0 sur 2000

Aucune annonce lue au BODACC pour ces entreprises n'a un SIREN que le rattachement refuse : rien
ne sera écarté pour ce motif à la bascule.
