# ADR-0010 — Bewertungsmodell auf bestehenden Beitragszeilen

Status: Accepted für die DEV-Architektur (2026-12-03, #580); keine Produktionsfreigabe. Referenz: P03-05, ADR-0007.

## Kontext

Die bestehende comments-Tabelle enthält Spielebewertungen bereits mit optionalem Text, zwei Vote-Feldern, Benutzer-, Spiel- und Kommentar-ID, Moderationsflag und SoftDeletes. Die API v3 unterstützt bereits reine Stimmen. Historische Bewertungsbeiträge, Reports, Moderation, Kommentar-IDs, API-Clients und Spielzähler müssen erhalten bleiben.

## Entscheidung

- Keine parallele Review-Tabelle, kein Copy-/Delete-Backfill und kein Schemawechsel. GameReviews ist das logische Review-Modell auf den unveränderten Comment-Zeilen. Die Trennung wird bei der Leseprojektion durchgeführt: beide Vote-Felder 0 = Diskussion, sonst historischer Bewertungsbeitrag.
- Nur exakt 1/0 oder 0/1 ist eine gültige Stimme. Pro Benutzer und Spiel zählt die jüngste gültige nicht moderierte, nicht soft-gelöschte Stimme (created_at absteigend, ID absteigend). Ältere Bewertungen bleiben inklusive Text und ID sichtbar, ausdrücklich als historisch nicht gewertet; uneindeutige Altwerte bleiben erhalten und werden nicht gezählt. Keine Änderung der Altwerte.
- Ein gemeinsames Vote-Prädikat für Game-Accessor, Detail und CheckRateableHelper (Game-Zweig); API v3 und Web nutzen dieselbe bereits bestehende Spiel-Zeilensperre beim Schreiben. Neue explizite Review-Form über bestehende POST-Route und Policy: up/down, optionaler Text, doppelte Stimme 409. Neue neutrale Kommentarform ohne Bewertung; alte kombinierte Web- und API-Verträge bleiben erhalten. Keine neue Fähigkeit zum Ändern eigener Stimmen; Moderation bleibt im bestehenden Vertrag.
- Der bestehende gespeicherte comments-Zähler und die API-Kommentarliste behalten ihre historische Bedeutung (alle sichtbaren Beitragszeilen einschließlich Reviews). Die neue Detailansicht trennt diese logisch. Vote-Zähler werden bei bestehenden Mutationspfaden aus der gemeinsamen Auswertung neu berechnet. Detailansicht nutzt aktuelle Werte, keine falschen 50 Prozent bei null Stimmen.
- Kein neuer Produktions- oder Release-Gate-Nachweis. Spätere separate Review-Entitäten nur bei konkreten zusätzlichen fachlichen Anforderungen und eigener Migration/ADR.

## Nachweis

Read-only DEV-Parität ohne neu angelegte QA-Daten: 874 sichtbare Beitragszeilen in 602 Spielgruppen, 581 bewertete Zeilen; alte und neue Auswahl je 567 gültige aktuelle Stimmen, 14 historische Bewertungszeilen, null Aggregat-/Partitionsabweichungen. Keine ungültigen sichtbaren Vote-Kombinationen im geprüften Bestand. Isolierte Tests decken auch widersprüchliche synthetische Altwerte, Duplikate, Moderation, Wiederherstellung und SoftDeletes ab. Siehe Übergabe.
