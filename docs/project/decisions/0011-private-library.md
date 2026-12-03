# ADR-0011 — Private Bibliothek unabhängig von Bestandslisten

Status: Accepted für die DEV-Datenmodell-Teilimplementierung 2026-12-03 (#584), keine UI-/Produktionsfreigabe. Referenz P04-01, ADR-0007.

## Entscheidung

- user_game_states mit genau einem Datensatz je Nutzer/Spiel (Unique), user_id BIGINT UNSIGNED gemäß Laratrust-Migration 2025, game_id INT UNSIGNED, FK Cascade bei physischem Löschen des Kontos/Spiels. Soft-deleted/gesperrte Spiele verbleiben referenziert, keine sichtbaren Katalogmetadaten in private Exportdaten mischen. Kein Backfill aus Listen, Votes, Download- oder Playerdaten; Bestandslisten bleiben unverändert und behalten ihren bisherigen Vertrag.
- Status nullable, erlaubte Zustände planned/playing/completed/abandoned/played; jeder Wechsel einschließlich Korrektur erlaubt, ohne Fortschritts- oder Zeitannahmen. Null Status für Favorit/Notiz ohne Spielstatus. Favorit unabhängig, Notiz optional maximal 2000 Zeichen, normalisierter Rand-Whitespace; leerer Gesamtdatensatz nicht speichern, stattdessen explizit entfernen. Zeitstempel tatsächlicher DB-Präzision, unveränderter Vollupdate ohne Zeitstempeländerung. ENUM plus CHECK und Boolean-CHECK wegen nichtstrikter Legacy-Verbindung.
- PersonalLibrary ausschließlich serverinterner Dienst; Actor aus vertrauenswürdiger Authentifizierung, Konto frisch laden, Policy ohne Admin-Ausnahme, eigene Abfragen, Update mit User-Zeilensperre und aktueller Spielsichtbarkeit/Lock, keine frei übergebene Nutzer-ID. Entfernen eigener Einträge auch bei verborgenen Spielen, wiederholtes Entfernen idempotent. Expliziter iterierbarer eigener Datenexport ohne Katalogdaten (auch zurückgezogene Einträge als eigene IDs), keine automatische Serialisierung oder Revision/Activitylog privater Notizen. Kein Public-API- oder HTTP-Endpunkt in diesem Paket.
- Featureflag RMARCHIV_LIBRARY_ENABLED standardmäßig false, keine Navigation/UI bis geprüfte private Endpunkte. Additive Migration, private Schema-/Ledger-Sicherung, down absichtlich ohne Löschung. Rollback Flag aus und Code revert, Schema/Daten erhalten. Globale Datenbankkonfiguration unverändert.
- Zeichenvertrag: Tabelle utf8mb4, bestehende MySQL-Verbindung aber utf8/utf8mb3 und nichtstrikt; tatsächlicher isolierter Roundtrip beschädigte supplementary Unicode. Vorläufige BMP-Validierung statt stiller Datenkorruption, #585 für sicheren vollständigen Unicode-Vertrag vor UI-Freigabe. Kein unkontrolliertes globales Charset-Upgrade. Notiz bleibt Plaintext, spätere UI muss escaped ausgeben.

## Offene Abnahme

HTTP-/UI-Export und -Löschung, CSRF, private UI und End-to-End-Abnahme gehören zu folgenden Teilpaketen. Keine Freigabe von P04-01, P03-06 oder Player. Gleichzeitige Schreiblast nicht separat gemessen; Transaktions-/Unique-Vertrag und idempotente Wiederholung isoliert getestet. Siehe Handoff.
