# Phase 08 — Browser-Player, PWA und Abschluss

Alle Pakete starten TODO; Status ausschließlich in ../STATUS.md. Reihenfolge und Abhängigkeiten verbindlich. Jedes Paket muss zusätzlich WORKFLOW, ARCHITECTURE, DESIGN und QUALITY erfüllen. Aufwände sind relativ, keine Termine. Rollback bei Schemaänderungen: Backup, additive Migration und Featureflag; niemals Datenverlust durch blindes down.

## P08-01 — Player-Shell und Kompatibilitätsmatrix

- Abhängigkeiten: P07-08.
- Einstiegspunkte: Player2kController, PlayerMvController, player/, playermv/, GameFile.
- Umsetzung: Gemeinsame Player-Shell mit Start/Fehler/Ladezuständen, Kompatibilitätsstatus je Datei (spielbar/teilweise/nicht/unbekannt + Testdatum), klare Anforderungen RTP/Engine, Fehler melden mit bereinigtem Kontext; vorhandene EasyRPG/MV-Integrationen wiederverwenden.
- Abnahme / Tests: Repräsentative rechtlich zulässige Testspiele je Engine; fehlende RTP/Datei/Netzfehler, gesperrte Datei und Gast korrekt; Status nicht als garantiert ausgeben.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P08-02 — Steuerung, Vollbild und mobile Nutzung

- Abhängigkeiten: P08-01.
- Einstiegspunkte: player/, playermv/, JS player modules.
- Umsetzung: Einheitliche Steuerungs-Hilfe, Vollbild, Gamepad-Mapping, virtuelles Steuerkreuz/Tasten, Touch und Keyboard, Pause/Fokus/Audio-Verhalten; Engine-spezifische Adapter, reduced motion und Eingabe-Konflikte berücksichtigen.
- Abnahme / Tests: Desktop/Mobile, Keyboard/Gamepad (reale Hardware oder klar begrenzte Simulation), Rotation/Fullscreen, keine verlorene Steuerung; keine Behauptung getesteter Geräte ohne Test.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P08-03 — Cloud-Spielstände und Wiederherstellung

- Abhängigkeiten: P08-01,P04-05.
- Einstiegspunkte: SavegameController, SavegameManagerController, Player APIs.
- Umsetzung: Bestehende Server-Saves ausbauen: versionsgebundene Slots, Sync über Geräte, Version/Checksum, Konflikterkennung (kein stilles Überschreiben), automatische begrenzte Backups, Restore/Import/Export, Quotas, atomic writes und Ownership; Migration vorhandener Savegames ohne Verlust.
- Abnahme / Tests: Zwei Geräte/Konten mit Fixtures, Offline-Konflikt, Slot-Wechsel, falsche Version, Backup/Restore, Quota und IDOR; alte Saves weiterhin ladbar.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P08-04 — Player und Bibliothek integrieren

- Abhängigkeiten: P08-02,P08-03,P04-04.
- Einstiegspunkte: Player adapters, Playtime, Library.
- Umsetzung: Weiter spielen mit kompatiblem Save/Version, Session-Heartbeat, Pause/hidden/timeout, letzte Aktivität; Game/File sauber trennen, Fehlerbericht mit Opt-in; Spielzeit in Bibliothek und optional aggregiert. Kein Tracking außerhalb aktiver Session.
- Abnahme / Tests: Start/Pause/Resume/Crash/Tabwechsel/Netzabbruch, keine doppelte Zeit, Save-Konflikt UI, Bibliothek stimmt mit tatsächlichen Daten.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P08-05 — PWA und sichere Caching-Strategie

- Abhängigkeiten: P08-04.
- Einstiegspunkte: layouts, public manifest/service worker, Vite.
- Umsetzung: Installierbares Manifest, Icons/StartURL, Update-UI, sichere Offline-Fehlerseite; nur öffentliche statische Assets versioniert cachen, private Inhalte/Saves/Auth/Downloads nie im Shared Cache, Logout bereinigt nutzerspezifischen State; Offline-Spiele nur separater rechtlich/technisch geprüfter Scope. Kein blindes Cache-all.
- Abnahme / Tests: Installierbarkeit auf unterstützten Browsern, Offline/Online/Update, Logout und Kontowechsel ohne Datenleak, alte Assets invalidiert, Fallback für nicht unterstützte Browser.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P08-06 — Gesamtintegration, Performance und Betriebsdokumentation

- Abhängigkeiten: P08-01,P08-02,P08-03,P08-04,P08-05.
- Einstiegspunkte: tests, docs, CI, Monitoring, Deployment.
- Umsetzung: Alle früheren Gates wiederholen; vollständige Journey-Matrix, reproduzierbarer Build, DB-Migration auf repräsentativen anonymisierten Daten, Backup/Restore, Queue/Index/Scanner-Betrieb, Performance/Accessibility/i18n, Security Review, Betriebs-/Rollback-Runbook und bekannte Risiken. Produktionsfreigabe separat beantragen.
- Abnahme / Tests: Alle Kriterien der QUALITY erfüllt, keine kritischen offenen Punkte, konkrete Messdaten und Tests, Release-Kandidat dokumentiert; kein selbstständiges Deployment.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P08-07 — Gate: Release-Kandidat und Projektübergabe

- Abhängigkeiten: P08-06.
- Einstiegspunkte: STATUS.md, ROADMAP.md, docs/handoffs.
- Umsetzung: Vollständigkeitsabgleich aller initialen Themen und ADRs, offene Folgearbeit mit IDs, Release Notes, Handoff und Freigabecheckliste. Nicht umgesetzte Optionen nur mit dokumentierter Nutzerentscheidung und Alternativlösung schließen.
- Abnahme / Tests: Jedes Pflichtpaket DONE und belegt, explizit beschlossene Optionen nachvollziehbar, Release-Status und Rollback verifiziert; master und Produktion bleiben unverändert bis Freigabe.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.
