# Übergabe P01-05 — private Medien in persönlichen Nachrichten (#467)

Datum 2026-12-02. Ausgangsrevision f3b08fbd, dev sauber. Vorherige CI 46791460373: ein PHPUnit-Fehler, Backup-Ablehnung 500 statt 403. Korrektur 5b07951a: explizite 403-JSON-Antwort bei unverändert ablehnender Gate-Policy und zusätzlicher Cache-Assertion. CI 46822221930 vollständig success (194 PHPUnit-Tests/3312 Assertions, echte isolierte HTTPS-Browser-Regression inkl. NSFW-Opt-in/Abwahl, rar-worker success). #454 bleibt offen für restliche Ausgabepfade.

## Medienkontext und Vertrag

| Kontext | Lesen / Veröffentlichung | Stand |
|---|---|---|
| Historische /storage/attachments/ URLs | Bewusst öffentlicher Rasterbild-Vertrag mit kanonischem Pfad, no-store/nosniff | Kompatibel erhalten; historische PNs/Entwürfe können öffentliche Links enthalten, keine rückwirkende Privatheitszusage |
| Neue PN-Bilder vor Versand | Nur aktiver Upload-Eigentümer, höchstens 24 Stunden abrufbar/bindbar | Neue private Route und Registry |
| Neue PN-Bilder nach Versand | Nachricht und Thread vorhanden/nicht soft-deleted, aktuelle Teilnehmer gemäß MessengerThreadPolicy, nicht gebannt; keine Admin-Ausnahme | Neue private Route und Bindung |
| PN-Fremdreferenz / Weitergabe an anderen Thread | Keine Bindung eines fremden Drafts oder bereits anderswo gebundenen Bildes; Transaktionsrollback | Neue Tests |
| Spielscreenshots / Spielarchive / Hash-Medien | Zentrale Spielsichtbarkeit, NSFW-Opt-in, Datei-/Storage-Regeln; Backup separate Service-Identität | #454 teilweise implementiert und CI-grün |
| Ressourcen | Exakte veröffentlichte Ressourcenrelation und kontrollierter Raster-/Download-Vertrag | #466 abgeschlossen |
| Entwürfe von News, Meldungen, Events, nicht öffentlich sichtbare Spielbeschreibungen, sonstige historische Markdown-Kontexte | Bestehende öffentliche Attachment-URLs besitzen keine zuverlässige Besitz-/Kontextinformation. Kontextgebundene Uploads und Migration/Freigabe noch offen | #467 bleibt offen |
| Player-/Savegame-/Rohdatenpfade | Bestehende Policies und P01-04-Abnahmevertrag; keine neue Freigabe | #467/#452/P01-04 offen |

Keine Inhalte privater Bestandsnachrichten oder Datei-URLs ausgelesen, kein automatisches Umklassifizieren/Umziehen/Löschen alter Bilder. Ein absichtlich eingefügter öffentlicher/externer Bildlink bleibt öffentlich; die neue PN-Upload-Funktion verspricht keine Privatheit für solche Links.

## Implementierung

- Additive Migration 2026_12_02_070100_create_message_attachments_table: filename als PK, user_id bigint unsigned entsprechend bestehender users-Migration, message_id int unsigned nullable entsprechend Messenger-Schema, Draft-Index und FK mit restrict-on-delete. Keine Änderung alter Nachrichten. Soft-deleted Nachricht/Thread/Teilnehmer widerrufen Zugriff. Hard-Delete/Account-Löschung und Frist zur physischen Entfernung der Medien bedürfen gesonderter Aufbewahrungs-/Löschentscheidung, keine automatische Löschung. Down absichtlich nicht destruktiv.
- Disk message_attachments in storage/app/private/message-media (nicht local, da local historisch storage/app/public ist), private Sichtbarkeit und throw. UUID-Dateiname, vorhandene Raster-/MIME-/Dekodier-/2MiB-/Pixelgrenzen, unveränderte Upload-Rate-Limits. Owner-Lock und max. 32 aktive Drafts pro Owner, 24h Draft-Abruf/Bindung. Speicherung mit DB-Registry; Kompensation nur für selbst erfolgreich geschriebene und nachweislich nicht registrierte Dateien, unbekannte Outcomes erhalten. Abgelaufene Drafts nicht abrufbar, keine automatische Cleanup-Aktion.
- POST /attachment/message auth + CSRF + throttle; GET/HEAD /storage/message-attachments/{filename} prüft Registry und Kontext vor Storage-Zugriff. Archivpfadresolver um interne optionale Diskwahl ergänzt, keine Clientpfad- oder Disk-Auswahl. Raster-Ausgabe über vorhandene Sicherheitsheader (private/no-store, nosniff, sandbox). Unberechtigte Leser erhalten leere 404 mit diesen Headern. Kein globaler Storage-Symlink.
- Beide PN-Editoren nutzen privaten Upload über vorhandene CKEditor-Konfiguration, keine Asset-Codeänderung. Erklärung de/en/es über Eigentümer, Teilnehmer einschließlich später hinzugefügter Personen, 24h und historische öffentliche Links. Beim Senden/Antworten werden referenzierte lokale Medienkennungen in derselben Nachrichten-Transaktion zugeordnet, sortierte Row-Locks, kein Fremd-Draft oder Cross-Thread-Rebinding. Verweis auf bereits gebundenes Bild im gleichen Thread erlaubt, wenn ursprüngliche Nachricht existiert. Rohdaten des Bildes bleiben unverändert. Zugriff folgt bestehender Thread-Teilnehmerlogik, kein nachträgliches Freigeben in fremder Unterhaltung.

