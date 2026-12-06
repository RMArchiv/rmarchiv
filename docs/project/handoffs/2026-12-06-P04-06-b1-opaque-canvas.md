# Übergabe — 2026-12-06 / P04-06

- Status: IN_PROGRESS (#415, #663, #675, #682); dev, Ausgang `442114b8`, sauber. CI 47637810585 rot im B1-Titel, tainted Canvas; letzte vollständig grüne CI 47626804244.
- Ziel: tatsächliche B1-MV-Engine, Zwei-Konten-Start/Save/Continue/Tracking. Log zeigt keine fehlenden Fixture-Requests. Gepinnte Bitmap/Graphics/Window_Base-Quellen belegen fehlendes anonymes CORS vor Image.src. #682 vor Änderung eröffnet.
- Änderung: Runtime-Hook setzt für native Image-Konstruktionen vor Engine-Boot anonymes CORS. Kein Mock, keine Archiv-/Engine-Bytes geändert. Builder prüft quellengestütztes DB-/Systembildinventar und alle benannten Fixture-Assets sowie leere Audio-Referenzen, lokale Schrift und fehlende Fremdplugins. Browser prüft tatsächliche CORS-Header, keine Credentials, Skin-Pixel/Canvas-Readback, Ressourcen und redigierte Fehlerdiagnostik. PHPUnit prüft unveränderten serverseitigen Bildvertrag inklusive Fremdversion.
- ADR-0004/0007/0015 unverändert. Kein neuer Lizenzimport, keine Sandbox-/CSP-/Egress-/Flag-/Schemaänderung. Runtime bleibt im Betrieb deaktiviert; kein Nachweis genereller MV-Kompatibilität.
- Tests: vorheriger Lauf: übrige Browserproben einschließlich EasyRPG, Legacy, MV-Adapter und Cleanup PASS, B1 fail. `git diff --check` und DEV /login 200 PASS; Node-/Python-Syntaxcheck durch MCP-Sicherheitsrichtlinie abgelehnt, nicht umgangen. Neue Gesamt-CI erforderlich. Kein Live-Schreibtest, keine sichtbare UI-Änderung.
- Risiken/Blocker: B1 tatsächliche Abnahme offen; #653 unbekannte Bestände und Nicht-P04-Abhängigkeiten nicht geraten; #647/#677/#652 Betreiberpunkte Marcel; #646/#468 separate Freigaben. Keine Produktion/Backups verändert.
- Rückrolle: gezielter Revert des gemeinsamen Code-/Dokumentationscommits, keine Datenänderung. Normaler Push nur origin dev.
- Nächste Aktion: kurze gh run view-Abfragen, bei Fehler tatsächliche Ursache korrigieren, erst nach Grün B1 abnehmen. Danach #653 Restpunkte.
