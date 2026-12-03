# P03-03 Suchindex-Spike (#572)

Datum 2026-12-03, DEV Ausgang bf6df0c8. Entscheidung [ADR-0009](decisions/0009-search-index.md). Keine Produktionsdaten oder Geheimnisse in den Testindizes.

## Bestand und Methode

Lesende DEV-Aggregate: games 3705, developer 2579, resources 9, board_threads 108, board_posts 2062, game_aliases 1, developer_aliases 1. Enthält auch nicht sichtbare und markierte Testdatensätze; keine öffentliche Bestandsstatistik. Laufzeit Scout driver tntsearch, queue=false, after_commit=true, zwei vorhandene Indexdateien. Lock: Scout 10.25.0, Scout-TNT-Treiber 15.0.0, TNTSearch 4.4.0 (MIT), nicht auf neueste TNT-Version aktualisiert. Games indexiert bisher id/title/subtitle, Developer id/name; **keine vollständige Katalog-/Forum-/Aliasabdeckung** im historischen Index. Öffentliche Suche nutzt GameSearch/ArchiveSearch und keine Model::search-Aufrufe.

scripts/search-engine-spike.php erzeugt 6401 synthetische Dokumente (gleiche Größenordnung je Kategorie, 6181 als öffentlich markiert). Kurze, repetitive synthetische Beschreibungen, keine realistische Forum-Volltextaggregation oder realer Katalogmix. Nur die öffentlichen Dokumente werden importiert. 16 definierte Fälle (15 positive, ein negativer), je fünf serielle Messungen/Engine; Relevanzkriterium Ziel-ID in Top 8, tatsächlich jeweils erster Treffer in den positiven Fällen. TNTSearch mit SQLite-Index, NoStemmer-Standard, Prefix 2, Distanz 2, max. 50 Erweiterungen, asYouType aktiv; bis zu 100 Kandidaten und nachgelagerter synthetischer Kategoriefilter. Meili mit Titel/Alias/Beschreibung, category/visible filterable, nur ID ausgegeben, native Filter und standardmäßige Tippfehlertoleranz. Nicht identische Suchsemantik (TNT-OR vs Meili-Ranking, Tokenisierung, Präfix, Satzzeichen). Keine Produktionsparameterentscheidung anhand dieser 16 Beispiele.

- Isoliertes internes Docker-Netz ohne externe Verbindungen, keine veröffentlichten Ports oder DEV-DB-Mounts. PHP-Testcontainer nur vorhandene vendor-Verzeichnisse und Skript read-only, tmpfs 128 MiB, 384 MiB RAM-Limit, 1 CPU, no-new-privileges, keine Capabilities. Meili 1.59.0 Image-Digest sha256:159db8c7967f7443f7f4b73fe0382e31cbdc27727641d9867d246c71685ad0e5, Community-Funktionen, synthetischer Testschlüssel, production mode, Analytics aus, 256 MiB Indexbudget/1 Thread, 768 MiB RAM-Limit/1 CPU, tmpfs 256 MiB, keine Capabilities. Kein dauerhafter Container oder Volume.
- Erster Versuch: Rebuild-Einstellungsrequest falsches HTTP-Verb (405); auf PATCH und explizite Indexanlage korrigiert. Zweiter Versuch: Rebuild mit wiederverwendeter TNTSearch-Instanz lieferte Ziel-ID nicht, auch nach normalisiertem ID-Typ; frische getrennte Writer-/Reader-Instanzen korrigierten den Test. Dritter Lauf aus leeren temporären Verzeichnissen erfolgreich. Keine Live-Indexdateien geändert.

## Letzter erfolgreicher Lauf (80 Messungen pro Engine)

