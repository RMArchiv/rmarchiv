# Übergabe P01-05 — historische Katalogpfade (#454), PN-Browserkorrektur (#467)

Datum 2026-12-02. Ausgangsrevision e1357036, dev sauber und origin/dev identisch. CI 46823612770: PHPUnit 196 Tests/3365 Assertions und rar-worker grün, Browser scheiterte nach erfolgreichem CKEditor-Upload/Draft-Abruf/Gast-404 an mehrdeutigem Submit-Locator (Autocomplete und Senden). Nur Locator auf eigentlichen primären Senden-Button präzisiert, keine Testabschwächung. Empfängerprüfung weiterhin ausstehend.

## Änderungen

- MissingController: vier vorhandene URLs und Sortierlinks unverändert erhalten. Gemeinsame Query auf Game::visibleTo, bestehende GameListOrder-Allowlist und Seitengröße, historischer Sortieralias game.release_date auf release_date. Statt mehrerer fehleranfälliger JOIN-/HAVING-Abfragen pro Ansicht korrelierte whereDoesntHave-Prädikate für fehlende Tags/Screenshots/zugängliche Dateien und gruppiertes NULL/Leer-Prädikat für Beschreibung. Gesperrte/soft-deleted Dateien zählen bewusst nicht als verfügbare Version. Auch Spiele ohne Entwickler/Datei bleiben sortierbar; keine doppelten Zeilen oder doppelte JOIN-Aliase. Vorhandene View/Tabellenkomponenten, eager loading, keine Schemaänderung.
- Historische /langeliste nutzt ebenfalls sichtbare Spiele; Entwicklertext escaped statt ungefilterter HTML-Ausgabe. /cdc-Historie filtert auf aktuelle Sichtbarkeit, eager loading und Null-Beziehungen abgesichert; neu angelegte CDC-Einträge müssen sichtbares Spiel referenzieren. /history/game/{id} respektiert Sichtbarkeit. Neue Spielmeldungen nur für sichtbare Ziele; bestehende eigene Meldungen und Moderation behalten ihren fachlichen Zugriff, damit zurückgezogene Inhalte weiterhin bearbeitbar sind.
- Neuer GameVisibilityTest prüft sechs alte Listen als Gast, Opt-in-Mitglied und zweites Konto, regulär/NSFW/gesperrt/gelöscht, History und neue Meldungsansicht, Sortieralias und unbekannte Sortierwerte. Ausschließlich synthetische Fixtures. Kein vollständiger Paketabschluss.

## Nachweise / Betrieb

- PHP-Lint sechs Dateien erfolgreich, view:clear gezielt ausgeführt, git diff --check grün. DEV-Smoke 11/11 erwartete Antworten: /missing/notags, /missing/gamescreens, /missing/gamefiles, /missing/gamedesc, /missing/gamefiles/developer.name/asc, /missing/gamefiles/game.release_date/desc, /missing/gamefiles/invalid/invalid, /cdc, /history/game/2759, /langeliste jeweils 200, /history/game/999999999 404. Einzelabrufe ca. 0.075–1.46s, keine Performance-Abnahme. Kein DB-/Storage-/Asset-Update erforderlich.
- Neue CI nach Push ausstehend; keine destruktiven Tests auf gemeinsam genutzter DEV-DB. Keine autorisierte Live-Anmeldung. Keine Produktion.
- #454 und #467 offen: CI der neuen Regression und PN-Empfängerbrowser, restliche Ausgabepfade/öffentliche Aggregatsemantik/Cache-Prüfung, private Kontextmedien außerhalb PN und historischer Bestand, Aufbewahrung/Cleanup. P01-04-Abhängigkeit, #453 realer OIDC-Provider, #455 reale Session-Abnahme weiter offen. Keine vollständige Sichtbarkeits-/Rollenabnahme behauptet. Rückrolle gezielter Code-Revert und view:clear, keine DB-Rückmigration.

## CI-Abnahme

CI 46824973364 für c3f97443 vollständig success, PHPUnit 197 Tests/3441 Assertions, RAR-Worker und isolierte HTTPS-Browser-Regression einschließlich CKEditor-Upload, Gast-Ablehnung und Empfängerzugriff erfolgreich. #454/#467 bleiben für die jeweils verbleibenden ursprünglichen Kontexte und Live-Abnahmen offen.
