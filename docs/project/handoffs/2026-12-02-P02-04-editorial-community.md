# Übergabe P02-04 — Ressourcen, Forum und Listen (#518)

Datum 2026-12-02. Ausgang HEAD 514454a5, dev/origin/dev synchron. CI 46901459599 vollständig success, #517 bereits geschlossen. Vor Arbeitsbeginn uncommitteten Zwischenstand zu #518 gefunden (13 geänderte Dateien, ein Browser-Skript, letzte Änderung 14:32 UTC; Prüfung 15:12 UTC). Seit rund 40 Minuten keine Änderungen, kein zugehöriger aktiver Browsercontainer. Bestehende Änderungen geprüft und weitergeführt statt überschrieben. #518 war bereits angelegt. P02-04 IN_PROGRESS nach ADR-0007.

## Umsetzung
- Ressourcendetail mit gemeinsamem Seitenkopf, Kategorienavigation und responsivem Inhalt-/Metadatenraster, vorhandene sichere URL-Prüfung/Downloads erhalten.
- Forumkategorie, Thread und Beitragsbearbeitung mit gemeinsamen Seitenköpfen, responsiven Beitragskarten, Autorbereich, umbrechenden Aktionen. Antwortlink und Editor nach bestehender Reply-Policy, geschlossene Threads ohne Antwortformular, Abstimmungen über vorhandenen nativen POST-Submit statt Javascript-Link. Formularfehler und bisherige Markdown-Editoren erhalten. Beim ersten DEV-Test 500 durch inline @php vor Komponente (Blade kompiliert nachfolgende Direktiven falsch). Durch expliziten @php/@endphp-Block korrigiert, erneuter Test grün.
- Profilkopf und Avatar-/Metadatenraster, Listenübersicht mit beschrifteter Scrollregion, Leerzustände, Create-Aktion nur für eigenes Konto und bestehende Policy. Listenansicht nutzt gemeinsame Katalogzeilen mit optionaler eigentümergebundener POST-Entfernungsaktion. Listenerstellung mit gemeinsamen Field/FormErrors und Werteerhalt. Keine Änderungen an Controller, Routen, Datenmodell oder serverseitigen Berechtigungen.
- Neue Übersetzungsschlüssel de/en/es aus Zwischenstand übernommen. Keine neue Dependency oder Produktionsänderung.

## Prüfungen
- Vite-Build erfolgreich, gezieltes view:clear. scripts/browser-community-editorial.cjs nach Fehlerkorrektur zweimal vollständig erfolgreich (finale Prüfung nach letzter Templateänderung): /resources/gfx/chipset/3, /board/cat/1, /board/thread/115, /users/39, /lists/39; 320/390/768/1024/1440 Classic und Modern = 50 Ansichten pro Lauf, HTTP 200, genau ein H1, gemeinsame Seitenkopfkomponente, kein horizontaler Dokumentüberlauf, kein Gast-Antwortlink. Drittanfragen blockiert, keine realen Downloads oder Kontomutationen; temporären Browsercontainer entfernt.
- AccessPolicyTest erweitert: Besitzer sieht Remove-POST, Fremdkonto nicht; Listenerstellung bei Validierungsfehler erhält Titel und meldet Fehler, keine DB-Zeile. ForumAccessPolicyTest erweitert: Gast/Reply-Berechtigter/geschlossener Thread mit/ohne Antworteditor. PHP-Lint beider Tests und git diff --check erfolgreich. Isolierte CI noch ausstehend, keine erfolgreiche authentifizierte Abnahme behauptet.
- Keine vollständige native Zoom-/Screenreader-/Live-Account-Abnahme. Nicht alle Ressourcen-/Community-Formulare individuell migriert. #518 bis grüner CI offen, Parent #402 IN_PROGRESS. Vorhandene Gates und übrige Pakete unverändert.

## Fortsetzung / Rückrolle
CI prüfen, Fehler beheben, #518 nach Nachweis schließen. Weitere Formular-/Communityansichten (Newsdetail/-bearbeitung, Nachrichten, Einstellungen, Ressourcenformulare) im freigegebenen Design und P02-03-Restumfang fortsetzen. Gezielter Revert des Teilcommits, npm run build, view:clear; keine DB-Rückmigration.
