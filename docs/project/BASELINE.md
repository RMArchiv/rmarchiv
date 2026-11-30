# Ausgangslage und überprüfte Befunde

## Technischer Ausgangspunkt
- Repository: RMArchiv/rmarchiv, Branch dev. Ausgangscommit 051efcf9b07affca4e476871fe3ca4e2c88989b9 (Merge); identischer Git-Tree mit master e7d213313030a5c80ed8faae7820db4766dff415 zum Abgleich am 30.11.2026.
- Entwicklungsinstallation: /home/docker/rmarchiv/dev/web, https://dev.rmarchiv.de, eigener DB-Container rmarchiv_db_dev; Webcontainer rmarchiv_web_dev (PHP 8.4.27), Host-/MCP-PHP kann abweichen. Produktion: root/web; nicht verändern. DB-Namen können gleich sein: Host, Netz, Container und DB vor Schreiboperationen verifizieren.
- Laravel 11, Blade, Bootstrap 5.3.8, Vite 8.0.16, CKEditor 47.6.0, Laratrust, Scout/TNTSearch, MariaDB; FontAwesome, Chart.js. Bestehende API/Dingo, EasyRPG/MV-Player, Savegames, Obyx, Historie, Reports, Tags, Awards, Mehrsprachigkeit de/en/es.
- Dev-Migrationen für tags.parent_id, games_files.notes und OIDC-Felder sind beim Abgleich erfolgreich gelaufen. Nicht erneut manuell ausführen.
- Composer-Lock in der Ausgangsinstallation ist lokal ignoriert, inkonsistent bei symfony/css-selector und dom-crawler (3.1.10 installiert vs ^7.4). package-lock.json ebenfalls ignoriert; yarn.lock versioniert. NPM-Installation kann yarn.lock verändern. Phase 01 entscheidet reproduzierbare Lock-Strategie. phpunit.xml verweist auf veralteten Bootstrap-Pfad; nur ExampleTest und TestCase vorhanden. Keine CI außer Dependabot erkennbar.
- Git direkt auf Host-Pfad über MCP-Prozess kann wegen safe.directory scheitern; freigegebener Zugriff via docker exec mcp-proxy git -C /home/docker/rmarchiv/dev/web funktioniert. Git nicht im Anwendungscontainer schreiben. Runtime-Befehle im Dev-Webcontainer sind sinnvoll. Keine Sicherheitsfreigaben umgehen.
- Externe GitHub-Referenzen vor Planung: dev 84f80661, master e7d21331. Lokaler dev enthielt 42 noch nicht gepushte Commits; regulärer Push überträgt auch diesen vorherigen Merge.
- Dev-Sicherungen aus dem vorherigen Abgleich außerhalb des Webroots vorhanden; keine Aufnahme in Git. Vor weiteren riskanten Änderungen neue, geprüfte Sicherung.

## Live-Beobachtungen (30.11.2026; einmalige anonyme HTTP-Aufrufe, keine Browser-Messung)
| URL | Status | Dauer | HTML ungefähr |
|---|---|---|---|
| / | 200 | 0,84 s | 85 KB |
| /games | 200 | 0,38 s | 370 KB |
| /search/title/asc/Mond | 200 | 0,25 s | 43 KB |
| /developer | 200 | 0,15 s | 30 KB |
| /makers | 200 | 0,11 s | 23 KB |
| /resources | 200 | 0,23 s | 24 KB |
| /awards | 200 | 0,14 s | 42 KB |
| /board | 200 | 0,11 s | 23 KB |
| /stats | 200 | 2,32 s | 29 KB |
| /faq | 200 | 0,10 s | 33 KB |
| /tags | 200 | 0,69 s | 380 KB |
| /login | 200 | 0,19 s | 16 KB |
| /games/1594, /games/2759, /games/1 | 200 | 0,21–0,27 s | 43–57 KB |
| /games/999999999 | 500 | 0,17 s | Fehlerseite |

Keine visuellen Browser-Screenshots, keine authentifizierten End-to-End- oder aktiven Sicherheitstests in der Analyse. Werte sind indikativ, keine SLA. HTTP-GETs können Views/Online-Statistik beeinflussen. Vor Implementierung reproduzieren.

## Codebefunde (statisch; Details in Phase 01)
- Layout: fester HTTP-Canonical auf Produktionsstartseite, zwei title-Tags, lang=de und feste Locale, Matomo Site-ID 1 auch Dev, externe Widgets. Anonym ausgelieferte Links teilweise http trotz https-Aufruf.
- routes/web.php: mehrere GET-Schreibaktionen, teils fehlende explizite Rechte, öffentliche Attachment-Route; backup download nimmt Dateiname aus Request; UserList add_game ohne sichtbare Eigentümerprüfung. Keine aktive Ausnutzung; serverseitige Policy-Tests erforderlich.
- GameController und SearchController filtern NSFW unterschiedlich; globale zentrale Sichtbarkeit fehlt erkennbar. Fehlende Spiele verursachen 500.
- Suche: Autocomplete Scout plus Entwickler; Ergebnisse SQL title/subtitle und alphabetische Standardsortierung trotz Relevanz-Label.
- Spielefilter: Maker/Sprache/ein Tag, doppelte Markup-IDs bei noscript, eager loading teilweise; Tags und Profile mit DB-Abfragen in Views. Startseite drei Spalten und viele Widgets.
- PlaytimeController enthält vier leere Methoden. Benutzerlisten und Savegames vorhanden; Ausbau, nicht neu erfinden.
- Profilseiten: Entwickler im Wesentlichen Spieleliste; Benutzerprofile DB-Abfragen und Rollenannahmen. Ressourcen haben GFX/SFX/Skripte/Tools. Forum hat bereits Zitat und Nutzerstatistiken. Missing-Bereich hat vier Listen. Stats enthält Maker Timeline.
- Sicherheitsprüfungen müssen außerdem API, Player, Download, Moderation, Webhooks und OIDC abdecken; keine Annahme, dass alle Routen fehlerhaft oder alle Features fehlen.
