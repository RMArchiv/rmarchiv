# Phase 07 — Community, Profile und Ressourcen

Alle Pakete starten TODO; Status ausschließlich in ../STATUS.md. Reihenfolge und Abhängigkeiten verbindlich. Jedes Paket muss zusätzlich WORKFLOW, ARCHITECTURE, DESIGN und QUALITY erfüllen. Aufwände sind relativ, keine Termine. Rollback bei Schemaänderungen: Backup, additive Migration und Featureflag; niemals Datenverlust durch blindes down.

## P07-01 — Entwicklerprofile, Aliase und Teams

- Abhängigkeiten: P06-05.
- Einstiegspunkte: DeveloperController, Developer, GamesDeveloper, developer/show, Search.
- Umsetzung: Profilbild, Beschreibung, Pseudonyme/alte Namen, Teams/Zeiträume, Websites, Chronologie, Awards und Bewertungen aus echten Relationen; bestehende IDs erhalten. Claim-Prozess mit Nachweis und Moderation, keine automatische Gleichsetzung von User/Developer; Aliase in Suche aufnehmen.
- Abnahme / Tests: Altprofile/Links funktionieren, Duplikate/Claims moderiert, keine privaten Belege sichtbar, Zeit-/Award-Angaben korrekt, Suche findet Aliase.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P07-02 — Entwickler-Netzwerk und historische Entdeckung

- Abhängigkeiten: P07-01.
- Einstiegspunkte: Developer relations, Awards/Maker/Statistics, views/developer.
- Umsetzung: Kooperationen aus gemeinsam belegten Projekten, Teambeziehungen getrennt, beschrifteter Graph mit Begrenzung und zugänglicher Listenalternative; Klick zu Profil/Projekt, Chronologie und Unsicherheit sichtbar. Kein sozialer Graph aus privaten Nutzerdaten.
- Abnahme / Tests: Graph und Liste identische Beziehungen, kein erfundener Link, große Graphen paginiert/limitiert, mobile und Tastaturbedienung.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P07-03 — Ressourcen als Asset-Bibliothek

- Abhängigkeiten: P06-05.
- Einstiegspunkte: ResourceController, resources/views/resources/, components/resource/.
- Umsetzung: Kachel-/Listenansicht, Filter Maker/Typ/Lizenz/Urheber, Favoriten/Sammlungen; Charsets animiert optional, Tilesets Zoom/Pixel-Art und heller/dunkler/karierter Hintergrund, Audio-Preview, Skripte mit escapetem Syntax-Highlight, Tools Version/Kompatibilität; sichere Previews via P05-Pipeline.
- Abnahme / Tests: Alle Typen, Fallbacks, keine Autoplay-/Script-Ausführung, Lizenz unbekannt explizit; Rechte/Sichtbarkeit, mobile, Keyboard, alte URLs; Download bleibt verfügbar wenn erlaubt.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P07-04 — Benachrichtigungen, Abos und Erwähnungen

- Abhängigkeiten: P06-05.
- Einstiegspunkte: BoardController, MessagesController, User, new notification/subscription service.
- Umsetzung: Persistente Benachrichtigungszentrale für Antworten, Nachrichten, Erwähnungen, abonnierte Themen; read/unread, Settings und Frequenz, @-Autocomplete, dedup, rate limit, keine Benachrichtigung für unzugängliche Inhalte, optionale E-Mail nur Opt-in. Bestehende PM-Zähler erhalten.
- Abnahme / Tests: Events und Nutzerpräferenzen getestet, keine Duplikate/Leaks, Mark-read, blockierte Inhalte, mobile UI, externe Zustellung Fake.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P07-05 — Forum: Lesefluss, Entwürfe und Spielbezug

- Abhängigkeiten: P07-04,P03-03.
- Einstiegspunkte: BoardController, board views, CKEditor, InlineBoxHelper.
- Umsetzung: Bestehende Zitate/Nutzerstats erhalten; ungelesene Themen/erster ungelesener Beitrag, Abos, Reaktionen, lokale/private Entwürfe mit Löschen, Spielvorschaukarten (bestehende InlineBox ausbauen), Spiel-Diskussion verknüpfen, Forumssuche, barrierefreie Moderationsaktionen.
- Abnahme / Tests: Zwei Konten, erster ungelesener korrekt, Reaktion idempotent, Entwürfe privat, gesperrte Themen nicht beschreibbar, Spielkarten und alte Quotes, mobile.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P07-06 — Obyx, Auszeichnungen und Community-Anerkennung

- Abhängigkeiten: P07-01,P07-05,P05-05.
- Einstiegspunkte: Obyx Events/Models, users/show, moderation.
- Umsetzung: Bestehendes Punktesystem erhalten, Qualitätskriterien für Archivar/Schatzsucher/Historiker und weitere Badges (moderierte Beiträge statt Spam), idempotente Vergabe, Historie, Regeln transparent, Widerruf bei Missbrauch; Profilübersicht und optional Rankings mit Datenschutz.
- Abnahme / Tests: Backfill ohne doppelte Punkte, kein Farming durch Wiederholung, echte Kriterien, Moderations-Widerruf auditierbar, alte Obyx-Werte unverändert.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P07-07 — Discord und externe Community-Integration

- Abhängigkeiten: P07-04,P07-05.
- Einstiegspunkte: Index widgets, Jobs, integrations config.
- Umsetzung: Bestehendes Discord-Widget consent-aware, optionale ausgewählte öffentliche Ereignisse über konfigurierten Webhook, Rate-Limit, Retry, Opt-in/Moderation, keine privaten Nachrichten oder Nutzerdaten; Secrets nur Env, Dev und Tests Fake. Keine externe Freigabe ohne Nutzerentscheidung.
- Abnahme / Tests: Deaktiviert keine Requests; Fake-Webhook, Fehler/Retry/Spam-Schutz, private/gesperrte Inhalte nie gesendet, Einwilligung und Fallback.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.

## P07-08 — Gate: Community und Ressourcen

- Abhängigkeiten: P07-01,P07-02,P07-03,P07-04,P07-05,P07-06,P07-07.
- Einstiegspunkte: Tests, Dev.
- Umsetzung: Profile/Claim, Ressourcen/Preview/Download, Forum/PM/Abos, Obyx und Discord-Einstellungen end-to-end mit synthetischen Konten prüfen.
- Abnahme / Tests: Keine kritischen Regressionen, UI/i18n/Privacy geprüft, alle Pakete DONE.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.
