# Übergabe P02-04 — Awards (#526)

2026-12-02. Ausgang HEAD 68bb3651, dev synchron und sauber. AGENTS, ROADMAP, WORKFLOW, ARCHITECTURE, QUALITY, DESIGN, TESTING, ADR-0007 und letzten Handoff gelesen. Letzte sichtbare Remote-CI 46924329328 für 39ad6e51 success, jüngere Commits noch nicht bestätigt. P02-04 IN_PROGRESS, Gates unverändert.

## Umsetzung
- Issue #526 vor Umsetzung angelegt. Award-Übersicht nach Jahren, Detailkarten nach Kategorien, gemeinsame Katalogzeilen mit Platzierung und optionaler Beschreibung (vorher nicht angezeigt), bestehende Reihenfolge/Sichtbarkeit, Policy-gesteuerte statt bloß login-gesteuerte Hinzufügen-Aktionen, Leerzustände, lokalisierte Breadcrumbs. Fehlender Awardpage-Name auf öffentlichen Ansichten abgefangen. Keine Änderung an Controllern, Datenbank oder Routen.
- Drei separate Create-Formulare für Website/Award/Kategorie, Spielzuordnung separat. Eindeutige IDs trotz gleichem POST-Feld awardpage, UI-Formularmarker für Fehler-/Altwertzuordnung, gemeinsame Field/SelectField (optional error-Override, Default unverändert), native Titel-/ID-Felder und bestehende optionale Autocomplete, Monat 0 optional, Jahre 1900–2100 gemäß bestehender Validierung. de/en/es. Keine neuen Abhängigkeiten.
- RemainingAccessPolicyTest erweitert: leere Übersicht/Details, erlaubte/unerlaubte Aktionen, alte Werte nach URL-/Titel-/Platzfehler, bisherige Relations-/Duplikatprüfungen, tatsächliche Spielzuordnung. Neuer CI-Browserfall für gesamte Erstellungskette, Layout und eindeutige IDs, echte Spielsuche und Submit. Noch nicht ausgeführt.

## Nachweise / Grenzen
- DEV npm run build erfolgreich mit bekannten Sass-/Chunk-/FineUploader-Warnungen. view:cache, PHP-Lint 225 kompilierten Views, view:clear, JS-Syntax des CI-Skripts, git diff --check grün. Read-only Chromium browser-awards-editorial.cjs: HTTP 200 für Übersicht und erste verlinkte Detailseite, 320/390/768/1024/1440 Classic/Modern (20 Kombinationen), vier Spiele auf getesteter Detailseite, kein horizontaler Overflow, keine Gast-Schreibaktion. Drittanfragen blockiert, Browsercontainer entfernt.
- Wiederverwendetes isoliertes Workspace, temporäre MariaDB im internen Netz mit Healthcheck: RemainingAccessPolicyTest/EditorialAccessPolicyTest/SiteNavigationTest 17 Tests/370 Assertions erfolgreich. Test-DB/Netz entfernt. Keine echte Anmeldung oder DEV-Datenänderung. Authentifizierter Browserablauf und Remote-CI noch offen; keine vollständige Performance-/Screenreader-Abnahme. #526 und #520/#522/#523/#524/#525 offen. P02-03 nachweisbar spielbare Auswahl weiterhin blockiert. Keine Produktion.

Fortsetzung: aktuelle CI prüfen und konkrete Regressionen beheben, restliche Communityansichten/Formulare modernisieren. Rückrolle gezielter Revert, npm run build, view:clear; keine Migration.
