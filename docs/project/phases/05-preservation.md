# Phase 05 — Digitale Archivierung

Alle Pakete starten TODO; Status ausschließlich in ../STATUS.md. Reihenfolge und Abhängigkeiten verbindlich. Jedes Paket muss zusätzlich WORKFLOW, ARCHITECTURE, DESIGN und QUALITY erfüllen. Aufwände sind relativ, keine Termine. Rollback bei Schemaänderungen: Backup, additive Migration und Featureflag; niemals Datenverlust durch blindes down.

## P05-01 — Archivstatus und Provenienzmodell

- Abhängigkeiten: P04-06.
- Einstiegspunkte: Game, GamesFile, MissingController, neue Migrationen.
- Umsetzung: Archivstatus getrennt von Spielbarkeit/Verfügbarkeit/Rechten; Kriterien Originaldatei, Beschreibung, Screenshots, Entwickler, Release-Datum, Integritätsprüfung, Quellen/Website, Versionen. Unknown/N/A explizit, nachvollziehbarer Score (erfüllt/anwendbar) plus Kriterien und Zeitpunkt. Provenienz mit Quelle, Datum, Beleg, Originalname, Freigabe und Sichtbarkeit; Versionen und historische URLs dokumentieren.
- Abnahme / Tests: Kriterien korrekt bei fehlend/unbekannt/nicht anwendbar, gesperrte Datei nie als verfügbar; keine privaten Quellen sichtbar; Migration bewahrt alle alten Daten.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P05-02 — Integrität, Hashes und Duplikate

- Abhängigkeiten: P05-01.
- Einstiegspunkte: GamesFile, GameFileController, Jobs, Storage.
- Umsetzung: SHA-256 streamen, Dateigröße/Originalname erhalten, Prüfzeitpunkt und Status; idempotente chunked Backfill-Jobs und planbare Wiederholungsprüfung, Duplikatkandidaten über Hash mit Review (keine automatische Löschung); Disk-/Queue-Limits und Audit. Prüfsummen öffentlich nur für freigegebene Dateien.
- Abnahme / Tests: Fixtures gleiche/abweichende/beschädigte/fehlende Dateien; Job retry/resume ohne Doppelarbeit; kein Datenverlust oder unberechtigter Download; Status und Zeitpunkt korrekt.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P05-03 — Sichere Upload-Pipeline und Malware-Scan

- Abhängigkeiten: P05-02,P01-04.
- Einstiegspunkte: GameFileController, FineUploaderController, Jobs, config/storage.
- Umsetzung: Quarantäne, asynchroner ClamAV-Scan mit Signaturzeitpunkt, fail-closed bei Fehler/Timeout, Limits und Moderationsfreigabe; bestehende Dateien gestaffelt prüfen. Scanner-Deployment und Ressourcenbudget per ADR; keine Ausführung archivierten Codes, keine externen Dateiübermittlungen.
- Abnahme / Tests: Test mit ungefährlichen Scanner-Fixtures (inkl. EICAR nach Umgebungsvorgabe), Fehler/Timeout, verdächtige Dateien bleiben gesperrt; saubere Dateien erst nach Freigabe; Retry und Audit.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P05-04 — Archiv-Inhaltsanalyse und Maker-Erkennung

- Abhängigkeiten: P05-02,P05-03.
- Einstiegspunkte: GamesFile, bestehende Archive-/Player-Helfer, Jobs.
- Umsetzung: Sichere Metadatenextraktion ohne Ausführung; ZIP/unterstützte Archivtypen, Dateiliste, Maker-/RTP-Indizien und Konfidenz, Größen-/Zeit-/Rekursionsgrenzen, Zip-Slip/Symlink/Zip-Bomb-Schutz. Vorschläge vor Übernahme bestätigen; verschlüsselte/defekte Archive als unbekannt.
- Abnahme / Tests: Fixtures je Maker/Archivtyp, unklar/verschlüsselt, Limits und Traversal-Test; keine Dateiausgabe außerhalb Sandbox, keine Originaländerung, menschliche Korrektur möglich.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P05-05 — Archivierungs-Dashboard und verschollene Spiele

- Abhängigkeiten: P05-01,P05-02,P05-04.
- Einstiegspunkte: MissingController, resources/views/missing/, Game Detail.
- Umsetzung: Bestehende vier Missing-Listen zusammenführen, Filter für fehlende Felder/Integrität/Provenienz; öffentliches Register verschollener Spiele, Suchaufrufe und Einreichungen, wiedergefundene Spiele mit Moderationshistorie; keine öffentliche private Quelle. Archiv-Checkliste auf Detailseite, Community-Beiträge über Review.
- Abnahme / Tests: Statuswechsel und Quellenprüfung nachvollziehbar; unvollständiges Spiel bleibt auffindbar, wiedergefunden erst nach Freigabe; Rechte und alte Missing-URLs, mobile UI.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P05-06 — Versions- und Erhaltungshistorie

- Abhängigkeiten: P05-01,P05-04,P05-05.
- Einstiegspunkte: GameFileController, HistoryController, GamesFile, detail views.
- Umsetzung: Versionen/Release-Daten und Changelog (bekannt/unsicher/Beleg), originale Dateinamen und Archivlinks, Lizenz/Download-Sperre, Historie von Hash/Scan/Provenienz. Öffentliche Metadaten vs interne Auditdaten; keine Behauptung einer vollständigen Versionsliste ohne Nachweis.
- Abnahme / Tests: Versionsvergleich, chronologische Sortierung inkl. unbekanntem Datum, Metadatenkorrektur ohne Binärverlust, Sperrstatus bleibt wirksam.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P05-07 — Gate: Archivierung und Wiederherstellung

- Abhängigkeiten: P05-01,P05-02,P05-03,P05-04,P05-05,P05-06.
- Einstiegspunkte: Jobs, Tests, Dev Storage.
- Umsetzung: Integritäts-/Scan-/Extraktions-/Moderationstests, Retry, Kapazitäts-/Lastmessung, Backup/Restore mit Testobjekten, Rückrollplan und dokumentierte Kriterien/Retention.
- Abnahme / Tests: Keine ungeprüfte Datei freigegeben, kein automatisches Löschen, Backfill resumable, Restore geprüft, keine kritischen Befunde.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.
