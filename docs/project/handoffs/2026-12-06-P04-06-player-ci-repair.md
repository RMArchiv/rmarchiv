# Übergabe — 2026-12-06 / P04-06

- Status: IN_PROGRESS.
- Branch / Ausgangsrevision / Implementierungscommit: dev / 322bc416 / dieser Commit.
- Ziel und Akzeptanzkriterien: CI vollständig grün, echte EasyRPG-Saves beider Konten/Versionen mit Wiederaufnahme, Download/Import und Zeitnachweis; MV synthetische Sandbox mit unveränderten Sicherheitsgrenzen.
- Dateien: tests/Support/EasyRpgResumeFixture.php, scripts/ci-legacy-player-browser.cjs, scripts/ci-mv-fixture.php, scripts/ci-mv-browser.cjs und diese Projektdokumentation. Keine Migration/Konfiguration.
- Entscheidungen: reguläres Save-Menü statt fehlschlagender Debug-/Autorun-Wege; LMT-Save-Allow auf Karten 4/5. IDBFS nur lesend beobachten, Engine-Persistenz erforderlich. Native Window-Receiver im synthetischen MV-Harness. Keine Lizenzfreigabe angenommen, ADR-0004 unverändert.
- Tests: gh run view 47579439090 --log-failed (CLI ohne Ausgabe, Job-Log separat über GitHub gelesen): Legacy ohne Save, MV disabled/off erfolgreich, on Timeout. Offline Chromium im vorhandenen Playwright-v1.56.1-Container: ungebundenes btoa Illegal invocation, explizite Wrapper Roundtrip erfolgreich. php -l für beide geänderten PHP-Dateien im rmarchiv_dev-Container sowie node --check für beide CJS-Dateien im Playwright-Container, jeweils read-only Mount und network none: PASS. git diff --check PASS. Remote-End-to-End noch ausstehend.
- Manuell: curl DEV /login HTTP 200; keine Ausführung archivierter Spiele oder DEV-Schreibtests. Lokalisierte Shell-Abnahme #665 offen.
- Risiken/Blocker: #669 Legacy-Timeout-Ursache nicht endgültig bewiesen; #671 Fix im vollständigen Lauf zu bestätigen. #663 echte MV-Engine ohne rechtsgeklärte Fixture blockiert; Optionen A eigenes freigegebenes Spiel samt Engine/Assets, B separat lizenzgeprüfte redistributable Fixture, C MV deaktiviert lassen. #468, #646/#647/#652/#653 weiterhin offen.
- Rollback: gezielter Revert dieses Test-/Doku-Commits, keine Datenmigration oder Flagänderung.
- Git: vor Beginn sauber, ausschließlich dev, regulärer Push nach Syntaxprüfung vorgesehen. CI-Ergebnis separat nachweisen; keine Issues ohne grünen Lauf schließen.
- Nächste Aktion: neuen CI-Lauf prüfen, Legacy und synthetischen MV-Harness vollständig nachweisen, DEV-Shell lesend prüfen. #415 bleibt IN_PROGRESS, #416 formal abhängig.

- CI 47589978396 (`4d834c44`) failure: PHPUnit, RAR, Audits PASS. Frühere Resume-Probe scheitert vor Legacy-/MV-Neutests an ICU-Autodetektion ISO-8859-9 (fehlender Converter). #672 vor Änderung angelegt; originale ASCII-Fixture deklariert Encoding=65001 in eigener RPG_RT.ini, bestehender Index erfasst sie. Keine Runtime-/Sicherheitsänderung. PHP-Lint PASS, Remote-Abnahme ausstehend. #663 Entscheidung beim Betreiber, MV bleibt aus. DEV 60 Layouts PASS (noch nicht alle Locales).
