# RMArchiv Designsystem — verbindliche Zielrichtung

## Identität und Tokens
Bestehende Classic-Farben erhalten: Hintergrund #00001a, Text #ffffe0, Link/Akzent #ffbf00, Hover #ffdf00, Surface #112942, Base #17395c, höhere Surface #1a4169/#215285, Primary #2a6bab. Bestehende Community-Logos bewahren; kompakter Header statt Austausch des Markenzeichens. Semantische Erfolg/Warnung/Fehler-Farben nur für Zustände, mit Text/Icon zusätzlich. Contrast prüfen, nicht allein Farbe verwenden. Nutzerfreigabe 02.12.2026: redaktionelles modernes Erscheinungsbild ist der verbindliche Standard für alle weiteren Seiten; Modern als Default, Classic als explizite Auswahl verfügbar, dieselben Komponenten/Tokens, keine kopierten Views.
- Source of truth: resources/assets/sass/_variables.scss, _main.scss und gezielt neue Token-/Komponentenpartial-Dateien. CSS custom properties für Themes. Typografie: gut lesbare system font stack; body Ziel 16px, dichte Metadaten 13–14px, Überschriften 20–32px, relative Einheiten. 4px spacing scale (4/8/12/16/24/32), abgerundete Panels (0.8–1rem) und Bedienelemente (0.55rem), kompakte Metadaten; Classic-Farbpalette bleibt als Alternative verfügbar. Einheitlicher sichtbarer Fokus, keine textlosen Icons ohne accessible name.
- Primary-Aktion pro Bereich (Spielen/Download, Suchen, Speichern), sekundäre Aktionen klar getrennt, destruktive Aktionen mit Bestätigung und Berechtigung. Keine Überladung durch Badges. Icons über vorhandenes FontAwesome, alte GIF-Icons schrittweise migrieren; Maker/Retro-Symbolik bewusst erhalten.
- Karten: Titel, Bild mit stabiler aspect ratio, Metadaten, Aktionen; Pixel-Art nicht unscharf skalieren, Originalgröße/Zoom optional. Fallback für fehlende Bilder. Keine fiktiven Spiele/Statistiken im Produkt; Demo nur Testfixtures.

## Informationsarchitektur
Navigation primär: Entdecken (Spiele, Maker, Entwickler, Awards, Tags), Ressourcen, Community (News, Forum, FAQ), persönlicher Bereich (Bibliothek, Nachrichten, Spielstände, Einstellungen), Beitrag leisten (Einreichung, Archivlücken); Admin separat und permission-gated. Alte URLs bleiben erreichbar. Globale Suche sichtbar, Strg+K und Cmd+K, Fokus zurückgeben, ESC schließt. Mobil: kompakter Header, Offcanvas-Menü, Filter-Drawer, Hauptaktionen prominent; keine horizontale Scrollpflicht auf 320px.
- Startseite: klare Einleitung, Suche, Featured Game, Neu im Archiv, letzte Releases, Klassiker/Geheimtipps, spielbar, historischer Rückblick, Community; nur für weiterhin angebotene Bereiche personalisierte Einstellungen erhalten, Shoutbox/Discord nachrangig, Drittinhalte consent-aware und lazy.
- Katalog: Grid/List toggle, aktive Filter-Chips, klare Anzahl/Sortierung/Empty State, URL-gebundene Filter, Pagination. Mobile Karten einspaltig oder sinnvoll zweispaltig; keine riesigen Dropdowns.
- Detail: Titel + Maker/Sprache/Jahr, Screenshot-Galerie, Spiel-/Download-/Merken-Aktion, Übersicht, Versionen, Reviews/Kommentare, Archivhistorie, ähnliche Spiele. Nicht spielbare/gesperrte/fehlende Inhalte klar erklären.
- Bibliothek: Status-Kacheln, Weiterspielen, Sammlungen, Zeit, Notizen; private Daten nur für Eigentümer.
- Archive/Admin: Status-Checkliste mit Kriterien, keine irreführenden Prozentwerte; Tabellen mit Filtern, Auswahl, Vorschau von Bulk-Aktionen, Audit und Rückgängig-Möglichkeit sofern fachlich möglich.
- Forum/Profile/Ressourcen: konsistente Karten, Nachrichten, Avatar-Fallback, responsive Content- und Editor-Ansicht. Asset-Previews nur sicher gerendert.

## Responsive und accessibility
Prüfe 320, 390, 768, 1024, 1440px plus 200% Zoom, Tastatur, Screenreader-Labels, reduced motion, WCAG 2.2 AA als Ziel. Touch-Ziele möglichst 44px, Minimum nach WCAG. Fokus in Modal/Drawer, Escape, sichtbare Statusmeldungen aria-live. Formulare: label, Hilfe, Fehler pro Feld, Werte erhalten; Empty, Error, Loading, Success, Forbidden und Disabled States jeweils definieren. Skeleton nur bei asynchronem Laden und reduced motion respektieren. Lokalisierung de/en/es inklusive Datum/Zahl/Plural, kein Mischtext in neuem UI. Visuelle Änderungen mit Vorher/Nachher-Nachweis (keine echten personenbezogenen Screenshots in Git), Tests auf mobile + desktop.

## Implementierungsgrundlage P02-01 (#508)

Die gemeinsame semantische Token-Schicht liegt in `resources/assets/sass/_design-tokens.scss`, importiert nach den bestehenden Bootstrap-/Classic-Styles. Seit Nutzerfreigabe 02.12.2026 ist Modern der Default; die historischen Classic-Farben und expliziten Präferenzen bleiben erhalten. Modern nutzt dunkles Navy, Gold-Akzent, 1rem Basisgröße, semantischen Kontrastfarben, dezenten Radien und gemeinsamen 4px-Spacings. Komponenten nutzen `--rm-bg/surface/raised/border/fg/muted/accent/primary-bg/primary-fg/focus`, Statusfarben und `--rm-space-*` / `--rm-radius*`; neue UI nicht über weitere hartkodierte Paletten oder kopierte Views erstellen. Modern überschreibt relevante Bootstrap-Komponentenvariablen und Formzustände. Bestehende Spezialkomponenten schrittweise auf Tokens umstellen; vollständige Migration bleibt P02-01/P02-Folgepaketen vorbehalten.

