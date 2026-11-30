# ADR-0002 — Reproduzierbare Abhängigkeiten und isolierte Tests
Status: Accepted (P01-01)
Datum: 2026-11-30

- Composer und NPM sind die einzigen Paketmanager. composer.lock und package-lock.json gehören in Git; yarn.lock entfällt. NPM overrides übernehmen die bisherigen Yarn resolutions. npm ci statt npm install für reproduzierbare Builds.
- PHP 8.4 / Composer-Plattform 8.4.27 (derzeitige Dev-Runtime), Node 24 / NPM 11. CI verwendet passende Hauptversionen. Plattformprüfung auf tatsächlicher Runtime bleibt erforderlich.
- PHPUnit 11 (Upgrade gemäß ADR-0003), moderne Tests-Namespace- und Autoload-Konvention. Tests nur in frischem Checkout ohne .env oder Deployment-Config-Cache, mit explizitem RMARCHIV_TEST_ISOLATED=1 und eingeschränkter Test-DB-Identität. MariaDB 10.11 als Testservice, keine produktiven/Dev-Daten. Testcontainer im internen Netzwerk ohne externen Zugriff; CI isolierte Runner und Testservice.
- Abhängigkeiten prüfen und anschließend direkt in laufende Dev-Vendor/Assets übernehmen (Nutzervorgabe 30.11.2026); keine Routinekopie. Rückrollmöglichkeit bei größeren Upgrades; keine Produktionsdeployment-Freigabe.
- Security-Audit wird explizit ausgeführt; offene Befunde werden nicht ignoriert. Framework-Upgrade und Abhängigkeitskorrekturen mit Tests und ADR separat planen, bevor Phase 01 abgeschlossen wird. Rückrollpfad: Commit revertieren und bisherigen Lock/Build verwenden, keine Datenmigration durch dieses ADR.
