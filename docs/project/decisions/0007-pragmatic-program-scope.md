# ADR-0007 — Ursprünglicher Projektumfang und pragmatische Reihenfolge

Status: Accepted (Nutzerentscheidung 2026-12-02). Bezug #394, #396, #470.

## Kontext und Entscheidung

Nach den zahlreichen RAR-/Player-Spezialaufgaben hat der Nutzer die Rückkehr zum ursprünglichen Website-Entwicklungsplan bestätigt: Sicherheitsanforderungen bleiben verbindlich, aber keine unverhältnismäßige Vertiefung eines einzelnen Spezialthemas. Die 52 ursprünglichen Pakete und ihre fachlichen Abnahmekriterien bleiben erhalten. Keine künstliche Fortschrittserhöhung durch Schließen nicht abgenommener Arbeit.

- P01-04 konzentriert sich auf den ursprünglichen Vertrag: berechtigter und validierter Upload, sichere Download-/Storage-Zugriffe, Backup-Identität, begrenzte ZIP-/Player-Auslieferung, Originalerhalt und negative/positive Regressionen. Tatsächliche Betriebs-/Browser-/Sicherheitsdefizite bleiben offen. P01-04 bleibt BLOCKED bis die erforderlichen Nachweise möglich sind; #394 nicht schließen.
- Die nichtdestruktive RAR-Konvertierung (#470) ist eine eigene Folgeentwicklung, kein Anlass für weitere unbegrenzte Decoder-Forschung innerhalb P01-04. Offene #475/#476/#493/#498 bleiben unter ihren bestehenden IDs und mit allen Sicherheits-/Betriebsanforderungen offen. Fachlich bei P05-04 (Archiv-Inhaltsanalyse) bzw. P08-01 (Player-Kompatibilität) wieder aufnehmen. Bereits implementierte Entwicklungsstände, CI und Dokumentation erhalten; alte destruktive CLI bleibt deaktiviert, keine experimentelle Konvertierung, Resolverfreigabe oder Betriebsprovisionierung vor Abnahme. Bestehende sichere Downloads und Originalarchive nicht verändern. Kritische Befunde an aktiv erreichbaren Funktionen sofort bearbeiten; keine pauschale CVE-Ausnahme.
- Bei blockierten Paketen das nächste ursprüngliche Paket mit erfüllten Abhängigkeiten bearbeiten (jetzt P01-06, abhängig nur von P01-02). Unabhängige Teilimplementierungen späterer Pakete sind zulässig, wenn ihre konkreten Voraussetzungen belegt und die fehlenden Abnahmen ausdrücklich dokumentiert sind; die Paket- und Release-Gates bleiben unverändert. Keine Aktivierung abhängiger/ungeprüfter Funktionen. Ein blockierter Betreiber-/Browsernachweis ist nicht gleichbedeutend mit einer behobenen Lücke.
- Arbeit nach konkretem Nutzen und Risiko priorisieren: aktive Sicherheits-/Datenverlustfehler und defekte Abläufe zuerst, dann die ursprünglichen UI-/Katalog-/Bibliotheks-/Community-Ziele. Neue Spezialprojekte nur begründet und getrennt planen. Vor weiteren Spezialschritten prüfen, ob sie eine ursprüngliche Anforderung tatsächlich erfüllen.

Rollback: Rückkehr zur sequenziellen Bearbeitung jederzeit möglich, keine Daten-/Schemaänderung durch diese Planentscheidung. Keine Produktionsfreigabe.

Nachtrag 2026-12-02: ausdrücklich gewünschte Erweiterung um P07-09/10 gemäß [ADR-0008](0008-events-contests.md); die 52 ursprünglichen Pakete bleiben erhalten, insgesamt 54. Keine vorgezogene fachliche Freigabe.
