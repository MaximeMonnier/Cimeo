# CLAUDE.md — tests

## 1. Base de test et garde de `Tests\TestCase`

### Pourquoi

Le 2026-08-17, la suite a tourné sur la base de développement : le `migrate:fresh` de
`RefreshDatabase` y a vidé 37 tables, soit ~6 M de lignes. Rien ne l'a signalé, et le MySQL local
n'a pas de binlog pour revenir en arrière (`grep -n skip-log-bin docker-compose.yml`).

### La redirection

Côté base, `phpunit.xml` ne pose que `DB_CONNECTION=testing` : la connexion `testing` de
`config/database.php` porte son nom de base en littéral, seul endroit où il se règle. Le conteneur
exporte `DB_DATABASE` (`grep -n DB_DATABASE docker-compose.yml`), qui l'emporte sur `.env`,
`.env.testing` et tout `<env>` de `phpunit.xml`, même forcé : PHPUnit n'écrit que `$_ENV` et
`putenv()`, Laravel lit `$_SERVER` d'abord
(`grep -n -A3 'DEFAULT_ADAPTERS = ' vendor/vlucas/phpdotenv/src/Repository/RepositoryBuilder.php`).
Donc jamais de `DB_DATABASE` ni de `force="true"` dans `phpunit.xml` : hors la garde, rien ne
vérifie la base visée.

La connexion `testing` est MySQL : des migrations portent du SQL brut que SQLite refuse
(`git grep -l -e 'DB::statement' -e 'DB::unprepared' -- database/migrations`). Sa base jumelle est
créée par `DB/00-create-testing-database.sql` à l'initialisation d'un volume neuf. Sur un volume
existant :

```bash
docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" < /docker-entrypoint-initdb.d/00-create-testing-database.sql'
```

### La garde

`Tests\TestCase::setUpTraits()` refuse de démarrer tout test qui étend `Tests\TestCase` si la base
de la connexion par défaut n'est pas une base de test. Listes et message :
`grep -n -e 'BASES_AUTORISEES = ' -e 'SUFFIXES_AUTORISES = ' -e 'REFUS' tests/TestCase.php`.
Elle s'accroche à `setUpTraits()` parce que la connexion y est déjà résolue et que le
`migrate:fresh` n'a pas encore tourné. C'est la seule protection qui tient quelle que soit la cause
d'une redirection ratée : ne jamais la désactiver pour faire passer la suite.

Juste avant, la connexion `mysql` reprend la configuration de `testing` : `DB::connection('mysql')`
vise donc aussi la base de test (`grep -n -A4 'function redirigerLaConnexionMysql' tests/TestCase.php`).
Les autres connexions (`mariadb`, `pgsql`, `sqlsrv`, `sqlite`) ne sont pas redirigées : aucun code
ne les lit. Un test passe par la connexion par défaut, sauf celui de la redirection
(`tests/Unit/GardeBaseDeTestTest.php`). Si `DB_CONNECTION` retombait sur `mysql`, cette redirection
la mènerait elle aussi à la base de test : la garde ne refuserait rien, sans danger, mais sans
signaler la configuration ratée.

### Si elle refuse

1. Lancer la suite par `docker compose exec -T app composer test` : il vide d'abord le cache de
   configuration (`grep -n -A3 '"test"' composer.json`), qui sinon masque `phpunit.xml`.
2. Relire `grep -n DB_CONNECTION phpunit.xml` et `grep -n "'laravel_testing'" config/database.php`.

Après tout changement de configuration de test, vérifier que la base jumelle existe, que son schéma
est apparu et que `laravel.companies` n'a pas chuté :

```bash
docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" -N' <<'SQL'
SHOW DATABASES LIKE 'laravel_testing';
SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = 'laravel_testing';
SELECT COUNT(*) FROM laravel.companies;
SQL
```
