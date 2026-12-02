# Übergabe P02-04 — Logo-Abstimmung und Verwaltung (#539)

Ausgang d5682295, dev sauber und synchron. AGENTS, STATUS, WORKFLOW, Architektur, DESIGN, QUALITY, ROADMAP, ADR-0007 und letzten Handoff geprüft. P01-06 bleibt DONE, weitere Gates unverändert.

## CI-Restfehler

CI 46990796759 und 46991008257 failure; letzterer 242 Tests/4895 Assertions, Worker und beide Audits erfolgreich. Browser-Export nutzte APIRequestContext, das die Chromium-Loopback-DNS-Regel nicht erbt; Verbindung zum öffentlichen Hostport scheiterte. Jetzt ausschließlich Browser-fetch an denselben Origin, Redirect-Ablehnung und unveränderter exakter Bytevergleich beider Exporte. Keine Änderung der Savegame-Anwendungslogik. #536/#537/#538 offen bis erfolgreicher Gesamt-CI.

## Umsetzung #539

Vor Umsetzung Issue angelegt. Logo-Abstimmung mit gemeinsamem Seitenkopf, Bild, Titel und Autor, zwei nativen beschrifteten POST-Buttons und Leerzustand; Logo-Einreichung verlinkt. Verwaltung mit Karten, realen aggregierten positiven/negativen Stimmen aus nicht gelöschten Votes, 24 Logos je Seite, stabiler Reihenfolge und bestätigter bestehender SoftDelete-Aktion. Bootstrap-Pagination nach mobilem Overflow korrigiert. de/en/es, keine Schema-, Rechte-, Storage- oder Uploadänderung, bestehender Obyx-/Vote-Vertrag bleibt unverändert. Keine neuen Assets erforderlich.

## Nachweise / Rest

DEV: PHP-Lint Controller, Model, Tests, Fixture und drei Sprachdateien grün, view:cache und PHP-Lint aller 237 kompilierten Views, view:clear. JS-Syntaxprüfungen erfolgreich. Autorisierter Chromium 1.56.1: Gast-Redirect, Login, beide Seiten HTTP 200, sichtbare Logo-Vorschau und zwei Vote-Aktionen (falls verfügbar), 24 Admin-Karten mit Stimmen und Bestätigung, Tastaturöffnung der Bestätigung, 320/390/768/1024/1440 Classic/Modern (20 Kombinationen). Erster Lauf zeigte 6px Überlauf bei 320 Classic wegen Tailwind-Pagination, Umstellung auf vorhandene Bootstrap-Pagination, zwei vollständige Wiederholungen grün. Keine Stimmen abgegeben und keine Logos gelöscht auf DEV. Browsercontainer entfernt. Reproduzierbar mit scripts/dev-logo-browser.cjs und ausschließlich lokal bereitgestellter QA-Credential-Datei, wie bei DEV-Session-Skript; keine Geheimnisse in Ausgabe/Repo.

Isolierte Featuretests prüfen Vote-Karte/Leerzustand, Admin-Rechte, aktiven Stimmenzähler (gelöschte Stimme ausgeschlossen) und SoftDelete. Browser-Fixture mit separater Logo-Admin-Berechtigung, realer synthetischer Upload/Vote/Entfernung und 30 Layoutkombinationen ergänzt. Neue isolierte CI noch nicht ausgeführt, keine lokale destruktive Suite gegen DEV. #539 offen bis CI. Nächster Schritt: CI auswerten, #536/#537/#538/#539 nur nach belegter Abnahme schließen; Historie, Benutzer-/Adminansichten, Übersetzung und weitere UI-Arbeit nach ADR-0007. Rückrollpfad gezielter Revert und view:clear, keine Migration. Keine Produktion.
