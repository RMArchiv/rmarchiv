# Übergabe — 2026-12-06 / P04-06.10b/c
- Status: IN_PROGRESS (#653/#680/#681/#415); #678/#679 vorherige CI 47612565657 grün.
- Branch / Ausgangsrevision / Implementierungscommit: dev / 9f0fbff0 / gemeinsamer Code-/Doku-Commit.
- Ziel: historische Medien nicht aus Referenz erraten, Kontolöschprobe bei eindeutigen synthetischen Konten, sonst blockieren, Fremdbestand erhalten. #679 exakter Session-Beleg.
- Dateien: P04Privacy.php, IsolatedAccountErasure.php, P04PrivacyTest.php, ci-mv-browser.cjs, STATUS/ISSUES/P04-06-ACCEPTANCE/Handoff. Keine Migration oder Flagänderung.
- Entscheidungen: ADR-0007 unabhängiger CI-only Schnitt, ADR-0015 bleibt Proposed. Kein neuer Betreiberweg, keine realen Backups. Keine garantierte Zustellung nativer Beacons behaupten.
- Tests: vorherige CI 47612565657 success verifiziert. git diff --check; neue Remote-CI mit Legacy-Verweisen, isolierter physischer Löschung und Ablehnung öffentlicher Abhängigkeiten ausstehend. Kein lokaler PHP-Aufruf.
- Manuell: DEV lesender HTTP-Smoke, kein UI-Wechsel, kein realer Export.
- Risiken/Blocker: unreferenzierte Altdateien nicht zuordenbar, keine reale Inventur, fachliche Behandlung fremder/öffentlicher Inhalte und kompletter Nicht-P04-Daten separat. Keine Freigabe zur echten Kontolöschung.
- Rollback: gezielter Code-Revert, keine DB-Migration, keine Wiederbelebung gelöschter Daten.
- Git/Push: sauberer Ausgang dev=origin/dev, expliziter Stage eigener Dateien, CI nach Push.
- Nächste Aktion: neue Remote-CI prüfen, #680/#681 technische Teilabnahme, #597/#600 isolierte Browserabnahme.

- CI 47616121863 (`a5c66db4`) failure: PHPUnit inklusive #680/#681, MariaDB-Restore, Build/Lint/Audits und RAR PASS; MV synthetischer Runtimefehler PASS, native Tab-Schließung scheitert konkret an HTTP-Status-Assertion in `terminal replay delivery`. #679 wieder geöffnet. Der vorige 400ms-POST-Poll konnte selbst das unveränderte Start-Rate-Limit 12/min überschreiten (Hypothese, alter HTTP-Status nicht protokolliert). Jetzt passives Warten auf exakten Close-Key, danach höchstens drei idempotente Start-Replays mit Abstand und erlaubter numerischer HTTP-Statusdiagnose. Keine zusätzliche Close-Mutation, keine gelockerten Assertions, keine Runtime-/Throttle-Änderung. Erneute vollständige CI erforderlich. #680/#681 bis Gesamt-CI offen.
