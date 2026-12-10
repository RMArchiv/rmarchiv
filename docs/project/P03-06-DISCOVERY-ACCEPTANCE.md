# P03-06 — Teilabnahme Entdecken (#583)

Stand 2026-12-03, DEV b38875c0. P03-01 bis P03-05 weiterhin IN_PROGRESS, vollständiges Gate #409 offen. Unabhängige integrierte Abnahme gemäß ADR-0007 ohne Produktions-/Player-Freigabe.

## Zusammenhängende Journey

`scripts/dev-discovery-journey.cjs`: Startseite → globale Vorschläge → native Suchformular-POST → kanonisches Suchergebnis → Katalog über Navigation → Maker-/Sprach-/Verfügbarkeitsfilter plus A–Z → Liste/Kacheln mit identischen IDs/Reihenfolge/Trefferzahl → Detail per Tastatur → kanonische Share-Metadaten → freigegebene empfohlene Version und HEAD. Bestehende markierte QA-Spiele #3794 (Version #5117) und #3795 (ohne Datei) verifiziert; nur #5117 darf heruntergeladen werden. 16 Journeys (Gast DE/EN/ES, QA Deutsch; 390/1440px, Classic/Modern), 80 Seiten-/Overflow-/Key-/Blade-Ausgabeprüfungen, 16 List/Grid-Paritäten, 16 erfolgreiche HEADs und zwei tatsächliche Gast-/QA-Downloads mit erwartetem SHA-256. Keine externen Anfragen, kein Playerstart, keine Mutation realer Archivdaten. Nur vorhandene Telemetrie/Login sowie zwei QA-Downloadzählungen. Isolierte CI-Regressionen der Teilpakete bleiben erhalten; dieser Live-Test ist bewusst nicht als CI mit Zugang zu DEV-Credentials eingerichtet.

## HTML-Budget und HTTP

Identisches HTTP-Messprofil wie P01-07-BASELINE.md: öffentliche feste GET-Routen, Accept-Encoding identity, Accept-Language de, neue TLS-Verbindung je Abruf, erster Abruf und 10 Folgeabrufe mit 125ms Abstand; nearest-rank p50/p95. 22/22 HTTP 200. Kein Cacheflush, kein garantiert kalter Servercache, keine Parallel-/Dauerlast. Vergleich derselben Routen und desselben Messprofils, aber Katalogbestand/Filter/Tag-Pagination haben sich seit Ausgangsbaseline entwickelt; daher keine kontrollierte kausale Laufzeitverbesserung oder unveränderte Ergebnismenge behaupten.

| Route | Ursprüngliche HTML-Bytes | Heute p50/p95 HTML-Bytes | Reduktion | Heute p50/p95 ms | Ursprünglich p50/p95 ms |
|---|---:|---:|---:|---:|---:|
| /games | 227906 | 90613/90613 | 60,2% | 173,1/259,9 | 261,2/359,9 |
| /tags | 372400 | 36011/36011 | 90,3% | 130,6/208,5 | 148,9/315,6 |

HTML-Ziel mindestens 30% kleiner für diese beiden Standardrouten in dieser Stichprobe erreicht. Heutige p95 bei n=10 ist Maximum; keine repräsentative Last-/Latenzfreigabe. Frühere und aktuelle Querybudgets siehe CatalogQueryBudgetTest und P03-01-CATALOG-PERFORMANCE.md. SEO/Canonical auf QA-Detail geprüft, kein externes Crawling. Weitere relevante Nachweise in Handoffs P03-01 bis P03-05.

## Verbleibende Gates

