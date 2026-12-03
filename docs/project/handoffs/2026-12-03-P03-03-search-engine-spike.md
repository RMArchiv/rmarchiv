# Übergabe P03-03 — Suchindex-Spike (#572)

Ausgang bf6df0c8, dev sauber und synchron. AGENTS, STATUS, WORKFLOW, ARCHITECTURE, DESIGN, QUALITY, ROADMAP, Phase 03 und letzter Handoff geprüft. CI 47148681170 vollständig success, #571 geschlossen. #572 vor Umsetzung angelegt.

## Ergebnis

[SEARCH-ENGINE-SPIKE.md](../SEARCH-ENGINE-SPIKE.md) enthält tatsächliche Messergebnisse, Methodenabweichungen, reproduzierbare Kommandos, Quellen, Kosten-/Betriebsvergleich, Rebuild-/Ausfall-/Berechtigungsgrenzen. 6401 synthetische Dokumente/6181 öffentlich, 16 Suchfälle und 80 serielle Messungen je Engine. TNTSearch 4.4.0 aus Composer-Lock, Meilisearch 1.59.0 digestgepinnt. Beide Rebuilds und Suchfälle grün. Meili schnellerer Rebuild und native Filter, TNT geringe lokale Aufruflatenz; RAM-Metriken nicht direkt vergleichbar. Zwei anfängliche Spike-Fehler korrigiert (falsches Settings-HTTP-Verb, Wiederverwendung einer TNT-Engine beim Rebuild), erfolgreich dritter Lauf. [ADR-0009](../decisions/0009-search-index.md): aktive MariaDB-Suche beibehalten, kein permanenter zusätzlicher Dienst, keine Lizenzkosten/Serverbestellung, keine echte Indexmigration. Kandidaten nur bei nachgewiesenem Bedarf neu bewerten; kein Ersatz für aktuelle SQL-Autorisierung.

## Abnahme

SearchIndexIndependenceTest mockt Scout EngineManager mit never() für engine/driver; reguläre und Tippfehlersuche, Aliase, Sperre und Widerruf ohne Indexzugriff. Isoliert SearchIndexIndependenceTest|SearchTyposTest|GameSearchTest|ArchiveSearchTest|SearchAliasesTest|CatalogQueryBudgetTest: 16 Tests/394 Assertions erfolgreich. DEV nach Meili-Containerentfernung scripts/dev-search-index-independence.cjs: 40 Layouts/API-UI-Abgleiche Gast/QA, 32 globale API-Aufrufe max. 4 gleichzeitig, p50 282/p95 623/max. 915 ms, alle erfolgreich. Kein Dauerlast-/Kapazitätsnachweis. Meili-, Browser-, Test-DB-Container und Testnetze entfernt, keine Live-Indexdateien verändert, heruntergeladenes Image nur Cache. Kein Build/Schemawechsel oder App-Laufzeitänderung. Keine Zugangsdaten ausgegeben oder committed. #572 bleibt bis CI offen.

## Nächste Schritte

#573 vor Umsetzung angelegt: Game/Developer verwenden noch Searchable, Scout driver tntsearch, queue=false, after_commit=true; installierter Treiber selectIndex beim Update/Delete kann bei fehlender Datei fehlschlagen. Aktive SQL-Suchpfade verwenden keinen Index. Nächster Fokus Entkopplung des historischen Schreibpfads, bestehende Dateien nicht löschen, explizite Rückrollmöglichkeit, isolierte Schreib-/Ausfalltests und autorisierter DEV-Browser. Danach P03-04 unabhängig gemäß ADR-0007; P03-03 IN_PROGRESS, 4 DONE, 6 IN_PROGRESS, 4 BLOCKED, 40 TODO. Kein DONE ohne ursprüngliche Paket-/Abhängigkeitsabnahme. Rollback des Spike-Diffs ändert keine Runtime/Daten. Keine Produktion.
