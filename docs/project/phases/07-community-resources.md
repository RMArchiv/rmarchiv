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

- Abhängigkeiten: P06-05, P03-04, P03-05. #757 nach Abschluss der laufenden #752/#751/#465 und den genannten Paketabhängigkeiten.
- Einstiegspunkte: ResourceController, resources/views/resources/, components/resource/.
- Umsetzung: Kachel-/Listenansicht, Filter Maker/Typ/Lizenz/Urheber, Favoriten/Sammlungen; Charsets animiert optional, Tilesets Zoom/Pixel-Art und heller/dunkler/karierter Hintergrund, Audio-Preview, Skripte mit escapetem Syntax-Highlight, Tools Version/Kompatibilität; sichere Previews via P05-Pipeline.
- #757 (Marcel, 09.12.2026 01:44 CET): Ressourcen-Detailseiten auf das getrennte Bewertungs-/Kommentarsystem der Spiele übertragen. Ist: resources/show, ResourceController und kombinierte up/neut/down-Form; Soll: gemeinsame Review-/Diskussionsprojektionen, CommentController, GameReviews, CommentTarget/Policy, CheckRateableHelper, DatabaseHelper, Web-/API-Routen, Moderation, Obyx, Anhänge und Aggregate prüfen. Alt-IDs, Text/HTML, Stimmen und Moderation erhalten; Migration nur nach belegter Notwendigkeit und Backup. Keine Implementierung vor den genannten Voraussetzungen.
- Abnahme / Tests: Alle Typen, Fallbacks, keine Autoplay-/Script-Ausführung, Lizenz unbekannt explizit; Rechte/Sichtbarkeit, mobile, Keyboard, alte URLs; Download bleibt verfügbar wenn erlaubt. #757: alte kombinierte Zeilen, reine Stimmen/Kommentare, Zwei-Konten-/Rollenmatrix, Sperren, Duplikate/Rennen, Melden/Moderation, Aggregate, keine doppelte Obyx-Buchung, API/URL-Kompatibilität, de/en/es und Classic/Modern Desktop/Mobile.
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

## P07-09 — Eventplattform: Sichtbarkeit, Organisation und Teilnahme

- Abhängigkeiten: P06-05,P07-04,P01-05. Vor P07-08 umsetzen; stabile bisherige Paket-IDs beibehalten.
- Einstiegspunkte: EventController, EventPolicy, Event/EventSetting/EventUserRegistered/EventMeeting/EventPicture, ContentAttachments, CommentTarget, API v3, Navigation/Startseite, views/events/.
- Umsetzung: Bestehende Event-IDs und Daten erhalten. Event-Typen (Treffen, Community-Aktion, Contest/Game Jam), Entwurf/veröffentlicht/abgesagt/archiviert, Sichtbarkeit öffentlich, Mitglieder oder privat/eingeladen. Altbestand bleibt privat und nur nach expliziter Prüfung/Freigabe sichtbar; additive Migration und Featureflag, kein automatisches Öffentlichmachen. Event-spezifische Organisator-/Mitorganisatorrollen mit Least Privilege, Moderation/Audit, kein admin-user als Voraussetzung für öffentliche Teilnahme. Rollenmatrix und gemeinsame Visibility für Web/API, Suche, Startseite, Links, Bilder und Kommentare. Keine privaten Teilnehmerdaten öffentlich.
- Teilnahme: Anmeldung/Abmeldung, Kapazität, Fristen, optionale Warteliste und nachvollziehbare Teilnehmerstatus, eigene Anmeldungen, geschützte Teilnehmerverwaltung, transaktional/konkurrenzsicher und idempotent. Gebühren transparent; keine Online-Zahlung ohne gesonderte Freigabe und Zahlungs-/Datenschutzkonzept. Bestehende Gebührendaten unverändert.
- Oberfläche: Event-Hub, Kalender mit Listenalternative und Zeitzone, Termin-/Programmplanung (vorhandene Meetings prüfen), Ort/Online-Link mit Sichtbarkeit, Titelbild/Galerie mit sicherer Medienpipeline, eigene Eventübersicht, Organisator-Dashboard, klare Status-/Anmeldeaktionen. Optionale Erinnerungen, Änderungen/Absagen über P07-04 mit Opt-in, keine privaten Inhalte an externe Dienste. de/en/es, Classic/Modern, Tastatur/Screenreader, 320–1440px.
- Abnahme / Tests: Altbestand bleibt nichtöffentlich; Gast/Mitglied/Einladung/Organisator/fremder Organisator/Moderator/Admin/gesperrter Nutzer in Web, API, Suchindex, Medien, Benachrichtigung; Kapazitätsrennen, doppelte Anmeldung, Abmeldung/Warteliste, Frist/Zeitzone/Absage, keine Teilnehmerdaten-Leaks. Event-Hub bis Teilnahme und Verwaltung im isolierten Browser, keine echten Mails.
- Übergabe: Policy-/Schema-/API-Verträge, Migration und Flag-Rückrolle ohne Datenverlust, Tests, Screenshots, offene Entscheidungen und Handoff.

