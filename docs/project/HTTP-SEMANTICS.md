# HTTP-Methoden, CSRF und verbleibende GET-Nebenwirkungen (P01-03)

Stand: 2026-12-01. Gilt für den Dev-Stand, keine Freigabe für Produktion.

## Verbindlicher Vertrag

GET/HEAD dürfen keine fachlichen Schreibaktionen für Konten, Rechte, Listen, Moderation, Katalog, Archive, Forum, Spielstände oder Spielzeit auslösen. POST/PUT/PATCH/DELETE im Web verwenden Laravel-CSRF und die jeweilige serverseitige Authentifizierung/Policy/Validierung. Alte GET-Schreib-URLs bleiben als POST-URLs erhalten und liefern bei GET/HEAD 405, statt eine Aktion durchzuführen; Clients müssen Methode und CSRF anpassen. Logout benutzt die vorhandene Auth-POST-Route. Die nicht implementierten Spielzeitmethoden melden weiterhin 501; ihre Funktion ist P04-04 (#413). Debug-Schalter nur in isoliertem testing. Remark-Redirect ist keine Notizspeicherung (#461).

- API-Verträge bleiben getrennt: Dingo-API mit Token für private/mutierende Endpunkte, ohne Browser-CSRF als Ersatz für API-Authentifizierung. Öffentliche Katalog-API lesend. Die Web-CSRF-Ausnahmen sind exakt der Backup-Service und Telegram-Webhook mit eigener Dienst-Authentifizierung; keine Wildcards. Attachment und Player-Webrouten haben keine pauschale Ausnahme.
- Bestandsschutz: der serverseitige Methodenschutz gilt unabhängig von JS/HTML. Native Formulare mit Token und bestehender Policy; tatsächliche Form-POSTs in Chromium geprüft, fehlende/falsche Tokens und alte GET/HEAD-Aufrufe im Featuretest. Archivdatei-Löschen hat keine neu geschaffene UI und wird isoliert serverseitig getestet; endgültiger Lösch-/Originalerhalt-Workflow #462. Debug-Fixture-Formulare nur isoliert. Kein unimplementiertes Feature wird als vollständig ausgegeben.

## Klassifikation verbleibender GET-/HEAD-Nebenwirkungen

| Bereich | Erlaubte Nebenwirkung / Grenze |
|---|---|
| Spielansicht | GET zählt Ansichten vorhandener Spiele; HEAD zählt nicht. Unbekannte ID 404 vor Telemetrie. |
| Katalogdarstellung | Expliziter GET mit view=list/grid darf ausschließlich den lokalen Darstellungs-Cookie setzen (Secure, HttpOnly, SameSite=Lax, Pfad /games), HEAD nicht. Keine Konto-/Katalog-/Archivänderung, Response private/no-store. |
| Öffentliche Downloads | GET einer gültigen, berechtigten Datei zählt Download und ggf. eigenen Downloadlog. HEAD zählt nicht. Hash-/Player- und Backup-Auslieferung ohne Downloadzählung. |
| Forum | Bestehende eigene Lesemarkierung nur bei GET einer angezeigten nichtleeren Seite; kein Schreiben durch HEAD, Pagination-Redirect oder leere Seite. POST-Erstellung setzt eigene Markierung wie bisher. |
| Private Nachrichten | Eigene Lesemarkierung nur bei GET einer angezeigten nichtleeren Seite für berechtigte aktive Teilnehmer. HEAD, Pagination-Redirect und API-Leseendpunkte markieren nicht gelesen. Antworten können eigene Markierung setzen. |
| Online-Präsenz | Bestehende Präsenztelemetrie aus gerendertem Layout nur bei tatsächlichem GET für angemeldeten Benutzer. Öffentliche Ortsklassifikation bleibt. |
| API-Token | Nutzungstelemetrie ausschließlich nach erfolgreicher Authentifizierung und nicht bei HEAD. Keine Änderung von Token oder Berechtigungen bei Leseaufruf. |
| OIDC | Bewusste Protokoll-Ausnahme: GET startet Authentifizierungsfluss bzw. verarbeitet Callback, prüft einmaligen State/Nonce und signierte Identität. HEAD erhält 405 ohne den Flow zu starten oder State zu verbrauchen. Provider-/Session-/Linking-Abnahme P01-05 (#453). |
| Sitzung und CAPTCHA | Framework-Session, vorherige URL, Cookies, CSRF-Initialisierung, CAPTCHA-Challenge und Rate-Limit sind Sitzungs-/Sicherheitsmechanismen, keine fachlichen Schreibaktionen. Vollständige Session-/Proxy-/Redirect-Prüfung P01-05/06 (#453, #455). |
| Abgeleitete Daten | Cache-Befüllung/Invalidierung, regenerierbare Thumbnail-Dateien und Cache-Revalidierung dienen ausschließlich der Leseauslieferung; keine Änderung von Archivoriginalen durch GET/HEAD. Grenzen/Datei- und Player-Sicherheit P01-04, Cache-/Performance-Review P01-05/07. |
| Sonstige Lese-/Legacy-Pfade | Formdarstellung (inkl. Event-Registrierung), Upload-Session/Thumbnail-Lesen, öffentliche Katalog-/Metadaten-/Sitemap-Routen, private Datenabfragen und Player-Dateiauslieferung bleiben lesend; nicht mit einer vollständigen Datei-, Sichtbarkeits- oder Legacy-Client-Freigabe verwechseln. |

Diese vorhandenen Lese-Nebenwirkungen werden bewusst erhalten, um Lesemarkierungen, Statistiken und Protokollkompatibilität nicht zu verlieren. Keine zusätzlichen fachlichen GET-Mutationen freigegeben. Keine neue Telemetrie eingeführt.

## Abnahme und Regressionen

- [ACCESS-MATRIX.md](ACCESS-MATRIX.md): 243 Web-/Framework- und 70 API-Routen, 313/313 abgeglichen. RouteInventoryTest vergleicht Methode, URI und Controller-Aktion beider Runtime-Inventare mit den dokumentierten Zeilen; CI scheitert bei Abweichungen.
- HttpMutationTest erzwingt echte CSRF-Prüfung auch in PHPUnit; HTTP 405/419/403/404 und erfolgreiche berechtigte Aktionen, Persistenz und gerenderte Formulare. HttpReadSemanticsTest und AuthenticationRegressionTest sichern HEAD-Verhalten und Lesemarkierungen ab.
- Browser: scripts/browser-fixtures.php und scripts/browser-access.cjs, nur isolierte synthetische Konten/DB/Storage. Reproduktion gemäß [Browser-Handoff](handoffs/2026-12-01-P01-02-browser-acceptance.md); aktueller Umfang zusätzlich 19 reale Formular-POSTs, Login und Listendialog in fünf Viewports. Echte Dev-Gastbrowserprüfung; keine authentifizierten Live-Konten verwendet.
- Gesamt 102 Tests/1147 Assertions erfolgreich. Aktuelle CI/Status siehe [STATUS.md](STATUS.md) und #448/#464/#393. Paketabschluss erst nach grüner Remote-CI.

Weitere Fachfunktionen, tatsächliche externe Client-/Provider-Integrationen, vollständige responsive Überarbeitung, Datenschutz und Release-Gate bleiben gemäß den bestehenden Folgepaketen offen.
