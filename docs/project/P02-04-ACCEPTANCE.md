# P02-04 — Abnahmematrix der redaktionellen Detail- und Formularmuster

Stand 2026-12-03, Ausgang eaaa3223; #402 / #549. Maßstab: [Phase 02](phases/02-ui-navigation.md), [DESIGN](DESIGN.md), [QUALITY](QUALITY.md), [ADR-0007](decisions/0007-pragmatic-program-scope.md). **IN_PROGRESS**, keine Gate-Freigabe. Statusangaben unten beziehen sich auf konkrete Nachweise, nicht auf vollständige WCAG-/Release-Freigabe.

## Kriterien und Nachweise

| Kriterium | Belegt | Rest / Entscheidung |
|---|---|---|
| Gemeinsamer Seitenrahmen, 82rem, Abstände und Theme | #516, #517, #518, #519, gemeinsame page-heading/state/field und Styles, Handoffs; 320–1440px in beiden Themes pro Teilpaket | Querschnitts-Visueller Review und Zoom 200% aller repräsentativen Seitentypen |
| Login, Registrierung, Passwort-Reset und Einstellungen | #509, #519; browser-auth-forms.cjs, Session-Browser, DesignSystemTest | Vollständige sprach- und rollenübergreifende Abnahme; externe OIDC-Freigabe gehört P01-05 |
| Spiel-Detail, Aktionen, Galerie und Formular | #517, #534–536, #540; browser-game-detail.cjs prüft native Fragmentlinks und Browser-Zurück, Session-Browser prüft Einreichung/Relationen/Screenshot-Galerie/Versionen | Native Abschnitte statt ausgeblendeter JS-Tabpanels: URL-Fragmente und Verlauf bleiben ohne JS nutzbar. Vollständige Galerie-/Aktionstiefe bei P03-04, Spielbarkeit separat |
| Ressourcen und Editor | #518, #520, #546; reale DEV-Layouts, isolierte Ressourcenanlage, Kommentar/Bewertung in CI 47052801573 erfolgreich | #546 offen bis vollständige grüne CI, nicht neue fachliche Upload-Freigabe |
| Forum, News, private Nachrichten und Listen | #518, #519, #545; isolierte Kategorie-/Umfrageanlage, Editor/PN und Uploads, responsive Listen | Repräsentativer visueller/Screenreader- und Tastaturreview; kein Ausbau der fachlichen Bibliothek vor P04 |
| Gemeinsame Feldfehler/Werteerhalt, lesbare Tabellen, Zustände | #509, #520–545, Feature-/Browserregressionen; #550 gemeinsame Erfolgsrouten mit 70 DEV-Layout-/Sprachkombinationen | Neue CI für #550; alle alten Fälle mit echter Tastatur und Screenreader noch nicht vollständig abgenommen |
| DE/EN/ES | Neue Sprachdateien: 942 englische/spanische Werte auf Schlüsselparität, leere Werte und TODO geprüft, 0 Fehler. Neue automatische Prüfung für alle drei Sprachen. Erfolgsrouten in drei Browser-Sprachen | Allgemeiner Alt-Katalog app.php: 13 englische, 1 deutsche TODO-Zeile; statische Referenzsuche ohne Treffer für zwölf Alt-Keys, tatsächliche Verwendung und weitere fehlende Übersetzungen prüfen, keine komplette i18n-Freigabe. Rechtstexte deutsch gekennzeichnet |
| Fehlerseiten und Player-Hüllen | #548; 60 DEV-Layouts, echte HTTP 403/404/405/501, MV 503, kein Overflow; PHP 245 Tests/5178 Assertions in 47052801573 | Isolierter Player-Browser hatte falschen Testpfad, korrigiert auf /games/{id}/gamefiles; erneute CI. Engine/Spielbarkeit nicht geprüft, MV bleibt gesperrt |
| Sicherheits-/Datenschutz- und Funktionsregression | Bisherige Policies, CI/DEV-Prüfungen und Handoffs; keine destruktiven Tests auf DEV | #546/#548/#550 bis vollständige CI offen; Abhängigkeiten P02-01/P02-02 nicht DONE, keine Release-Freigabe |

## Inventar aktiver Seitengruppen

