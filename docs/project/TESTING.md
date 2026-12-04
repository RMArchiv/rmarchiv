# Reproduzierbare Tests und Build (P01-01)

## Verbindliche Befehle
Die folgenden Installations-/Lint-/Build-Befehle können direkt im Dev-Verzeichnis ausgeführt werden. PHPUnit mit destruktiven Migrations-/Fixture-Tests benötigt dagegen eine isolierte, wiederverwendbare Arbeitsumgebung ohne .env, .env.testing und gecachte Deployment-Konfiguration. Niemals PHPUnit oder RefreshDatabase im laufenden Dev-Webroot oder mit produktiven Daten ausführen. Die PHPUnit-Konfiguration verwendet ausschließlich rmarchiv_test als Datenbank und Benutzer. Das Passwort und der APP_KEY in phpunit.xml sind fest definierte synthetische Testwerte, niemals für ein Deployment verwenden. CI nutzt einen temporären MariaDB-10.11-Service. Die lokale Testumgebung nutzt ein internes Docker-Netz ohne externe Verbindung. Keine Ports veröffentlichen, keine Live-Volumes einbinden.

Voraussetzungen: PHP 8.4 mit Erweiterungen aus CI, Composer 2, Node 24, NPM 11. Die Lockdateien werden versioniert, keine Yarn-Nutzung.

```bash
composer validate --strict --no-check-publish
composer install --no-scripts --no-interaction --prefer-dist
composer check-platform-reqs
npm ci
npm run build
find app config routes database tests -name '*.php' -exec php -l {} +
mkdir -p bootstrap/cache storage/framework/cache storage/framework/sessions storage/framework/views storage/logs
php artisan view:cache
find storage/framework/views -type f -name '*.php' -print0 | xargs -0 -r -n1 php -l
php artisan view:clear
```

`view:cache` allein ist kein PHP-Syntaxnachweis: der Blade-Compiler kann syntaktisch ungültigen PHP-Code erzeugen, ohne beim Kompilieren einen Fehler zu melden. CI und DEV-Abnahme müssen nach View-Änderungen die kompilierten PHP-Dateien linten. Gast-403/Redirect beweisen nicht, dass die geschützte View renderbar ist; zusätzlich autorisierte isolierte Feature-/Browserprüfung.

Danach ausschließlich im isolierten Testcontainer bzw. isolierten CI-Runner mit separater DB:

```bash
export RMARCHIV_TEST_ISOLATED=1
export DB_HOST=rmarchiv-test-db
export DB_TEST_HOST=rmarchiv-test-db
php vendor/bin/phpunit
bash scripts/smoke-test.sh
```

Hostname in CI: 127.0.0.1. Die Bootstrap-Sicherung lehnt fehlendes Opt-in, andere DB-Hosts, Deploy-Env und Config-Cache ab. TestCase prüft die effektive Datenbankkonfiguration vor RefreshDatabase. HTTP, Mail, Notification und Storage werden im Test gefaket; direktes externes Networking in lokalen Tests zusätzlich durch das interne Netz unterbunden. Die Fixtures nutzen echte Migrationen und bewusst direkte DB-Inserts ohne Scout-/Event-Nebenwirkungen. Keine fiktiven Anwendungsfunktionen.

## Lokale Reproduktion auf dem Docker-Host
Beispiel für den Fall, dass kein bestehendes isoliertes Test-Workspace verfügbar ist; nur für notwendige destruktive Tests. Sonst vorhandenes Workspace wiederverwenden, keine Routinekopie. Eindeutige Container-/Netznamen, vorhandenes rmarchiv_dev:latest (PHP 8.4). Im echten Host-Terminal ausführen; Git-Archiv enthält nur den aktuellen Commit. Node-Build kann auf dem Host mit passenden Versionen ausgeführt werden, nicht im Webcontainer. Kein .env kopieren.

```bash
cd /home/docker/rmarchiv/dev/web
work=$(mktemp -d /home/docker/rmarchiv/dev/test-run.XXXXXX)
git archive HEAD | tar -xf - -C "$work"
docker network create --internal rmarchiv-local-test
docker run -d --name rmarchiv-local-test-db --network rmarchiv-local-test \
  --network-alias rmarchiv-test-db --tmpfs /var/lib/mysql \
  -e MARIADB_DATABASE=rmarchiv_test -e MARIADB_USER=rmarchiv_test \
  -e MARIADB_PASSWORD=rmarchiv-test-only -e MARIADB_RANDOM_ROOT_PASSWORD=1 mariadb:10.11
docker run --rm --network bridge -v "$work:/var/www" -w /var/www \
  -e COMPOSER_ALLOW_SUPERUSER=1 --entrypoint composer rmarchiv_dev:latest \
  install --no-scripts --no-interaction --prefer-dist
(cd "$work" && npm ci && npm run build)
docker exec rmarchiv-local-test-db healthcheck.sh --connect --innodb_initialized
# Erst bei erfolgreichem Healthcheck fortfahren.
docker run --rm --init --network rmarchiv-local-test -v "$work:/var/www" -w /var/www \
  -e RMARCHIV_TEST_ISOLATED=1 -e DB_HOST=rmarchiv-test-db -e DB_TEST_HOST=rmarchiv-test-db \
  --entrypoint php rmarchiv_dev:latest vendor/bin/phpunit
docker rm -f rmarchiv-local-test-db
docker network rm rmarchiv-local-test
# Die temporäre Arbeitskopie nach Auswertung manuell entfernen.
```

Fixity-Prozesstests benötigen Linux /proc, PCNTL/POSIX und einen echten Init-Reaper (Docker --init); ohne diese Umgebung keine Fixity-Ausführung. Gezielte Suite: `php vendor/bin/phpunit --filter ArchiveFixity` im isolierten Testcontainer. Keine Prozess-/DB-Abbruchtests im DEV-Webcontainer.

## Audit und Release
```bash
composer audit --locked
npm audit --audit-level=high
```
CI führt beide Audits aus. Offene kritische Hinweise oder nicht ausgeführte Audits nicht als Erfolg markieren. Stand und nächste Aufgaben siehe [Security-Audit](SECURITY-AUDIT.md), [STATUS](STATUS.md). Keine Produktionsdeployment-Freigabe.
