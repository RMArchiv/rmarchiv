# Phase 01 — Stabilität, Sicherheit und Fundament

Alle Pakete starten TODO; Status ausschließlich in ../STATUS.md. Reihenfolge und Abhängigkeiten verbindlich. Jedes Paket muss zusätzlich WORKFLOW, ARCHITECTURE, DESIGN und QUALITY erfüllen. Aufwände sind relativ, keine Termine. Rollback bei Schemaänderungen: Backup, additive Migration und Featureflag; niemals Datenverlust durch blindes down.

## P01-01 — Test- und Build-Fundament

- Abhängigkeiten: —.
- Einstiegspunkte: composer.json, phpunit.xml, tests/, .github/, package.json, yarn.lock, .gitignore.
- Umsetzung: PHP-8.4-kompatible Composer-Auflösung (inkl. Symfony Dev-Pakete/Mockery), genau eine JS-Lock-Strategie per ADR, PHP-Lock versionieren nach Prüfung, CI mit reproduzierbarer Installation und separater Test-DB; alte PHPUnit-Konfiguration modernisieren; Fixtures für Rollen, Game/File/NSFW, Reports, Savegames. Baseline-Suite und Smoke-Script erstellen.
- Abnahme / Tests: Frischer Checkout baut mit dokumentiertem Befehl; Lock stimmt zu Manifesten; CI lint/test/build; Test-DB-Abgrenzung belegt; keine Produktionszugriffe; bekannte Dependency-Audit-Befunde dokumentiert.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P01-02 — Zugriffsmatrix und zentrale Policies

- Abhängigkeiten: P01-01.
- Einstiegspunkte: routes/web.php, routes/api.php (prüfen), app/Http/Controllers/, Models, Laratrust.
- Umsetzung: Alle Web/API-Schreib- und Privatdatenrouten inventarisieren (Verb, Rollen, Ownership, Validation), Policy/Request ergänzen: Spiele, Dateien, Benutzerlisten, Tags, Forum, Reports, Admin, Savegames, Uploads, Webhooks. Insbesondere UserList add_game/show, GameController visibility/store/update, GameFile restore; ID-Beziehungen kontrollieren. Bestehende berechtigte Abläufe erhalten.
- Abnahme / Tests: Matrix vollständig, Gast/fremder Nutzer erhält 401/403/404, Eigentümer/erlaubte Rolle erfolgreich; keine IDOR; fremde Liste, Spielstand, Report und Datei nicht mutierbar; gebannte Nutzer serverseitig gesperrt.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P01-03 — HTTP-Verben und CSRF

- Abhängigkeiten: P01-02.
- Einstiegspunkte: routes/web.php, Blade-Formulare, JS, Controller.
- Umsetzung: Alle GET-Schreibaktionen (Logout, delete/restore, Berechtigungen, Einstellungen, Reports, Forum, Tags, Listen, Playtime, Tests) in POST/PATCH/DELETE mit CSRF, Policy und Redirect/JSON migrieren; API-Authentifizierung getrennt behandeln. Legacy-GET darf nur erklären/redirecten, nicht schreiben; Test-/Webhook-Routen absichern.
- Abnahme / Tests: GET führt keine Mutationen aus; erlaubte Formulare funktionieren; fehlendes CSRF abgewiesen; dokumentierte Legacy-Kompatibilität; mutierende Requests mit fremden IDs negativ getestet.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P01-04 — Datei-, Upload- und Download-Sicherheit

- Abhängigkeiten: P01-02,P01-03.
- Einstiegspunkte: SubmitController, GameFileController, FineUploaderController, ScreenshotController, Player*Controller, Storage-Konfiguration.
- Umsetzung: Attachment-Upload nur berechtigt, Größe/MIME/Inhalt/Dateinamen/Rate-Limit; geschützte oder gesperrte Dateien niemals über alternative Routen verfügbar. Backup-Download nur autorisierte Service-Identität, serverseitige IDs, keine freien Pfade; signierte kurzlebige URLs optional. ZIP/Pfadgrenzen und sichere Auslieferung für Player; Audit ohne Geheimnisse.
- Abnahme / Tests: Tests für unerlaubte/zu große/falsche Dateien, Traversal, Symlinks, fremde/gelöschte/gesperrte IDs und Ablauf; legitimer Upload und Download funktionieren; kein Rohpfad oder Stacktrace; nicht auf echten Dateien destruktiv testen.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P01-05 — Sichtbarkeit, NSFW, OIDC und Session

