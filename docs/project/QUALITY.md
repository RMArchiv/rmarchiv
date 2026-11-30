# Qualität, Tests, Betrieb und Definition of Done

## Testpyramide
- Unit: reine Logik, Sichtbarkeit, Score, Hash, Sortierung, Zeitaggregation, Parser. Feature: HTTP, Datenbank, Policies, CSRF, Validierung, Statuscodes, Migrationen, API, i18n. Browser/E2E: zentrale Journeys und responsive UI mit synthetischen Konten, falls Tooling verfügbar. P01-01 richtet PHPUnit 11/Laravel 12, isolierte Test-DB und CI ein. Bis dahin keine falsche Behauptung erfolgreicher Tests.
- Rollenmatrix pro geschütztem Feature: Gast, normales Mitglied, Eigentümer, fremdes Mitglied, Moderator, Admin, gebannter Benutzer. Positive und negative Fälle; GET muss idempotent sein (ausgenommen bestehende bewusst dokumentierte View-/Online-Telemetrie). NSFW/gesperrte/deleted/fehlende Daten in allen Pfaden. CSRF, Rate Limits, Validierung, Upload/Download, OIDC und API-Verträge.
- Test-DB: explizite separate Datenbank/Container, keine Dev-Datenbank für RefreshDatabase/migrate:fresh/truncate. Keine echten Benachrichtigungen oder Storage-Schreibvorgänge außerhalb Test-Temp. Testkonfiguration bei jedem Lauf verifizieren.
- Standard nach Setup: composer validate --strict (passende Lock-Strategie), composer install und npm ci, PHP lint, PHPUnit/Artisan test, npm run build, git diff --check; relevante Feature-/Browser-Tests. Security audit composer/npm, bekannte Befunde mit Priorität und Abhilfe dokumentieren. CI kein Deploy.
- Manuelle Smoke: /, /games, /search, /resources, /developer, /makers, /awards, /board, /stats, /tags, /faq, /login, gültiges/ungültiges Spiel; registrierter Nutzer, Moderator, Admin, Browser-Player, Savegames, Downloads nach Bedarf. HTTP 200 allein beweist keine Funktion. Echte Login-/Download-Tests nur autorisiert und mit Testkonten/Fixtures.

## Performance
Referenz aus BASELINE, wiederholbare Messung mit gleicher Umgebung und warm/kalt getrennt; p50/p95 bei mehreren Abrufen, HTML-Größe, SQL-Queryzahl, Bildgewicht, Browser-LCP/INP/CLS auf mobilen und Desktop-Profilen. Zielwerte als Plan: LCP <=2,5 s, INP <=200 ms, CLS <=0,1 unter definiertem Messprofil; keine Regression >10% bei Kernseiten ohne ADR. Spiele/Tags HTML mittelfristig mindestens 30% kleiner als Baseline unter identischer Abfrage; Statistiken warm p95 <=1 s als Ziel, nicht als Messbehauptung. Query-Budgets nach Baseline festlegen, N+1 verhindern. Cache invalidieren bei Änderungen; nie private Daten in shared Cache. Pagination und eager loading; Rate-Limits, Queue-Limits.

## Abnahme jedes Pakets
1. Alle konkreten Akzeptanzkriterien erfüllt und belegt; keine offenen Teilimplementierungen, keine Placeholders.
2. Tests im isolierten Umfeld erfolgreich, inklusive Negativ- und Regressionstests; relevante UI-Ansichten bei den definierten Größen geprüft. Fehlende Prüfmöglichkeit => Status nicht DONE, ggf. BLOCKED.
3. Keine Sicherheits-/Datenschutzregression, Rechte serverseitig, Daten und bestehende Links erhalten. Übersetzungen de/en/es vollständig.
4. Migration/Backfill/Reset/Cache-Verhalten, Upgrade und Rückrollstrategie dokumentiert, keine unkontrollierten destruktiven Operationen.
5. Code-Review (auch Self-Review mit Diff), keine fremden Änderungen, keine Geheimnisse oder Artefakte, git diff --check.
6. Status und Handoff aktualisiert, Tests/Ergebnisse/Restrisiken dokumentiert, Commit erstellt. Dev-Laufzeit nach Nutzerfreigabe in AGENTS aktualisieren und live prüfen; Push und Produktionsdeployment nur getrennt autorisiert.

## Release-Gates
Jede Phase erhält eigene Testmatrix und Rückrollstrategie. Vor produktiver Freigabe separat: vollständige Suite, Browser-Screenshots/Accessibility, Security Review, Backup/Restore-Probe, Upgrade auf repräsentativem anonymisiertem Datensatz, Lasttest ohne Produktion, dokumentierte Flags, Monitoring und Freigabe. Kein automatischer Produktionsrollout.
