# Übergabe P01-06 — Autorisierte DEV-Abschlussabnahme (#455, #396)

Datum 2026-12-02. AGENTS, ROADMAP, WORKFLOW, ARCHITECTURE, DESIGN, QUALITY, TESTING, ADR-0007 und vorherige Übergaben geprüft. Ausgang dev bfa41eaa, sauber und synchron. Der jüngste spätere UI-CI-Lauf 46988727421 scheiterte an einer Savegame-Testassertion (#538); getrennte Korrektur d409acde gepusht. Neue Gesamt-CI noch offen; kein Gate dadurch freigegeben.

## Neu erbrachter Nachweis

Der Nutzer hat ein separates autorisiertes DEV-QA-Konto mit Owner-Rolle bereitgestellt. Reproduzierbares Skript scripts/dev-session-browser.cjs ausschließlich für https://dev.rmarchiv.de; Playwright 1.56.1 im temporären Chromium-Container, reguläre TLS-Zertifikatsprüfung, alle fremden Origins blockiert. Zugangsdaten werden nur aus einer außerhalb des Repositorys bereitgestellten schreibgeschützt gemounteten JSON-Datei innerhalb des Testcontainers eingelesen. Keine Ausgabe von Zugangsdaten, Cookie-Werten, HTML, Session-IDs oder Fehlermeldungsdetails. Keine Übertragung an GitHub/CI, keine personenbezogenen Daten erfasst. Kein Bestandsinhalt verändert, lediglich normale Authentifizierung/Abmeldung des QA-Kontos; keine Destruktivtests auf DEV. Browsercontainer und temporäres Hilfsskript entfernt.

Erfolgreich geprüft:
- Aufruf der geschützten Spielstandverwaltung als Gast: Redirect auf HTTPS-Login. Korrektes host-only Secure/HttpOnly-Session-Cookie; synthetisches ungültiges Legacy-Cookie hat keinen Einfluss.
- Realer Login mit Remember-me und Rückleitung auf ursprünglich angeforderte geschützte Seite; Reload HTTP 200, noindex und private Cache-Control; getrenntes host-only Secure/HttpOnly-Remember-me-Cookie.
- Sichtbare Spielstandübersicht in 320/390/768/1024/1440 px, Classic und Modern, alle zehn Kombinationen ohne horizontalen Dokumentüberlauf.
- Replay des vor Login ausgestellten Gast-Cookies in separatem Browserkontext bleibt Gast; Entfernen allein des Session-Cookies stellt die Session per Remember-me wieder her.
- Logout ohne CSRF wird mit HTTP 419 abgewiesen; tatsächlicher Logout über gerendertes POST-Formular, anschließender geschützter Aufruf wieder Login. Früheres Remember-me-Cookie kann nicht erneut authentifizieren.
- JS-Syntaxprüfung und git diff --check bestanden. Keine Anwendungslaufzeit-, Schema-, Asset- oder Dependency-Änderung.

## Paketabnahme und Grenzen

Die übrigen Kriterien sind im [bisherigen Abschlussreview](2026-12-02-P01-06-proxy-final-check.md) nachgewiesen: 13/13 Kernseiten, 8/8 Fehlerseiten, 3 Locales, HTTPS-Canonical/Title/noindex/Telemetrie, Live-Proxy-IP-/Spoofing-Test, Drittinhalte und Sitemap; alle zugeordneten übrigen Teilissues geschlossen. Paketbezogene isolierte CI 46786926705 und 46787517613 vollständig success (189 Tests/3072 Assertions, echte HTTPS-Session inkl. CSRF, Replay und Remember-me). Der bisher einzig fehlende autorisierte DEV-Session-Nachweis ist nun erfüllt. P01-06 DONE (4/54), #455/#396 nach geprüftem Push schließen. Der separate UI-CI-Fehler und neue Gesamt-CI sind in P02-04 nachzuverfolgen, nicht als grün ausgeben. P01-04/P01-05/P01-07 bleiben BLOCKED und P01-08 nicht freigegeben. Keine Produktionsabnahme, kein Produktionszugriff und kein Rollout; mögliche alte Parent-Domain-Cookies anderer Installationen bleiben ein separat zu prüfender Produktions-Rolloutpunkt. Vollständige kanalübergreifende Visibility-/Medienprüfung gehört weiterhin zu P01-05. Externe Provider-/Backup-/Player-Integration nicht als geprüft ausgeben.

## Reproduktion / Fortsetzung

Playwright 1.56.1 in temporärem Browsercontainer (siehe TESTING.md und P01-02-Browser-Handoff). Skript dorthin kopieren, autorisierte DEV-QA-Zugangsdaten ausschließlich als separate schreibgeschützte JSON-Datei außerhalb des Repositorys mounten; node dev-session-browser.cjs <Pfad innerhalb des Containers>. Keine Ausgabe oder Veröffentlichung von Zugangsdaten. Das Skript meldet ausschließlich feste Phasen-/Ergebnisnamen. Nach Abschluss Container entfernen. Nur QA-Konto benutzen, keine persönlichen oder Produktionskonten. Rückrollpfad: gezielter Revert des Test-/Doku-Commits; bestehende Sicherheitsgrenzen nicht zurücknehmen. Nächster Schritt: CI zu d409acde bzw. Folgecommit auswerten, #536/#537/#538 nur bei belegter Gesamt-CI abschließen; ursprünglichen unabhängigen UI-Plan nach ADR-0007 fortsetzen und verbleibende Gate-Abhängigkeiten respektieren.
