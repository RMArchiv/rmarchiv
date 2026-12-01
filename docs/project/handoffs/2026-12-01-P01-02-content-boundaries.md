# Übergabe P01-02 — Ausgabegrenzen und privater API-Cache

Datum: 2026-12-01. Branch dev, Ausgangspunkt 2a7489f12f129c8607e62fde57f3c2df4779ced7. Vorgänger-CI [#46585739504](https://github.com/RMArchiv/rmarchiv/actions/runs/46585739504) erfolgreich. Kein Eingriff in Produktion, keine Migration.

## Änderungen und Entscheidungen

- InlineBoxHelper verwendet Markdown-Originale mit bestehendem CommonMark (html_input strip, allow_unsafe_links false) statt historischem gespeichertem HTML. HTML-only Altinhalte erhalten escaped Klartext statt unsicherer Tags. Keine Änderung der Datenbank oder historischer Originale. Legacy-Farben: alphabetische Farbnamen und Hexwerte (3/4/6/8 Stellen); beliebiges CSS bewusst nicht mehr zulässig. Farbauszeichnung und Strike nur innerhalb eines Textsegments; verschachtelte Markdown-Formatierung über Segmentgrenzen wird nicht umgewandelt. Code und Links (inkl. Attribute) bleiben unangetastet. Maximal 30 verschiedene Spielkarten je Ausgabe, wiederholte IDs nutzen dieselbe gerenderte Karte. Gesperrte/gelöschte Spiele nie als Inline-Karte, NSFW für Gäste/gesperrte Nutzer nicht; endgültiges NSFW-Opt-in weiter P01-05. Inline-Kartenbeschreibung escaped, fehlende Maker-/Sprach-/Tag-/Dateityprelationen abgefangen.
- News, Forenposts, Kommentare, Nachrichten, Shoutbox, Ressourcenbeschreibung und FAQ in den geänderten Blade-Ansichten nutzen sichere Ausgabe. API v1 Spielbeschreibung und v3 Spielbeschreibung/News/Ressourcen/Kommentare/Forum/Listen liefern regenerierte HTML-Felder bei unverändertem JSON-Feldvertrag. Kein globaler Nachweis aller alten HTML-/URL-Ausgabestellen.
- ApiTokenAuth setzt für Controllerantworten private, no-store und entfernt ETag/Last-Modified. Bei 23 privaten bzw. Login-Routen in routes/api.php ConditionalRequest explizit false, weil Dingo sonst nach Controller-Middleware ETags wiederherstellt. Öffentliche GET-API behält bisherige Conditional-Request-Semantik. Tokenvertrag und Authentifizierung unverändert.
- Keine neuen Abhängigkeiten, kein Asset-Build erforderlich, keine Schemaänderung.

## Tests und Laufzeit

- ContentBoundaryTest: 4 Tests, 69 Assertions (Farbsyntax, sichere/unsichere Werte, Attribute/Code, HTML-only Fallback, Links, reale Inline-Karte/NSFW/Sperre, historische Kommentar-HTML-Ausgabe, API Cache-Control und If-None-Match mit zwei Token-Identitäten). Gesamtsuite 84 Tests/760 Assertions, PHP 8.4.27, PHPUnit 11.5.58, 39.060 s.
- Bestehendes isoliertes p01-01-test-workspace erneut genutzt. Synthetische MariaDB rmarchiv-p0102-test-db im internen Netzwerk rmarchiv-p0102-test, Live-Vendor read-only. Netzwerkzuordnung und DB-Healthcheck bestätigt, Testcontainer und Testnetz wieder entfernt. Keine Dev-Datenbank zurückgesetzt.
- Dev: config:clear, route:clear, view:cache/view:clear erfolgreich. GET /, /games/2759, /shoutbox, /faq, /resources, /board jeweils 200; /api/v2/test, /api/v3/reports und /api/v3/gamefiles/1/savegames ohne Token 401. Keine produktiven Daten verändert. git diff --check erfolgreich. Neue Remote-CI nach Push prüfen.
- Browser-Verfügbarkeit erneut auf MCP-Host und im Dev-PHP-Container geprüft: kein Chromium/Chrome/Firefox verfügbar. Kein ausführbares Browser-Tool in dieser Sitzung; keine authentifizierte Live-Browserprüfung behauptet.

## Verbleibende Abnahme und Rückrollpfad

P01-02 IN_PROGRESS. Vor DONE: authentifizierte Live-Rollen-/Browserabnahme mit synthetischen Konten, externe Backup-Client-Konfiguration und Kompatibilitätsprüfung, abschließender Review und CI. Backup: Dev-Service-Secret BACKUP_DOWNLOAD_TOKEN über Betreiber-Secret-Konfiguration (mind. 32 Zeichen, niemals Git/Chat/Logs) bereitstellen, Config-Cache aktualisieren. Externen Client auf POST /tako/downlbla mit Authorization: Bearer und Datenbank-Datei-ID id umstellen, ausschließlich synthetische freigegebene Archivdatei für positiven Downloadtest nutzen; fehlender/falscher Token 403, fremder Clientpfad unzulässig, fehlende/gesperrte Datei nicht abrufbar, keine Downloadzählung. Der tatsächlich eingesetzte Client/Secret wurde nicht bereitgestellt; keine echte Client-Kompatibilität bestätigt. Keine produktive Konfiguration anfassen.

Rückrollpfad: gezielter Revert des gemeinsamen Code-/Doku-Commits auf dev, config:clear, route:clear, view:clear, Gast-Smoke. Kein Schema-Rollback, keine Datenlöschung. Bei Sicherheitsproblemen nicht unüberlegt auf unsichere HTML-Ausgabe zurückrollen, sondern korrigierenden Commit erstellen.
