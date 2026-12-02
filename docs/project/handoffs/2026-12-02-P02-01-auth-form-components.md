# Übergabe P02-01 — gemeinsame Formularfelder und Statusanzeigen

Datum 2026-12-02. Ausgangsrevision 6b6637a8, dev sauber und origin/dev identisch. CI 46851069462 vollständig success (214 PHPUnit-Tests/3947 Assertions, Worker und isolierter HTTPS-Browser inklusive Theme-Persistenz). #508 geschlossen, #509 vor Umsetzung angelegt/in progress. Unabhängige UI-Arbeit nach ADR-0007, P01-08 unverändert nicht freigegeben.

## Umsetzung

- Gemeinsame Blade-Komponenten field/form-errors/status-badge mit eindeutigen Feldlabels, Hilfe/Fehler-IDs, aria-invalid/aria-describedby, escaped Ausgaben, skalaren alten Werten, Passwort niemals zurückgeschrieben, Challenge-Eingabe ohne restore. Statusbadges nutzen Tokenfarben, Icon und Text. DEV-Referenz zeigt normales und fehlerhaftes Feld sowie sechs Badges. Beide Themes gleiche Views, 44px Mindesthöhe Auth-Inputs/Buttons, responsive Formularbreite und umbruchfähige Aktionen.
- Login, Registrierung, Reset-Anforderung und Reset-Formular verwenden die Komponenten. Alte doppelte row_name-ID und ungültige verschachtelte Fehlerliste entfernt, veralteter Reset-Ausdruck email or old(email) durch Null-Coalescing und sichere Wiederherstellung ersetzt. Lokalisierte Überschriften, SSO-Text und Hilfen in de/en/es. Login-Email-Input semantisch type=email, alte Werte und remember-Checkbox bleiben erhalten. Keine serverseitige Änderung der Auth-, CAPTCHA-/Honeypot-, CSRF-, Token- oder Rollenlogik. Registrierung behält alle Felder und Limits, Reset behält bestehende serverseitige Validierung und Token. Keine DB- oder Dependencyänderung.
- Neue AuthFormDesignTest (3 Fälle): falscher Login mit altem Emailwert und verknüpftem Fehler, ungültige Registrierung ohne Rückgabe von Passwort/Challenge und mit Honeypot, echter synthetischer Reset inklusive Tokenverbrauch/Hash/Auth und Notification-Fake. Isolierter CI-HTTPS-Browser prüft zusätzlich falschen Login in Modern und anschließenden korrekten Login. Neue CI ausstehend. Keine echte E-Mail, Registrierung oder Passwortänderung auf DEV.

## Nachweise / Einschränkungen

- PHP-Lint 4 Dateien, Node-Syntaxchecks, npm run build erfolgreich, bestehende Warnungen unverändert, Vite-Assets übernommen, view:clear. 7 HTTP-Smokes /login, /register, /password/reset, /password/reset/synthetic-test-token, /design-system, /games, / jeweils 200. git diff --check grün.
- scripts/browser-auth-forms.cjs auf tatsächlichem DEV, Chromium 1.56.1, Drittanfragen und POST blockiert: vier Auth-Ansichten bei 320/390/768/1024/1440 in Classic und Modern, insgesamt 40 erfolgreiche Formularnavigationen. Formular-IDs eindeutig, sichtbare Eingaben beschriftet, CSRF vorhanden, mindestens 44px Eingabehöhe, Tastaturfokus, CAPTCHA/Honeypot und synthetischer Reset-Link korrekt, keine echten Daten eingegeben. DEV-Referenz Fehlerbezug und sechs Badges geprüft, drei Locales erfolgreich. Temporärer Container entfernt.
- 200%-CSS-Zoom-Simulation bei 1440px für beide Themes: Formulare bleiben im Viewport, alte Desktop-Navigation overflow (scrollWidth 2148 Classic, 2314 Modern bei clientWidth 1440), 8 Fälle dokumentiert. CSS zoom ist nicht gleich native Browserzoom-Mediaqueries; keine vollständige Zoom-/Screenreader-/WCAG-Abnahme. Navigationsbefund im bestehenden P02-02-Issue #400 verfolgen, nicht als bestandene globale Reflow-Prüfung werten.
- #509 und #399 bleiben bis CI und jeweiliger Abnahme offen. P02-01 IN_PROGRESS; vollständige Migration fachlicher Formulare in ursprünglichen P02-04/Folgepaketen. P01-04/05/06/07 BLOCKED; Gate P01-08 nicht freigegeben. Keine Produktionsänderungen.

## Fortsetzung / Rückrolle

Neue CI prüfen, konkrete Regressionen beheben. Danach unabhängige Header-/Navigationsteilaufgabe P02-02 nach ADR-0007 beginnen, insbesondere Reflow/Zoom, alte Ziele, Rollenmenüs und Tastatur; verbleibende vollständige Paket-/Accessibility-Abnahme belegen. Kein DONE ohne ursprüngliche Voraussetzungen. Rückrolle gezielter Commit-Revert, npm run build, view:clear; keine Schema- oder Authdatenänderung.

## CI-Abnahme

CI 46857091293 für 032b0112 vollständig success (217 Tests/4022 Assertions, isolierter HTTPS-Browser einschließlich Fehlerlogin). #509 geschlossen. CSS-Zoom-Reflow-Befund durch #510 erneut erfolgreich geprüft; vollständige native Zoom-/Screenreader- und P01-08-Gate-Abnahme offen. P02-01 BLOCKED, keine Freigabe. Unabhängige P02-02-Navigation gemäß ADR-0007 begonnen.
