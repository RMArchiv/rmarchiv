# ADR-0013 — Datensparsame Spielzeit-Aufbewahrung

Status: Proposed, 2026-12-04. Bezug P04-04/#599, P04-05. Keine Freigabe zur automatischen Löschung.

## Ausgangslage

Manuelle Gesamtdauer und bestätigte automatische Sekunden sind private Bibliotheksdaten. Aktive Session-Metadaten werden für Sequenz-/Wiederholungsschutz benötigt; detaillierte Start-/Endzeitpunkte sind für dauerhafte Summen nicht erforderlich. Derzeit löscht keine Wartungsroutine bestätigte Zeiten; Ablauf markiert nur den Zustand. Nutzerlöschung entfernt die eigenen Zeiten atomar und erhöht die kontobezogene Generation.

## Vorschlag zur Betreiberentscheidung

- Manuelle Gesamtdauern und bestätigte automatische Summen bleiben bis zur bewussten Löschung oder Kontolöschung erhalten.
- Terminale automatische Sessions nach einer vorgeschlagenen Frist von 90 Tagen auf private Nutzer-/Spiel-/Datei-Zeitsummen mit UTC-Kalenderperioden verdichten. Perioden müssen den späteren Jahresrückblick korrekt unterstützen; über Periodengrenzen laufende Sessions dürfen nicht nachträglich pauschal einer Periode zugeordnet werden. Vor Aktivierung daher periodengenaue Gutschriften erfassen und testen. Keine historische Backfill-Annahme.
- Keine dauerhafte Aufbewahrung von UUID, Event-Sequenz und exakten Aktivitätszeitpunkten nach erfolgreicher Verdichtung. Vor Rohdatenlöschung einen begrenzten serverautorisierten Startvertrag entwickeln, damit alte Start-Retries nach Entfernen der Session-Zeile nicht neu erfasst werden können. Alte Ereignisse ohne Session bleiben abgewiesen.
- Verdichtung, Summen, Löschung und Export unter gemeinsamem Nutzer-Lock bzw. konsistentem Snapshot koordinieren; wiederholbare atomare Batches ohne doppelte Anrechnung. Datei-Hard-Delete- und Game-Hard-Delete-Policy bewusst festlegen. Export umfasst Rohdaten und verdichtete Daten ohne Doppelzählung; Nutzerlöschung umfasst beide.
- Keine Community-Auswertung ohne eigene ausdrückliche Freigabe, Einwilligung und Mindeststichprobe. Backup-Löschfristen, Wiederherstellungsverfahren mit Löschbarriere und Auskunftsweg für gesperrte Konten separat mit Betreiber abstimmen.

## Abnahme vor Freigabe

Betreiber bestätigt Frist und Aggregationstiefe; periodengenaue Summen, Wiederholungen, parallele Verdichtung/Löschung, alte Starts, Backup/Restore, Export und Last in isolierter Umgebung nachweisen. Wartungsschalter getrennt und standardmäßig aus. Ohne Betreiberentscheidung und Nachweise keine automatische Rohdatenlöschung und keine Tracking-Freigabe. Bis dahin bleibt die bestehende manuelle Löschfunktion erreichbar.

Rückrolle: vor einer Verdichtung Feature deaktivieren; nach einer Verdichtung nur Code-Rollback, der aggregierte Werte weiterhin liest und löschbar hält. Kein destruktiver Schema-Down und kein Zurückspielen gelöschter persönlicher Zeiten.
