# Übergabe — 2026-12-06 / P04-06

- Status: IN_PROGRESS (#415, #663, #675); dev, Ausgang `80103d90`, sauber. CI 47635101706 rot, tatsächlicher Scene_Boot erreicht, InvalidStateError beim Zeichnen eines defekten Bilds. Letzte grüne Gesamt-CI 47626804244.
- Ziel: tatsächliche B1-Engine, Zwei-Konten-Start/Save/Continue/Tracking. Fehlende Loading.png im eigenen Fixture anhand gepinnter SceneManager-/Graphics-Quellen identifiziert; #663 kommentiert.
- Änderung: `scripts/build-mv-b1-fixture.py` erzeugt eigenes CC0-Bild, `scripts/ci-mv-b1-browser.cjs` prüft echten HTTP 200 und Dekodierung; begrenzte Diagnose ausschließlich relativer Fixture-Mitgliedsnamen. Keine Änderungen an Engine-APIs, Sicherheitsgrenzen, Abhängigkeiten, Runtime oder Flags. ADR-0004/0007/0015 unverändert.
- Tests: vorheriger Lauf: EasyRPG, Legacy, synthetischer MV-Adapter und Cleanup PASS, B1 fail. `git diff --check` und DEV /login 200 PASS. Kein Live-Schreibtest, keine UI-Änderung; neue Gesamt-CI erforderlich.
- Risiken: restlicher tatsächlicher MV-Lauf noch nicht abgenommen, #653 unbekannte Bestände nicht geraten, #647/#677/#652 Betreiberpunkte Marcel, #646/#468 separate Freigaben. Keine Produktion/Backups verändert.
- Rückrolle: gezielter Revert dieses Code-/Dokumentationscommits, keine Datenänderung. Normaler Push nur origin dev.
- Nächste Aktion: kurze gh run view-Abfragen bis Endergebnis; tatsächliche weitere Fehler beheben, #663/#675 erst nach grüner vollständiger CI und danach #653 Restpunkte.
