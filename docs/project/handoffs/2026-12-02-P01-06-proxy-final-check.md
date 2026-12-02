# Übergabe P01-06 — Live-Proxy-Nachweis und isolierte Browser-Session-Abnahme (#455)

Datum 2026-12-02, Ausgangsrevision 7a9e41d1, Branch dev sauber. CI 46785167395 vollständig success, vorher 189 Tests/3072 Assertions. #503/#504 geschlossen. Parent #396 IN_PROGRESS.

## Live-Proxy-Abnahme

- DEV-Session-Treiber database, Session-Tabelle sessions, expliziter statischer Proxy, korrekter APP_URL geprüft. Zwei reguläre anonyme GET /login über tatsächlichen öffentlichen DEV-HTTPS-Proxy, jeweils eigene zufällige 128-bit User-Agent-Markierung; zweite Anfrage mit falscher TEST-NET-Client-IP und widersprüchlichen Forwarded-Proto/Host-Headern. Beide HTTP 200.
- scripts/dev-proxy-session-probe.php ist CLI-only, prüft erwartete DEV-Konfiguration und liest ausschließlich zwei exakt markierte anonyme Session-Zeilen der letzten fünf Minuten. Alle vier Prüfwerte true: genau zwei frische anonyme Sessions, gültige IP, nicht Proxy-IP, beide identische IP und nicht die vorgegebene falsche IP. Keine Session-ID, Cookie-Werte, Payload, IP-Adresse oder echte Kontodaten ausgegeben. Kein neuer öffentlicher Endpunkt, keine Schemaänderung; normale anonyme Sessions laufen wie üblich ab.
- Reproduktion: zufällige 32-stellige Hex-Markierung erzeugen, curl mit User-Agent RMArchiv-Proxy-Probe-<Markierung>-normal bzw. -spoof (zweiter Request zusätzlich X-Forwarded-For: 198.51.100.77, X-Forwarded-Proto: http und X-Forwarded-Host: other.invalid). Unmittelbar danach im DEV-Webcontainer php /var/www/scripts/dev-proxy-session-probe.php <Markierung>. Nur Bool-Ausgabe; bei abweichender Quell-IP, fehlender Session oder abweichender Konfiguration abbrechen, nicht auf fremde Sessions erweitern.

## Isolierte Browser-Regression

- Neue CI-Stufe nach bestehender PHPUnit-Suite. Ausschließlich GitHub-Runner und seine synthetische DB, Test-Bootstrap-Guard plus explizite CI-/DB-/APP_URL-/Mail-/OIDC-/Session-Guards, leere Users-Tabelle vorausgesetzt. Ein synthetisches Konto und Spiel, keine echten DEV-Konten. Loopback-only PHP-HTTP und TLS-Testproxy mit festem Host, erzeugtem Testzertifikat, vorgegebenem Forwarded-For/Proto. Chromium mit lokaler Namensauflösung, alle anderen Origins blockiert, vor Credential-Eingabe Proxy-Marker prüfen. Temporäre Prozesse/Dateien nur auf wegwerfbarem Runner. Kein neuer Laufzeit-Dependency; Playwright 1.56.1 im Runner-Temp.
- Browser-Skript prüft tatsächliche HTTPS-Weiterleitung zum Login und zurück zur ursprünglich angeforderten geschützten Seite, host-only Secure/HttpOnly-Cookies, CSRF-Negativfälle, Session-Replay vor Login, echte Remember-me-Wiederherstellung nach Entfernen nur des Session-Cookies, Logout und Verwerfung früherer Remember-me-Cookies. Kein Cookie-Wert ausgegeben. PHP-Lint und Diff-Prüfung grün. Neuer CI-Lauf noch ausstehend; erst nach belegtem Erfolg als bestanden dokumentieren. Lokale isolierte Test-DB-Startblockade nicht umgangen.
- Die synthetische Browser-Regression ersetzt nicht die echte authentifizierte Live-Integration mit einem autorisierten Konto. Diese bleibt im konkreten #455-Abnahmevertrag sowie #457 offen, keine echten Zugangsdaten oder privilegierte Testkonten auf DEV angelegt. Bestehende Parent-Domain-Alt-Cookies anderer Installationen weiterhin nur durch separat freigegebenen Produktionsrollout vollständig browserseitig isolierbar.

## Fortsetzung / Rückrollpfad

CI prüfen und ggf. Browser-Test korrigieren. P01-06-Gesamtprüfung gegen ursprünglichen Phasenplan durchführen, fehlende echte autorisierte Session-Abnahme nicht als erledigt markieren. #455 und #396 bleiben offen; P01-04 BLOCKED. P01-05-Sichtbarkeit nicht vorwegnehmen. Keine Produktionsfreigabe. Gezielter Revert der reinen Test-/Doku-Dateien und CI-Stufe möglich; bestehende Proxy-/Cookie-Korrektur nicht zurücknehmen. Kein Laufzeit- oder Schema-Update.

