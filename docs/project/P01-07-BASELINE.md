# P01-07 — reproduzierbare DEV-Performance-Baseline

Stand 2026-12-02, Anwendungscode 4fb40c1f, Branch dev, keine Änderung des Anwendungscodes während der Messung. Frühere Vergleichswerte siehe BASELINE.md (einzelne HTTP-Abrufe vom 30.11., methodisch nicht direkt vergleichbar). Unabhängige Messarbeit gemäß ADR-0007; P01-05 und P01-06 noch nicht vollständig abgenommen, P01-07 nicht DONE.

## Messvertrag

- Nur feste anonyme öffentliche URLs unter https://dev.rmarchiv.de. Keine Benutzeranmeldung, kein Download, keine externen Widgets, keine Lastparallelisierung, keine Cache-/DB-Resets. Übliche View-/Online-Telemetrie der vorhandenen GET-Routen kann ausgelöst werden. Keine SQL-Inhalte/Bindings, Cookies, Response-Inhalte oder personenbezogenen Werte ausgegeben.
- HTTP: Node.js HTTPS, neue Verbindung je Abruf (agent=false), Accept-Encoding identity, Accept-Language de, 125 ms Pause zwischen 10 sequenziellen Folgeabrufen nach einem ersten Abruf. p50/p95 nach nearest rank (bei n=10 ist p95 das Maximum). Dauer einschließlich TLS und Body, TTFB bis Response-Header; HTML-Größe unkomprimierte Response-Bytes. Der erste Abruf ist **kein** garantierter serverseitiger Cold-Cache-Abruf. Keine Flushs auf gemeinsam genutzter DEV-Laufzeit. Warm-nahe wiederholte Abrufe, kein Lasttest/SLA.
- SQL: scripts/performance-query-sample.php im verifizierten DEV-Webcontainer, ein frischer CLI-Prozess pro Route, Kernel-GET, keine gespeicherten SQL-Logs. Erfasst SQL-Anzahl und kumulierte DB-Zeit sowie gehashte Queryformen, größte Wiederholung. CLI misst nicht FPM/TLS; Cache-/Online-Verhalten kann leicht abweichen. DB-Host, DEV-Netz und APP_URL zuvor geprüft. Bei /games erste Stichprobe 39 Queries, wiederholt 38 (max. 20 gleiche Form).
- Browser: Chromium/Playwright 1.56.1, temporärer Container, je 2 frische Browserkontexte pro Route/Profil, Service Worker und Drittanfragen blockiert, Browsercache durch Routing deaktiviert. Desktop 1440x900 DPR1 ohne zusätzliche Drosselung. Mobil 390x844 DPR2, Touch, 4x CPU-Drosselung, CDP 80 ms Latenz, 10 Mibit/s down, 2 Mibit/s up. Nach load plus 1 s erfasste LCP/CLS, Navigation/Resource Timing, transferSize und encodedBodySize der geladenen Bilder. Kein Scrollen; lazy geladene Bilder außerhalb des sichtbaren Bereichs nicht vollständig erfasst. INP fehlt bewusst (keine repräsentative Interaktion), keine Feld-CWV oder zuverlässige Browser-p95 aus zwei Messungen. CSS-/JS-/Bildtransfer ist der tatsächliche Browsertransfer im Messprofil, nicht die unkomprimierte HTML-Größe.

## HTTP und SQL — Vorherwerte

14 Routen, jeweils 1 + 10 HTTP-Abrufe, 154/154 erwartete Statuscodes. Zeiten in ms, HTML in Bytes, SQL aus je einer separaten Stichprobe nach Warmup (plus zusätzliche /games-/stats-/tags-Probe).

| Route | HTTP | erster Abruf | p50 gesamt | p95 gesamt | p50 TTFB | p95 TTFB | HTML p50 | SQL-Anzahl | SQL ms | größte Wiederholung |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| / | 200 | 270.7 | 226.5 | 444.6 | 225.1 | 442.3 | 86778 | 89 | 132.15 | 18 |
| /games | 200 | 217.4 | 261.2 | 359.9 | 259.9 | 358.4 | 227906 | 38 | 57.38 | 20 |
| /search/title/asc/Mond | 200 | 134.7 | 92.0 | 114.2 | 91.4 | 113.4 | 44998 | 23 | 54.75 | 9 |
| /developer | 200 | 130.1 | 112.8 | 282.7 | 112.2 | 282.1 | 28459 | 6 | 53.22 | 2 |
| /makers | 200 | 79.1 | 69.4 | 104.2 | 68.8 | 103.6 | 21890 | 6 | 30.62 | 2 |
| /resources | 200 | 73.7 | 74.8 | 105.6 | 74.2 | 105.0 | 23554 | 7 | 19.69 | 2 |
| /awards | 200 | 92.5 | 84.2 | 107.5 | 83.7 | 106.9 | 41862 | 56 | 34.66 | 51 |
| /board | 200 | 88.5 | 66.4 | 101.4 | 65.7 | 101.0 | 22207 | 15 | 20.13 | 8 |
| /stats | 200 | 640.4 | 584.2 | 698.3 | 583.4 | 697.7 | 28473 | 11 | 125.93 | 2 |
| /faq | 200 | 88.2 | 58.4 | 74.0 | 58.0 | 73.5 | 32272 | 5 | 19.16 | 2 |
| /tags | 200 | 135.3 | 148.9 | 315.6 | 146.6 | 314.0 | 372400 | 5 | 73.34 | 2 |
| /login | 200 | 43.9 | 53.8 | 80.9 | 53.5 | 80.6 | 15422 | 4 | 16.31 | 2 |
| /games/2759 | 200 | 66.3 | 98.5 | 121.4 | 98.0 | 120.7 | 55658 | 42 | 47.90 | 9 |
| /games/999999999 | 404 | 57.7 | 65.6 | 205.9 | 65.3 | 205.4 | 13116 | 5 | 52.59 | 2 |

