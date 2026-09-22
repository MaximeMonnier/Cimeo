# Backlog

Tickets ouverts uniquement ; un ticket livré en sort, son récit est dans `git log`.

- `deploy.sh` fait `down` avant `build` : site coupé pendant tout le build, tâches du scheduler et de la queue interrompues en plein run — `grep -nE '^docker compose .*(down|build)' deploy.sh`
- Aucun test ne tourne en CI — `grep -nE 'artisan test|phpunit|composer test' .github/workflows/*.yml` (vide)
- Le scheduler local ne tourne pas : service déclaré, conteneur absent — `grep -n 'schedule:work' docker-compose.yml` puis `docker compose ps -a scheduler` (vide)
- `docker/nginx/active_slot.conf` n'est lu par aucune configuration nginx ni par `deploy.sh` — `git grep -n active_slot -- ':!*.md'` (vide)
- `ScanBodaccProceduresJob` n'est lancé nulle part — `git grep -n ScanBodaccProceduresJob -- '*.php'` (seule sa déclaration)
- La garde de `TestCase` ne couvre que les traits destructeurs : un test sans ces traits qui écrit sur la base de dev n'est pas bloqué — `grep -n -A4 'TRAITS_DESTRUCTEURS = ' tests/TestCase.php`
- Dans le conteneur `app`, git refuse le dépôt monté (`dubious ownership` sur `/var/www`) : `composer test` affiche l'erreur à chaque lancement, sans effet sur les tests — `docker compose exec -T app composer test 2>&1 | grep dubious`
- `SCRAPPING.md` impose, dans sa recette d'ajout de source, de mettre à jour des `CLAUDE.md` de sous-dossiers voués au retrait, et aucun ticket du plan d'assainissement ne couvre ce fichier — `grep -n 'CLAUDE.md' SCRAPPING.md`