- Umschaltung über gemeinsame `x-common.theme-control` in der Fußzeile (und DEV-Referenz). `themePreference.js` akzeptiert ausschließlich classic/modern, localStorage-Schlüssel `rmarchiv.theme.v1`, kein Konto, Cookie, Tracking oder Serveraufruf. Persistenz pro Browserprofil/Origin, nicht geräteübergreifend. Ohne JS, fehlenden oder ungültigen Wert Modern; bei verweigertem Storage nur aktuelle Seite und lokalisierte Rückmeldung. Tabübergreifende Synchronisation über Storage-Event; bei asynchronem Assetladen kurzer Modern-First-Paint für explizite Classic-Präferenzen möglich.
- Gemeinsame `x-common.state` mit sieben erlaubten Statuswerten, Text plus Icon, optional Live-Status; Katalog-Empty-State nutzt die Komponente. `x-common.iconbutton`: Link oder Button mit korrektem Typ, einer Variante, accessible name und dekorativem Icon. `x-common.progressbar`: 0–100 begrenzt, gültige Dezimalwerte und ARIA. Fokus sichtbar, reduzierte Bewegung respektiert; keine Sicherheits-/Berechtigungsentscheidung im Theme.
- [DEV-Komponentenübersicht](https://dev.rmarchiv.de/design-system) zeigt gemeinsame Palette, Inputs, Aktionen und Zustände ohne echte Archivdaten oder Mutation; Controller verlangt konfigurierten DEV-Origin und DEV-Host, Produktion 404. de/en/es in `lang/*/design.php`. Browserprüfung `scripts/browser-design-system.cjs`; vollständige WCAG-/Screenreader-/Zoom-/Formularabnahme nicht durch ausgewählte Kontrastproben ersetzt.

### Gemeinsame Formularmuster (#509)

`x-common.field` verbindet Label, Eingabe, optionale Hilfe und Fehler über eindeutige ID/aria-describedby und aria-invalid; Standardwert bzw. alte skalare Eingabe, niemals Passwort oder bei restore=false die alte Challenge ausgeben. Attribute wie required, autocomplete und maxlength durchreichen, serverseitige Regeln bleiben maßgeblich. `x-common.form-errors` zeigt alle validierten Meldungen escaped als gemeinsame Fehlerübersicht. `x-common.status-badge` mit begrenzten semantischen Zuständen, Text/Icon und Tokenfarben. `.rm-auth-form` begrenzt die Formularbreite, `.rm-form-actions` bricht um, Inputs/Buttons mindestens 44px. Auth-Views als erste konkrete Nutzung; weitere fachliche Formulare mit P02-04/Folgepaketen migrieren. DEV-Referenz zeigt auch ungültiges Feld und Statusbadges. Keine Änderung von Route, CAPTCHA-/Honeypot-, Auth- oder Reset-Berechtigungslogik. Native 200%-Zoom-/Screenreader-Gesamtabnahme bleibt offen; CSS-Zoom-Simulation zeigt alten Navigationsüberlauf, zu beheben in P02-02.

### Gemeinsamer Header und Navigation (#510)

Ein servergerendertes `_partials/navigation.blade.php` für Desktop und Mobil, kompakte 64px Community-Logozeile mit Urheberlink/Fallback und unveränderter Rotation. `x-common.nav-link` für semantische Links und exakte aktuelle URL (`aria-current`); native Details-Gruppen, Bootstrap-Offcanvas auf schmalen Viewports, ohne JS sichtbare Gruppen und POST-Suche. Admin getrennt; Aktionen anhand der bereits geltenden serverseitigen Policy bzw. Route-Permission sichtbar, keine neue Berechtigungsentscheidung durch UI. Award-Erstellung folgt bestehendem Route-Recht create-games, nicht dem früheren reinen Menütest create-awards. Bestehende Ziele behalten, nicht verfügbare neue Bibliotheksfeatures nicht vortäuschen (Listen und Spielstände im Kontomenü).
`siteNavigation.js` verwaltet Details, Escape/Fokus, Ctrl/Cmd+K, eine globale Suche mit echtem Textfeld, CSRF und bestehendem Such-POST. Vorschläge nutzen vorhandene ac_search_new-API, maximal acht sichtbare Ergebnisse, Debounce/Abort, textContent, sichere interne Game-ID-Ziele, Combobox/Listbox-ARIA. Keine neue API, Suchindex-/Rankingänderung oder Abhängigkeit; serverseitiger Umfang des bestehenden Endpunkts ist nicht durch die Clientgrenze beschränkt (P03-03). Skip-Link zum Main-Landmark. de/en/es. Native Zoom-/Screenreader-Gesamtabnahme bleibt offen; CSS-Zoom und Reflow sind im DEV-Browser reproduzierbar geprüft.

### Entdeckungsorientierte Startseite (#512)

Hero erklärt das Archiv, primäre Aktion führt zum Katalog und sekundäre zum einzigen globalen Suchfeld im Header (kein zweites Formular). Gemeinsame Blade-Teilansichten `index._partials.game-card`/`game-grid` nutzen bestehende sichtbarkeitsgeprüfte Widgetdaten und geschützte 240-/480px-Vorschauen mit stabiler 4:3-Geometrie. Titel/Bild als ein Link, Metadaten/Entwickler separat. Keine leeren Entdeckungssektionen; bestehende Schalter respektieren. DOM-Reihenfolge Entdecken vor Community, seit Nutzerfeedback 02.12.2026 keine dauerhaft zweispaltige Haupt-/News-Spalte: unabhängige breite Zeilen mit responsivem Kartenraster und kompakter Ranglisten-Kombination. News als maximal 180 Zeichen langer Plain-Text-Auszug (keine Inline-Gamebox-/Medienexpansion), Link zum vollständigen Artikel; Community-Widgets in eigenen Rastern. Die Community-Widgets und Discord-Consent bleiben erhalten. Keine Aussage über Spielbarkeit allein aus vorhandenem Dateieintrag. Historischer Rückblick und spielbare Auswahl separat abnehmen.

### Navigation nach Nutzerfeedback (#513)

Desktop-Details öffnen ein am jeweiligen Menüpunkt verankertes, vertikales Pulldown mit begrenzter Breite/Höhe statt flächigem Megamenü. Viewport-Korrektur bei Öffnung/Resize; mobile Offcanvas und No-JS-Navigation bleiben unverändert bedienbar. Briefsymbol im Header mit sichtbarem Badge nur bei positiven ungelesenen Einzel-PN, zugänglicher lokalisierter Anzahl, Standard-Messenger-Scope für eigenes Konto, gelöschte Nachrichten/Threads/Teilnahmen und eigene Beiträge ausgeschlossen. Keine neue Nachrichten-API.

### Redaktionelle Startseite (#514, Nutzerentscheidung 02.12.2026)

Ersetzt die vorherige Widget-Rastergestaltung auf ausdrücklichen Nutzerwunsch. Maximal 82rem Inhaltsbreite, großzügige Typografie, abgerundete Startseitenkomponenten in beiden Themes mit bestehenden Markenfarben, echter Spotlight aus CDC oder sichtbar ausgewähltem Zufallsspiel, Katalog-/Suchaktion, öffentliche Archivkennzahlen, Schnellzugänge und kompakte Entdeckungs-/Community-Bereiche. Bei fehlenden oder unsicheren Screenshot-Pfaden neutrale dekorative Gamepad-Fläche statt zusätzlichem HTTP-Request. Keine fiktiven Spiele, keine behauptete Spielbarkeit. Tag-Cloud, Monatsranking, Top-Benutzer, vollständige Statistiktabelle und Partner-Widget entfallen in dieser Ansicht; Seiten und Navigation bleiben erreichbar. News maximal drei mit einem sicheren kurzen Auszug, Forum maximal vier, Shoutbox/Discord als nachrangige native Details (Consent unverändert). Nur aktive Startseiten-Einstellungen anzeigen, alte DB-Werte und validierte Endpunkte bleiben erhalten. Keine Änderung der globalen Theme-Voreinstellung, Header-Navigation oder Rechte.

### Redaktioneller Header (#515, Nutzerfeedback 02.12.2026)

Header, Navigation und Landing-Hero besitzen dieselbe maximale Inhaltsbreite von 82rem und responsives horizontales Padding. Dezenter Verlauf mit Theme-Tokens, kompakte Logozeile und begrenzte integrierte Suche, eigenständige abgerundete Menüleiste und vertikale, am Trigger verankerte Pulldowns. Aktive Ziele mit Farbfläche und Unterstreichung; Profilname mit dekorativem Benutzer-Icon, Briefsymbol/Zähler unverändert, Rollenmenüs erhalten. Mobil ein reduzierter Header mit beschriftetem Menü-Icon (aria-label) und Such-/Kontrollzeile; Offcanvas und No-JS-Fallback bleiben. In beiden Themes dieselbe Formensprache; globale Theme-Voreinstellung erst nach ausdrücklicher Nutzerentscheidung ändern. Farbkontrast des goldenen Landing-CTA gegen globale Modern-Linkregeln absichern.

### Verbindliche Layoutgrundlage für alle Folgeseiten (#516, Nutzerfreigabe 02.12.2026)

Die akzeptierte redaktionelle Startseite und Navigation sind die visuelle Referenz. `--rm-content-width` (82rem) und `--rm-content-gutter` (responsives Padding) sind verbindlich für Header, Landingpage, `.rm-page-content` und Footer. Modern ist Default auch SSR/No-JS/ungültige Präferenz, der Browser-Schlüssel und explizite Classic-Werte bleiben unverändert. `x-common.page-heading` mit escaped Titel/Untertext, optionalem Kicker/Icon, Slot für Breadcrumbs und optionalem Actions-Slot ist für neue/überarbeitete Seiten zu verwenden; genau ein H1 pro Seite, bestehende Routen/Breadcrumbs erhalten. Legacy-Seiten profitieren vom gemeinsamen Rahmen und Token-/Card-Stil, werden schrittweise fachlich migriert. Katalog: bestehende sichtbarkeitsgeprüfte Daten und GET-Filter-/Sortierlinks, mobile umbrechende Filter, kompakte Bild-/Titel-/Metadaten-/Tag-Zeilen und zugängliche Sortierrichtung. Ressourcen: Kategorie-Links mit aktiver Position, breite Datentabelle in beschrifteter tastaturfokussierbarer Scrollregion, nicht gesamte Seite horizontal scrollen. Keine neue visuelle Palette oder unabhängigen Layoutsysteme. Weitere Detail-/Formular-/Forum-/Profilansichten anhand dieser Referenz, ohne Berechtigungen/Funktionen zu ändern. Keine vollständige Seiten- oder Accessibility-Abnahme allein aufgrund des globalen CSS.

### Spieledetail und Bearbeitung (#517)

Gemeinsamer Seitenkopf mit Spieltitel, Untertitel, erlaubten Aktionen und Breadcrumbs. Native Sprunglinks mit URL-Fragmenten statt künstlicher Tabs oder versteckter Inhalte; Verlauf bleibt bedienbar, JS nicht erforderlich. Galerie links, Informationen und Downloads rechts (mobil untereinander), responsive Thumbnail-Ziele, beschriftete Carousel-Buttons. Downloadstatus sichtbar in Text und Icon, keine neue Player-Kompatibilitätsbehauptung. Beschreibung ohne HTML-Substring-/innerHTML-Reparsing vollständig darstellen. Bearbeitung mit gemeinsamen Field/FormErrors und `x-common.select-field` (Options-Slot, Auswahl vom Parent, Fehlerbezug), responsive Feld-/Datumsraster, eindeutige IDs und alte skalare Eingaben. Bestehende getrennte Entwickler-/Tag-/Credit-/Sichtbarkeits-/Löschformulare und serverseitige Regeln erhalten. Erweiterte Galerie/Player-Funktionalität und fachliche Detailtabstruktur bleiben eigene Pakete.

### Ressourcen, Forum, Profile und Listen (#518)

Gemeinsamer Seitenkopf mit bestehenden Breadcrumbs und erlaubten Aktionen. Ressourceninhalt und Metadaten in responsivem Raster, sichere vorhandene Links beibehalten. Forumbeiträge als Karten mit Autorbereich (mobil oberhalb), umbrechendem Inhalt und Aktionen; Antwort-Sprunglink und Editor nur nach Reply-Policy, native POST-Buttons für Abstimmungen. Listenansicht nutzt gemeinsame Katalogzeilen mit optionaler eigentümergebundener POST-Entfernungsaktion, beschriftete Scrollregion und Leerzustände. Listenerstellung und Beitragsbearbeitung mit gemeinsamen Feld-/Fehlerkomponenten und bestehenden Markdown-Editor-IDs. Profil mit responsivem Avatar-/Metadatenraster. Keine neue Sichtbarkeits-/Privatlistenlogik; bestehende öffentliche Listen und Rechte bleiben unverändert.

### News und persönliche Bereiche (#519)

Newsdetail mit gemeinsamem Seitenkopf, erlaubten Aktionsbuttons, Artikelbereich mit umbrechendem Markdown-Inhalt und Kommentarkarten. Originale Autorenüberschriften im Markdown bleiben erhalten; ein H1 im Seitenkopf. Newsformulare mit Field/FormErrors, ursprünglichen Editor-IDs und privaten Upload-Kontexten. PN-Postfach mit textlicher Ungelesen-Markierung und gezählter sichtbarer Nachrichtenanzahl, Unterhaltung mit links/rechts angeordneten Beitragskarten (eigene rechts), zugänglicher Antwortaktion. Empfängerauswahl: nach JS-Initialisierung nur die Empfänger-Chips als recipients[] übermitteln, aktuelle Auswahl und gültige alte Werte erhalten, keine Lockerung von Empfängervalidierung oder Thread-Policy. Einstellungen als responsive Panels mit Sprunglinks, sichtbarem Aktiv/Aus-Text und vorhandenen getrennten POST-Aktionen; Passwortfelder niemals aus alten Eingaben befüllen. Keine Änderung der Account-/News-/PN-Endpunkte oder Cache-Verträge.

### Ressourcen-Assistent und Editor-Reflow (#519/#520)

Vier bestehende POST-Schritte in einem gemeinsamen Seitenkopf, begrenztem Formularpanel und zugänglicher Schrittanzeige. Gemeinsame Feld-/Fehlerkomponenten, alte skalare Eingaben nach Validierungsredirect, Rückkehr zum betroffenen Schritt; keine Speicherung zusätzlicher Wizard-Daten. Bestehende Typ-/Kategorieauswahl, Validierungsregeln, Ressourcen-Policy und Staging-Vertrag bleiben bestehen. FineUploader nur im Dateischritt initialisieren, erneute erfolgreiche Uploads ersetzen die übermittelten Staging-Metadaten. Nach einem Validierungsredirect muss eine Datei erneut gewählt werden, keine automatische Wiederverwendung privater Upload-Tokens. Editor-Werkzeugleisten dürfen in allen bestehenden CKEditor-Ansichten bei kleinen Breiten umbrechen; keine feste 795px-Mindestbreite oder globales overflow:hidden. Isolierte Browserabnahme erforderlich.

### FAQ (#521)

Fragen nach vorhandenen Kategorien in gemeinsamen Karten mit semantischen H2 und nativen details/summary; mehrere Fragen dürfen unabhängig geöffnet werden, ohne JavaScript oder Bootstrap-Collapse. Stabile question-ID auf dem Disclosure-Element, Edit-Aktion außerhalb des Summary; bestehende Berechtigung und sicheres Markdown-Rendering unverändert. Sichtbarer Fokus, 44px-Bedienflächen, umbrechende Texte, Leerzustand, de/en/es. Erstellen/Bearbeiten mit gemeinsamen Field/FormErrors, bestehenden POST-Routen und Markdown-Editor; optionaler Fehlerbezug am nativen Editor-Textarea. Keine neue FAQ-Logik oder Datenmigration.

### Shoutbox (#522)

Verlauf mit gemeinsamem Seitenkopf und bestehender Pagination, gemeinsame Einträge für Startseitenwidget und Verlauf mit umbrechender Autor-/Zeitzeile, dekorativem Avatar, semantischem Zeitstempel, sicherem bestehendem Markdown-Renderer und Leerzustand. Optionales Widget bleibt nachrangiges Disclosure und respektiert Präferenzen; nur erlaubte nicht gebannte Konten sehen das vorhandene POST-Formular. Gemeinsames Feld mit 300-Zeichen-Hinweis, Fehlerbezug und Eingabeerhalt; bei Shoutbox-Validierungsfehler Disclosure geöffnet. Verlauf bleibt lesend, keine neuen POST- oder Redirect-Verträge. Keine Änderung der Cache-Invalidierung, Rechte oder Datenhaltung.

### Entwickler- und Maker-Verzeichnisse (#523)

Gemeinsamer Seitenkopf und bestehende Breadcrumbs, responsive Verzeichnis-Karten mit umbrechenden Namenslinks und sichtbaren Spielzahlen. Entwickler-Sortierung über bestehende GET-Links mit aria-sort und sichtbarem Pfeil; Maker-Routen unverändert. Einträge ohne sichtbare Spiele und ohne Namen vor der Pagination ausschließen, bisherige GameVisibility-Regeln behalten. Leerzustände bei fehlenden Treffern; bestehende Detailseiten nutzen die gemeinsame Katalogliste, Modell im Controller statt wiederholter Blade-Queries laden. Keine neuen UI-Texte außerhalb vorhandener Übersetzungen. Keine Änderung der Datenhaltung oder Spielrechte.

### Ressourcen-Assistent: Dateizweig (#520)

Vorhandene FineUploader-Oberfläche im Assistenten nutzt Theme-Tokens für Auswahlbutton, Fokus und Dropzone; statische Dialog-/Bedienelemente sind de/en/es lokalisiert, initiales natives Dateifeld erhält zugänglichen Namen. Unveränderte Staging-, Größen-/Format-, Rechte- und Publish-Regeln. Legacy-FineUploader-/Server-Fehlermeldungen können weiterhin Englisch enthalten. Isolierter Browsernachweis für tatsächlichen Upload und Veröffentlichung zusätzlich zur URL-Variante erforderlich.

### Historischer Rückblick auf der Startseite (#524)

Ein zusätzlicher kompakter Panel im vorhandenen Entdeckungsraster, kein neues Layoutsystem. Grundlage ist das erfasste Spiel-Veröffentlichungsdatum (wie bei den bisherigen Releases); unbekannte Typen, nicht gültige Daten, das aktuelle Jahr und zukünftige Daten nicht als Jahrestag ausgeben. Bei gleichem Monat/Tag aus früheren Jahren wird der älteste gültige Treffer mit tatsächlicher Jahresdifferenz angezeigt; andernfalls ausdrücklich historischer Archivfund mit erfasstem Datum. Bei fehlendem geeigneten Datum kein Panel. Bestehende GameVisibility, Startseitenausschlüsse, Preview-Fallback und Release-Präferenz berücksichtigen. Keine neue Einstellung oder Spielbarkeitsbehauptung. Auswahl begrenzt, stabil nach Datum/ID, ohne neue gespeicherte Daten. Texte de/en/es und vorhandene Einstellungsbeschriftung aktualisiert.

### Coup-de-Cœur (#525)

Historie nutzt gemeinsame Katalogzeilen und Seitenkopf, bestehende Reihenfolge, Daten und Sichtbarkeit. Optionales Auszeichnungsdatum mit semantischem time und lokalisierter Anzeige in der gemeinsamen Zeile; kein neues Kataloglayout. Create-Aktion nur nach bestehender CDC-Policy. Auswahlformular mit nativem erforderlichem Titel-/Untertitelfeld, dokumentierter bestehender Titel-Syntax, gemeinsamen Feldfehlern/Alteingaben und optionaler Autocomplete, die nur bei Auswahl das native Feld aktualisiert. Keine Änderung der POST-Route, serverseitigen Suche, Policy, Duplikatlogik oder Datenhaltung. Neue Texte de/en/es.

### Awards (#526)

Jahresweise gruppierte Award-Karten und Detailseiten mit Kategorien und gemeinsamen Katalogzeilen, textlich sichtbare Platzierung und vorhandene Beschreibung, Leerzustände und erlaubte Aktionen nach Game-Create-Policy. Vier getrennte bestehende POST-Formulare, eindeutige IDs auch bei gleichnamigen Feldern, formularbezogene Fehler-/Alteingaben, gemeinsame Field/SelectField und native Titel-/ID-Eingaben mit optionalen bestehenden Suchvorschlägen. Monat optional, Jahresauswahl gemäß bestehender serverseitiger Validierung 1900–2100. Neue Texte de/en/es. Keine Änderung der Datenhaltung, Controller-Policies oder POST-Verträge.

### Event-Hub (#528)

Nutzerwunsch 2026-12-02: Eventbereich attraktiv und auffindbar machen. Redaktioneller Seitenkopf, echte Anzahl aktueller/kommender und vergangener Events sowie eigener aktiver Anmeldungen, zugängliche Sprunglinks, responsive Terminkarten mit Phase, Anmeldestatus und tatsächlicher Kapazität. Detail mit Beschreibung, Terminen, Gebühr, Teilnahmeaktion, Link und Kommentaren; gemeinsames Create/Edit-Formular, native POST-Bestätigung ohne JavaScript, Breadcrumbs und de/en/es. Community-Dropdown, Admin-Create und Startseitenpanel mit bis zu drei aktuellen/kommenden Events nur bei bestehender EventPolicy. Keine implizite Freigabe der bisher privaten Events oder zugehörigen Medien; eigene Anmeldungen bleiben persönlich, keine Teilnehmerliste publiziert. Anmeldestatus nur Anzeige, serverseitige Registrierung weiterhin unter Lock geprüft. Gebühr in ganzen Euro entsprechend bisheriger DB-Spalte. Keine fiktive Abmeldung, Zahlung oder Löschaktion, keine neuen externen Dienste.

Autocomplete (#531): Suchcontainer, in denen Algolia ein eigenes Formular erzeugt, dürfen nicht innerhalb des mutierenden POST-Formulars liegen. Such- und Speicherformulare als Geschwister innerhalb derselben Karte; native Eingabefelder bleiben ohne JavaScript sichtbar und nutzbar. Browserabnahme prüft die tatsächliche DOM-Struktur nach Initialisierung.

### Meldungen (#532)

Spielmeldeformular mit gemeinsamen Seitenkopf, beschriftetem Markdowneditor, bestehenden privaten Anhangrouten und Meldegründen; Hinweise an tatsächlich vorhandenen Meldeprozess angepasst, E-Mail und Discord als alternative Kontaktwege erhalten, veraltete persönliche Handles nicht mehr angezeigt. Meldungsübersicht und Moderation als responsive Karten mit Textstatus, Metadaten, escapetem Grund und Notizen statt breiter Tabellen. 25 Meldungen pro Seite, bestehende Eigentümer-/Spielmoderationsfilter sowie kontextabhängige Kommentar-/Forenmoderation erhalten. Notizfeld eindeutig je Meldung, Fehlerbag und Alteingabe nur zum betroffenen Formular, bestehende POST-Routen. Kein vorgezogener fachlicher Ausbau der Spielmeldungsnotiz (#461). Neue Texte de/en/es.

### Mitmachen und Archivlücken (#533)

Mitmachen-Hub mit beschrifteten Aktionskarten für bestehende Beiträge und Archivlücken, Administration nur bei tatsächlich zulässigen Aktionen; Hauptnavigation verlinkt den bisherigen authentifizierten /submit-Einstieg. Vier öffentliche Archivlücken-Listen teilen ein Layout mit Seitenkopf, Quernavigation und realer Gesamtzahl, vorhandene Katalogzeilen, Sortierung und Pagination. Keine neuen fachlichen Lückenkriterien oder erfundenen Statistiken. Logo-Einreichung mit nativem Multipart-Formular, Beschriftungen, Format-/Größenhinweis, Titel-Alteingabe und Feldfehlern; Dateiauswahl bleibt nach Fehler leer. Bestehende Policy-/Upload-Verträge erhalten. de/en/es, beide Themes.

### Spieleinreichung (#534)

Redaktioneller Seitenkopf, Checkliste und responsive Formularsektionen mit nativen beschrifteten Pflichtfeldern, Maker-/Sprach-/Lizenzauswahl, scalar-Alteingaben, Feldfehlern, bestehendem Markdowneditor und geschütztem Game-Medienkontext. Entwicklernamen sichtbar und ohne JavaScript eingebbar, optionale vorhandene Entwickler-Autocomplete als separates Geschwisterelement außerhalb des POST-Formulars. Nur explizite Auswahl übernimmt den Namen. Vorhandene Entwicklerzuordnung und Neuanlage bleiben unverändert; Lizenzwahl 0 bleibt entsprechend bestehendem Backend möglich, keine neuen Pflichtfelder oder POST-Regeln. de/en/es, beide Themes.

### Spieldateiverwaltung (#535)

Redaktioneller Seitenkopf und responsive Versionskarten mit Metadaten, textlichem Sperrstatus, Policy-gesteuerten Download/Player/Edit/Moderations-/Withdrawn-Aktionen. Vorhandener Playerlink bleibt an Indexexistenz und Play-Policy gebunden, kein neuer Kompatibilitätsnachweis. Gemeinsame native Metadatenfelder für Create/Edit, Pflichtdatum entsprechend bestehender Validierung 1900–2100, optionale Sprache und Notizen, Werte-/Fehlererhalt. Gemeinsamer FineUploader mit zugänglicher Dateiauswahl, Status und Fehlermeldungen, nur erfolgreiches aktuelles Staging-Tripel in POST, keine mutierende DELETE-Aktion zum nicht vorhandenen Endpoint. Reset verwirft lediglich lokale Auswahl; private Staging-Reste bleiben bestehender Quota/Cleanup-Policy unterworfen. Create erst nach erfolgreichem Upload, Edit ohne neue Datei möglich; bei begonnenem Ersatzupload keine Speicherung bis Erfolg oder Reset. Downloadsperre nur nach expliziter Aktivierung des Moderationsfelds, sonst unverändert. Keine Änderung der Archivdienste, Originaldaten, POST-Verträge oder Policies. de/en/es; interne FineUploader-Meldungen teilweise Englisch.

### Spielbearbeitung und Screenshot-Verwaltung (#536)

Vorhandene redaktionelle Spielmetadaten und POST-Verträge beibehalten, Entwickler/Benutzercredits mit sichtbaren nativen Feldern und optionaler separater Suche außerhalb des Speicherformulars (explizite Auswahl), Listen und Leerzustände, bestätigte Löschaktionen, übersetzte Startseiten-Sichtbarkeit und berechtigungsabhängige Links zu Dateiverwaltung und Screenshot-Slots. Screenshot-Verwaltung mit allen 16 vorhandenen Bildplätzen, ausgewähltem Slot, Belegung, geschützter Vorschau nur bei bestehender Visibility, nativem PNG-Upload mit Format-/2-MiB-Hinweis und Feldfehlern. Galerie verwendet reale Slot-ID für Vorschau/Original/Ersetzen und fortlaufenden Carousel-Index für Navigation; nächster freier Platz statt Anzahl+1, Verwaltung auch bei voller Belegung erreichbar. Keine neue Route, Mutation, Archiv- oder Medienfreigabe. Alte Bilddateien bleiben bei Ersatz erhalten. de/en/es.

### Spielstandverwaltung (#538)

Redaktionelle Seitenköpfe und responsive Versions-/Spielstandkarten, eigene gespeicherte Versionen mit echten Zählern und Zeitangaben, Metadatenfallback für unlesbare LSD/MV-Daten; Export und bestätigte Löschung bleiben verfügbar. Native Uploadsektion für LSD mit 47-KiB-Limit, Slot 1–15, Belegungshinweis, bestehender Überschreibwarnung und Feldfehlern/Alteingabe, keine erneute Auswahl privater Datei nach Fehler. Keine Uploadaktion bei zurückgezogenen Versionen. Bestehende Eigentums-/Export-/Player-Verträge und Mutation unverändert. Kein neuer Player-Kompatibilitätsnachweis, keine neue Bibliotheksfunktion vorgezogen. de/en/es.

### Logo-Abstimmung und Verwaltung (#539)

Gemeinsamer Seitenkopf, responsive Vorschau mit Titel/Autor, native lesbare Vote-POST-Aktionen und gemeinsamer Leerzustand. Administrationskarten zeigen echte aktive positive/negative Stimmen über aggregierte Relation, 24 Einträge je Seite, bestehende Bootstrap-Pagination, bestätigte SoftDelete-Aktion. de/en/es, beide Themes. Keine Erweiterung von Rechten, Upload-, Abstimmungs- oder Bildauslieferungsvertrag; keine Änderung von Originaldateien.

### Spiel-Änderungshistorie (#540)

Gemeinsamer Seitenkopf mit Spieletitel und Rücklink, chronologische Karten mit Datum, Ereignis, vorhandenem Benutzerlink und betroffenen Feldnamen, neue Einträge zuerst, stabile Sortierung und 25 Einträge pro Seite. Fehlende Akteure und unvollständige alte Änderungen erhalten Textfallback, leere Historien gemeinsamen Leerzustand. Bekannte Feldnamen/Ereignisse und Datum lokalisiert (de/en/es), historische unbekannte Bezeichnungen escaped, keine alten/neuen Feldwerte oder zusätzlichen Auditdaten ausgegeben. Game::visibleTo bleibt maßgeblich; keine neue Archivierungs-/Auditfunktion vorgezogen.

### Community-Benutzerliste, Online- und Aktivitätsansichten (#541)

Redaktionelle Seitenköpfe, gemeinsame Quernavigation, responsive Mitgliedskarten mit nativen Details und Beitragszahl, bestehende Rollenanzeige und zulässige PN-Aktion, Online- und Aktivitätskarten mit lokalisierten Zeiten und Fallbacks. 25 Einträge pro Seite, gemeinsame Leerzustände, de/en/es. Online-Ziele weiterhin ausschließlich über UserOnline::publicPlace; keine E-Mail-Adressen oder privaten Pfade. Alte funktionslose Edit-/Delete-Buttons entfallen; tatsächliche Rollenverwaltung separat.

### Rollen- und Berechtigungsverwaltung (#542)

Sechs vorhandene Verwaltungsansichten im gemeinsamen redaktionellen Muster, Quernavigation, Rollen-/Rechtekarten mit technischen und sichtbaren Namen, native Erstellungsformulare mit Feldfehlern/Alteingabe, Suchfeld, Benutzerkarten, geschützte Zuweisungen und bestätigte Rechteentfernung. Bestehende serverseitige Grenzen bleiben verbindlich; unzulässige Aktionen in der UI nicht anbieten. Bei Speicherung explizit auf vollständigen Ersatz der Zuweisungen bzw. der bisherigen Rollen im Legacy-Formular hinweisen. de/en/es; keine neue Berechtigungslogik, kein vorgezogenes Admin-Dashboard.

### Benutzersperren und öffentliche Kommentarhistorie (#543)

Redaktionelle Moderationsansicht mit expliziter Dauerwahl, Grund, Status, Bestätigung und Rücknavigation, bestehende Autorisierung verbindlich. Alte Sperrdatensätze ohne zugehörige Ban-Details nicht als unbefristet ausgeben. Öffentliche Kommentarhistorie mit 25 Einträgen je Seite, Titel/Link zum öffentlichen Ziel, lokalisierter Zeit, sicherem begrenztem Textauszug und Leerzustand; dieselbe konservative Sichtbarkeit wie Profil, keine privaten Kommentare oder zusätzlichen Auditdaten. DE/EN/ES. Keine Reaktivierung der auskommentierten Waavi-Übersetzungsverwaltung.

### Suche und Schlagwortnavigation (#544)

Redaktionelle Suchseite mit nativem POST-Formular (ohne JS nutzbar), beschriftetem sichtbarem Suchfeld, Fehler-/Werteerhalt, Trefferzahl und gemeinsamen Katalog-/Leerzustandskomponenten. Progressive Vorschläge verwenden dieselbe Logik und denselben Endpunkt wie der Header, mit separaten IDs und Zuständen, sicherem Textinhalt, Tastatursteuerung und ESC. Schlagwortkarten mit sichtbaren Relationen und stabiler alphabetischer Pagination (60 je Seite), Rücklink und bestehendem sortierbarem Katalogdetail. DE/EN/ES; keine Änderung von Sichtbarkeit oder Suchengine, P03-03 bleibt separat.

### Statistik und verbleibende Forenformulare (#545)

Statistik mit gemeinsamem Seitenkopf, echten Kennzahlen, semantischer Dateistatistik und vier bestehenden Diagrammserien, öffentliche Filter unverändert. Serverseitige zugängliche Datentabellen standardmäßig offen, bei erfolgreicher Chart-Initialisierung einklappbar; keine JS-Pflicht für Daten, fehlende Reihen als Leerzustand. Theme-Tokens für Diagrammbeschriftung und Gitter, tatsächlicher Entwicklername falls vorhanden. Kategorieverwaltung mit Karten und vorhandenen POST-Sortieraktionen; nicht funktionsfähiger Löschlink entfällt. Umfrageanlage mit 2 Pflichtantworten, 8 optionalen Antworten, gemeinsamen Feldern und Fehler-/Werteerhalt. DE/EN/ES, bestehende Autorisierung verbindlich.

### Informationsseiten und Ressourcendetails (#546)

Redaktionelle Informationsseiten mit gemeinsamen Seitenköpfen und als Deutsch gekennzeichnetem unverändertem Original-Rechtstext. Historische Jubiläumsseite erhält eine lokale freiwillige, zeitlich begrenzte Animation mit Start/Stopp und Reduced-Motion-Unterstützung. Ressourcendetail: Beschreibung, Metadaten, echte Bewertungszahlen nach Katalogformel, kanonischer Link, bestehende Download- und Kommentarverträge, sichere externe Links, Kommentaranker und Meldung, beschrifteter Editor und native Bewertungsfelder. DE/EN/ES. Rechtstextprüfung separat #547, keine fachliche Freigabe.

### Player-Oberflächen und Fehlerseiten (#548)

Gemeinsame redaktionelle Player-Hülle, Rücknavigation, beschrifteter Status/Vollbildbutton und fokussierbare Spielfläche. EasyRPG-Stile und Touch-Aktion auf den Spielbereich begrenzt, Seitentasten nicht global blockieren. MV-Sandbox/Bridge und Laufzeitfreigabe unverändert. MV-Nichtverfügbarkeit als gemeinsamer Statuszustand mit HTTP 503. Eigenständiges robustes Fehlerlayout ohne externe Assets, Datenbank-/Navigationsabhängigkeiten und interne Ausnahmetexte; lokalisierte Texte DE/EN/ES, Theme-Präferenz, echte HTTP-Codes, noindex, Startseitenlink beziehungsweise POST-Logout für gesperrte Konten. Keine Spielbarkeitsfreigabe durch UI-Smoke.

### Gemeinsame Erfolgsansichten (#550)

Bestehende Bestätigungsrouten mit gemeinsamem Seitenkopf und Live-Erfolgszustand, escaped Titel/Text/Link, klare Weiteraktion. Keine Änderung der POST-/Redirect-Verträge. Direkte GET-Aufrufe sind nur Renderingnachweis, keine Mutation. Querschnitts-Abnahme anhand [P02-04-Abnahmematrix](P02-04-ACCEPTANCE.md).

### Querschnitts-Accessibility-Korrekturen (#551)

Textlinks in Footer, Logo-Credit, Forumsmetadaten, Kommentarüberschriften, Spiel-Download und redaktionellen Texten durch Unterstreichung unterscheidbar; Online-Footerlink mit realem Ziel und Mindestzielhöhe. Editorfläche, Upload-Schaltfläche und Outline-Danger-Aktionen mit kontrastreichen semantischen Tokens. Dekorative Lizenz-Icons mit versteckter Textbeschriftung statt unzulässigem aria-label; redundanten leeren Kommentarlink entfernt. Bild-CAPTCHA mit lokalisiertem Zweck-Alttext, sichere nichtvisuelle Alternative separat #552. Automatisierte axe-Prüfung ergänzt die manuelle Abnahme, ersetzt sie nicht.

### Nichtvisuelle Registrierungsalternative (#552)

Standard-Bild-CAPTCHA bleibt erhalten. Separater nativer Formularmodus mit eindeutiger Beschriftung, E-Mail-Anfrage an bestehende Kontaktadresse, Hinweis auf manuelle Prüfung und Einmalcode als nicht wiederbefülltes Passwortfeld. Keine Bildinterpretation/JS nötig. DE/EN/ES. Kein Passwort oder medizinische Angaben in Anfragen. Sicherheits-/Betriebsvertrag siehe [REGISTRATION-ASSISTANCE.md](REGISTRATION-ASSISTANCE.md); keine automatische Registrierung ohne gültige Challenge oder manuelle Einladung.

### Zufallsspiel und wenig bewertete Archivfunde (#554)

Native Zufallsaktion im vorhandenen Hero, auch bei aktivem CDC-Spotlight. Sichtbare, nicht von der Startseite ausgeschlossene Spiele werden gleichmäßig nach Anzahl/Offset ausgewählt; bei leerem Bestand Katalogfallback, keine shared Cache-/Indexierung des Redirects. Kompaktes Panel mit höchstens vier realen Archivfunden: maximal fünf erfasste Stimmen und positive Bilanz, keine Duplikate zu Spotlight/Topliste, älteste Aufnahme zuerst. Bestehende Ranking-Präferenz steuert beide Panels; Label DE/EN/ES aktualisiert. Keine fiktive Empfehlung, keine behauptete Spielbarkeit. Kein neues Layoutsystem oder Schema.

### Navigation und Fokuswechsel (#555)

Offcanvas-Schließen und globaler Suchshortcut Strg/Cmd+K setzen offene Untermenüs zurück. Desktop-Untermenüs schließen bei Fokuswechsel zu einem Element außerhalb der Gruppe, ohne Fokus innerhalb eines geöffneten Panels zu verlieren. Bestehende native Details-/No-JS-Navigation, Rollenregeln und Suche unverändert. DEV Gast/QA-Owner in beiden Themes bei fünf Breiten; manuelle native Zoom-/Screenreader-Abnahme weiterhin offen.

### Kombinierbare Katalogfilter (#556)

Native GET-Form im gemeinsamen Katalograhmen; bisherige Maker/Sprache/Tag-IDs erhalten, zusätzliche Filter in nativer Details-Gruppe (bei aktiven Filtern geöffnet). Echte Trefferzahl, Reset und wiederverwendbare validierte Filterparameter für Sortierung und Pagination. Dateieintrag bezeichnet vorhandene freigegebene Metadaten, nicht geprüfte physische Verfügbarkeit oder Browser-Spielbarkeit. Bewertungsfilter verwendet Netto-Stimmbilanz und schließt unbewertete Spiele aus. DE/EN/ES, keine neue Abhängigkeit oder Migration.

### Mehrfach-Tags, bedarfsgesteuerte Auswahl und A–Z (#557)

Kompatibler erster Tag-Filter und zusätzliche native Checkbox-Auswahl, insgesamt bis zehn unterschiedliche Tags, explizite UND-/ODER-Semantik. Native GET-Suche begrenzt die angebotenen sichtbaren Tags (60 Treffer plus gewählte sichtbare Tags), verändert nicht die Spielemenge; Auswahl bleibt über Suche und Seitenwechsel erhalten. A–Z und # für andere Anfangszeichen unter der vorhandenen Titelkollation, Links behalten validierte Parameter und verwerfen die alte Seitennummer. Keine neue Route oder JS-Abhängigkeit, DE/EN/ES. Hierarchische Untertags/Genre bleiben gesonderte fachliche Arbeit; keine neue Taxonomie oder Player-Freigabe.

### Hierarchische Tags und Genre (#558/#559)

Optionaler nativer Untertag-Schalter: bei UND jede gewählte Kategorie inklusive Nachfahren, bei ODER Vereinigung. Bei aktiver Untertag-Suche werden sichtbare Vorfahren angeboten; direkter Tag-Modus bleibt kompatibel. Genre verwendet ausschließlich vorhandene direkte Kinder einer obersten Tag-Wurzel mit Titel genre, jeweils inklusive Nachfahren; Sichtbarkeitsfilter gelten vor Ausgabe der Genre-Namen. Ohne gepflegte Hierarchie wird kein fiktives Genre angeboten, sondern ein lokalisierter deaktivierter Leerzustand angezeigt. Keine automatische Klassifikation oder Datenmutation. Bestehende Hierarchie-/Genre-Pflege und echte Datenabnahme separat #559.

### Listen- und Kachelansicht des Katalogs (#561)

Standard bleibt die Liste in beiden Themes. Native Links mit view=list/grid behalten validierte Filter, Sortierung und Seite; explizite Auswahl persistiert in einem lokalen, verschlüsselten Darstellungs-Cookie (kein Konto-/Trackingmerkmal), No-JS funktioniert. Kacheln verwenden dieselbe serverseitige Ergebnismenge, niedrigsten erfassten gültigen Screenshot-Slot mit lazy Preview in 240/480 und stabilem 4:3-Rahmen. Neutraler Platzhalter bei fehlendem Slot; Maker, Sprache, Datum, Entwickler, Bewertung, jüngster freigegebener Dateieintrag nach ID und Link zum Detail/Versionsabschnitt. Keine unbestätigte physische Datei- oder Player-Kompatibilität. DE/EN/ES. Kein Schemawechsel.

### Gefiltertes Zufallsspiel (#562)

Native sekundäre Aktion neben Trefferzahl und Darstellungswahl, nur bei vorhandener Treffermenge. Dieselbe validierte, sichtbarkeitsgeprüfte Query wie Liste/Grid; Auswahl aus allen Treffern unabhängig von Seite und Sortierung, bei leerem Ergebnis zurück zu denselben Filtern und Sortierung ohne alte Seitennummer. Keine Startseiten-Sonderausschlüsse oder behauptete Spielbarkeit. DE/EN/ES, JS-frei, private/no-store/noindex. Keine Konto-/Archivänderung.

### Benannte gespeicherte Katalogfilter (#563)

Native Details-Gruppe, lokal im Browser bis zwölf benannte Filter, max. 60 Zeichen je Name. Speichert ausschließlich angewendete validierte Filter, Sortierung und Darstellung; keine ungeprüften Eingaben, Tag-Auswahlsuche, Seitennummer, Ergebnisse oder Berechtigungen. Keine Kontosynchronisierung; gleiche Browserprofile teilen diese Präferenzen, Hinweis sichtbar. Nur erlaubte relative Katalogpfade, Texte über DOM textContent, explizite Bestätigung pro Entfernung, Statusmeldung und Fokuswiederherstellung. Kanonischer Bookmark-Link als Fallback ohne JS oder bei nicht verfügbarem/ungültigem Speicher. DE/EN/ES, keine neue DB, Route oder Netzwerkoperation für die Speicherung.

### Kompakte mobile Katalogfilter (#564)

Native Inline-Disclosure statt modalem Overlay, ein bestehendes GET-Formular. Unter 768px initial mit JS eingeklappt (Tag-Suche ausgenommen), Desktop standardmäßig offen, No-JS offen und nativ einklappbar. Größenwechsel nach Desktop öffnet, nach Mobil bleibt Zustand erhalten, um fokussierte Eingaben nicht zu verstecken. Anzahl aktiver Einschränkungen aus normalisierten Filtern, direkte Reset-/Trefferlinks auf Mobil, einspaltige Eingaben und 44px Bedienflächen. Keine doppelten IDs/Formulare, kein Fokus-Trap oder neuer Query-/Sichtbarkeitsvertrag. DE/EN/ES, Classic/Modern.

### Gemeinsame Spielsuche (#565)

Suchseite und beide globalen Vorschlags-Endpunkte verwenden dieselbe sichtbarkeitsgeprüfte Spiel-Query. Relevanz standardmäßig exakter Titel, Titelpräfix/-teil, Untertitel, Entwickler, Tags, Beschreibung; stabile Ties, explizite Altsortierungen bleiben erreichbar. Vorschläge begrenzt auf 12 ab zwei Zeichen (Header weiterhin max. 8), Tastatur/Debounce/Abort und No-JS-Form erhalten. Reale Datenbank-Metadaten, keine Freigabe privater Spiele durch Suchindex oder Snippet. DE/EN/ES. Kein neuer externer Indexdienst; weitere Kategorien, Tippfehlertoleranz und Indexentscheidung separat.

### Suchkategorien (#566)

Native Kategorie-Links Spiele, Entwickler/Teams, Ressourcen, Forum, erhalten angewendeten Term, setzen Seitenzahl zurück und markieren aktuelle Kategorie. Suchformular behält gewählte Kategorie; Ergebnisanzahl und paginierte Karten mit bestehenden Detailzielen, begrenzter sicherer Ressourcenbeschreibung, Forum-Kategorie statt privater Snippets. Entwickler nur mit sichtbaren Spielen; Forum nur vorhandene Kategorie und aktuelle Beiträge. DE/EN/ES, JS-frei, keine zusätzlichen Konten-/Indexdaten. Globale und kategoriespezifische Vorschläge siehe #567.

### Kategorieübergreifende Suchvorschläge (#567)

Header zeigt bis zu acht aktuelle Treffer aus den vier Kategorien in Round-Robin-Reihenfolge (Spiel, Entwickler, Ressource, Forum, danach nächste Relevanzstufe); leere Kategorien überspringen, nicht künstlich auffüllen. Das Suchseitenformular zeigt ausschließlich die ausgewählte Kategorie in derselben Relevanz wie die Ergebnisliste. Kategorie-Labels DE/EN/ES, bisherige Combobox mit Escape, Pfeiltasten, Enter, Debounce/Abort und nativer Such-POST-Fallback erhalten. Header-POST ohne ausgewählten Vorschlag öffnet weiterhin die Spielsuche, andere Kategorien bleiben als native Links verfügbar. Bestehende JSON-Endpunkte ohne Kategorieparameter unverändert; explizites category=all/games/developers/resources/forum liefert begrenzte minimale Einträge mit relativer Detailroute, keine Beschreibungs- oder Beitragssnippets. Vorschläge verwenden aktuelle SQL-Sichtbarkeit, private/no-store, keine neue Freigabe, keine Speicherung oder neue Abhängigkeit.

### Lokale Suchhistorie (#568)

Standardmäßig aus; ausdrücklich aktivierbar auf der Suchseite. localStorage `rmarchiv.search-history.v1`, maximal zehn unterschiedliche Paare aus abgesendetem Suchbegriff (255 Unicode-Codepoints) und Kategorie. Nur native Header-/Suchseiten-Formularabsendungen, nicht getippte Vorschläge, direkte Detailnavigation oder besuchte URLs. Speichert keine Ergebnisdaten, Zeitstempel oder Kontokennung; Wiederaufruf über vorhandenen Such-POST mit aktueller Sichtbarkeit. Keine Kontosynchronisierung, sichtbarer Hinweis auf gemeinsam genutzte Browserprofile. Einzelne Löschung, alle löschen oder Deaktivieren (entfernt Schlüssel); Fokuswiederherstellung, Statusmeldung, tabübergreifende Aktualisierung und pageshow. Ungültige Zeilen ignorieren, korrupter/gesperrter Speicher mit sichtbarer Fehlermeldung und intakter Suche; keine unbestätigte Löschung behaupten. DOM-Textausgabe, DE/EN/ES, Classic/Modern, ohne JS keine Historienbedienelemente, normale Suche bleibt.

### Alias-Verwaltung (#570)

Berechtigungsgeprüfter Link auf Spiel-/Entwicklerdetail zu gemeinsamer, privater Blade-Verwaltungsseite. Entwürfe mit Name und interner Quellenangabe, explizite Vorschau Name → kanonischer Titel, getrennte Veröffentlichung und Widerruf; Bearbeiten macht unveröffentlicht. Status textlich, keine Löschaktion, zugängliche native Formulare und aufklappbarer paginierter interner Verlauf, eindeutige Labels, DE/EN/ES. Kein öffentlicher Quellen-/Audit-Export. Keine automatische Alias-Erzeugung.

### Tippfehlertoleranz (#571)

Bei ausschließlich unscharfen Treffern erscheint über der Ergebnisliste ein lokalisierter Texthinweis. Eingabe und URL bleiben unverändert, Suchvorschläge führen wie bisher zum kanonischen Eintrag, keine erfundene Korrektur oder automatische Umschreibung der Anfrage. Reguläre Treffer haben Vorrang. Keine neue visuelle Komponente oder Assetänderung.

### Screenshot-Lightbox (#574)

Gemeinsames Gallery-Panel auf Spieledetailseiten: Vorschau-Karussell mit lazy weiteren Bildern und Thumbnail-Markierung (aria-current), native Dialog-Lightbox per Bild/Original-Link; Original erst beim Öffnen, kein Upscale kleiner Originale, 1:1-Pixelansicht scrollbar, Auflösung/Position, Lade-/Fehlerstatus, vorher/nächster Screenshot (keine Annahme lückenloser Slots), Pfeiltasten, Escape und Fokus zurück zum Auslöser. Native Modalität statt eigener Focus-Trap. Im 1:1-Bildbereich bleiben Pfeile zum Scrollen, Navigationsbuttons erreichbar. Original-Link/No-JS-Liste als Fallback, Leerhinweis; Trailer ohne Screenshots weiterhin erreichbar, niemals automatisch eingebettet. DE/EN/ES, Modern/Classic, responsive Bedienelemente. Scoped axe-Prüfung ersetzt nicht die manuelle Accessibility-Abnahme.

### Spielversionen und Download-Aktionen (#575)

Versionspanel mit klarer Empfehlung (Vollversion nach Sprache und Datum, Regel sichtbar), primärem Downloadbutton nur bei empfohlener verfügbarer Version und weiteren sekundären Downloads. Typ/Version, Datum (ungültig unbekannt), Sprache, erfasste Größe/Format, Downloadzahl, lesbare Sperr-/Fehlstatus ohne tote Buttons. Aktuelle Gast-Downloads bleiben verfügbar, Legacy-Player nur als sekundärer unbestätigter Versuch mit Login-Hinweis. Anker #game-downloads bleibt erhalten, Header-Aktion ohne verfügbare Datei neutral. Management-Link nur nach bestehender Update-Policy. Gemeinsame Komponente, DE/EN/ES, Modern/Classic, mobile 44px Aktionen.

### Ähnliche Spiele (#576)

Abschnitt #game-related mit Navigationsanker, maximal sechs responsive Karten, Titel/Untertitel, echte lazy 240px Titelbilder oder neutraler lokaler Platzhalter, ein fokussierbarer Titel-Link pro Karte, konkrete gemeinsame Merkmale und sichtbare Rankingregel; expliziter Leerzustand statt beliebiger Empfehlungen. NSFW-Markierung bei opt-in, keine Download-/Player-Aktionen. Gemeinsame Tokens für Classic/Modern, DE/EN/ES.

### Detailabschnitte und Archivhistorie (#578)

Native Navigationsanker für Übersicht, Downloads, Beschreibung, Auszeichnungen/Mitwirkende, Kompatibilität, ähnliche Spiele, Archivhistorie und Kommentare; vorhandene IDs erhalten. Fokusfähige Ziele mit tabindex=-1 und Scrollabstand, keine JS-Pflicht oder versteckte Tabs. Kompakte Historienvorschau bis 3 Einträge mit Zeit/Änderungslabels, expliziter Leerzustand, Link zur vollständigen vorhandenen History für sichtbare Spiele. Kompatibilitätsangaben in übersichtlicher Metadatengruppe; unbekannt ist kein Fehler und kein Kompatibilitätsversprechen. DE/EN/ES, beide Themes.

### Historische Links und Teilen (#579)

Zwei native Detailabschnitte #game-links/#game-share, zehn Navigationsanker, historische Herkunft und Hostname, sichtbarer Hinweis auf ungeprüfte Erreichbarkeit/Inhalte/Betreiber, sichere externe Links im neuen Tab mit noreferrer, ungültige Einträge neutral ohne Link. Share-URL readonly und ohne Query, Kopieren bei vorhandener Clipboard-API mit Live-Status und manuellem Fallback (auch ohne JS). Keine öffentlichen NSFW-Share-Inhalte. Vorhandener Popularitätshinweis bleibt im Share-Abschnitt für öffentliche Spiele. DE/EN/ES, beide Themes.

### Bewertungen und Kommentare (#580)

Eigenständiger Abschnitt #game-reviews mit positiver/negativer Stimmenzahl, sichtbarer Regel zur jüngsten gültigen Stimme, älteren Texten mit historischer Kennzeichnung und separater Review-Form (Radio-Auswahl, optionaler Markdown-Text). Bereits bewertete Nutzer erhalten Status statt zweitem Formular; Gast Login-Hinweis. Normale Kommentare im bisherigen #game-comments mit bestehendem Markdown-Editor, ohne Bewertungsradio. Gemeinsame Beitragskomponente mit c-ID-Ankern, Profil-/Report-Zugang, Zeitangaben und leerem Reviewtext-Fallback. Anzeige der Prozentwerte aus derselben aktuellen Stimmauswertung, keine 50 Prozent ohne Stimmen. DE/EN/ES und Classic/Modern.

### Nutzerkorrektur Daumenbewertungen (#581)

Ersetzt optionalen Review-Text aus #580: zwei direkt absendende Daumen-hoch-/Daumen-runter-Buttons, kein Bewertungs-Textfeld. Bewertungsbereich nur Stimmen und deren Status, Kommentarbereich enthält sämtliche historischen Texte (auch ursprünglich mit Vote), keine leeren Kommentare bei reinen Stimmen. Keine doppelte Textdarstellung oder doppelte HTML-ID. Bestehende Kommentar- und Reportlinks bleiben erhalten.

### Private Spielebibliothek (#586)

Account-Menü und Detail-Aktion führen in private Bibliothek bzw. separates Bearbeitungsformular. Übersichts-Karten mit Statuszählungen, Favoriten, Titel-/Status-/Favoritenfilter, Sortierung nach Änderungsdatum, paginierte Einträge, klare Empty States. Notizen ausschließlich privat und als Plaintext. Verborgene Spiele neutral als nicht verfügbar mit eigener ID; keine Katalogmetadaten oder Edit-Link. JSON-Export explizit, Remove mit aufklappbarer Bestätigung, Archivspiel bleibt erhalten. DE/EN/ES, native Formulare, Modern/Classic. Keine erfundenen Spielzeit-/Save-/Weiterspielen-Angaben; weitere Grid/List-Aktionen folgen.

### Bibliotheks-Schnellaktionen (#587)

Auf Hauptkatalog List/Grid und Detail identische kompakte Favoriten-Schaltfläche mit aria-pressed, Status-Select und Speichern, explizite beschriftete native POST-Formulare und 44px Mindesthöhe. Statusmeldung und Rückkehr zum Spielanker bei Erhalt von Filter/Sortierung/Ansicht/Seite. Persönliche Notizen bleiben im privaten Bearbeitungsbereich. Gäste sehen keine Schnellaktionen. Modern/Classic, vorhandene DE/EN/ES-Bezeichnungen.

### Gespeicherte Spielstände (#588)

Private Bibliothekskarten zeigen vorhandene Speicherplätze und Versionsanzahl, tatsächliche letzte Änderung des Spielstands, exakte Dateiversion und Link zur Spielstandverwaltung; bei fehlenden Saves klarer Leerzustand. Zurückgezogene/gesperrte Versionen neutral kennzeichnen, keine Play-/Resume-Schaltfläche ohne geprüfte Kompatibilität. Datum nicht als letzte Spielaktivität ausgeben. Verborgene Spiele erhalten keine Katalog-/Save-Metadaten. DE/EN/ES, Modern/Classic.

### Sammlungssichtbarkeit (#589)

Neue Sammlung mit eindeutigem Privat-/Öffentlich-Select (privat vorausgewählt), Erklärung des Profils/öffentlicher URL. Eigene Übersicht kennzeichnet Status, Detail bietet separaten Sichtbarkeitswechsel mit ausdrücklicher Bestätigung und Hinweis auf freigegebene Titel/Texte/Bilder/Spiele. Alte öffentliche Listen weiterhin über dieselbe URL erreichbar, private Ziele 404 für Fremde, keine privaten Profil-Einträge. DE/EN/ES, Modern/Classic. Weiterer Listen-Editor und Reihenfolge folgen.

### Sammlungseditor (#590)

Owner-Aktion Bearbeiten in eigener Sammlungsübersicht und Detail. Separater Titel-/Markdown-Editor mit bestehenden Uploads und Cancel/Rückkehr, Sichtbarkeit ausdrücklich unverändert, Statusmeldung nach Save. Validierungsfehler im privaten Formular mit begrenztem Draft statt Session-Flash; veralteter Zustand 409 mit Hinweis auf erneutes Öffnen. DE/EN/ES, Modern/Classic, native Formularübermittlung. Reihenfolge folgt separat.

### Individuelle Sammlungsreihenfolge (#592)

Native beschriftete Auf-/Ab-Aktionen ausschließlich für Eigentümer und vorhandene sichtbare Nachbarn, Tastatur bedienbar, 44px Mindesthöhe. Statusmeldung nach Save, bei geänderter Reihenfolge 409 mit Hinweis auf erneutes Laden. Verborgene Spiele werden nicht zur Sortierung eingeblendet. Web zeigt historische Duplikate weiterhin einmal, ohne deren Daten zu entfernen. DE/EN/ES, Modern/Classic, keine Drag-and-drop-Pflicht.
