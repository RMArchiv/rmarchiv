# Entscheidungsvorlage — öffentliche SHA-256-Prüfsummen (P05-02)

**Status: Variante C freigegeben am 2026-12-05, entschieden durch Marcel.** Umsetzung #621; Produktion bleibt unberührt.

| Option | Umfang |
|---|---|
| A (Ist-Zustand) | Sämtliche Fixity-Receipts und Prüfsummen intern halten. |
| B (Vorschlag) | SHA-256 und Prüfdatum nur auf der Detail-/Downloadansicht einer aktuell öffentlich sichtbaren, freigegebenen und tatsächlich herunterladbaren Version mit aktueller bestätigter Match-Beobachtung. |
| C | B plus öffentliche API; zusätzliche Scraping-/Korrelationseffekte und API-Vertrag vorab prüfen. |

Nutzen: Nutzer können die tatsächlich angebotene Datei auf Bytegleichheit mit einem archivierten Vergleichswert prüfen. Ein Hash belegt weder Herkunft noch Malwarefreiheit oder Lizenz. Auch ein Hash ohne Datei kann Inhalte wiedererkennbar machen.

Empfehlung B, falls ausdrücklich freigegeben: dieselbe aktuelle Download-Policy, Elternsichtbarkeit (einschließlich QA/NSFW), Sperr-/Löschstatus, kanonischer Pfad und aktueller Stat-Fingerprint; niemals private, gesperrte, fehlende, abweichende, stale oder nur reference-geprüfte Dateien ausgeben. Keine internen Receipts, Originalpfade, private Belege oder historischen Hashes veröffentlichen. Nach Sperrung/Änderung sofort aus Ausgabe und Caches entfernen. Separate Regressionen für Gast/Member/Admin/Owner, API, Cache, Sperre und Dateiwechsel vor Aktivierung. Keine öffentliche API ohne eigene Zustimmung.

Ursprüngliche Entscheidungsvorlage (historisch): A, B oder C. Maßgeblich ist die folgende Betreiberentscheidung.


## Verbindliche Entscheidung — 2026-12-05

**Variante C, entschieden durch Marcel.** SHA-256 und Prüfdatum öffentlich in Download-/Versionsansicht und öffentlicher API (v3, kompatible v1-Dateiliste). Ausschließlich aktuell öffentlich sichtbare und herunterladbare Versionen, nicht gesperrt/withdrawn/internal_qa/NSFW, mit letzter Fixity-Beobachtung matched und aktuellem Stat-Fingerprint. Erste Referenz ohne bestätigenden Vergleich reicht nicht. Keine historischen oder privaten Receipts, keine Veröffentlichung bei fehlender/abweichender/ungeprüfter Datei. Diese Entscheidung ersetzt den früheren Default A. Bekannt reservierte RMArchiv-QA-TEST-Fixtures bleiben auch vor historischer Klassifizierung ausgeschlossen. Keine Freigabe privater Quellen oder anderer Daten. Kein Produktionsdeployment. Issue #621.


### Umsetzungsvertrag #621

Rollback-Flag `RMARCHIV_PUBLIC_CHECKSUMS_ENABLED`, nach der ausdrücklichen C-Freigabe Default true. Das davon unabhängige Fixity-/Recurring-Flag bleibt unverändert default-off. Eine gemeinsame, ungecachte Publikationsregel liest den aktuellen Dateistatus, die öffentliche Elternsichtbarkeit und den neuesten Receipt (MAX(id) vor Statusfilter) aus der DB und prüft tatsächliche Lesbarkeit und aktuellen Stat-Fingerprint. Nur `matched`, nicht `reference`. Bekannte RMArchiv-QA-TEST-Markierungen in Spieltitel oder Versionsname werden vorsorglich ausgeschlossen; keine historische Klassifikation geändert. Ausgabe ausschließlich SHA-256 und Prüfdatum (ISO 8601 mit Offset in API), niemals Receipt-ID, Snapshot, Originalpfad oder historische Hashes. Web und API-Dateiantworten `private, no-store`, Dingo Conditional Request für diese drei API-Routen aus. Neue Requests nach Sperrung/Entzug liefern keine Prüfsumme; bereits kopierte oder gespeicherte öffentliche Werte sind naturgemäß nicht rückholbar. Stat-Fingerprint ersetzt keine erneute Byte-Prüfung bei adversarieller gleichzeitiger lokaler Mutation.

API: v3 Game-Detail `data.gamefiles[]`, v3 Gamefiles `data[]`, v1 Game-Detail `game.gamefiles[Datei-ID]` je `sha256`, `checksum_checked_at` (beide null, wenn nicht freigegeben; ausgeschlossene Dateien bleiben ausgeschlossen). Client-Inkrementalliste `/api/client/games/{datetime}` enthält keine Versions-/Dateiobjekte; unverändert, weil neue Receipts und Entzug nicht zwingend das Spiel-Update-Datum ändern. Clients nutzen die aktuelle v3-Dateiliste statt dauerhaft inkrementell gespeicherter Prüfsummen. API-Vertrag in apiary.apib. Kein zusätzlicher Download, Scan, Backfill oder Timer.
