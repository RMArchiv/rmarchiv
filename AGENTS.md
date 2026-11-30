# RMArchiv — verbindliche Arbeitsanweisung für KI und Menschen

Gilt für dieses Repository. Einstieg für jede neue Sitzung: [docs/README.md](docs/README.md), danach [STATUS](docs/project/STATUS.md), [Arbeitsprozess](docs/project/WORKFLOW.md), [Architektur](docs/project/ARCHITECTURE.md), [Designsystem](docs/project/DESIGN.md), [Qualität](docs/project/QUALITY.md) und das nächste Arbeitspaket in der Roadmap. Lies vorhandene Entscheidungen und den letzten Handoff. Repository und Tests sind die Wahrheit über implementierten Zustand; Dokumentation ist die Wahrheit über Ziel und Regeln, nicht Beweis für Fertigstellung.

- Nur im Branch dev oder einem daraus abgeleiteten Featurebranch entwickeln; keine Änderungen an master oder Produktivsystem ohne ausdrückliche Freigabe. Kein Force-Push, Reset fremder Änderungen, automatisches Produktionsdeployment oder Zugriff auf Produktionsdaten.
- Entwickle direkt unter /home/docker/rmarchiv/dev/web (dev.rmarchiv.de). Nach jeder geprüften Änderung die Dev-Laufzeit aktualisieren (Assets, Pakete, additive Migrationen falls nötig, Caches) und die tatsächlich sichtbare Website prüfen. Keine neuen vollständigen Kopien oder zusätzlichen Datenbanken als Routine; nur bei notwendiger Isolation destruktiver Tests, riskanten Migrationen oder konkretem Rückrollbedarf. Bestehende Dev-Daten erhalten. Produktion rmarchiv.de bleibt unberührt.
- Nach geprüftem Commit regulär nach origin dev pushen (Nutzerfreigabe 01.12.2026); CI-Ergebnis prüfen. Kein Force-Push, kein Push nach master.
- Pro Arbeitspaket: Ist-Zustand prüfen, Abhängigkeiten bestätigen, kleine nachvollziehbare Änderungen, Tests, Abnahme, Dokumentation und Commit. Keine ungeprüften Erfolgsmeldungen. Keine erfundenen Daten, keine Mock-Funktion als fertig markieren.
- Bestehende Laravel/Blade/Bootstrap-Anwendung schrittweise weiterentwickeln; bestehende Funktionen und URLs erhalten, sofern keine dokumentierte Sicherheitskorrektur nötig ist. Keine neue Plattform ohne ADR.
- Sicherheits-, Datenschutz-, Archivierungs- und UI-Regeln gelten in jedem Paket. Keine Geheimnisse, .env, Dumps, Logs mit personenbezogenen Daten oder generierten Artefakte committen.
- Bei Unterbrechung STATUS, Handoff und offene Prüfpunkte aktualisieren; nächster Agent setzt dort an. Fortschritt nur mit belegten Ergebnissen. Bei Konflikten gilt: Sicherheitsregeln > ADR > Qualitätsregeln > Phasenplan; Widersprüche explizit dokumentieren.

Dieses Dokument darf nur mit begründeter, dokumentierter Änderung der Projektregeln geändert werden.
