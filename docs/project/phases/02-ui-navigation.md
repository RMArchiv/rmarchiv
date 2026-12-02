# Phase 02 — UI, Designsystem und Startseite

Alle Pakete starten TODO; Status ausschließlich in ../STATUS.md. Reihenfolge und Abhängigkeiten verbindlich. Jedes Paket muss zusätzlich WORKFLOW, ARCHITECTURE, DESIGN und QUALITY erfüllen. Aufwände sind relativ, keine Termine. Rollback bei Schemaänderungen: Backup, additive Migration und Featureflag; niemals Datenverlust durch blindes down.

## P02-01 — Design-Tokens und gemeinsame Komponenten

- Abhängigkeiten: P01-08.
- Einstiegspunkte: resources/assets/sass/, components/common/, layouts/.
- Umsetzung: Classic-Farben erhalten; semantische Tokens, Typografie, Spacing, Buttons, Icons, Cards, Inputs, Alerts, Badges, Empty/Error/Loading/Disabled/Success, Fokus; alte Bootstrap-Klassen migrieren. Nutzerfreigabe 02.12.2026: modernes redaktionelles Erscheinungsbild als Default bei fehlender/ungültiger Präferenz, explizite Classic-Präferenzen persistieren.
- Abnahme / Tests: Komponentenübersicht mit Zuständen; Classic und Modern ohne duplizierte Views; WCAG AA Kontrast/Fokus, 320–1440px, i18n de/en/es; keine Regression in Formularen.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P02-02 — Header, Navigation und mobiler Aufbau

- Abhängigkeiten: P02-01.
- Einstiegspunkte: _partials/header.blade.php, navigation.blade.php, footer.blade.php, layouts/app.blade.php.
- Umsetzung: Kompakter Header mit rotierenden Community-Logos, thematisch gruppierte Navigation, persönliches Menü und Beitrag leisten, Admin separat; mobile Offcanvas, klare Such-/Login-/Bibliotheksaktionen; semantisches HTML, aktive Links, Breadcrumbs; keine doppelten IDs.
- Abnahme / Tests: Alle alten Ziele erreichbar, Rollenmenüs korrekt, Tastatur/Screenreader/ESC/Fokus, keine horizontale Scrollpflicht, keine doppelten IDs; 320/390/768/1440px geprüft.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P02-03 — Startseite: Entdecken und personalisierte Widgets

- Abhängigkeiten: P02-01,P02-02.
- Einstiegspunkte: index/index.blade.php, index/_partials/, IndexController.
- Umsetzung: Hero mit Archivbeschreibung und Suche, Featured Game, Neu im Archiv und Releases als Bilderkarten, Klassiker/Geheimtipps, spielbare Auswahl, Zufallsspiel, Community-Bereich. Heute vor X Jahren mit echten Datumsdaten und Fallback. Nutzerentscheidung 02.12.2026: keine Pflicht zur vollständigen Erhaltung der bisherigen Widgets. Präferenzen für weiterhin sichtbare Bereiche berücksichtigen, alte Werte ohne Datenverlust erhalten; Shoutbox/Discord nachrangig, consent/lazy; keine erfundenen Empfehlungen.
- Abnahme / Tests: Gäste verstehen Angebot und erreichen Katalog/Spiel in <=2 Aktionen; Mitglieder behalten Präferenzen für weiterhin angebotene Bereiche, keine inaktiven Schalter in der Einstellungsansicht; mobile Reihenfolge sinnvoll, keine leeren Module bei Datenmangel; Sichtbarkeit/Cache korrekt.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P02-04 — Einheitliche Detailseiten- und Formularmuster

- Abhängigkeiten: P02-01,P02-02.
- Einstiegspunkte: games/show.blade.php, components/, resources/, users/, auth/, board/.
- Umsetzung: Genehmigten redaktionellen Archiv-Look aus Startseite/Header über gemeinsame 82rem-Breiten-/Abstands-Tokens und Seitenrahmen auf alle weiteren Seiten übertragen. Gemeinsame Seitenköpfe, Aktionsleisten, Tabs mit URL/History, Gallery-Fallback, Formulare mit Feldfehlern/Werteerhalt, lesbare Tabellen; alte GIF-Icons schrittweise, barrierefreie Labels; komplette Lokalisierung sichtbarer neuer UI-Strings. Keine fachlichen Funktionen vortäuschen.
- Abnahme / Tests: Login, Game-Edit, Forum, Ressourcen und Listen im gleichen visuellen Muster; Fehler-/Leerzustände, Keyboard, mobile/desktop und de/en/es belegt.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P02-05 — Gate: Design und Navigation

- Abhängigkeiten: P02-01,P02-02,P02-03,P02-04.
- Einstiegspunkte: docs/project/DESIGN.md, tests, Dev.
- Umsetzung: Screenshots/visuelle Abnahme, responsive Audit, Accessibility, Theme-Präferenzen, Widget-Regression, alte Links und Rollen; Designregeln nach realen Entscheidungen ergänzen.
- Abnahme / Tests: Abnahme dokumentiert, alle Phasenpakete DONE, Build/Tests grün; keine dauerhaften Platzhalter.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.
