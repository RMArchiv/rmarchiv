# Übergabe — 2026-12-06 / P04-06

- Status: IN_PROGRESS (#415, #663, #675); dev, Ausgang `917a30a2`, sauberer Arbeitsbaum vor Änderung. Letzte grüne CI `47626804244` für `4d2c90dc`.
- Ziel: echte B1-Engine, Zwei-Konten-Start/Save/Continue/Tracking; CI 47631172544 scheitert vor Titel, synthetischer Adapter, B1 disabled und exakter Cleanup PASS.
- Änderung: `scripts/ci-mv-b1-browser.cjs` lässt exakten versionsgebundenen Save-Load-POST ohne Query zu, wie unabhängiger Adaptertest; wartet auf echten 200-Response und Parent-Initialisierung vor Titel. #663 vor Änderung kommentiert. Keine Änderung der Anwendungslogik, Sandbox, CSP, Egress oder Flags. Keine Migration.
- ADR-0004/0007/0015 bleiben unverändert. Kein neuer Lizenzimport.
- Tests: `git diff --check` PASS; `node --check` durch MCP-Policy abgelehnt, keine Umgehung. DEV `curl` /login HTTP 200, keine UI-Änderung oder Live-Schreibtests. Remote-CI des gemeinsamen Code-/Dokumentationscommits noch nicht bestätigt.
- Offene Risiken: tatsächlicher Titel und alle weiteren B1-Schritte müssen in isolierter CI nachgewiesen werden. #653 unbekannte Altbestände/Nicht-P04-Abhängigkeiten offen; #647/#677/#652 reale Betreiberpunkte bei Marcel, #646/#468 separate Freigaben, Flags aus. Kein Zugriff auf Produktionsdaten oder Backups.
- Rückrolle: gezielter Revert des gemeinsamen Commits auf dev; keine Datenänderung. Nur eigene Dateien stagen, regulär origin dev pushen.
- Nächste Aktion: neue Remote-CI prüfen, bei Fehler tatsächliche Ursache beheben, erst nach Grün B1-Abnahme belegen; danach #653 Restpunkte ohne Raten.