## Nachweise / Betrieb

- DB-Host und isoliertes DEV-Netz erneut geprüft, DEV-Schema bestätigt users.id bigint unsigned und messenger_messages.id int unsigned. migrate --pretend ausschließlich neue Tabelle, Index, zwei FK. Migration gezielt ausgeführt, Schema und FK bestätigt, config/route/view-Caches gezielt geleert. DEV bindet /var/www persistent, private Disk-Konfiguration geprüft. public/storage existiert weiterhin nicht.
- PHP-Lint der neuen und geänderten PHP-Dateien sowie git diff --check grün. Live HTTP: /, /games, /login 200, /messages/create Gast 302, synthetische fehlende private UUID 404 mit private/no-store, alte fehlende öffentliche URL und alternative Storage-URL 404. Kein echtes Konto und kein echter Upload auf DEV. Keine Produktion.
- Zwei neue MessageAttachmentTest-Featuretests (positive/negative Rollen und Teilnehmer, Draft, Fremd-Draft, Cross-Thread, Entfernung Teilnehmer/Originalnachricht, alte öffentliche Route getrennt, invalid file, Ablauf, Quota), bestehende TestCase fake Disk, RouteInventory-Matrix erweitert. Isolierter HTTPS-Browsertest ergänzt: echter CKEditor Upload via uploadImage, synthetische PNG aus Canvas, Nachricht absenden und zweites Konto im getrennten Chromium-Kontext, Gast/Empfänger-HTTP-Checks. Sämtliche HTTP-Aufrufe innerhalb des isolierten Chromium-Origins, externe Requests abgefangen. CI noch ausstehend. Lokale node-Syntaxprüfung vom MCP abgelehnt, nicht umgangen; echte JS-Prüfung in CI. Keine lokale destruktive Testausführung auf DEV.

## Rest / Fortsetzung

CI prüfen, etwaige Regressionen korrigieren. #467 und #454 nicht schließen, bis übrige Kontext-/Ausgabepfade und nötige Tests abgenommen sind. Separate sichere Lebenszyklus-/Cleanup-Strategie für abgelaufene Drafts und alte öffentliche Anhänge erforderlich, keine rückwirkende Klassifikation aus unsicheren Referenzen. Autorisierte DEV-Browserabnahme und externer OIDC-Provider fehlen, P01-04-/P01-06-Blocker unverändert. Bei Code-Rollback neuen Upload nicht weiter verwenden, private Disk/Tabelle/Originale erhalten; bereits versendete private Bilder können ohne neue Route nicht angezeigt werden. Kein blindes migrate:rollback und keine öffentliche Freigabe als Rollback. Keine Produktionsfreigabe.

## CI-Folgeprüfung

CI 46823612770: PHPUnit 196 Tests/3365 Assertions vollständig grün, RAR-Worker grün. Browser bis Upload, Draft-Abruf und Gast-404 erfolgreich, danach Playwright strict-mode violation beim Absende-Selektor (Autocomplete-Suchbutton und eigentlicher Senden-Button). Präzisiert auf form[action$=/messages] button.btn-primary[type=submit]; keine Anwendungsänderung und kein Überspringen der restlichen Tests. Neue CI mit #454-Teilkorrektur ausstehend. Empfänger-Browserabnahme noch nicht belegt.

## CI-Abnahme

CI 46824973364 für c3f97443 vollständig success, PHPUnit 197 Tests/3441 Assertions, RAR-Worker und isolierte HTTPS-Browser-Regression einschließlich CKEditor-Upload, Gast-Ablehnung und Empfängerzugriff erfolgreich. #454/#467 bleiben für die jeweils verbleibenden ursprünglichen Kontexte und Live-Abnahmen offen.
