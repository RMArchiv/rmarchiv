# Übergabe P01-02 — Shoutbox-Cache

Datum: 2026-12-01, Ausgangspunkt d54b42a2f9be723b935966f476cabb523e52e8b1, Branch dev. Nutzer bestätigt die übrigen Community-Korrekturen; Shoutbox speichert korrekt, Startseite zeigt Beiträge erst nach Minuten.

Ursache: IndexController nutzt Cache::remember('home.shoutbox', 2 Minuten), ShoutboxController hat nach Insert bisher nicht invalidiert. Separate Shoutbox liest direkt aus DB.

Fix: zentraler Cache-Key Shoutbox::HOME_CACHE_KEY; erfolgreicher Insert invalidiert nur home.shoutbox und home.stats vor Obyx-Event/Redirect. Cache-TTL bleibt unverändert. Sortierung bei identischen Zeitstempeln durch ID absteigend eindeutig (Startseitenanzeige wie bisher anschließend umgekehrt). Keine Änderung der Berechtigungen, Datenbank oder Assets.

Abnahme: CommunityRegressionTest mit vorgefülltem Startseiten-Cache, ungültigem POST ohne Invalidierung, gültigem POST, Cache-Invalidierung, unangetastetem fremden Cache-Eintrag, sofortiger Anzeige für Verfasser und zweites Konto sowie /shoutbox. 5 Tests/47 Assertions; Gesamtsuite 90 Tests/834 Assertions, 41.260 s in isoliertem internen Testnetz mit synthetischer MariaDB und vorhandener Testarbeitsumgebung. Dev: nur die beiden betroffenen Cache-Keys mittels artisan cache:forget entfernt, GET /shoutbox 200. Kein Testbeitrag im echten Dev-Konto, keine Produktion. Nutzerbestätigung des neuen Cache-Fixes und Remote-CI noch offen; P01-02 IN_PROGRESS. Nach Abnahme P01-03 fortsetzen. Bereits geöffnete Seiten anderer Benutzer aktualisieren sich nicht automatisch (kein Live-Push implementiert/angefordert).

Rückrollpfad: gezielter Revert des gemeinsamen Commits auf dev; keine Migration.
