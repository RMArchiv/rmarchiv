# P05-05 — #851 öffentliche Archivlücken-Übersicht

Stand 12.12.2026. Unabhängige lesende Teilimplementierung nach ADR-0007; #420 bleibt offen. Vorherige Korrektur-CI 48892087249 für 333f2ba6 4/4 grün, #845/#847 geschlossen. Genre-Taxonomie-CI 48887583405 grün, #559 bis fachlicher Abnahme offen.

## Umsetzung

Neue öffentliche Route /missing mit sortierbarer paginierter Vereinigung der bisherigen vier Archivlücken-Listen. Gemeinsame feste Prädikate für Übersicht, Kategorien und Zähler; OR-Ausdruck innerhalb der bestehenden Sichtbarkeitsgrenze. Kategorien dürfen überlappen, die Gesamtliste enthält jedes Spiel nur einmal. Bestehende URLs, Sortierung und Seitenoptionen erhalten. Die Dateikategorie berücksichtigt nur registrierte nicht gesperrte und nicht zurückgezogene Versionen; Soft-Delete explizit geprüft, da die Relation mitTrashed verwendet. Keine physische Dateiprüfung, keine Lizenz-/Lost-Game-Aussage. Link in Mitmachen und Navigation, Breadcrumbs, DE/EN/ES, Zugriffs-Matrix aktualisiert. Keine Schemaänderung, keine fachliche Datenmutation.

## Evidenz

- Isolierter Worktree aus 333f2ba6, isoliertes bestehendes Test-DB-Netz. Erste 2 Tests/53 Assertions grün. Erweiterter erster Lauf hatte zwei Vite-Manifest-Fehler im Test-Workspace; bestehende gebaute Assets schreibgeschützt gemountet, ohne Tests abzuschwächen.
- Finale Regression ArchiveGapOverviewTest, GameVisibilityTest, RouteInventoryTest, CatalogQueryBudgetTest: 17 Tests / 524 Assertions grün. Überlappungen, Soft-Delete, gesperrte Datei, vollständiges Spiel ohne physische Datei, Sichtbarkeit inkl. NSFW-Opt-in und Kontentrennung, Pagination, Sortierung, Legacy-URLs geprüft.
- DEV Route- und View-Cache gezielt geleert. Tatsächliche öffentliche HTML-Prüfung in DE/EN/ES mit je vier Zählern und korrekten Links/aktivem Zustand. Stichprobe: 987 unterschiedliche Spiele, 37 ohne Screenshots, 80 ohne registrierte nicht zurückgezogene/nicht gesperrte Dateiversion, 686 ohne Beschreibung, 312 ohne Tags; alle vier Zähler stimmen mit jeweiliger Legacy-Liste überein. Sortierte zweite Seite HTTP 200 und aktiver Sortierzustand. Bestandszahlen sind Momentaufnahmen, keine atomare Integritätsmessung.
- Keine erneute visuelle Browser-/Mobilmatrix in dieser Runde, keine Vollfreigabe. P05-05 weitere Integritäts-/Provenienzfilter, verschollene Spiele und moderierte Suchaufrufe weiterhin offen, abhängig von den ursprünglichen P05-Gates.
- Rollback: Code-Revert, Route/View-Cache leeren, keine Daten-/Schemamigration. Remote-CI für #851 erforderlich.
