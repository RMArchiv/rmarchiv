# Projektstatus — operative Wahrheit

Stand: 2026-12-01. P01-01 abgeschlossen, P01-02 in Bearbeitung. Baseline: dev 051efcf9. 50 Pakete TODO, 1 IN_PROGRESS, 1 DONE. Nächster Schritt: **P01-02 fortsetzen: verbleibende Privat-/Schreibrouten, insbesondere Download-Service und Staging-Ownership, abschließende Zugriffsmatrix und Abnahme**, siehe [Phase 01](phases/01-stability-security.md). Keine Produktionsfreigabe. Vor Umsetzung erneut git status, aktuellen Branch und Isolation der Test-DB prüfen.

## Fortschritt
DONE 1/52; IN_PROGRESS 1; BLOCKED 0; TODO 50; SKIPPED 0. Zähler bei jeder Statusänderung aktualisieren. Statuswerte: TODO, IN_PROGRESS, BLOCKED, DONE, SKIPPED (nur explizit freigegeben). DONE nur gemäß QUALITY und Paketabnahme. Nach jedem Schritt Handoff verlinken; keine Teilerledigung als DONE.

| ID | Status | Evidenz / Commit / Handoff |
|---|---|---|
| P01-01 | DONE | [CI #46536042319](https://github.com/RMArchiv/rmarchiv/actions/runs/46536042319), [Abnahme](handoffs/2026-12-01-P01-01-ci-acceptance.md) |
| P01-02 | IN_PROGRESS | [Zugriffsmatrix](ACCESS-MATRIX.md), [Awards, FAQ, Logos, Uploads und Player](handoffs/2026-12-01-P01-02-remaining-content.md) |
| P01-03 | TODO | — |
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
- P01-01: GitHub CI für ecb56da8 vollständig grün; Paket-Abnahmekriterien erfüllt. Externe Legacy-Client- und Browser-E2E-Prüfungen nicht ausgeführt; als funktionsbezogene Prüfpunkte in P01-04 bzw. P01-08 festgehalten. Kein Produktionsrelease.
- P01-02: 314 aktive Runtime-Routen (244 Web, 70 Dingo). Awards-/FAQ-/Shoutbox-Validierung, Logo-Stimmen und SoftDeletes, Upload-Authentifizierung und Parent-IDs, Player-Policy gegen gesperrte Gamefiles und falsche Index-IDs. 65 Tests/512 Assertions erfolgreich. Shoutbox-Kapazitätsmigration auf Dev registriert (Spalten bereits 1024, keine DDL/Datenänderung). Staging-Ownership und Download-Service-Grenze, übrige Privat-/Schreibrouten, abschließende Matrix und Abnahme offen. GET-Mutationen P01-03, Dateiinhalte/Download/ZIP-Pfade P01-04, Sichtbarkeit/NSFW P01-05. Externen Telegram-Webhook erst nach Secret-Konfiguration prüfen; möglichen historischen Zugangswert auf Gültigkeit prüfen und ggf. rotieren. News/Comments-Schemaabweichungen separat offen.
- Authentifizierte Browserprüfung bisher nicht erfolgt; Testkonten, isolierte Testdaten und Browserzugriff im ersten passenden Paket einrichten.
- GitHub-Authentifizierung und Push durch Nutzer eingerichtet. Regulärer Push nach origin dev nach geprüftem Commit freigegeben; keine Produktion.

## Letzte Übergabe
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