## P07-10 — Contests, Game Jams und verknüpfte Spiele

- Abhängigkeiten: P07-09,P07-06,P03-04. Vor P07-08 umsetzen.
- Architekturentscheidung: Contest ist ein spezialisierter Event-Typ, kein paralleles Veranstaltungs-/Anmeldesystem. Wiederverwendung von Sichtbarkeit, Organisatoren, Medien, Kalender, Benachrichtigungen und Teilnahme. Normale Events können ebenfalls Spiele verknüpfen (z. B. Showcase, gemeinsames Spielen), ohne Platzierungspflicht.
- Datenmodell: Many-to-many Event–Game mit stabilen bestehenden IDs, optionaler belegter Spielversion/Datei-ID (gehört zum Spiel), Rollenbezug und Quelle; keine duplizierten Spielobjekte. Wettbewerbsbezogene Kategorien, Einreichungen, Status/Fristen, Team-/Entwicklerbezug ohne automatische User-Developer-Gleichsetzung. Entwurf, Einreichung, Prüfung, Bewertung, Ergebnisfreigabe und Archiv; historische Contests nachtragbar mit Quellenbeleg und optional unbekannten Daten. Eindeutigkeit innerhalb Kategorie, Fremdschlüssel, transaktionale Schreiboperationen; fehlende oder gesperrte Spiele nicht über Verknüpfung offenlegen. Keine Löschung des Spiels beim Entfernen einer Zuordnung.
- Ergebnisse: Kategorien und Platzierungen (positiver Rang oder unplatziert, Gleichstände und geteilte Plätze explizit), optional Punkte, Kriterien, Jury-/Publikumspreis, Sonderauszeichnung und Begründung. Manuelle belegte Rangliste als Mindestumfang; optionale Jury- oder Publikumswertung nur mit dokumentierten Regeln, Stimmberechtigung, Schutz vor Mehrfachstimmen/Manipulation, Interessenkonflikten, Fristen und getrenntem Veröffentlichungsstatus. Ergebnisänderungen auditierbar und historisch nachvollziehbar. Bestehende Awards nicht duplizieren: gemeinsame Ergebnisdarstellung bzw. explizite Verknüpfung mit Award-Datensatz prüfen, keine automatische doppelte Vergabe/Obyx-Buchung.
- UI: Contest-Übersicht/Filter, Regeln, Zeitplan, Anmelde-/Einreichungsaktion, verknüpfte Spiele als vorhandene Katalogkarten, Kategorien und Ergebnisliste/Siegerpodium mit gleichwertiger zugänglicher Liste. Organisatoren können vorhandene Spiele über sichere Suche zuordnen und Platzierungen verwalten; fehlende Spiele über bestehenden moderierten Einreichungsprozess ergänzen, keine automatische Freigabe von Uploads. Gegenseitige Links von Event/Contest zu Spiel und von Spiel-Detailseite zu sichtbaren Events samt Kategorie, Jahr und veröffentlichtem Rang; Entwickler-/Award-Historie nur aus belegten Relationen. Keine fiktive Platzierung für Teilnehmer, keine Ergebnisse vor Freigabe.
- Abnahme / Tests: Normales Event mit mehreren Spielen ohne Rang, Contest mit mehreren Kategorien und Spielen, ein Spiel in mehreren Events, Gleichstand/unplatziert/fehlende Ergebnisse, private und NSFW-/gesperrte Relationen, fremder Organisator, Fristüberschreitung und doppelte Einreichung, falsche Version, Ergebnisentwurf vs. Freigabe, nachträgliche Korrektur und Rücklinks, keine Doppel-Awards. Vollständiger isolierter Browserablauf mit synthetischen Konten, mobile/desktop, de/en/es, Classic/Modern. Historische Ergebnisse bleiben bei Event-Archivierung erhalten.
- Übergabe: ERD, Zustands-/Rollenmatrix, Ergebnis-/Rangregeln, Migrations-/Flag-Rückrollplan, Testnachweise und Handoff. Keine produktive Freigabe ohne Gate.

## P07-08 — Gate: Community und Ressourcen

- Abhängigkeiten: P07-01,P07-02,P07-03,P07-04,P07-05,P07-06,P07-07,P07-09,P07-10.
- Einstiegspunkte: Tests, Dev.
- Umsetzung: Profile/Claim, Ressourcen/Preview/Download, Forum/PM/Abos, Obyx, Discord-Einstellungen, Event-Organisation, Teilnahme, Contest-Spielzuordnung, Ergebnisfreigabe und Rücklinks end-to-end mit synthetischen Konten prüfen.
- Abnahme / Tests: Keine kritischen Regressionen, UI/i18n/Privacy geprüft, alle Pakete DONE.
- Übergabe: Diff, Testergebnisse, Schema-/Config-Änderungen, Restarbeiten und Rückrollpfad im Handoff dokumentieren.
