# Übergabe P02-04 — Player-Oberflächen und Fehlerseiten (#548)

Ausgang 1341940f, dev sauber und synchron. AGENTS, STATUS, vorheriger Handoff, Controller, Policies, Fehlerhandler, Middleware und bestehende Tests geprüft. Issue #548 vor Umsetzung angelegt.

## Vorherige CI

47050639596 für 1341940f: PHP 244 Tests/5076 Assertions und Worker erfolgreich, isolierter Browser nach Ressourcenveröffentlichung beim Kommentar-Submit-Wartepunkt fehlgeschlagen. Der Selektor erwartet button[type=submit], der Button hatte nur den impliziten Submit-Typ. Explizites Attribut ergänzt und Testinhalt als Markdown gesetzt. #546 offen bis erneuter vollständiger grüner CI. Keine Behauptung, dass erneute CI bereits erfolgreich ist.

## Umsetzung

EasyRPG- und MV-Ansichten sowie MV-Nichtverfügbarkeit mit gemeinsamen redaktionellen Seitenköpfen und Rücklink. EasyRPG-Status lokalisiert und angekündigt, Vollbildbutton beschriftet, Canvas fokussierbar, CSS/Touch-Aktion auf den Spielbereich begrenzt, Keydown-Verhinderung nur bei Canvas-Fokus. Gamepad-Event-Erkennung und null-sichere Touch-Zielsuche korrigiert. Keine Änderung an Engine, Archiv-/Player-Policies, MV-Bridge, Ticket, Sandbox, Laufzeitkonfiguration oder Freigabegates. MV-Nichtverfügbarkeit bleibt HTTP 503. Keine Spielbarkeitsfreigabe.

HTTP 400/401/403/404/405/408/419/429/500/501/503 sowie gesperrte Sitzung in eigenständigem Fehlerlayout mit lokalen Designfarben, Theme-Präferenz, noindex und DE/EN/ES. Kein externer Font, keine dynamischen Navigations-/Datenbankabfragen, keine Ausgabe der Exception-Texte. Sperrantworten erhalten private, no-store und X-Robots-Tag, Logout weiterhin POST/CSRF. Legacy-Accessdenied-/Banned-Partials auf gemeinsame Zustandskomponenten umgestellt. Keine neue Moderationslogik.

## Nachweise / Rest

PHP-Lint Middleware, Tests und drei Sprachdateien, 241 kompilierte Blade-Views, JS-Syntaxprüfungen, view:clear. Autorisierter DEV-Chromium-Smoke via scripts/dev-player-error-browser.cjs: HTTP 403/404/405/501, EasyRPG-Hülle und deaktivierte MV-Ansicht bei 320/390/768/1024/1440 Classic/Modern (60 Kombinationen), kein Overflow, noindex, Fokus-/Keydown-Scope und MV ohne Frame geprüft. Engine- und Archivdatenrequests absichtlich blockiert, keine Spielbarkeit oder Touch-/Gamepad-Funktion im laufenden Spiel nachgewiesen. Keine Inhaltsmutation und keine Zugangsdaten ausgegeben. Temporären Browsercontainer entfernt.

Isolierte Feature-/Browserregressionen zu Fehlerstatus und internen Meldungen, Sperrheadern, Player-Hülle und MV-Nichtverfügbarkeit ergänzt. Neue CI noch nicht ausgeführt. #546 und #548 erst nach belegtem Erfolg schließen. Keine destruktiven Tests auf DEV. #547 weiterhin fachliche Prüfung der Rechtstexte. Nächster Fokus: P02-04-Restabnahmematrix/aktive Altansichten und P02-03-Restumfang, keine Gate-/Produktionsfreigabe. Rollback gezielter Revert und view:clear.
