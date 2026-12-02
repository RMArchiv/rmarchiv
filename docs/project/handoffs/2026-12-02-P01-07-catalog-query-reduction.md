# Übergabe P01-07 — erste N+1-Reduktion in Katalog, Awards, Startseite und Profil

Datum 2026-12-02. Ausgangsrevision d6c55a49, dev sauber und origin/dev identisch. Baseline-CI 46835710467 vollständig success (205 Tests/3675 Assertions, HTTPS-Browser und RAR-Worker). #506 in progress. P01-04/05/06 weiterhin BLOCKED, keine Freigabe.

## Umsetzung

- Game::withCatalogRows lädt gezielt Maker/Sprache/Dateityp/Dateidatum/Tags/CDC und öffentliche Entwicklerlabels gesammelt. Neue catalogDevelopers-Relation mit ausgeschlossenen gelöschten Entwicklern und gelöschten Zuordnungen, entsprechend den bereits vorhandenen Katalog-/Entwicklerfiltern; nur ID und Name, kein User-Eager-Load. Alle gemeinsamen Spielzeilen (Katalog, Suche, Maker, Entwickler, Tag, vier Archivlückenlisten, Benutzerlisten, CDC, Awards, Inline-Spielbox, historischer Gesamtkatalog) auf vorbereitete Relationen umgestellt. devlinks-Blade führt keine DB-Abfrage mehr aus; ungenutzte maxviews-Abfragen entfernt. Release-Datum-Fallback nutzt vorhandene Dateimetadaten und berücksichtigt wie bisher keine soft-gelöschten Dateien; unparsebare/fehlende Werte leer. Dateityp-Reihenfolge/legacy withTrashed für Typ-Label unverändert; keine Dateiauslieferungs- oder Download-Berechtigung geändert.
- Startseite wählt Widget-Spiele weiterhin frisch und nach bestehender Sichtbarkeit aus; gemeinsame Relationsabfragen über sämtliche sichtbare Widget-Spiele einschließlich CDC/Random/Kommentare statt Wiederholung pro Widget/Spiel. Kein shared Cache neuer personalisierter Daten. Doppelte HTML-Linkvorbereitung entfernt, Blade escaped. Awards-Index lädt awardpage gesammelt, Detail die benötigten Spielrelationen.
- Benutzerprofil: Listen-Zähler und letzte hinzugefügte Spiele respektieren denselben Sichtbarkeitsscope wie Katalog/Listen; öffentliche jüngste Entwickler ohne deleted_at; Obyx-Punkte gruppiert per SQL (statt pro Gruppe count und Lazy Load), Shouts und Forenposts vorbereitet. Bestehende Profilkommentarfilter (global öffentlich) unverändert. Kein privates Listenfeature und keine neue Berechtigungsfreigabe. Alte ungültige Maker-/Sprach-/Dateityp-Beziehung in Profilspielzeilen defensiv behandelt.
- Drei neue CatalogQueryBudgetTest-Featuretests: Awards 24 Kategorien/Seiten, Katalog/Suche mit 12 zusätzlichen Spielen und gelöschtem Entwickler, Profil-Listenzähler und Obyx-Summen, NSFW-Opt-in sowie feste Querybudgets/Relation-Queryzahlen. Ausschließlich isolierte CI, kein RefreshDatabase auf DEV.

## Messung und Abnahme

- PHP-Lint 15 Dateien grün, git diff --check grün, view:clear gezielt. Zehn HTTP-Smokes /, /games, /search/title/asc/Mond, /awards, /maker/2, /missing/notags, /cdc, /langeliste, /games/2759, /users/1 jeweils 200. Keine echten Konten angemeldet.
- P01-07-BASELINE.md enthält vollständige Vorher/Nachher-Matrix: Startseite 89→30, Awards 56→6, Katalog 38→18, Suche 23→14 Queries jeweils zweimal bestätigt, größte Query-Wiederholung je nur 2. Zusammen 206→68 (-67%). 99/99 HTTP-Messabrufe, vier Chromium-Navigationen, kein Overflow. Nachmessung p95 /games 240.5 ms, /awards 97.4 ms nach Ausreißer in erster Reihe; Suche-p95 286 ms gegenüber 114.2 ms bleibt erhöht. Browsertransfer/Bildgewicht ebenfalls erhöht, trotz unveränderter Bildanzahl beim Katalog und keiner Asset-Änderung. Ursache offen, keine Behauptung vollständiger Ladezeitverbesserung/10%-Gate. Temporärer Browsercontainer entfernt. Kein Schema-/Cache-Reset-/Asset-Update, keine Produktion.
- Neue CI ausstehend; erst nach Erfolg als bestanden dokumentieren. #506 bleibt offen (Detail-/Forum-/weitere Profil-Queries, EXPLAIN, Vergleich und Budgets); #507 Bildtransfer/CLS/INP offen. P01-07 IN_PROGRESS.

## Nächster Schritt / Rückrolle

CI prüfen und Regressionen beheben. Begrenzte übrige N+1-Messung mit vorhandenen Scripts, Detail-/Forum-Abfragen und tatsächliche Querypläne ohne ungeprüfte Indexmigration, danach #507. Such-p95 und Bildgewicht mit stabilen Messbedingungen wiederholen; keine pauschale Cache-/Sicherheitslockerung. Bei Code-Rollback gezielt diesen Commit revertieren und view:clear, keine DB-Rückmigration. Keine Produktionsfreigabe.

## CI-Abnahme

CI 46837995075 für 2a0fed05 vollständig success (208 Tests/3710 Assertions, HTTPS-/Medien-Browser und Worker). Alle drei neuen Querybudget-/Rollenregressionen bestanden. #506 bis Detail-/Forum-Folgeprüfung offen.