- P03-01: tatsächliche Download-/Browser-Spielbarkeitsnachweise und Genre-Pflege (#559), Abhängigkeit P02-05.
- P03-02: tatsächliche Play-Aktion erst nach kompatibler Datei, Abhängigkeit P03-01.
- P03-03: vollständige Suchabnahme nach P03-01, keine externe Indexfreigabe.
- P03-04: tatsächliche Player-Kompatibilität/alte Archivdateien, P03-01/P02-04.
- P03-05: Nutzerkorrekturen #581/#582, letztere CI prüfen, P03-03/P03-04.
- P03-06: Abhängigkeiten, vollständige manuelle Sprach-/Screenreader-/Zoomabnahme, repräsentative Performance-/Last-/INP-Nachweise und echte Play-Journey fehlen weiterhin. Kein DONE. Nächster unabhängiger fachlicher Umfang nach ADR-0007: P04-01 private Bibliotheks-Datenmodell- und Zustandslogik, ohne abhängige ungeprüfte Funktionen freizugeben.

## 10.12.2026 — Aktualisierte öffentliche Teilabnahme (#803)

DEV 6c01e57c, unabhängige Gast-Journey ohne Zugangsdaten: scripts/dev-discovery-guest-regression.cjs, dynamisch begrenzte Auswahl aus öffentlichen Katalogspielen (Maker, Verfügbarkeit, A–Z; keine feste QA-ID). 12/12 Journeys, 60 Layouts, 12 List/Grid-Paritäten, 12 HEAD 200 mit privaten Headern, 24 Datenschutzprüfungen für Suche/Vorschläge, 3 HTTP 422 für ungültige Suchseitenzahl. DE/EN/ES, 390/1440, Classic/Modern. Kanonische Detail-/Share-Links, Gallery-Original-Parameter, Historienlink und kein Self-match in Empfehlungen geprüft. Keine echten Archiv-GETs, Playerstarts, Login oder Inhaltsänderungen. Diese Teilabnahme ergänzt frühere Nachweise, ersetzt keine echte Player-/Rollen-/Screenreader-/Zoomabnahme.

HTTP-Messprofil unverändert gemäß P01-07 (1+10 sequenzielle Abrufe, 125ms Pause, neue TLS-Verbindung, identity, de, nearest rank). 66/66 HTTP 200. Erst- und Wiederholungsreihe für Suche und Detail:

| Route | HTML ursprünglich | HTML aktuell | p50/p95 ursprünglich (ms) | p50/p95 aktuell (ms) |
|---|---:|---:|---:|---:|
| /games | 227906 | 90796 | 261.2/359.9 | 179.6/259.8 |
| /tags | 372400 | 36033 | 148.9/315.6 | 126.6/209.6 |
| /search/title/asc/Mond | 44998 | 60769 | 92.0/114.2 | 197.6/240.4; 221.5/533.0 |
| /games/2759 | 55658 | 70241 | 98.5/121.4 | 146.8/177.4; 122.7/248.5 |

Katalog und Tags ca. 60,2% bzw. 90,3% weniger HTML als ursprüngliche Baseline; 30%-Ziel für beide erfüllt. Suche und Detail zeigen wiederholte Abweichungen >10%, #804 zur Ursachenanalyse eröffnet. Kein kontrollierter Vorher/Nachher-Versuch, kein Lasttest, kein garantierter Cold Cache, p95 bei n=10 ist Maximum. Datenbestand, Funktionen und Hostlast nicht konstant. Keine kausale Attribution, insbesondere keine Aussage, dass #800 die Abweichung verursacht. Alle Abhängigkeiten/Gates bleiben offen. [Handoff](handoffs/2026-12-10-P03-06-guest-discovery.md).

## 10.12.2026 — SQL-Ursachenanalyse und erste Korrektur (#804)

Aktueller Ausgangspunkt 16cddb26. DEV CLI-Probe optional --timings gibt nur die acht teuersten Queryformen als kurze Hashes, feste Klassen, Anzahl und Zeit aus, keine SQL-Texte/Bindings. Drei Baseline-Proben Mond: Count + Read 113.28 / 123.05 / 110.50 ms; 14 Queries. EXPLAIN games 3910, tag_relations 13382, games_developer 3694 geschätzte Zeilen in Full Scans, keine EXPLAIN ANALYZE. Alternativen IN und UNION/IN bzw. UNION-Join vor Commit verworfen (kein stabiler Vorteil, UNION/IN ca. 197–225 ms für beide Abfragen). Original GameSearch unverändert. Kompakte Fensterabfrage COUNT(*) OVER () liefert auf gefüllten Seiten die exakte Zahl direkt mit Treffern; zwei Mond-Nachproben 64.12 / 62.75 ms, 13 Queries. Weitere Einzelproben (Count+Read → Window): title/rpg 83.29 → 54.33 ms, relevance/rpg 129.46 → 72.19, relevance/Mond 119.73 → 78.90. EXPLAIN weiterhin Full Scans, zusätzlich temporäre Tabelle/Filesort. Nicht repräsentative Stichproben, keine kausale Langzeit-/Lastbehauptung.

HTTP-Nachmessung identisches Profil 44/44 HTTP 200:

| Route | Vorher p50/p95 (ms) | Nachher p50/p95 (ms) |
|---|---:|---:|
| /search/title/asc/Mond | 197.6/240.4; 221.5/533.0 | 168.2/216.8; 162.8/380.0 |
| /games/2759 | 146.8/177.4; 122.7/248.5 | 160.7/462.9; 117.5/166.0 |

Suchmedian niedriger, ursprüngliche 92.0/114.2 ms nicht erreicht. Detail nicht geändert: CLI 24 Queries, related-games 11.84–19.39 ms, andere Queryformen/Verbindungszeit schwanken, Views-Max 2.13–3.47 ms; keine eindeutige Ursache insbesondere kein Nachweis gegen Rasterprüfung. #804 bleibt offen für Detailursache und repräsentativen Nachweis. #805 neuer Laravel-Auditblocker. [Handoff](handoffs/2026-12-10-P03-06-search-performance.md).

## 10.12.2026 — Laravel 13 und Detail-Schreibkosten (#804)
#805/#806 geschlossen nach vollständiger grüner CI 48646617268 und Marcels manueller DEV-Abnahme. #803 geschlossen mit erneutem tatsächlichem Gasttest. Neue feste Query-Klassen und begrenzte HEAD-Probe identifizieren bei /games/2759 die synchrone Aufrufzähler-Aktualisierung (17,74–47,55 ms), Session-Schreibzugriff (GET 16,81–19,96 ms) und verwandte Spiele (19,67–21,37 ms) als Hauptkosten der drei GET-Stichproben. HEAD 23 statt 24–25 Queries ohne Zähler-Update, aber Session-Write 17,89–42,94 ms. Zwei gleichwertige Empfehlungs-SQL-Alternativen im isolierten 3900-Spiel-Benchmark langsamer und verworfen. Keine Runtime-Semantik geändert, keine repräsentative Lastmessung. #804/#409 offen. [Handoff](handoffs/2026-12-10-laravel13-accepted-performance.md).

## 10.12.2026 — Durability-/I/O-Profil (#804)
Neuer ausschließlich lesender DEV-CLI-Befehl performance:db-write-profile mit unabhängig bestätigten IP-/Hostname-Pins und festen Aggregatfeldern. Zwei reale Profile 42 Sekunden auseinander: InnoDB commit flush=1, binlog aus, 2 zusätzliche Data-Fsyncs und Log-Writes, keine zusätzlichen Log-/Buffer-/Row-Lock-Waits. DB-Volume ext4 auf rotierendem RAID6; Session-Tabelle ~64 KiB/72–73 geschätzte Zeilen mit eindeutiger ID, ohne last_activity-/user_id-Index. HEAD 200, 23 Queries, Session-Write 7,56 ms. Isoliert 8/108 grün, falsche DEV-Hostname-Pin verweigert. Keine Änderung der Durability, Session-Semantik oder DB-Speicherung; Hardware-/Commit-Latenz plausibel, nicht kausal bewiesen. #804/#409 bleiben offen. [Handoff](handoffs/2026-12-10-P03-06-db-write-profile.md).
