# Übergabe P01-03 — Test- und Spielzeit-Routen

Datum: 2026-12-01. Ausgangspunkt 3d1eac53ad23a68f706235541c8c70424552b647. Vorgänger-CI [#46601363467](https://github.com/RMArchiv/rmarchiv/actions/runs/46601363467) success, #446 geschlossen und in-progress-Label entfernt. #447 in progress. Ausschließlich dev.

## Änderungen und Entscheidung

- Debug-Schalter data/on und data/off von GET auf POST umgestellt; native CSRF-Formulare statt Links. data/onoff bleibt lesender numerischer Status. Alle drei Handler nur bei APP_ENV=testing, RMARCHIV_TEST_ISOLATED=1 und expliziter MySQL-Testidentität (Host rmarchiv-test-db bzw. 127.0.0.1 wie tests/bootstrap.php, Datenbank und Benutzer rmarchiv_test) nutzbar. admin-user und Sperrenprüfung bleiben. Private no-store-Antworten. Außerhalb dieser Testumgebung liefert ein autorisierter Aufruf 404; alte GET-Schreibpfade 405. Entscheidung ohne Änderung realer Feedbackdaten: historische Debug-Schalter schreiben auf eine fest vorgegebene Zeile; keine Verwendungen im aktuellen Anwendungscode außer Testansicht/Tests gefunden, daher bewusst auf synthetische Fixtures begrenzt. Keine echte externe Legacy-Debug-Integration behauptet.
- playtime/game/{game_id}/store ausschließlich POST mit Auth/CSRF. index/show/add bleiben lesende 501-Platzhalter; store nach gültiger Auth/CSRF ebenfalls 501, keine Zeitbuchung. Vollständige Spielzeitfunktion bereits in P04-04 [#413](https://github.com/RMArchiv/rmarchiv/issues/413) erfasst (kein doppeltes Issue). Event-Registrierung GET als reine Ansicht geprüft, tatsächliche Mutation bereits POST. Telegram-Webhook POST mit Dienst-Authentifizierung unverändert.
- IntegrationAccessPolicyTest und HttpMutationTest prüfen Methoden, tatsächliches CSRF, Berechtigungen/Sperren, deaktivierte Debug-Funktion bei simulierter local-Umgebung, positive synthetische Schaltvorgänge, DB-Zustand, gerenderte Formulare, no-store und explizite Spielzeit-501. Kein DB-/Schema-/Dependency-Wechsel. Keine neue produktive UI.

## Evidenz

- Gezielter Lauf HttpMutationTest/IntegrationAccessPolicyTest 13 Tests/313 Assertions. Gesamtsuite 98/98, 1106 Assertions, 44.879 s, PHP 8.4.27/PHPUnit 11.5.58. Wiederverwendetes p01-01-test-workspace, MariaDB in internem Netz rmarchiv-p0103-test, Healthcheck erfolgreich. Keine Dev-Datenbank für Tests verwendet.
- Dev: route:clear, view:cache/view:clear erfolgreich; route:list bestätigt POST für data/on, data/off und playtime/store. GET / 200, alte GET-Schreibpfade 405, POST ohne Token 419. Kein autorisierter Live-Debug-Schaltvorgang (absichtlich nicht erlaubt), keine tatsächliche Spielzeiterfassung. Kein Browser-E2E in dieser Teilaufgabe; Gesamt-Abnahme #448 bleibt offen.
- git diff --check erfolgreich, temporäre Test-DB/Netz nach Tests entfernen. Commit und regulärer Push nach dev; Remote-CI prüfen, #447 erst nach erfolgreicher CI mit Evidenz schließen.

## Nächster Schritt

P01-03 / #393 bleibt IN_PROGRESS. Nach #447 folgt #448: sämtliche verbliebenen GET-Nebenwirkungen (View-/Online-/Download-Telemetrie, Session/Read-Status, OIDC, Player-/Thumbnail-/Cache-Generierung, Legacy-API) einzeln prüfen und dokumentieren, unerlaubte Mutationen korrigieren, vollständigen Runtime-Matrix-Abgleich und tatsächliche Browser-E2E-Prüfung aller betroffenen Formulare inkl. CSRF durchführen. Keine unerfüllte Implementierung als DONE markieren. P04-04 Spielzeit bleibt offen. Keine Produktion.

Rollback: gezielter Revert auf dev, route:clear/view:clear; GET-Schreibpfade und Debug-Schreibzugriff nicht ungeschützt reaktivieren. Keine Migration.