## Erste CI und Korrektur

CI 46786337644: PHPUnit success (vorher 189/3072), rar-worker success; neue Browser-Stufe nicht bestanden: Fixture-Schutzprüfung schlug fehl (Laravel verwendet effektiv mail.default aus MAIL_MAILER statt nur MAIL_DRIVER); nachfolgend Playwright 1.56.1 unterstützt den neuen ubuntu-latest-Runner Ubuntu 26.04 nicht. Verify-Runner auf unterstütztes ubuntu-24.04 festgelegt, MAIL_MAILER=array zusätzlich gesetzt, explizite Guard-Exitcodes und Erfolgsmeldungsprüfung vor Browserstart ergänzt. Keine Guard-Abschwächung. Neuer CI-Lauf ausstehend. Live-Gesamt-Smoke: 13 reguläre Seiten HTTP 200, ungültiges Spiel 404; 14/14 genau ein Title, HTTPS-Canonical, lang=en, noindex, kein Produktions-Matomo/Stacktrace. Chromium-Gastprüfung Login bei 320/390/768/1024/1440 px ohne Overflow, fünf Live-Kernseiten 200. Keine echten Konten verändert. Browsercontainer entfernt.

## Gesamtprüfung des ursprünglichen P01-06-Vertrags

| Kriterium | Beleg / Ergebnis |
|---|---|
| Fehlende Objekte und sichere Fehlerausgabe | Chromium live 8/8 fehlende IDs (Spiel, Entwickler, Maker, Ressource, News, Nutzer, Forumthread, Tag) 404 mit noindex, genau einem Title und HTTPS-Canonical, ohne Stacktrace. Gelöschte Objekte zusätzlich in bestehender CI-/Katalog-/Sitemap-Abnahme, vollständige kanalübergreifende Sichtbarkeit P01-05. |
| Sortier-/Filterwerte und Null-Beziehungen | #502 abgeschlossen, CI 46777453532, echte DEV-Prüfungen; #456 Schema in CI 46777921133. |
| HTTPS und Proxy-Grenze | #455 Featuretests CI 46780319267, Live-Redirects und aktuelle 2-Request-Session-IP-/Spoofing-Prüfung grün. |
| Canonical, Title, Locale, Telemetrie | Aktualisiertes scripts/browser-access.cjs: 13/13 Kernseiten 200, 8/8 Fehlerseiten 404, je noindex/HTTPS-Canonical/ein Title/keine Produktions-Matomo- oder Stacktrace-Ausgabe. Drei Browser-Sprachvarianten de-DE/en-US/es-ES mit korrektem HTML-lang und OG-Locale; Login 320/390/768/1024/1440 px ohne Overflow. |
| Drittinhalte und Sitemap | #503/#504 geschlossen nach CI 46783113109 und Chromium-Abnahme bei fünf Größen. |
| Authentifizierte Session | Synthetische Featuretests CI 46780319267 grün, echte isolierte HTTPS-Browser-CI 46786926705 nach Runner-/Mailer-Korrektur ausstehend; reale autorisierte DEV-Session und Produktions-Alt-Cookie-Rollout nicht behauptet. |

Keine Produktionsabnahme. Die erweiterte Gastprüfung wurde im temporären Chromium-Container vollständig ausgeführt, externe Requests abgefangen, Container entfernt. Wiederholbar mit bestehendem Browser-Runbook; Live-Zweig von scripts/browser-access.cjs auf https://dev.rmarchiv.de. CI-Verifikation des letzten Implementierungsstands entscheidet über weitere Freigabe. Keine Änderungen an der Anwendungslaufzeit durch diese Prüfskripte.

## CI-Abnahme und Blockerentscheidung

CI 46786926705 (40849c4b) und 46787517613 (8f4e244d) vollständig success. Letzter Verify-Log: PHPUnit 189 Tests/3072 Assertions, echte Chromium-HTTPS-Regression Login, intended redirect, CSRF, Gast-Session-Replay, Remember-me-Wiederherstellung und Logout erfolgreich. Kein weiterer CI-Umstieg erforderlich. Autorisierte Anmeldung über den realen DEV-Ingress weiterhin nicht belegt; keine neuen öffentlich erreichbaren Testkonten. #455/#396 offen, P01-06 BLOCKED statt weiterer redundanter Ersatzprüfungen. Legacy-Parent-Domain-Cookies bleiben separat freizugebender Produktionsschritt. Gemäß ADR-0007 unabhängige P01-05-OIDC-Teilaufgabe #505 beginnen, P01-04-Abnahmeabhängigkeit bleibt bestehen.
