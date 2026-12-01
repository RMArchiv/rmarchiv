# Übergabe P01-03 — Administration/Moderation und GitHub Issues

Datum 2026-12-01. Ausgangspunkt 21d5ba2ccddbd54c18bebad044b8d96c6c8b6220, CI [#46595182032](https://github.com/RMArchiv/rmarchiv/actions/runs/46595182032) success. Nur dev.

## Issue-Pflege
Nutzer hat am 01.12.2026 ausdrücklich zusätzliche GitHub-Dokumentation und Öffnen/Schließen auch kleinteiliger Issues verlangt. Vor Import keine offenen Issues. Via gh 50 offene Roadmap-Pakete und 19 Detailaufgaben angelegt, Nummern #393–#461; stabile IDs und Zuordnung in ISSUES.md, Paketlinks in STATUS.md, Regeln in AGENTS.md/WORKFLOW.md. Vorhandene historische Issues nicht verändert. Teilissue #443 mit vorherigem Commit und CI geschlossen. #393 bleibt bis zur Gesamt-Abnahme offen. Repository öffentlich: keine vertraulichen Sicherheitsdetails oder Zugangsdaten veröffentlichen. Neu entdeckte, nicht implementierte Notizfunktion für Spielmeldungen separat als #461 (P06-02.01) erfasst. Issue #444 nach Push/erforderlicher grüner CI mit Testnachweis schließen; vollständige Browserabnahme #448 bleibt offen.

## Änderungen
- Fünf bisherige GET-Routen auf POST migriert: Rollenberechtigung entfernen, News freigeben/zurücknehmen, Spielmeldungen öffnen, schließen und bisheriger Remark-Redirect. URL und Controller-Policy bleiben, GET/HEAD 405. Native CSRF-Formulare statt Links in Rollen-, News- und Meldungsansichten, lokalisierte Beschriftungen DE/EN/ES. Kein Schemawechsel.
- Remark-Route ist weiterhin autorisierter Redirect ohne Persistenz, nicht als Notizfeature ausgegeben. Eigenständiges Issue #461.
- Bestehende Featuretests auf POST migriert; HttpMutationTest prüft 405 für GET/HEAD, 419 für fehlende/falsche Tokens, unberechtigte Aktionen, positives POST und Datenbankzustand sowie tatsächlich gerenderte Formulare. Browser-Script für Report-POST/CSRF angepasst, nicht erneut ausgeführt.

## Evidenz
- PHPUnit 11.5.58, PHP 8.4.27: gezielte HttpMutationTest 4 Tests/107 Assertions; vollständige Suite 94/94, 943 Assertions, 42.153 s. Vorhandenes Test-Workspace; isolierte MariaDB im internen Netz, Healthcheck erfolgreich; keine Dev-Datenbank oder reale Konten verändert. Keine neuen Abhängigkeiten/Assets.
- Dev: route:clear, view:cache/view:clear erfolgreich. route:list zeigt neue POST-Verben. GET /news 200, ungültige GET News-Freigabe und Report-Schließen 405, POST ohne CSRF 419. git diff --check bestanden. Authentifizierte Browser-End-to-End-Prüfung steht weiterhin aus (#448).
- Testcontainer und Netz nach Abschluss entfernen. Kein Produktionszugriff. Git-Commit/CI siehe aktueller Stand auf dev bzw. #444.

## Nächster Schritt
P01-03 IN_PROGRESS / #393. Issue #445 Archiv-/Katalogaktionen (Dateien, Logo, Credits, Tags), #446 Forum/Spielstände, #447 Test/Spielzeit, #448 Gesamt-Abnahme. Neue Befunde separat via gh erfassen, abgeschlossene Teilissues nach Evidenz schließen. Keine Live-Integrationsprüfung oder unerfüllte Teilfunktion als abgeschlossen markieren.

Rollback: gezielter Revert auf dev, route:clear/view:clear; GET-Schreibaktionen nicht ungeschützt reaktivieren. Keine DB-Migration.
