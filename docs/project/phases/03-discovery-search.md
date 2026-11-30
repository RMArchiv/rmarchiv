# Phase 03 — Katalog, Suche und Spieledetails

Alle Pakete starten TODO; Status ausschließlich in ../STATUS.md. Reihenfolge und Abhängigkeiten verbindlich. Jedes Paket muss zusätzlich WORKFLOW, ARCHITECTURE, DESIGN und QUALITY erfüllen. Aufwände sind relativ, keine Termine. Rollback bei Schemaänderungen: Backup, additive Migration und Featureflag; niemals Datenverlust durch blindes down.

## P03-01 — Gemeinsame Katalog-Query und Filter

- Abhängigkeiten: P02-05.
- Einstiegspunkte: GameController, Game Model, components/games/filter, TaggingController.
- Umsetzung: Validierte GET-Parameter, Multi-Tag AND/OR mit klarer Semantik und optionalen Untertags, Maker, Sprache, Genre, Jahr/Zeitraum, Spielstatus (Dateitypen), Download/Browser-Spielbarkeit, Mindestbewertung; A–Z, Sortierung, Trefferzahl, Reset, QueryString/Pagination. Dedup bei Entwickler-Joins, keine riesigen IN-Arrays; Tags-Lazy-Suche.
- Abnahme / Tests: Kombinationen und leere Ergebnisse korrekt, stabile Pagination, Share-URLs, Gäste-Scope, keine doppelte ID/SQL-Fehler, Altfilter kompatibel; HTML/Querybudgets eingehalten.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P03-02 — Listen-/Kachelansicht und Entdeckungsfunktionen

- Abhängigkeiten: P03-01.
- Einstiegspunkte: games/index.blade.php, _partials/tables/, components/games/.
- Umsetzung: Optionales Grid mit echten Screenshots, Maker/Jahr/Sprache/Version/Verfügbarkeit, Play/Download/Detail; Classic-Liste bleibt. Persistente View/Filter-Präferenzen, gespeicherte Filter, Zufallsspiel aus gefilterter Menge und sortierbare Ergebnisse. Library-Aktion erst mit P04, keine Fake-Buttons.
- Abnahme / Tests: List/Grid gleiches Ergebnis, Filter/Sortierung/Seitenwechsel bleiben erhalten; Gast-Fallback, mobile Filter-Drawer, lazy responsive Bilder; gefiltertes Zufallsspiel respektiert alle Rechte.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P03-03 — Globale Suche und Suchindex

- Abhängigkeiten: P03-01.
- Einstiegspunkte: SearchController, AutocompleteController, Scout-Models, resources/assets/js/autocomplete.js, search/index.
- Umsetzung: Eine Search-Service-Schnittstelle für Autocomplete und Ergebnisse; Kategorien Spiele, Entwickler/Teams, Ressourcen, Forum; Titel/Untertitel/Aliase/Beschreibung/Tags, Relevanz, Tippfehler, Limits, Debounce/Abort, Tastatur, Strg+K/Cmd+K; letzte Suchen privat/lokal mit Löschen. Spike TNTSearch vs selbstgehostetes Meilisearch (Kosten, RAM, Reindex, Filter, Berechtigung, Ausfall), ADR; kein externer Dienst ohne Freigabe.
- Abnahme / Tests: Relevanz-Fixtures, Schreibfehler, Unicode und Kategorien, Pagination, keine privaten/NSFW Treffer oder Snippets für Unberechtigte; Autocomplete und Ergebnisse konsistent; Index rebuild/fallback getestet.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P03-04 — Spieledetail: Galerie und primäre Aktionen

- Abhängigkeiten: P03-01,P02-04.
- Einstiegspunkte: games/show.blade.php, GameController, GameFileController, components/games/.
- Umsetzung: Titel/Metadaten, Screenshot-Lightbox mit Originalgröße, Tastatur, Lazy Loading, Trailer auch ohne Screenshots; prominent Play (nur kompatibel) und Download, Status/Fehler/Fallback; empfohlene freigegebene Vollversion nach dokumentierter Rankingregel, alle anderen Versionen erreichbar, Version/Größe/Datum. Gast sieht Login-Hinweis statt toter Aktion.
- Abnahme / Tests: Mehrere/keine Screenshots, Video-only, fehlende/gesperrte Downloads, unterschiedliche Versionen, Player-Kompatibilität, mobile Aktionen, Rechte und alte Links geprüft.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P03-05 — Spieledetail: Kontext und Empfehlungen

- Abhängigkeiten: P03-03,P03-04.
- Einstiegspunkte: GameController, Game/Tag/Developer Models, detail components.
- Umsetzung: Tabs/Abschnitte Übersicht, Downloads, Reviews/Kommentare, Archivhistorie (bestehende History), Credits/Awards; ähnliche Spiele aus Tags/Maker/Entwicklern mit transparentem Ranking; Kompatibilitätsangaben zu OS/RTP/Browser mit unbekanntem Status, historische Website-Links und Share-Metadaten. Bewertungen nicht mit reinen Kommentaren vermischen; Bestandsvotes erhalten, Review-Modell nach Schemaentscheidung.
- Abnahme / Tests: Empfehlungen keine gesperrten/privaten Inhalte, kein Self-match; Review/Kommentar-Votes migrieren ohne Verlust oder Doppelzählung; OG/Share auf richtige Seite, Fallbacks; alte Kommentare/Historie sichtbar.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P03-06 — Gate: Entdecken

- Abhängigkeiten: P03-01,P03-02,P03-03,P03-04,P03-05.
- Einstiegspunkte: Tests, Dev.
- Umsetzung: Journeys Start→Suche→Filter→Detail→Download/Play; Trefferqualität, mobil/desktop, i18n, Berechtigungen, Performance und SEO prüfen; Tags und Spiele-HTML gegen Baseline vergleichen.
- Abnahme / Tests: Alle Journey-Tests grün, HTML-Ziel geprüft (Abweichung begründet), keine kritischen Regressionen, Handoff.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.
