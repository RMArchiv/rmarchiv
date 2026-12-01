# Übergabe P01-03 — Konto, Listen und CSRF

Datum: 2026-12-01; Ausgangspunkt 89c77d50 (dokumentierte P01-02-Abnahme). Dev/ origin dev; keine Produktion.

## Umsetzung
- POST statt GET für logout (bestehende Laravel-Auth-POST-Route), user_settings/change/{setting}/{value}, lists/{listid}/add_game/{gameid}, lists/{listid}/delete/game/{itemid}, lists/delete/{listid}. Bestehende URLs, Controller und Policy-Checks unverändert; GET/HEAD 405 (keine Mutation). Browser-Navigation Desktop/Mobil, Widget-Buttons und Listenansichten nutzen native POST-Formulare mit CSRF. Dropdown statt mit nicht escaped HTML zusammengesetztem Listen-Popover in der Spielansicht. Escaped Listentitel, accessible name, DE/EN/ES-Aktionstexte. Bestehende Löschbestätigung bei gesamter Liste erhalten. Kein JS-Zwang für den POST selbst; bestehendes Bootstrap-Dropdown/Modal bleibt.
- VerifyCsrfToken: attachment/upload und player/* ausgenommen waren zu breit; entfernt, da Editor bereits X-CSRF-TOKEN sendet und Player-Routen GET sind. Exakt zwei maschinelle POST-Ausnahmen verbleiben (Backup-Token und Telegram-Secret), beide unabhängig von Cookie-Auth. Keine Änderung der Credentials. Vollständige Upload-/Player-Prüfung bleibt P01-04.
- Tests/AccessPolicyTest und AccountAccessPolicyTest migriert auf POST, bestehende positive und negative Berechtigungstests erhalten. Neuer HttpMutationTest mit dem echten CSRF-Middlewarepfad (nur Test-Bypass runningUnitTests überschrieben): GET/HEAD 405, fehlendes/falsches CSRF 419, erlaubtes POST, fremde Listen 403, keine Mutation vor validiertem POST, Formular/escaping, Attachment und Dienst-Auth. Browser-Testskript auf POST/CSRF und Formularselektoren aktualisiert, nicht ausgeführt; die node --check-Prüfung wurde vom MCP abgewiesen. Keine E2E-Freigabe behauptet.

## Evidenz
- PHPUnit 11.5.58, PHP 8.4.27: vollständige Suite 93/93, 893 Assertions, 41.882 s. Bestehendes isoliertes p01-01-test-workspace, MariaDB 10.11 im internen Netz rmarchiv-p0103-test, Healthcheck erfolgreich; kein Live-Datenzugriff. Kein neues Schema/Dependency/Frontend-Asset-Build.
- Dev artisan route:clear, view:cache/view:clear erfolgreich; route:list --path=logout ausschließlich POST, --path=lists wie erwartet. GET /login 200, GET /logout 405, POST /logout ohne CSRF 419. Authentifizierte tatsächliche Browserprüfung noch offen. git diff --check bestanden. Aktuelle Matrix um GET-Logout reduziert und POST-Verben korrigiert (313 Zeilen; Runtime-Abgleich bei Abschluss).
- Keine echten Konten verändert. Temporäre Test-DB/Netz werden nach Tests entfernt. CI nach Push prüfen.

## Nächste Aktion
P01-03 IN_PROGRESS. Weitere GET-Mutationen (removePermFromRole, News approve, GameFile destroy/restore, Report close/open/remark, Credits delete, Logo delete, Board order/switch, Tag delete, Savegame delete, Playtime store/add prüfen, Test on/off) samt Blade/JS und bisherigen Tests migrieren. Weitere GET-Nebenwirkungen (Telemetry/Downloads/Player/Session/OIDC) einzeln klassifizieren und sichere Ausnahmen dokumentieren. Browser-E2E mit synthetischen Konten, kompletter Legacy-GET/HEAD und CSRF-Abgleich, Remote-CI, Abschlussreview vor DONE. Externen Backup-/Legacy-Client nicht als geprüft ausgeben. Keine Produktion.

Rollback: gezielter Revert auf dev, route:clear/view:clear; alte unsichere GET-Mutationen nicht ohne gleichwertigen Schutz wieder aktivieren. Keine Migration.
