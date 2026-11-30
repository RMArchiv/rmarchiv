# Phase 06 — Administration, Moderation und Datenqualität

Alle Pakete starten TODO; Status ausschließlich in ../STATUS.md. Reihenfolge und Abhängigkeiten verbindlich. Jedes Paket muss zusätzlich WORKFLOW, ARCHITECTURE, DESIGN und QUALITY erfüllen. Aufwände sind relativ, keine Termine. Rollback bei Schemaänderungen: Backup, additive Migration und Featureflag; niemals Datenverlust durch blindes down.

## P06-01 — Admin-Architektur und Dashboard

- Abhängigkeiten: P05-07.
- Einstiegspunkte: routes, UserPermissionController, ReportController, Admin views.
- Umsetzung: Spike bestehendes Blade vs Filament (Laravel-Version, Rechte, Theme, Kosten, Betrieb); ADR. /admin permission-gated, KPIs offene Reports, Archivlücken, Einreichungen, Scan-/Jobstatus, Benutzer/Rollen, Tags/Spiele; nur echte Daten, drill-down, keine privaten Inhalte unnötig anzeigen.
- Abnahme / Tests: Gast/Mitglied ausgeschlossen, Moderatoren rollenbezogen eingeschränkt, Admin-Zähler mit DB geprüft, Links und Mobile; keine Umgehung bestehender Policies.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P06-02 — Moderations- und Freigabe-Workflow

- Abhängigkeiten: P06-01.
- Einstiegspunkte: ReportController, NewsController, GameController, SubmitController, reports/.
- Umsetzung: Einheitliche Queue für Meldungen, Einreichungen und Änderungsvorschläge; Status offen/in Prüfung/akzeptiert/abgelehnt/geschlossen, Verantwortlicher, Notizen intern, Begründung und Audit; sichere Vorschau, Benachrichtigung ohne private Inhalte, dedup/Spam-Limits. Bestehende Reports übernehmen.
- Abnahme / Tests: Rollen- und Statusübergänge getestet, doppelte Bearbeitung race-safe, private Notizen verborgen, keine Freigabe ohne Prüfung; Alt-Reports erhalten.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P06-03 — Katalogpflege, Bulk und Merge

- Abhängigkeiten: P06-01,P06-02.
- Einstiegspunkte: Game/Developer/Tag Models, Admin services/views.
- Umsetzung: Massenbearbeitung mit Preview/Dry-run, expliziter Bestätigung, Limits und Audit; doppelte Entwickler und Tags zusammenführen, Aliase und Referenzen erhalten; Tag-Hierarchie zyklusfrei, Spiel-Duplikatworkflow zunächst Vorschlag. Transaktion/Backup, keine automatische Löschung von Dateien.
- Abnahme / Tests: Preview stimmt, Rollback/Restore an Fixtures, IDs/Relations/Awards/Listen erhalten, Konflikte erkannt, unberechtigte Bulk-Requests abgewiesen.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P06-04 — Audit, Systemstatus und Wiederherstellung

- Abhängigkeiten: P06-01,P06-02,P06-03.
- Einstiegspunkte: Activitylog/Revisionable, Jobs, Admin views.
- Umsetzung: Revisionsverlauf, wer/was/wann/warum, safe diff und kontrollierte Wiederherstellung von Metadaten; Queue/Scan/Index/Cache-Zustand, Retry nur berechtigt, Nightwatch optional mit separater Dev-Konfiguration; Log-Redaction, Retention, Status ohne Secrets.
- Abnahme / Tests: Audit vollständig und nicht frei manipulierbar, Restore erzeugt neue Revision, Jobs idempotent, keine sensiblen Logs öffentlich, Systemstatus nachvollziehbar.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P06-05 — Gate: Administration

- Abhängigkeiten: P06-01,P06-02,P06-03,P06-04.
- Einstiegspunkte: Tests, Dev.
- Umsetzung: Admin/Moderator/Member Rollenmatrix, Bulk/Review/Restore, alte Rechteverwaltung, Archivstatus, Audit, UI und Performance abnehmen.
- Abnahme / Tests: Alle erlaubten Aufgaben funktionieren, unberechtigte Aktionen scheitern, keine kritischen offenen Befunde.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.
