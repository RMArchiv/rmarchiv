# P01-05 — Abnahmematrix und begrenzte Restarbeit

Stand 2026-12-02. Ursprüngliches Paket gemäß Phase 01 und ADR-0007; kein vollständiger DONE-Nachweis. Die vorhandenen Issues #395/#453/#454/#467 bleiben bis zu ihren jeweiligen Abnahmen offen. Die Matrix dient der konkreten Abschlussentscheidung statt fortlaufender Erweiterung des Sicherheitsprojekts.

| Ursprüngliches Kriterium | Beleg / Stand | Verbleibender Nachweis |
|---|---|---|
| Zentrale Game-Sichtbarkeit, expliziter NSFW-Opt-in | GameVisibility, Game::visibleTo/catalogVisible, Migration Batch 75, GameVisibilityTest; CI 46822221930, 46824973364, 46827502982 success | Abgleich verbleibender Player-/Dateipfade mit P01-04; keine pauschale Neudeutung von client_visible |
| Direct Links, Katalog, Suche, Autocomplete, historische Listen, Empfehlungen, Tags | Gemeinsame Queryregeln; Rollenregressionen, DEV-Smokes; CI 46827502982 success | Abschlussreview der konkret erreichbaren Pfade, kein pauschales globales Model-Scope für Redaktion |
| Öffentliche API / private Listen und Session | Sichtbare Game-/Datei-/Listenresultate; historische Listen sind öffentlich, kein privates Listenfeature eingeführt; private Daten Policies aus P01-02; API-Token-Cache-Header | Vollständige aktuelle Rollen-/Sichtbarkeitsmatrix mit P01-04, kein unautorisierter Live-Test |
| Öffentliche Statistiken und Cache-Trennung | PublicCatalogStatistics, frische Game-/News-Aggregate, private/no-store für authentifizierte Antworten; 199/3485 in CI 46827502982 | P01-07 misst Performance; Cache-/Player-Abhängigkeit bleibt |
| OIDC issuer/sub, verified email, nonce/state, UserInfo, linking | #505 geschlossen, Fake-Provider-Regressionen CI 46788819625; OIDC DEV deaktiviert | #453 tatsächlicher autorisierter Provider/SSO, bestehende lokale Anmeldung nicht verändern |
| Session-Fixation, CSRF, Cookie/Rate-Limit, lokale Anmeldung | Isolierter echter Chromium-HTTPS-Login/Replay/Remember-me/Logout; CI 46831900500 success, 203/3622 | #455 tatsächliche autorisierte Anmeldung über DEV-Ingress und separat freizugebende Legacy-Produktionscookie-Isolation |
| Bilder und Downloads | #466 sichere öffentliche Storage-Auslieferung, #467 Kontextmatrix unten, #454 Game-/Download-Policy | P01-04 originale Datei-/Player-Abnahme bleibt verbindlich |
| Vollständiger Abschluss | BLOCKED, CI 46833901738 vollständig success (205/3675 und sieben Medienkontexte im Browser) | P01-04, #453/#455 reale Betreiber-Nachweise und historische Medienklassifikation offen. Kein erneuter allgemeiner Sicherheitsumbau, keine künstliche Fortschrittserhöhung. |

## Medienkontexte (#467)

| Kontext | Vertrag | Evidenz |
|---|---|---|
| Historische öffentliche attachments-URLs | Bewusst bestehender öffentlicher Rastervertrag, canonical path, no-store/nosniff; keine rückwirkende Privatheitszusage | #466; keine Umklassifizierung ohne eindeutige Referenz |
| Neue PN-Bilder | Eigentümer vor Versand, danach aktuelle Thread-Teilnehmer; Fremd-/Cross-Thread-Ablehnung | MessageAttachmentTest, echter Upload und Empfängerbrowser CI 46831900500 success |
| Neue News-Bilder | Eigentümer-Draft, dann aktuelle NewsPolicy/Freigabe/Referenz, Widerruf nach Änderung/Löschung | ContentAttachmentTest + Browser CI 46831900500 success |
| Neue Meldungsbilder | Eigentümer-Draft, dann Meldender/zuständige Moderation, aktuelle Referenz | ContentAttachmentTest + Browser CI 46831900500 success |
| Neue Spielbeschreibung | Eigentümer-Draft, dann GameVisibility oder bestehende explizite Spielbearbeitung; deleted_at/physische Löschung widerrufen | ContentAttachmentTest + Editor-Browser CI 46831900500 success |
| Neue Veranstaltungsbeschreibung | Eigentümer-Draft, dann aktuelle EventPolicy und Referenz | ContentAttachmentTest + Editor-Browser CI 46831900500 success |
| Neue Kommentare | Eigentümer-Draft, danach aktueller Kommentar nicht moderiert/gelöscht und sichtbarer Parent (Game/News/Resource/Event); kein Admin-Bypass | ContentAttachmentTest und Editor-Browser CI 46833901738 success |
| Neue Listenbilder | Eigentümer-Draft, bestehende Listen nach Speichern öffentlich; Entfernen/Löschung widerruft neuen Bildpfad | ContentAttachmentTest und Editor-Browser CI 46833901738 success |
| Forum / FAQ / Ressourcenbeschreibung | Bestehende öffentliche Inhalte; keine private Forenkategorie im geprüften Controller-/Policy-Vertrag. Öffentliche Attachment-URLs kompatibel; Ressourcen-Originale über #466 | Restreview veröffentlichter Inhalte und vorhandener Moderations-/Löschsemantik, keine neue private Foren-/Listenfunktion in P01 |
| Spieler-/Savegame-/Rohdatenmedien | Vorhandene separate Storage-/Player-/Savegame-Verträge | P01-04 BLOCKED, keine Freigabe durch #467 |

Historische öffentliche Bildreferenzen in privaten Inhalten können nicht durch diese neuen Endpunkte rückwirkend geschützt werden. Keine automatische Löschung, kein Storage-Backfill und keine neue Aufbewahrungsregel ohne fachliche Entscheidung. Für die spätere Betriebsplanung getrennt erfassen: sichere Inventarisierung, Eigentümer-/Kontextzuordnung, ggf. Betreiberentscheidung über Umstellung und Draft-Retention. Keine erneute generelle Neuentwicklung aller öffentlichen Editoren als Voraussetzung für den ursprünglichen P01-05-Vertrag. Aktive konkrete Zugriffslücken bleiben zu beheben. Die begrenzte Restprüfung bestätigt den vorhandenen Player-Policy-Aufruf und die öffentliche Forum-/Listen-Semantik; echte Datei-/Player-/Provider-/Session-Abnahme und historische Medienklassifikation bleiben offen. Die unabhängige P01-07-Messung wurde gemäß ADR-0007 begonnen, ohne P01-05/P01-06 als DONE auszugeben. Siehe P01-07-BASELINE.md.