## Browser — Vorherwerte

16 erfolgreiche Navigationen; Wertebereich der zwei Messungen je Kombination. LCP/Load in ms, Bytes wie oben.

| Profil / Route | LCP | CLS | Load | Transfer Bytes | Bildbytes | geladene Bilder |
|---|---:|---:|---:|---:|---:|---:|
| Desktop / | 308–472 | 0.243–0.259 | 294–476 | 463755–500164 | 143758–180132 | 11 |
| Desktop /games | 380–396 | 0.157–0.170 | 479–597 | 1027097–1028260 | 695879–697039 | 30 |
| Desktop /stats | 700–800 | 0.286 | 739–845 | 372057–372065 | 24334–24344 | 1 |
| Desktop /tags | 260–264 | 0.073 | 246–255 | 321425–321434 | 24344–24349 | 1 |
| Mobil / | 584–1236 | 0.011–0.013 | 820–1396 | 452511–519384 | 132778–199688 | 10 |
| Mobil /games | 556–716 | 0.013 | 1216–1358 | 1028346–1028828 | 697126–697626 | 30 |
| Mobil /stats | 1016–1488 | 0.005–0.010 | 1419–1955 | 372073–372090 | 24349 | 1 |
| Mobil /tags | 504–868 | 0.012–0.013 | 699–1041 | 321420–321432 | 24334–24349 | 1 |

Keine horizontale Overflow-Messung >0 bei diesen 16 Navigationen. Mobile und Desktop LCP in allen Stichproben unter 2500 ms; Desktop-CLS bei Startseite, Katalog, Statistik über Ziel 0.1. Statistiken in dieser HTTP-Messreihe p95 698.3 ms unter 1 s. Keine Aussage über echte Nutzerverteilung.

## Konkrete nächste Schritte und vorläufige Budgets

- #506: N+1. /awards hat 51 gleichförmige Queries, Codebefund AwardController::index lädt awardpage nicht eager, Blade dereferenziert pro Zeile. /games und /search wiederholte Zeilenabfragen; gemeinsame Game-Row-Komponente, devlinks, gamefiles.gamefiletype und tags.tag untersuchen. Profil: users/show greift in Schleifen auf userobyx und listitems zu; öffentliche Sichtbarkeit der Listen-Zähler auch dort wahren. Startseite 89 Queries/Detail 42, Forum 15. Querybudgets nach konkretem eager-loading-Vorher/Nachher-Nachweis (keine willkürliche absolute Grenze). Zuerst Awards und Katalog/Profil. Keine SQL-Indexmigration ohne EXPLAIN.
- #507: Tags 372400 HTML-Bytes, Katalog 227906 HTML-Bytes und rund 1.03 MB Browsertransfer; 30 geladene Bilder ca. 697 KB. Desktop-CLS >0.1 bei /, /games, /stats. Stabile Bildabmessungen und UI-Layout, reduzierte Markup-Wiederholung und responsive Darstellung mit ursprünglichen UI-/Katalogpaketen koordinieren. Die frühere 370 KB Katalogbeobachtung zeigt indikativ geringeres Gewicht, nicht als kontrollierte Prozentverbesserung ausgeben. Ziel Tags/Katalog mittelfristig -30% gegenüber vergleichbarer Baseline gemäß QUALITY; keine Produktiv-Messung.
- Statistiken: 11 Queries, SQL ca. 126 ms, CLI gesamt ca. 652 ms, verbleibende Zeit auch Dateisystem/PHP; keine neue ungeprüfte Cache-Schicht. Ziel p95 <=1s beibehalten, nach Änderungen erneut messen.
- Vorläufiger Regressionsvertrag: feste URLs und sichtbare Ergebnisse erhalten, keine zusätzlichen SQL-Abfragen proportional zur Zahl der gerenderten Objekte, keine >10% Verschlechterung der wiederholten HTTP-Median-/p95-Werte ohne dokumentierte Erklärung und Wiederholungsmessung. Browserbudget LCP <=2500 ms, CLS <=0.1, INP <=200 ms als Ziel, INP nach definiertem Interaktionsprofil noch messen. Vollständiger Cache-/EXPLAIN-/Vorher-Nachher-/Rollen- und Querybudget-Nachweis offen.

