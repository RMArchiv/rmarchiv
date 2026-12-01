# Projektstatus — operative Wahrheit

Stand: 2026-12-01. P01-01 und P01-02 abgeschlossen. Baseline: dev 051efcf9. 49 Pakete TODO, 1 IN_PROGRESS, 2 DONE. Nächster Schritt: **P01-03 fortsetzen: verbleibende GET-Mutationen, Legacy- und Browserabnahme**, siehe [Phase 01](phases/01-stability-security.md). Keine Produktionsfreigabe. Vor Umsetzung erneut git status, aktuellen Branch und Isolation der Test-DB prüfen.

## Fortschritt
DONE 2/52; IN_PROGRESS 1; BLOCKED 0; TODO 49; SKIPPED 0. Zähler bei jeder Statusänderung aktualisieren. Statuswerte: TODO, IN_PROGRESS, BLOCKED, DONE, SKIPPED (nur explizit freigegeben). DONE nur gemäß QUALITY und Paketabnahme. Nach jedem Schritt Handoff verlinken; keine Teilerledigung als DONE.

| ID | Status | Evidenz / Commit / Handoff |
|---|---|---|
| P01-01 | DONE | [CI #46536042319](https://github.com/RMArchiv/rmarchiv/actions/runs/46536042319), [Abnahme](handoffs/2026-12-01-P01-01-ci-acceptance.md) |
| P01-02 | DONE | [Abnahme](handoffs/2026-12-01-P01-02-final-acceptance.md), [CI #46593533804](https://github.com/RMArchiv/rmarchiv/actions/runs/46593533804), [Zugriffsmatrix](ACCESS-MATRIX.md), [Shoutbox-Cache](handoffs/2026-12-01-P01-02-shoutbox-cache.md), [Community-Regressionen](handoffs/2026-12-01-P01-02-community-regressions.md), [Browser- und Rollenabnahme](handoffs/2026-12-01-P01-02-browser-acceptance.md), [Ausgabe und API-Cache](handoffs/2026-12-01-P01-02-content-boundaries.md), [Registrierung und Profile](handoffs/2026-12-01-P01-02-registration-profile.md), [Download und Staging](handoffs/2026-12-01-P01-02-archive-boundaries.md) |
| P01-03 | IN_PROGRESS | [Teil 1: Konto, Listen und CSRF](handoffs/2026-12-01-P01-03-account-list-csrf.md) |
| P01-04 | TODO | — |
| P01-05 | TODO | — |
| P01-06 | TODO | — |
| P01-07 | TODO | — |
| P01-08 | TODO | — |
| P02-01 | TODO | — |
| P02-02 | TODO | — |
| P02-03 | TODO | — |
| P02-04 | TODO | — |
| P02-05 | TODO | — |
| P03-01 | TODO | — |
| P03-02 | TODO | — |
| P03-03 | TODO | — |
| P03-04 | TODO | — |
| P03-05 | TODO | — |
| P03-06 | TODO | — |
| P04-01 | TODO | — |
| P04-02 | TODO | — |
| P04-03 | TODO | — |
| P04-04 | TODO | — |
| P04-05 | TODO | — |
| P04-06 | TODO | — |
| P05-01 | TODO | — |
| P05-02 | TODO | — |
| P05-03 | TODO | — |
| P05-04 | TODO | — |
| P05-05 | TODO | — |
| P05-06 | TODO | — |
| P05-07 | TODO | — |
| P06-01 | TODO | — |
| P06-02 | TODO | — |
| P06-03 | TODO | — |
| P06-04 | TODO | — |
| P06-05 | TODO | — |
| P07-01 | TODO | — |
| P07-02 | TODO | — |
| P07-03 | TODO | — |
| P07-04 | TODO | — |
| P07-05 | TODO | — |
| P07-06 | TODO | — |
| P07-07 | TODO | — |
| P07-08 | TODO | — |
| P08-01 | TODO | — |
| P08-02 | TODO | — |
| P08-03 | TODO | — |
| P08-04 | TODO | — |
| P08-05 | TODO | — |
| P08-06 | TODO | — |
| P08-07 | TODO | — |

## Aktuelle Blocker / offene Entscheidungen
- P01-03: Logout, Widget-Einstellungen und drei Listenaktionen auf POST + CSRF umgestellt; Attachment/Player-Wildcard aus CSRF-Ausnahmen entfernt. 93 Tests/893 Assertions grün, echte CSRF-Prüfung in HttpMutationTest, Dev GET /logout 405, POST ohne Token 419. Noch offen: übrige Admin-/Archiv-/Report-/Forum-/Tag-/Savegame-/Playtime-/Test-Mutationen, vollständiger Route-Abgleich, tatsächliche Browserabnahme aller neuen Formulare, Remote-CI. Browser-Script angepasst, noch nicht erneut als E2E ausgeführt.
- P01-01: GitHub CI für ecb56da8 vollständig grün; Paket-Abnahmekriterien erfüllt. Externe Legacy-Client- und Browser-E2E-Prüfungen nicht ausgeführt; als funktionsbezogene Prüfpunkte in P01-04 bzw. P01-08 festgehalten. Kein Produktionsrelease.
- P01-02: 314 Runtime-Routen (244 Web, 70 Dingo). Private Upload-Staging-Bindung an Benutzer/Ziel/Endung und einmaliger Verbrauch; DownloadPolicy für Archiv/Player, Backup-Token und Hash-Relation; v3 eigene Downloadhistorie no-store. Registrierung mit erlaubter Standardrolle und Transaktion, Legacy-Auth repariert, OIDC-Identitätsbindung gehärtet, öffentliche Profil-Kommentare gefiltert, Tagcloud escaped; 79 weitere Routen klassifiziert. 90 Tests/834 Assertions erfolgreich; Shoutbox-Cache nach erfolgreichem Speichern gezielt invalidiert, Startseitenanzeige für Verfasser und anderen Benutzer sofort beim nächsten Seitenaufruf geprüft; Nutzer-Findings vorgezogen: CKEditor LTS 47.7.6 wies GPL-Schlüssel zurück, reguläre 49.1.0 mit erfolgreicher Chromium-Eingabe und Formularübermittlung installiert; nativer Textarea-Fallback; HTTPS-URL-Erzeugung bei HTTPS-APP_URL auch local; korrekter games.edit-Routenparameter und feste Settings-Redirects; synthetischer Admin: Shoutbox/Forum/News-Kommentar/PN erfolgreich getestet. Keine Benutzerrechte geändert; Nutzer meldet übrige Community-Fixes funktionieren. Shoutbox-Cache-Fix automatisiert erfolgreich; keine ausdrückliche Nutzerbestätigung dieses letzten Fixes. echte Chromium-Logins aller sechs synthetischen Konten sowie Gast-/Rollen-/Backup-HTTP-Prüfung im isolierten Netz bestanden, Dev-Gastbrowser fünf Breiten ohne Overflow; 314/314 Runtime-Routen abgeglichen; private Meldungsziele und Moderationskontext abgesichert. Historische HTML-Ausgabe an geprüften Web-/API-Grenzen aus Markdown neu gerendert, Legacy-Farbmarkup begrenzt, Inline-Spielvorschau abgesichert, private API-Antworten no-store ohne ETag/304. Keine DB-Migration. Live-Gast-Smoke erfolgreich. Vorgänger-CI [#46590131918](https://github.com/RMArchiv/rmarchiv/actions/runs/46590131918) grün. Rollen-/Browserabnahme isoliert erfolgreich; echte Dev-Gastbrowserprüfung erfolgreich. Kein Testkonto auf öffentlich erreichbarer Dev-DB angelegt. Externer Backup-Client/Secret nicht verfügbar, realer HTTP-Dienstvertrag isoliert bestanden; externe Konfiguration und Client-Kompatibilität gehören gemäß Phasenplan P01-04. Reale OIDC-Provider-Abnahme P01-05. Paketbezogene Abnahme abgeschlossen, CI #46593533804 grün; verbleibende Live-Integrationsprüfung transparent in P01-04/P01-08. GET/CSRF P01-03, Dateiinhalte/Download/ZIP-Pfade und DB/Storage-Atomarität P01-04, Sichtbarkeit/NSFW P01-05. Externen Telegram-Webhook erst nach Secret-Konfiguration prüfen; möglichen historischen Zugangswert auf Gültigkeit prüfen und ggf. rotieren. News/Comments-Schemaabweichungen separat offen.
- MCP-Shell: safe.directory, Git-Autor-/Committer-Identität und gh-Authentifizierung am 01.12.2026 erneut erfolgreich geprüft; Remote dev vor diesem Arbeitsschritt auf 1de9f109. Git-Abschluss und CI-Evidenz siehe letzte Übergabe.
- Browser-Testverfahren eingerichtet (Chromium/Playwright 1.56.1, temporärer Container); isolierte authentifizierte Rollenabnahme bestanden. Echte Dev-Gastbrowserprüfung bestanden; öffentlich erreichbare Dev-Konten bewusst nicht angelegt. Live-Integrationsprüfung vor Phasengate P01-08 mit autorisierten Testkonten.
- GitHub-Authentifizierung und Push durch Nutzer eingerichtet. Regulärer Push nach origin dev nach geprüftem Commit freigegeben; keine Produktion.

## Letzte Übergabe
[P01-03 Konto, Listen und CSRF](handoffs/2026-12-01-P01-03-account-list-csrf.md)

[P01-02 Abschlussabnahme](handoffs/2026-12-01-P01-02-final-acceptance.md)

[Shoutbox-Cache](handoffs/2026-12-01-P01-02-shoutbox-cache.md)

[Community-Regressionen und Editor](handoffs/2026-12-01-P01-02-community-regressions.md)

[Browser- und Rollenabnahme](handoffs/2026-12-01-P01-02-browser-acceptance.md)

[Ausgabegrenzen und privater API-Cache](handoffs/2026-12-01-P01-02-content-boundaries.md)

[Registrierung, Legacy-Auth und öffentliche Profile](handoffs/2026-12-01-P01-02-registration-profile.md)

[Download und Staging](handoffs/2026-12-01-P01-02-archive-boundaries.md)

[Awards, FAQ, Logos, Uploads und Player](handoffs/2026-12-01-P01-02-remaining-content.md)

[Events, Webhooks und API](handoffs/2026-12-01-P01-02-integrations.md)

[Administration, Einstellungen und Nachrichten](handoffs/2026-12-01-P01-02-accounts-messages.md)

[News, Entwickler, Ressourcen und Kommentare](handoffs/2026-12-01-P01-02-editorial-content.md)

[Forum, Tags und Credits](handoffs/2026-12-01-P01-02-forum-tags.md)

[Meldungen, Spielstände und Kontosperren](handoffs/2026-12-01-P01-02-private-content.md)

[Erste zentrale Policies](handoffs/2026-12-01-P01-02-core-policies.md)

[CI-Abnahme P01-01](handoffs/2026-12-01-P01-01-ci-acceptance.md)

[Legacy-Upload und Regressionen](handoffs/2026-12-01-P01-01-legacy-upload.md)

[Laravel 12 live auf Dev](handoffs/2026-11-30-P01-01-laravel12-live.md)

[Framework-Vorbereitung](handoffs/2026-11-30-P01-01-framework-preparation.md)

[P01-01 Teilimplementierung](handoffs/2026-11-30-P01-01-build-tests.md)

[Planungsübergabe 2026-11-30](handoffs/2026-11-30-planning.md)
