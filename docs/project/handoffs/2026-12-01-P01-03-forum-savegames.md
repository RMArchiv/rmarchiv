# Übergabe P01-03 — Forum und Spielstände

Datum: 2026-12-01. Ausgangspunkt 0b6d552616faf1c5a784793c824d9c37559805c5. Vorgänger-CI [#46599384991](https://github.com/RMArchiv/rmarchiv/actions/runs/46599384991) success, #445 geschlossen und in-progress-Label entfernt. #446 in progress. Ausschließlich dev.

## Änderungen

- Drei GET-Schreibpfade (Kategorie-Sortierung, Themen schließen/öffnen, Spielstand löschen) bei unveränderten URLs und bestehenden Controller-/Policy-Grenzen auf POST + CSRF umgestellt. GET/HEAD 405, fehlender/falscher Token 419. Forum-Buttons mit lokalisierten accessible names de/en/es; vorhandene Spielstand-Löschbestätigung bleibt erhalten und sendet natives POST. Download-/Leseoperationen und API-Vertrag nicht geändert.
- SavegameManagerController delete bleibt eigentümergebunden (auch Admin ohne Eigentümerschaft erhält 404); fester Redirect zur betreffenden Spielstandübersicht, bei fehlender Datei/Spiel zum Index, statt unzuverlässiger vorheriger Session-URL.
- ForumAccessPolicyTest und PrivateContentPolicyTest auf POST angepasst. HttpMutationTest erweitert um echte CSRF-Prüfung aller betroffenen Pfade, Rechte/Sperren, beide Sortierrichtungen, beide Themenzustände, gerenderte Formulare, positive/negative DB-Prüfungen und Redirect. Keine echten Spielstände verändert.
- Browser-Script für Spielstandlöschung auf POST/CSRF angepasst; noch nicht erneut als E2E ausgeführt. Gesamt-Browserabnahme #448 bleibt offen.
- Bestehender funktionsloser Löschlink für leere Forenkategorien bleibt als eigenständige offene Funktion [#463](https://github.com/RMArchiv/rmarchiv/issues/463) (P07-05.01) erfasst; keine fehlende Funktion als implementiert ausgegeben. ISSUES.md ergänzt.

## Evidenz

- Gezielter HttpMutationTest: 6 Tests/230 Assertions; vollständige isolierte Suite: 96/96 Tests, 1066 Assertions, 43.954 s; PHP 8.4.27, PHPUnit 11.5.58. Wiederverwendetes p01-01-test-workspace, MariaDB im internen Testnetz rmarchiv-p0103-test, Healthcheck erfolgreich. Keine Dev-Datenbank benutzt, keine Migrationen/Dependencies/Asset-Build.
- Dev: route:clear, view:cache/view:clear erfolgreich. route:list bestätigt neue POST-Methoden. GET /board 200, GET auf alte Kategorie-, Themen- und Spielstand-Schreibpfade 405, POST Spielstandlöschung ohne CSRF 419. Authentifizierte Browser-End-to-End-Prüfung weiterhin offen (#448). git diff --check bestanden.
- Temporäre Test-DB/Netz nach Abschluss entfernen. Commit und regulärer Push nach dev; Remote-CI prüfen, #446 erst nach erfolgreicher CI mit Evidenz schließen.

## Nächster Schritt

P01-03 / #393 bleibt IN_PROGRESS. Nach #446 folgt #447 Test-/Spielzeit-Routen (auch vorhandene Platzhalter und Legacy-GET prüfen, keine fehlende Implementierung als fertig melden), anschließend #448 vollständige Routen-/CSRF-/Browserabnahme. #462 Archiv-Löschworkflow bleibt P01-04, #463 P07-05. Kein Produktionszugriff.

Rollback: gezielter Revert auf dev, route:clear/view:clear; GET-Schreibpfade nicht ohne gleichwertigen Schutz reaktivieren. Keine Migration.
