# Übergabe — 2026-12-06 / P04-06.10a
- Status: IN_PROGRESS (#653/#678/#415), technische #652-Abnahme 480a6e41/CI 47608825241 grün.
- Branch / Ausgangsrevision / Implementierungscommit: dev / 480a6e41 / gemeinsamer Code-/Doku-Commit.
- Ziel: eindeutiger P04-Export-/Löschscope, keine geratenen historischen Zuweisungen. Live-Parent und Attribution prüfen, Konflikte ohne fremde Nutzdaten markieren und destruktive Erasure blockieren.
- Dateien: P04Privacy.php, P04PrivacyTest.php, STATUS, ISSUES, P04-06-ACCEPTANCE, PLAYTIME-RESTORE, ADR-0015 und Handoffs. Keine Migration/Flags.
- Entscheidungen: konservativer Scope, kein automatisches Umhängen oder Tilgen von Revisionen. ADR-0015 Proposed R1/L1/S1 empfohlen, keine Betriebsfreigabe.
- Tests: git diff --check PASS, isolierte Remote-CI mit neuen Zwei-Konten-Fällen und bestehender Regression ausstehend. Keine lokalen PHP- oder DEV-Schreibtests.
- Manuell: DEV HTTP-Smoke, kein UI-Wechsel, kein realer Export.
- Blocker: nicht registrierte Dateien, unbekannte historische Zuordnungen, physische Kontolöschung und Betriebs-/Datenschutzfreigaben. Kein DONE für #653/#415.
- Rollback: gezielter Revert ohne Datenmigration, keine reale Wiederherstellung; Konfliktschutz nicht in Produktion lockern.
- Git/Push: sauberer Ausgang dev=origin/dev, expliziter Stage eigener Dateien, CI nach Push prüfen.
- Nächste Aktion: #678 CI bestätigen, weitere offene #653-Abnahme nur nach belegter Eigentums-/Löschfreigabe. Betreiberoptionen #647/#677/#652 entscheiden.

- CI 47611269338 (`dfa71165`) failure: PHPUnit einschließlich historischer Eigentumsregression, tatsächlicher MariaDB-Restore, RAR, Build, Blade-Lint und beide Audits PASS. Isolierter HTTPS-Browser nach erfolgreicher Legacy-, Community- und MV-Runtime-Fehlerprobe in Stufe `admin native tab close` AssertionError, exakte Fixture-Bereinigung PASS. [#679](https://github.com/RMArchiv/rmarchiv/issues/679) vor Änderung erfasst. Engere Diagnose-Stufen und begrenztes Warten auf tatsächlichen nativen Close-Beleg sowie exakten terminalen Server-Receipt, 10s statt 8×400ms. Keine zusätzliche Close-Mutation, keine gelockerten Assertions oder Zeitgutschriften. Konkrete Ursache des ursprünglichen AssertionErrors noch nicht belegt; vollständige neue CI erforderlich. Keine Laufzeitänderung. #678 bis grüne Gesamt-CI offen.
