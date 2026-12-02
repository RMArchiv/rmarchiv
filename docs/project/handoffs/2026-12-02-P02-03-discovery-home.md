# Übergabe P02-03 — Entdeckungsstartseite (#512)

Datum 2026-12-02. Ausgangsrevision edd2f529, dev und origin/dev identisch; CI 46865999839 vollständig success, #511 geschlossen, #510 nach CI 46864812204 geschlossen. P02-01 BLOCKED, P02-02 IN_PROGRESS. Nach ADR-0007 unabhängige UI-Teilaufgabe begonnen, keine Freigabe der abhängigen Paketgates. #512 angelegt, #401 in progress.

## Umsetzung
- Startseite mit lokalisierter Archivbeschreibung und direkter Katalogaktion, Suche per Fokuslink zum bestehenden einzigen globalen Suchfeld. Keine zweite Suche oder neue Route.
- Bestehende CDC- und Zufallswahl sowie neue Spiele, Releases, Monats-/Allzeitlisten über gemeinsame Blade-Karten und Raster. Bild und Titel ein Link, Maker-/Entwicklerlinks und Metadaten erhalten; Spieltyp aus erster vorhandener Datei, keine Spielbarkeitsbehauptung. Geschützte 240/480px Vorschau mit fester Geometrie, kleinere Bilder lazy. Nullfähige Metadaten abgesichert, leere Entdeckungssektionen nicht ausgegeben. Kein neuer Controller, DB-Query, Cache, Schema oder Dependency.
- DOM-Reihenfolge Entdecken vor Community. Auf breiten Viewports 2:1-Spalten, schmal einspaltig. News, Forum, Shoutbox, Partner, Tags, Statistik, Obyx, Veranstaltungen und Discord-Consent weiterhin vorhanden. Bestehende Schalter unverändert durch Controller ausgewertet, Kommentarwidget wie zuvor nicht gerendert. Keine neue Empfehlungslogik, kein Tracking. Neue Strings de/en/es.

## Prüfungen
- Vite-Build mit Node 24.22.2/NPM 11.19.1 erfolgreich und DEV view:clear; bekannte Sass-/Fine-Uploader-/Chunkwarnungen unverändert. Startseite HTTP 200. PHP-Lint HomeDiscoveryTest, git diff --check.
- scripts/browser-home-discovery.cjs: tatsächlicher DEV mit Playwright 1.56.1, Drittanfragen blockiert, 320/390/768/1024/1440 Classic und Modern, insgesamt 10 Prüfungen mit 18 realen Karten, kein horizontaler Overflow, DOM-Reihenfolge, eindeutige IDs, Tastaturfokus auf Karte und Suche, keine fehlgeschlagenen beobachteten Screenshot-Vorschauen. Drei Locales de/en/es erfolgreich. Temporären Container entfernt. Keine echte Anmeldung oder Mutation im DEV-Bestand.
- Zwei neue isolierte HomeDiscoveryTest-Fälle: Gastlinks, Sichtbarkeit/NSFW, Startseiten-Ausschluss, vier Widget-Schalter, kontogetrennte Einstellungen, leeres Archiv und Locale-Key-Parität. CI muss diese ausführen, noch nicht als bestanden behaupten. Bestehende Community-/Cache-/Rollenregressionen in CI bleiben relevant.

## Restarbeiten / Rückrolle
- #512 bis grüner CI offen, vollständiges #401/P02-03 IN_PROGRESS. Historischer Rückblick mit echten Datumsdaten und Fallback, ausdrücklich spielbare Auswahl anhand sicherer Kompatibilitätsregeln, vollständige Widget-/Rollenabnahme (einschließlich #460), native Zoom-/Screenreader und Performance-Nachmessung bleiben offen. Keine vollständige Paketabnahme ohne ursprüngliche Abhängigkeiten. Keine Produktionsänderung.
- Gezielter Revert des Teilcommits, npm run build und view:clear. Keine Datenbank-Rückmigration.
