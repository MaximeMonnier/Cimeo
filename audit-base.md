# Audit de la base

État des lieux de chaque table de la base de production : rôle, commandes qui l'écrivent, pages
qui la lisent, volume, couverture des colonnes utiles, fiabilité et verdict. Il nourrit la refonte
de la base (B1, `BACKLOG.md`). Les volumes viennent de la mesure de la production du 2026-10-20
([`database/audit/mesures-prod-2026-10-20.txt`](database/audit/mesures-prod-2026-10-20.txt)),
faite par la requête en lecture seule
[`database/audit/mesures-base.sql`](database/audit/mesures-base.sql).

Chaque table a une section, sous sa famille ; les tickets D1c à D1f la remplissent sur ce gabarit :

    ### <table>
    - Famille : <D1c|D1d|D1e|D1f>
    - Volume (prod, AAAA-MM-JJ) : <n> lignes, <m> Mo
    - Rôle : …
    - Écrite par : <commandes, services> — `git grep …`
    - Lue par : <pages, commandes> — `git grep …`
    - Couverture : <colonnes utiles, % renseigné en prod>
    - Fiabilité : <ce qui est faux ou douteux, avec la mesure>
    - Verdict : garder | fusionner avec <table> | supprimer — <raison> (validé le AAAA-MM-JJ)
    - Chantier B1 : aucun | fusion | suppression | rétention du JSON brut | purge — <précision>

Règles d'écriture, que lisent les critères des tickets suivants :

1. Nombres sans séparateur de milliers : `15430`, pas `15 430`.
2. Seules les sections de table commencent par `### `.
3. Le gabarit ci-dessus reste en bloc indenté de 4 espaces : aucune de ses lignes ne commence donc
   par `### ` ni par `- `.

## Annonces BODACC (D1c)

### bodacc_scan
- Famille : D1c
- Volume (prod, 2026-10-20) : 1497024 lignes, 14163.52 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### bodacc_announcements
- Famille : D1c
- Volume (prod, 2026-10-20) : 342953 lignes, 224.86 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### bodacc_scan_jobs
- Famille : D1c
- Volume (prod, 2026-10-20) : 15 lignes, 0.05 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### bodacc_sync_queue
- Famille : D1c
- Volume (prod, 2026-10-20) : 96278 lignes, 17.55 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### scan_histories
- Famille : D1c
- Volume (prod, 2026-10-20) : 265 lignes, 0.05 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### procedure_timeline
- Famille : D1c
- Volume (prod, 2026-10-20) : 109470 lignes, 16.58 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### difficulty_reasons
- Famille : D1c
- Volume (prod, 2026-10-20) : 47639 lignes, 10.06 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### rcs_changes_2025
- Famille : D1c
- Volume (prod, 2026-10-20) : 0 lignes, 0.08 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

## Entreprises (D1d)

### companies
- Famille : D1d
- Volume (prod, 2026-10-20) : 411143 lignes, 260.28 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### company_officers
- Famille : D1d
- Volume (prod, 2026-10-20) : 576772 lignes, 138.98 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### financial_data
- Famille : D1d
- Volume (prod, 2026-10-20) : 353037 lignes, 70.19 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### company_documents
- Famille : D1d
- Volume (prod, 2026-10-20) : 0 lignes, 0.06 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### enrichment_logs
- Famille : D1d
- Volume (prod, 2026-10-20) : 1347387 lignes, 531.64 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### data_coverage_stats
- Famille : D1d
- Volume (prod, 2026-10-20) : 0 lignes, 0.03 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

## Scores et utilisateurs (D1e)

### opportunity_scores
- Famille : D1e
- Volume (prod, 2026-10-20) : 48044 lignes, 54.03 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### company_valuations
- Famille : D1e
- Volume (prod, 2026-10-20) : 31718 lignes, 46.84 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### vendeur_scores
- Famille : D1e
- Volume (prod, 2026-10-20) : 331331 lignes, 568.89 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### vendeur_potentiels
- Famille : D1e
- Volume (prod, 2026-10-20) : 236758 lignes, 133.34 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### favorites
- Famille : D1e
- Volume (prod, 2026-10-20) : 3 lignes, 0.06 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### saved_searches
- Famille : D1e
- Volume (prod, 2026-10-20) : 2 lignes, 0.03 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

## Sources externes et technique (D1f)

### sirene_entreprises
- Famille : D1f
- Volume (prod, 2026-10-20) : 4318205 lignes, 2246.77 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### sirene_sieges
- Famille : D1f
- Volume (prod, 2026-10-20) : 0 lignes, 0.02 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### sirene_unites_stage
- Famille : D1f
- Volume (prod, 2026-10-20) : 0 lignes, 0.02 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### public_contracts
- Famille : D1f
- Volume (prod, 2026-10-20) : 791306 lignes, 382.00 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### listings
- Famille : D1f
- Volume (prod, 2026-10-20) : 2553 lignes, 2.05 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### ma_news
- Famille : D1f
- Volume (prod, 2026-10-20) : 1535 lignes, 1.88 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### csv_imports
- Famille : D1f
- Volume (prod, 2026-10-20) : 0 lignes, 0.05 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### cron_runs
- Famille : D1f
- Volume (prod, 2026-10-20) : 79599 lignes, 10.55 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### users
- Famille : D1f
- Volume (prod, 2026-10-20) : 1 lignes, 0.03 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### sessions
- Famille : D1f
- Volume (prod, 2026-10-20) : 292 lignes, 0.20 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### cache
- Famille : D1f
- Volume (prod, 2026-10-20) : 10447 lignes, 149.44 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### cache_locks
- Famille : D1f
- Volume (prod, 2026-10-20) : 0 lignes, 0.02 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### jobs
- Famille : D1f
- Volume (prod, 2026-10-20) : 0 lignes, 0.03 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### job_batches
- Famille : D1f
- Volume (prod, 2026-10-20) : 0 lignes, 0.02 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### failed_jobs
- Famille : D1f
- Volume (prod, 2026-10-20) : 0 lignes, 0.03 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### password_reset_tokens
- Famille : D1f
- Volume (prod, 2026-10-20) : 0 lignes, 0.02 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### migrations
- Famille : D1f
- Volume (prod, 2026-10-20) : 77 lignes, 0.02 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### vendeur_potentiels_new
- Famille : D1f
- Volume (prod, 2026-10-20) : 0 lignes, 0.25 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.