| Messung | TNTSearch 4.4.0 | Meilisearch 1.59.0 |
|---|---:|---:|
| Erstaufbau | 5424,66 ms | 696,18 ms |
| Rebuild (zweiter Index) | 5259,33 ms | 600,00 ms inkl. Swap |
| Index pro Generation | 4.259.840 B | 3.936.256 B |
| Suchzeit p50 | 0,25 ms | 2,26 ms |
| Suchzeit p95 | 0,88 ms | 4,63 ms |
| Suchzeit Maximum | 1,24 ms | 5,82 ms |
| Erwartete Fälle erfüllt | 16/16 | 16/16 |
| Neuaufbau + Suchprobe | erfolgreich | erfolgreich |
| RAM | 10 MiB PHP-Allocator-Peak inkl. synthetischer Daten; kein Prozess-RSS | 52.400.128 B cgroup memory.peak (~50 MiB), danach Docker stats 38,34 MiB |

Meili Gesamt-Datenbank mit beiden Generationen 8.134.656 B. RAM-Werte methodisch **nicht direkt vergleichbar** (PHP-Heap vs cgroup inkl. Cache). TNT läuft im PHP-Prozess, Meili ist ein separater Dienst. Meili-Timings enthalten HTTP und Task-Polling für Rebuild, TNT lokale Funktionsaufrufe. Beide enthalten Kandidatenfilter der synthetischen Sichtbarkeitsfixture, nicht Laravel-Hydration, Session/Netz/DB-Query der Website. Keine statistische Aussage über reale Relevanz/Concurrency/Skalierung.

## Sicherheit, Ausfall und Kosten

TNT fehlende Indexdatei: Exception im isolierten Versuch. Meili ohne Authorization: HTTP 401. Native Kategorie/visible-Filter und Anzeige ausschließlich IDs, sichtbare IDs zusätzlich gegen synthetische autoritative Zuordnung geprüft. Nach simulated revocation war die alte ID weiterhin im Meili-Index; aktueller autoritativer Fixture-Filter entfernt sie. Das ist eine Demonstration der notwendigen Nachprüfung, keine produktive Engine-Integration. Beide Rebuilds und Suchprobe grün; TNT benötigt getrennte Engine-Instanzen, Meili asynchronen Task-Abschluss und Index-Swap. Kein indexbasierter Gastzugriff auf echte Daten.