Abgleich per statischer Suche nach layouts.app, alten page-header/rmarchivtbl/errorbox-Mustern und Controller-/Routenreferenzen; kein Ersatz für vollständige Laufzeitinventur dynamischer Views.

| Gruppe | Vorhandene Teilnachweise |
|---|---|
| Startseite, Navigation, Design-Referenz | #508–516, #524; P02-01/02/03 separat |
| Spiele, Dateiversionen, Screenshot-Upload, Historie, Savegames | #517, #534–536, #538, #540 |
| Katalog, Maker, Entwickler, Suche, Tags, Archivlücken | #518, #523, #533, #544 |
| Ressourcen-Übersicht, Typ-/Kategorieansicht, Detail, Assistent | #518, #520, #546 |
| Forum, News, FAQ, Shoutbox, PN | #518, #519, #521, #522, #545 |
| Profile, Listen, Einstellungen, Mitglieder/Online/Aktivität, Kommentare | #518, #519, #541, #543 |
| Rollen/Rechte, Moderation, Meldungen, Logos | #532, #539, #542, #543 |
| Awards, CDC, Events, Mitmachen | #525, #526, #528, #531, #533 |
| Statistik, Informationsseiten, historische Jubiläumsseite | #545, #546; Rechtstextinhalt #547 separat |
| Auth, Erfolg, Fehler, Player | #509, #548, #550 |

Legacy-Befunde: index/_partials/latestcomments_game, index/thisistheend*, translate/index und translate/show haben keine statische aktive Renderreferenz gefunden; Waavi-Routen sind auskommentiert. Nicht reaktivieren oder löschen ohne dynamische Referenzprüfung. /reference ist DEV-Referenz, /data/onoff geschützter Testpfad; nicht als reguläre Produktfunktionen werten. Screenshot-Auslieferung ist Controller-Medienpfad, keine HTML-Detailansicht. Gemeinsame Erfolgsansicht war aktiv und wurde in #550 modernisiert; bestehende direkt aufrufbare Bestätigungs-URLs unverändert, direkter GET ist kein Nachweis einer Mutation.

## Verbleibende Schritte

1. Neue CI auswerten, #546/#548/#550 nach vollständigem Erfolg schließen; bei Fehlern konkrete Ursache bearbeiten.
2. Querschnitts-Audit repräsentativer Formulare/Details/Listen: 200% nativer Browserzoom, Fokus/ESC/Bedienung, eindeutige IDs/Labels, Kontrast, Screenreader-Nachweis, visuelle Stichproben ohne personenbezogene Screenshots im Repo. Alt-Katalog auf tatsächlich sichtbare fehlende Übersetzungen prüfen. Neue Befunde einzeln als Issues erfassen; keine pauschale WCAG-Freigabe. #549 offen bis belegter Abschluss.
3. P02-03-Restumfang (sicher nachgewiesene spielbare Auswahl) und P02-02-Restabnahme getrennt bewerten; P02-01 bleibt BLOCKED wegen P01-08. P02-04 erst DONE bei eigenen Kriterien und zulässiger Abhängigkeitsfreigabe. P02-05 und Produktion bleiben geschlossen.
4. #547 fachliche Überprüfung historischer Rechtstexte durch Betreiber; rechtliche Freigabe nicht aus Layouttests ableiten. Vollständige Laufzeit-/Performance-/Archivfreigaben bleiben P01/P08 bzw. P02-05 zugeordnet. Keine MV-Freischaltung.