## Reproduktion

Vom DEV-Repository aus, bestehende DEV-Laufzeit verifizieren:

```sh
docker exec rmarchiv_web_dev php /var/www/scripts/performance-query-sample.php /games
docker run -d --name rmarchiv-dev-performance-browser --entrypoint sleep mcr.microsoft.com/playwright:v1.56.1-noble 900
docker exec rmarchiv-dev-performance-browser npm install --prefix /tmp/rm-browser --ignore-scripts --no-audit --no-fund playwright@1.56.1
docker cp scripts/performance-baseline.cjs rmarchiv-dev-performance-browser:/tmp/rm-browser/performance-baseline.cjs
docker exec rmarchiv-dev-performance-browser node /tmp/rm-browser/performance-baseline.cjs http / /games /stats /tags
docker exec rmarchiv-dev-performance-browser node /tmp/rm-browser/performance-baseline.cjs desktop / /games /stats /tags
docker exec rmarchiv-dev-performance-browser node /tmp/rm-browser/performance-baseline.cjs mobile / /games /stats /tags
docker rm -f rmarchiv-dev-performance-browser
```

HTTP-Modus ohne Playwright lauffähig. Ohne Routenauswahl alle 14 festen Routen. Auf gemeinsam genutztem DEV nur sequenziell/kleine Gruppen ausführen. Vergleichsmessungen mit gleichem Profil und repräsentativer Datenmenge. Keine Roh-Response- oder SQL-Logs in Git. Temporärer Container nach dieser Messung entfernt. Keine Produktionsänderungen.

## Nachmessung — erste N+1-Reduktion (#506)

Datum 2026-12-02, Anwendungscode nach d6c55a49, gemeinsamer Teilcommit mit dem Handoff. Baseline-CI 46835710467 vollständig success (205/3675). Identische HTTP- und CLI-Profile, kein serverseitiger Cache-Flush. 6 Routen mit jeweils 11 HTTP-Abrufen und 3 Routen mit jeweils 11 weiteren, insgesamt 99/99 erwartete Statuscodes. SQL-Hauptbefunde je zweimal bestätigt.

| Route | SQL vorher → nachher | größte Wiederholung vorher → nachher | HTTP p50 vorher → nachher (ms) | HTTP p95 vorher → nachher (ms) | HTML vorher → nachher (Bytes) |
|---|---:|---:|---:|---:|---:|
| / | 89 → 30 | 18 → 2 | 226.5 → 156.1 | 444.6 → 238.2 | 86778 → 86800 |
| /games | 38 → 18 | 20 → 2 | 261.2 → 261.9 / 210.6 | 359.9 → 539.6 / 240.5 | 227906 → 227311 |
| /search/title/asc/Mond | 23 → 14 | 9 → 2 | 92.0 → 92.0 / 73.8 | 114.2 → 596.0 / 286.0 | 44998 → 44715 |
| /awards | 56 → 6 | 51 → 2 | 84.2 → 58.1 / 62.5 | 107.5 → 322.0 / 97.4 | 41862 → 41849 |
| /stats | 11 → 11 | 2 → 2 | 584.2 → 572.3 | 698.3 → 702.9 | 28473 → 28460 |
| /tags | 5 → 5 | 2 → 2 | 148.9 → 131.8 | 315.6 → 170.9 | 372400 → 372387 |

Wiederholte SQL-Zeit (ms) nachher: / 124.4 und 66.99; /games 101.17 und 72.35; Suche 28.16 und 13.41; Awards 30.62 und 13.98. Keine proportionale Laufzeitverbesserung aus Queryzahl ableiten. Such-p95 über 10%-Grenze trotz Wiederholung; bei n=10 ist p95 jeweils der Maximalwert, Host-/Netz-/DB-Schwankungen nicht isoliert. Keine abschließende Performance-Abnahme.

Desktop-Browser (2 frische Kontexte je Route, gleiches Profil): / LCP 268–544 ms, CLS 0.226–0.250, Transfer 967286–970008 Bytes (Bilder 647499–650375, 10); /games LCP 484–596 ms, CLS 0.188–0.205, Transfer 1538084–1538652 Bytes (Bilder 1206903–1207456, 30). Kein Overflow, alle Statuscodes 200. Bildgewicht gegenüber Baseline deutlich höher; Ursache nicht belegt (u.a. dynamische Zufallsauswahl/Cache-/Bestandsvarianz möglich). Keine Bild-/CSS-/JS-Änderung in diesem Commit. #507 muss Vergleich mit stabilen Bild-URLs, Cache-Hit/Miss und festem Profil untersuchen. Nicht als bestandenes 10%-Gate ausgeben.

Vorläufige isolierte CI-Budgets in CatalogQueryBudgetTest: /awards <=10 (genau eine award_pages-Abfrage), /games <=24, Suche <=20 (je eine games_developer-Abfrage), Profil <=32 (eine user_obyx-Aggregation); synthetische Fixtures. Neue CI ausstehend. Detail-/Forum-/Profil-Messungen und EXPLAIN, INP und Layoutstabilität bleiben offen.
