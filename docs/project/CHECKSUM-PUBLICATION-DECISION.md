# Entscheidungsvorlage — öffentliche SHA-256-Prüfsummen (P05-02)

**Status: Entscheidung ausstehend. Keine Implementierung oder Freigabe.**

| Option | Umfang |
|---|---|
| A (Ist-Zustand) | Sämtliche Fixity-Receipts und Prüfsummen intern halten. |
| B (Vorschlag) | SHA-256 und Prüfdatum nur auf der Detail-/Downloadansicht einer aktuell öffentlich sichtbaren, freigegebenen und tatsächlich herunterladbaren Version mit aktueller bestätigter Match-Beobachtung. |
| C | B plus öffentliche API; zusätzliche Scraping-/Korrelationseffekte und API-Vertrag vorab prüfen. |

Nutzen: Nutzer können die tatsächlich angebotene Datei auf Bytegleichheit mit einem archivierten Vergleichswert prüfen. Ein Hash belegt weder Herkunft noch Malwarefreiheit oder Lizenz. Auch ein Hash ohne Datei kann Inhalte wiedererkennbar machen.

Empfehlung B, falls ausdrücklich freigegeben: dieselbe aktuelle Download-Policy, Elternsichtbarkeit (einschließlich QA/NSFW), Sperr-/Löschstatus, kanonischer Pfad und aktueller Stat-Fingerprint; niemals private, gesperrte, fehlende, abweichende, stale oder nur reference-geprüfte Dateien ausgeben. Keine internen Receipts, Originalpfade, private Belege oder historischen Hashes veröffentlichen. Nach Sperrung/Änderung sofort aus Ausgabe und Caches entfernen. Separate Regressionen für Gast/Member/Admin/Owner, API, Cache, Sperre und Dateiwechsel vor Aktivierung. Keine öffentliche API ohne eigene Zustimmung.

Betreiberentscheidung: A, B oder C? Bis zur ausdrücklichen Entscheidung bleibt A wirksam.