GitHub-Inventar bei Erstellung: 31 erfasste Teilissues (26 geschlossen, 5 offen: #546, #547, #548, #549, #550); kein Prozentmaß für Paketfortschritt.

## Nachtrag: automatisierte Accessibility-Stichprobe (#551)

CI 47055216487 für 632c8692 vollständig erfolgreich, 246 Tests/9683 Assertions. #546/#548/#550 geschlossen. Reproduzierbar mit scripts/dev-a11y-browser.cjs, Playwright 1.56.1, axe-core 4.10.3 in kurzlebigem QA-Container, autorisierte Credentials read-only gemountet. 13 Gastseiten (Start, Katalog, Spiel, Suche, Ressourcen, Forum, News, Login, Registrierung, Statistik, Tags, FAQ, 404) und 7 Ownerseiten (Spielbearbeitung, Versionen, Rollen, Kategorieverwaltung, Ressourcenanlage, PN, Spielstände), je Modern/Classic bei 1280px. Vorher 88 Linkabgrenzungs-, 38 Zielgrößen-, 22 Kontrast-, je 2 ARIA-/Linknamen-/Bildalt-Befunde (154 Regel-/Knotenmeldungen, Mehrfachzählung je Seite möglich). Nach Korrekturen 40 Stichproben ohne automatisierte Verstöße oder doppelte IDs, 80 zusätzliche Reflow-Checks bei 640/320px ohne horizontalen Überlauf. 200% CSS-Zoom als ergänzender Proxy, kein nativer Browserzoom. axe incomplete bleibt: ARIA/Kontrast je 38 Stichproben, Linkabgrenzung/Formlabels/Zielgröße je 2. Keine vollständige WCAG-, Screenreader- oder visuelle Freigabe. Bild-CAPTCHA hat Zweck-Alttext, aber keine nachgewiesene nichtvisuelle Alternative (#552); bestehender Schutz unverändert. #551 offen bis neue CI. #549 bleibt offen. Keine echten Inhaltsänderungen, keine Screenshots personenbezogener Seiten gespeichert.

## Nachtrag: Sprachkatalog und sichtbare Restübersetzungen (#553)

CI 47056750931 für 3f5825f6 vollständig erfolgreich, 246 Tests/9687 Assertions, #551 geschlossen. Historischer app.php-Katalog: 14 TODO-Werte ersetzt, 26 fehlende Schlüssel ergänzt (DE 1, EN 5, ES 20). Read-only PHP-Vergleich: DE/EN/ES jeweils 532 nutzbare Schlüssel, 0 fehlende, 0 leere oder TODO-Werte. Explizite Ausnahmen LLH:obsolete (leerer historischer Container) und month.0 (bewusst leer); keine Löschung. Automatisierte Paritätsprüfung im DesignSystemTest. DEV-Browser-Stichprobe scripts/dev-i18n-browser.cjs: 16 Gast- und 9 Owner-Routen bei drei Browser-Sprachprofilen, 75 erfolgreiche Aufrufe, keine rohen erkannten Übersetzungsschlüssel/TODO-Texte in sichtbaren Texten oder beschriftenden Attributen. Gast-Sprache je Profil bestätigt; bestehende Owner-Sprache unverändert respektiert (kein Nachweis aller Owner-Sprachen). Keine inhaltliche Übersetzung von Benutzer- oder Rechtstexten. Keine vollständige sprachliche Qualitätsprüfung, keine echte Screenreader-/Zoom-Abnahme. #553 offen bis CI. #549/#552/#547 weiterhin offen.

## Nachtrag: betreuergeprüfte nichtvisuelle Registrierung (#552)

CI 47057993028 für c0687178 vollständig erfolgreich, 247 Tests/14477 Assertions, #553 geschlossen. Bild-CAPTCHA bleibt Standard. Alternative /register?method=assisted ist ohne JavaScript oder Bildinterpretation erreichbar. Der Betreiber prüft die Anfrage manuell und stellt nur für die geprüfte E-Mail-Adresse einen privaten Einmalcode aus. Kein öffentlicher Ausgabe-/Mailendpunkt, keine automatische Freigabe. Gemeinsame CSRF-/Honeypot-/Zeit-/Payload-/Standardrollenprüfung und ergänzendes POST-Rate-Limit. Speicherung nur als Code-Digest und gebundener Empfängerdigest, 24h Gültigkeit, atomarer Verbrauch unter Cache-Lock, nicht in Flash-Eingaben. Keine neue Migration. DEV 30 Layoutkombinationen, 6 axe-Audits ohne automatisierte Verstöße, JS-freie Navigation in DE/EN/ES, keine realen Registrierungen/Mails. Isolierte Feature- und Browserregression vorbereitet, CI ausstehend. DEV Mail-Treiber log, daher keine Zustellung über die Anwendung verifiziert oder vorgesehen. Betreiberablauf siehe [REGISTRATION-ASSISTANCE.md](REGISTRATION-ASSISTANCE.md). #552 bleibt offen bis CI und betrieblicher Bestätigung des tatsächlich betreuten Ablaufs; kein vollautomatischer gleichwertiger Alternativtest oder Screenreader-Nachweis behauptet. #549 bleibt offen.
