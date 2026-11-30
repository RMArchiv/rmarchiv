# Architektur und gemeinsame Verträge

## Zielarchitektur
Evolutionärer modularer Laravel-Monolith mit Blade/Bootstrap/Vite. Keine SPA-Pflicht, kein Rewrite. Module: Catalog & Discovery, Accounts & Library, Preservation, Administration & Moderation, Community & Resources, Player. Bestehende Controller, Models und APIs bleiben Einstiegspunkte; bei neuer komplexer Logik kleine Domain-Services, FormRequests, Policies, Query-Objekte, Jobs/Events und Blade-Komponenten. Neue Module nach bestehenden Namespace-Konventionen unter app/Services, app/Policies, app/Jobs etc. anlegen, sobald benötigt; keine leeren Gerüste.

## Daten und APIs
- MariaDB ist führende Datenquelle; Scout-Index und Caches sind ableitbar und regenerierbar. IDs und bestehende Links stabil. Neue Tabellen mit FK, geeigneten Indizes, unique constraints, Zeitstempeln; Soft Deletes nur nach fachlicher Entscheidung. Keine implizite Gleichsetzung von Game-ID und File-ID.
- Bestehende Modelle für Spiele, Dateien, Screenshots, Entwickler, Listen, Rollen, Savegames, Obyx, Reports wiederverwenden. Schema zuerst aus Migrationen und Models verifizieren. Erweiterungen in neuen Migrationen (expand/migrate/contract, keine alten Migrationen editieren). Backfill idempotent, chunked, resumable.
- Vorschläge (vor Implementierung je Paket prüfen): user_game_states mit unique(user_id,game_id), play_sessions mit user/gamefile/session identity und eindeutigen Events, archive_file_checks mit Hash/Scan/Status, archive_sources mit Provenienz/Beleg/Datum, game_aliases und developer_aliases, notifications/subscriptions und moderation/review queues. Keine parallelen Tabellen, wenn bestehendes Modell denselben Zweck erfüllt.
- HTTP: GET/HEAD lesend, POST/PATCH/DELETE für Mutationen, CSRF, Policy und Validierung. 401/403/404/422/429 angemessen, kein Stacktrace öffentlich. Kompatible Redirects für alte lesende URLs; alte unsichere Mutationsrouten dürfen nicht weiter mutieren. API-Verträge dokumentieren und testen. Pagination, Allowlist für Sortierung, zentrale Visibility-Scopes für Gäste/Benutzer/Admin und NSFW, inkl. Suchindex, Empfehlungen, Detailseiten und Downloads.
- Personalisierte Daten, Spielstände, Downloads und private Listen strikt nach Eigentümer und Berechtigung. Rollen über Laratrust/Policies, nicht allein UI oder is_admin. OIDC Bindings über stabile issuer/sub; verified email nur unter dokumentierter Policy. Keine Log-Ausgabe von Tokens, Cookies, Passwort oder privatem Inhalt.

## Storage und Jobs
- Originaldateien unveränderlich behandeln; Hash/Scan/Extraktion/Preview in isolierten, ressourcenlimitierten Jobs. Niemals archivierten Code ungeprüft auf Server ausführen. Pfade aus serverseitigen IDs, keine beliebigen Clientpfade; canonical path containment, safe filenames, ZIP traversal/symlink/zip bomb limits. Keine öffentliche Bereitstellung vor Freigabe.
- Queue für langlaufende Arbeiten, Idempotenz, Retry/Backoff, Status, Fehler und Metriken. Keine Hintergrundjobs aus öffentlichem GET starten, die ohne Begrenzung Arbeit erzeugen. Separate Dev-Queue/Cache/Storage-Namespace; externe Integrationen in Tests fake.
- Datei-Verfügbarkeit, rechtliche Sperre, Integrität, Scan und Archivvollständigkeit sind verschiedene Zustände. Sperren haben Vorrang; Hashgleichheit ersetzt keine Rechteprüfung. Private Provenienz/Quellen nicht versehentlich publizieren.

## Frontend
Blade SSR als Basis, progressive Enhancement mit JS-Modulen, semantische Links und Formulare funktionieren möglichst ohne JS. Bootstrap-Komponenten und zentrale SCSS-Tokens; bestehende Übersetzungsdateien lang/de,en,es. Assets über Vite, lazy load, responsive Bilder, keine neuen inline-Skripte oder CSS-Duplikate ohne Grund. Barrierefreiheit und echte Browserprüfung nach DESIGN/QUALITY.

## Deployment
Entwicklung in dev/web; eigene Datenbank, getrennte Einstellungen, Caches/Queues und Telemetrie. .env niemals aus Produktion kopieren. Produktionsdeployment separates freigegebenes Runbook, mit Sicherung, Migration-Preview und Rückrollplan. Keine Änderungen an root/web oder root/db durch diesen Plan. Reproduzierbare Composer/NPM-Locks und CI sind P01-01. PHP 8.4 als derzeitige Runtime; keine pauschalen ignore-platform-reqs. Technologiewechsel (Meilisearch, Filament, PWA, Scanner) erst nach Spikes/ADR und bewährten Schnittstellen.
