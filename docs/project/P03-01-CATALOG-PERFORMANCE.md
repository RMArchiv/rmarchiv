# P03-01 — Katalog-Performance (#560)

Stand 2026-12-03, Vorherrevision 7db72638, danach lokale Änderungen dieses Teilpakets. DEV, keine Produktion. Messvertrag wie P01-07-BASELINE.md: öffentliche feste GET-URLs, Accept-Encoding identity, Accept-Language de, neue TLS-Verbindung je Abruf, 1 erster Abruf und 10 Folgeabrufe mit 125ms Abstand. p50/p95 nearest rank, bei zehn Werten p95 = Maximum. Kein garantiert kalter Servercache, keine Cacheflushs zur Messung, keine parallele Last. Normale GET-Telemetrie möglich. SQL-Stichprobe separater CLI-Kernel, keine SQL-/Bindungswerte oder Response-Inhalte ausgegeben. EXPLAIN ohne ANALYZE. Vergleiche innerhalb der heutigen Messreihe, nicht als SLA.

## HTTP-Messreihe

Alle 99 Abrufe HTTP 200. Zeiten ms, HTML unkomprimierte Bytes.

| Route | Vorher p50/p95 | Nachher 1 p50/p95 | Nachher 2 p50/p95 | HTML vorher | HTML nachher | Änderung |
|---|---:|---:|---:|---:|---:|---:|
| /games | 157/213 | 142/264,4 | 127,3/166,1 | 98780 | 86337 | -12,6% |
| /games?tag_q=RPG&include_subtags=1 | 140,5/220,4 | 126,5/188,7 | 131,9/164,1 | 83766 | 79423 | -5,2% |
| /games?letter=A&year_from=2000&year_to=2026&file_available=1&min_rating=0 | 130,7/200,3 | 167/200 | 131,2/233,9 | 105075 | 92632 | -11,8% |

HTML-Größe stabil in den Messreihen. Keine pauschale Geschwindigkeitsverbesserung: Standard-p95 zunächst +24%, Wiederholung unter Vorherwert. Kombinations-p50 zunächst +28%, Wiederholung nahe Vorherwert; p95 in Wiederholung +16,8%, erste Nachmessung hingegen praktisch gleich. Die beiden kurzen Messreihen zeigen Latenzstreuung; 10%-Regressionsziel nicht durchgehend belegt. Weitere repräsentative Messungen und Last-/Betriebsabnahme bleiben offen. Historische Ausgangsbeobachtung BASELINE.md ca. 370KB nicht methodisch identisch; heutige HTML-Größe nicht daraus als exakt kontrollierte Langzeitverbesserung berechnen.

## SQL und konkrete Änderungen

Alle drei CLI-Stichproben vorher/nachher 19 Queries, 18 unterschiedliche Formen, größte Wiederholung 2. SQL-Zeit vorher/nachher Standard 84,42/81,01 ms, Tag-Suche 81,36/57,65 ms, Kombination 64,73/52,83 ms. Einzelsamples, keine kausale Zeitersparnis behauptet.

EXPLAIN: tags ca. 1209 Zeilen Full Scan/Filesort, tag_relations ca. 13382 geschätzt über content_type bzw. Full Scan für Vorfahren, games ca. 3283 Full Scan und Sortierung, kombinierter Filter games_files ca. 4939 Full Scan in materialisierter EXISTS-Teilabfrage. Eager Loading verwendet vorhandene Indizes games_files_game_id_index, tag_relations_content_id_index, games_developer_game_id_index und PRIMARY. Rekursive Zweige bei leerer echter Hierarchie können child/parent Full Scan zeigen. Keine Indexmigration ohne repräsentative tatsächliche Hierarchie/Last und belastbaren Nutzen. Keine neue Cache-Schicht oder Scope-Änderung.

Korrekturen: bereits in den ersten 60 sichtbaren Tags enthaltene gewählte IDs nicht erneut abfragen; nur fehlende IDs (max. 10) mit derselben Sichtbarkeitsprüfung nachladen. Kompakte Option-/Checkbox-Schleifen ohne Verlust von Label, IDs, Werten oder Layout. Neuer isolierter Regressionstest mit 180 realen Fixture-Tagrelationen, einem Spiel, gefüllter Genre-Hierarchie und vier Filtervarianten. Budget max. 24 SQL-Abfragen und 150000 HTML-Bytes für genau diesen Fixture; keine zusätzliche Abfrage für bereits sichtbare Auswahl, max. eine für fehlende. Bestehende katalogweite Budgettests bleiben. Kein allgemeines HTML-Limit für sämtliche historischen Metadaten oder die Legacy-All-Items-Option. CI ausstehend.

## Browser nachher

Chromium/Playwright 1.56.1, je zwei frische Kontexte, Drittanfragen/Service Worker/Cache wie bisher blockiert, Desktop 1440x900 DPR1; mobil 390x844 DPR2, 4x CPU, 80ms, 10/2 Mibit/s. Kein repräsentativer INP, kein Feld-CWV.

| Profil | LCP ms | CLS | Transfer Bytes | Bildbytes | Bilder |
|---|---:|---:|---:|---:|---:|
| Desktop | 384–556 | 0,00193 | 1015285–1015474 | 708646–708860 | 21 |
| Mobil | 972–1072 | 0,01169–0,01214 | 868068–868144 | 566262–566334 | 5 |

Kein Overflow in vier Stichproben; LCP/CLS innerhalb Planziel. Bildtransfer bleibt wesentlich größer als HTML, keine weitere Bildoptimierung in diesem Paket. Separater Hierarchie-Browsercheck nach Markup-Korrektur: 30 Layouts, 6 axe-Audits, 3 Journeys, No-JS bestanden.

## Reproduktion

Bestehende DEV-Proben scripts/performance-baseline.cjs und scripts/performance-query-sample.php enthalten die drei festen URLs. Ausführung wie P01-07-BASELINE.md, im verifizierten DEV-Webcontainer CLI mit optionalem --explain, Browser/HTTP im kurzlebigen Playwright-Container. Keine Credentials erforderlich. Keine künstliche Produktions-/Last-/Gate-Freigabe.