SQL ist bereits aktiver Pfad. SearchIndexIndependenceTest stellt in der isolierten Test-DB sicher, dass weder Scout engine() noch driver() aufgerufen werden; Suchseiten und Vorschläge, Alias-Widerruf und aktuelle Sperre funktionieren. 16 ausgewählte Tests/394 Assertions inklusive Such-/Querybudgetregressionen bestanden. Nach Entfernen des Meili-Testcontainers: scripts/dev-search-index-independence.cjs auf DEV, 40 Layouts und API/UI-Abgleiche Gast/QA, zwei Kategorien, zwei Themes, fünf Viewports; 32 globale API-Abrufe mit maximal vier gleichzeitig (8 batches), p50 282 ms, p95 623 ms, max. 915 ms, alle HTTP 200 und höchstens acht Ergebnisse. Kleine kontrollierte Parallelitätsprobe, kein Vergleich vor/nach oder Kapazitäts-/Langzeitlasttest. Keine Live-TNT-Dateien absichtlich entfernt. Der alte Scout-Schreibpfad ist noch gekoppelt (#573).

| Kriterium | TNTSearch | Meilisearch CE | Aktives SQL |
|---|---|---|---|
| Lizenz | MIT, keine Lizenzgebühr | Community MIT/OpenLDAP, keine Lizenzgebühr; EE nicht ohne Vertrag für Produktion | bestehende MariaDB |
| Betrieb | PHP/SQLite, Indexdatei-IO, Worker-/Lock-/Rebuild-Konzept nötig | zusätzlicher Prozess, Netzwerk/Keys/Updates/Taskqueue/Storage, Ressourcenlimits | kein neuer Dienst |
| Filter | Kandidaten nach SQL-Nachfilterung, Overfetch/Recall/Pagination beachten | native Filter, Suchschlüssel und Felder steuerbar; weiterhin SQL-Nachprüfung | aktuelle SQL-Sichtbarkeit |
| Rebuild | neue Datei, getrennte Engine, sichere Umschaltung und Schreibabgleich nötig | Tasküberwachung, Swap, temporärer doppelter Index | kein abgeleiteter Index nötig |
| Ausfall | fehlende/corrupt Datei abfangen; alte Schreibkopplung offen | kurze Timeouts/Circuit-Breaker + SQL-Fallback erforderlich | direkt; DB-Ausfall nicht durch Suchindex gelöst |
| Laufende Kosten | kein neuer Lizenzvertrag, zusätzliche CPU/IO und Wartung | kein neuer Lizenzvertrag für CE, zusätzliche RAM/CPU/Storage/Wartung | keine zusätzlichen Suchdienstkosten |

Kein Preis für zusätzlichen Server oder Einsparung behauptet: aktuelle Serverkapazität/Last und Tarif wurden für diesen Spike nicht kalkuliert. Kein Cloud-Dienst, keine Datenübertragung oder Bestellung. Externe Paketmetadaten und Dokumentation (abgerufen 2026-12-03):
- https://github.com/teamtnt/tntsearch — PHP-Engine, Indexaufbau, Fuzzy-Konfiguration.
- https://github.com/teamtnt/tntsearch/releases — neuere 5.x-Versionen vorhanden; Messung ist bewusst installierte 4.4.0.
- https://github.com/meilisearch/meilisearch/releases — v1.59.0 vom 30.11.2026.
- https://github.com/meilisearch/meilisearch — CE/EE-Lizenzgrenze.
- https://specs.meilisearch.dev/specifications/text/0119-instance-options.html — Auth/Memory/Thread-Limits.
- https://github.com/meilisearch/meilisearch/security — nur aktueller stabiler Release mit Security-Support.

## Reproduktion (isoliertes DEV-Host-Terminal)

Die Befehle enthalten ausschließlich einen synthetischen Testschlüssel; niemals für Deployment verwenden. Vorher mit docker image inspect den Digest prüfen, nur vorhandene vendor/ und das einzelne Skript einbinden, keine .env oder DB-/Index-Mounts. Neue Instanz je Lauf. Kein Docker-Portpublish.

```bash
cd /home/docker/rmarchiv/dev/web
docker network create --internal rmarchiv-spike-572
docker run -d --name rmarchiv-meili-spike-572 --network rmarchiv-spike-572 \
  --network-alias meili --memory 768m --memory-swap 768m --cpus 1 --pids-limit 128 \
  --cap-drop ALL --security-opt no-new-privileges --tmpfs /meili_data:rw,size=256m \
  -e MEILI_ENV=production -e MEILI_MASTER_KEY=synthetic-spike-key-not-for-deployment \
  -e MEILI_NO_ANALYTICS=true -e MEILI_MAX_INDEXING_MEMORY=256MiB -e MEILI_MAX_INDEXING_THREADS=1 \
  -e MEILI_DB_PATH=/meili_data/data.ms \
  getmeili/meilisearch@sha256:159db8c7967f7443f7f4b73fe0382e31cbdc27727641d9867d246c71685ad0e5
docker run --rm --network rmarchiv-spike-572 --memory 384m --memory-swap 384m \
  --cpus 1 --pids-limit 128 --cap-drop ALL --security-opt no-new-privileges \
  --read-only --tmpfs /tmp:rw,size=128m \
  -v "$PWD/vendor:/spike-vendor:ro" -v "$PWD/scripts/search-engine-spike.php:/spike.php:ro" \
  -e RMARCHIV_SEARCH_SPIKE=synthetic-only --entrypoint php rmarchiv_dev:latest /spike.php
docker exec rmarchiv-meili-spike-572 cat /sys/fs/cgroup/memory.peak
docker stats --no-stream rmarchiv-meili-spike-572
docker rm -f rmarchiv-meili-spike-572
docker network rm rmarchiv-spike-572
```

Temporäre Container, Netz und tmpfs entfernt; gepulltes Image bleibt als Cache, kein laufender neuer Dienst. Kein DB-/Schema-/Asset-Wechsel. Handoff: #572 nach CI schließen, #573 alte automatische Indexpflege entkoppeln. P03-03 bleibt IN_PROGRESS bis vollständiger Abnahme und offenen Abhängigkeiten.
