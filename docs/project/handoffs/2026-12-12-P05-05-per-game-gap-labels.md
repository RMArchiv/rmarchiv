# P05-05 — #852 konkrete Archivlücken je Spiel

12.12.2026. Unabhängige lesende Teilimplementierung unter ADR-0007, Parent #420. Nach #851 folgt die konkrete Zuordnung der vier bereits vorhandenen Metadatenlücken je Ergebniszeile.

- Übersicht und vier alte Listen verwenden identische Prädikate für Filter und Zeilenlabels. Drei EXISTS-Projektionen auf der paginierten Spielabfrage, gemeinsamer registrierter-Dateiversion-Scope und identischer SQL-Ausdruck für fehlende Beschreibung. Keine per-row-Abfrage. Sichtbarkeitsgrenze unverändert. Normale Katalogliste erhält keine neuen Labels.
- Textlabels DE/EN/ES, keine Farbcodierung als alleinige Information. Dateilücke bedeutet fehlende registrierte nicht gesperrte/nicht zurückgezogene Version, nicht physische Nichtverfügbarkeit. Keine neuen personenbezogenen Daten, keine Datenmutation, keine Migration.
- Isoliert ArchiveGapOverviewTest, GameVisibilityTest, RouteInventoryTest und CatalogQueryBudgetTest: 17 Tests / 536 Assertions PASS. Exakte Zuordnung und Kategorieparität, mehrfache Lücken, Soft-Delete, Sichtbarkeit/Kontentrennung, eine EXISTS-Projektion auf dem Seitenquery und Gesamtbudget höchstens 30 SQL-Queries in der synthetischen Probe. Normaler Katalog ohne Archivlücken-Labels.
- DEV view:clear; reale Chromium-Abnahme des erweiterten versionierten browser-gaps-editorial.cjs: 150 Layouts, 12 Kategorieparitäten, 9 Tastatur- und 3 No-JS-Journeys, exakte lokalisierte Zeilenlabels, jeweils erwartete Kategorie, keine Duplikate oder Überläufe, keine Inhaltswrites/Originaldownloads.
- Rollback per Revert und View-Cache leeren. Keine physische Integritätsprüfung oder Register verschollener Spiele, P05-05 bleibt IN_PROGRESS. Keine Produktiv-/Proxyänderung. CI für #851 Browserfolgecommit und #852 vor Schließung prüfen.