- Abhängigkeiten: P01-02,P01-04.
- Einstiegspunkte: Game/Developer/Resource Models, GameController, Search/Autocomplete/Index/Player, Auth/OidcController, config/oidc.php.
- Umsetzung: Zentraler Sichtbarkeitsscope und klarer NSFW-Opt-in (Default sicher, nicht nur Login); Sperren konsistent in Direct Link, Suche, Cache, Empfehlungen, API, Bilder und Downloads. OIDC issuer/sub, verified email, nonce/state, UserInfo subject, account linking, Session und Cookie-/Rate-Limit prüfen; keine erzwungene Kontenmigration.
- Abnahme / Tests: Rollen- und Sichtbarkeitsmatrix über alle Kanäle; OIDC mit Fake Provider inkl. falscher Tokens, Link-Konflikte und Session-Fixation; lokale Logins weiterhin nutzbar; kein privater Cache-Leak.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P01-06 — Fehlerseiten, HTTPS und SEO/Dev-Isolation

- Abhängigkeiten: P01-02.
- Einstiegspunkte: layouts/app.blade.php, GameController, TrustProxies, AppServiceProvider, Meta, Sitemap, Analytics.
- Umsetzung: Nicht existierende/deleted Objekte mit 404; validierte Sortier-/Filterwerte und Null-Beziehungen; korrekte HTTPS-URLs hinter bekannten Proxies, keine globale Wildcard ohne dokumentierte Netzgrenze; pro Seite HTTPS-Canonical, ein title, richtige lang/locale, OG/Twitter-Basics; Dev noindex (Header/Meta, Robots), separate/deaktivierte Matomo und Drittinhalte consent-aware.
- Abnahme / Tests: Live-Test ungültige ID 404, kein Stacktrace; Links/Canonical stimmen je Umgebung; Dev nicht indexierbar und keine Produktionstelemetrie; legitime Proxy-Header funktionieren, nicht vertrauenswürdige werden ignoriert.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P01-07 — Performance- und Datenzugriffs-Baseline

- Abhängigkeiten: P01-01,P01-05,P01-06.
- Einstiegspunkte: IndexController, StatisticsController, TaggingController, GameController, ViewComposers, Blade.
- Umsetzung: Wiederholte p50/p95/SQL/HTML/Bild-/Browser-Messung, N+1 in Profilen und Listen identifizieren; eager loading, DB-Aggregate und selektive Spalten; Queries aus Blade entfernen, Cache-Key/Invalidierung/Privatheit definieren; Pagination und Indizes per EXPLAIN. Stats und Tags besonders prüfen.
- Abnahme / Tests: Vorher/Nachher-Matrix, stabile Ergebnisse und keine private Datenvermischung; keine Regression >10% ohne Begründung; Querybudgets für Folgephasen; keine ungeprüften Index-Migrationen.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P01-08 — Gate: stabile Grundlage

- Abhängigkeiten: P01-01,P01-02,P01-03,P01-04,P01-05,P01-06,P01-07.
- Einstiegspunkte: tests/, docs/, Dev.
- Umsetzung: Vollständige Security-/Smoke-/Build-Tests, Review der Berechtigungsmatrix, offene Audit-Befunde, Backup-/Rollback-Probe und Baseline aktualisieren. Kritische Befunde schließen; nicht-kritische mit eigener ID verfolgen.
- Abnahme / Tests: Keine offenen kritischen Befunde; CI grün; isolierte Test-DB; Dev verfügbar; Evidenz und Handoff; erst dann P02.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.
