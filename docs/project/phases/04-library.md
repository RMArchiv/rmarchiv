# Phase 04 — Persönliche Bibliothek

Alle Pakete starten TODO; Status ausschließlich in ../STATUS.md. Reihenfolge und Abhängigkeiten verbindlich. Jedes Paket muss zusätzlich WORKFLOW, ARCHITECTURE, DESIGN und QUALITY erfüllen. Aufwände sind relativ, keine Termine. Rollback bei Schemaänderungen: Backup, additive Migration und Featureflag; niemals Datenverlust durch blindes down.

## P04-01 — Bibliotheks-Datenmodell und Zustände

- Abhängigkeiten: P03-06.
- Einstiegspunkte: User, Game, UserList/UserListItem, neue Migrationen/Policies.
- Umsetzung: Modell für pro Nutzer/Spiel genau einen Spielstatus: vorgemerkt, aktuell, abgeschlossen, abgebrochen, optional gespielt ohne Abschluss; Favorit separat, persönliche Notiz, timestamps. Bestehende Listen nicht überschreiben, Migration/Backfill ohne Annahmen über Spielstatus. Privatsphäre Default privat.
- Abnahme / Tests: Unique/FK, erlaubte Statusübergänge, Löschen/Export, fremde Nutzer unberechtigt, idempotente Updates, alte Listen unverändert.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P04-02 — Bibliotheks-UI und Detailintegration

- Abhängigkeiten: P04-01.
- Einstiegspunkte: users/lists/, games/show, navigation, neue library views.
- Umsetzung: Mein Bereich mit Statuszählung, Favoriten, Suche/Filter/Sortierung, Notizen, zuletzt gespielt/Save vorhanden, Aktionen auf Detail/Grid/List, Empty States; Statusänderung ohne Seite zu verlieren. Weiterspielen zunächst aus tatsächlich vorhandenen Save-/Sessiondaten, keine erfundenen Werte.
- Abnahme / Tests: End-to-end Markieren/Statuswechsel/Notiz/Löschen, Persistenz, Mobile, private Inhalte nur Eigentümer; fremde und gesperrte Spiele korrekt.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P04-03 — Sammlungen und öffentliche Listen

- Abhängigkeiten: P04-01,P04-02.
- Einstiegspunkte: UserListController, UserList Models, views/users/lists/.
- Umsetzung: Bestehende Listen modernisieren: Titel/Beschreibung, Reihenfolge, Duplikatvermeidung, öffentliche/private Sichtbarkeit; Bestandslisten-Sichtbarkeit nicht heimlich ändern, Migrationspolicy dokumentieren. Freigabe über explizit öffentliche URL, kein Private-Index, CRUD und Eigentümerprüfung.
- Abnahme / Tests: Alte Listen erreichbar gemäß Policy, private nicht in Suche/Profil/API, Share nur bewusst, IDOR/CSRF Tests, Entfernen löscht nicht Spiel.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P04-04 — Spielzeit und Session-Vertrag

- Abhängigkeiten: P04-01.
- Einstiegspunkte: PlaytimeController (leer), Player2k/Mv, API, neue Migration/Service.
- Umsetzung: Manuelle Spielzeit für externe Spiele und automatische Sessions im Browser: serverseitig autorisiert, Start/Heartbeat/Pause/Ende mit idempotenten IDs, Inaktivität/Tab hidden/Timeout, keine Mehrfachzählung; getrennte Game/File-Aggregate, Nutzer kann manuelle Zeit korrigieren. Rate Limit, Retention und Datenschutz.
- Abnahme / Tests: Unit für Zeitgrenzen, Doppelte Events, mehrere Tabs und Netzabbrüche; Fremd-Session abgewiesen; Zeit nur bei aktiver Nutzung; korrekt aggregiert.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P04-05 — Bibliothek mit Spielständen und Jahresrückblick

- Abhängigkeiten: P04-02,P04-03,P04-04.
- Einstiegspunkte: SavegameManagerController, Playtime, library dashboard.
- Umsetzung: Weiterspielen mit letzter kompatibler Datei/Save, Spielzeitübersicht, durchschnittliche Community-Spielzeit nur mit Mindeststichprobe/Einwilligung, Jahresresümee aus echten Daten, private Standardansicht und optionale teilbare Zusammenfassung. Savegame-Management verlinken; erweiterte Sync/Backups P08.
- Abnahme / Tests: Korrekte Zahlen inkl. fehlender Daten/Zeitzonen, kein Leak individueller Spielzeiten, Zugriffskontrolle auf Save, Jahresgrenzen und mobile Dashboard geprüft.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P04-06 — Gate: persönliche Daten und Bibliothek

- Abhängigkeiten: P04-01,P04-02,P04-03,P04-04,P04-05.
- Einstiegspunkte: Tests, Dev.
- Umsetzung: Zwei synthetische Konten, alte Listen, Status/Notiz, Sessions, private Listen, Weiterspielen und Datenauskunft/Löschung; Regression alter Savegames/Player.
- Abnahme / Tests: Keine Ownership-Leaks, Tests grün, keine unvollständigen Spielzeitmethoden öffentlich erreichbar; Handoff.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.
