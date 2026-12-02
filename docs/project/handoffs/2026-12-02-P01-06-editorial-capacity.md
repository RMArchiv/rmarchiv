# Übergabe P01-06 — News- und Kommentar-Speicherkapazität (#456)

Datum 2026-12-02. Ausgangsrevision e769e549, Branch dev. #502 Katalogänderungen waren beim Beginn der eigenen Implementierung vollständig committet; keine fremden Änderungen übernommen. Parent #396 bleibt IN_PROGRESS.

## Umsetzung und Vertrag

- Neue additive Kapazitätsmigration `2026_12_02_011100_align_editorial_content_capacity.php`. Historische News-Migration definiert zwei VARCHAR(255), aktuelle Validierung erlaubt jeweils bis 9999 Zeichen. Zu kleine VARCHAR-Spalten werden TEXT (65535 Bytes, ausreichend für 9999 utf8mb4-Zeichen); bestehende ausreichende VARCHAR-Spalten unverändert. Historische Kommentar-VARCHAR(5000/6000) werden LONGTEXT wie vorhandenes DEV-Schema. Bestehende Kollation und Nullbarkeit beibehalten. Keine Änderung der alten Migrationen, keine Änderung der Web-/API-Limits, keine Datenbereinigung.
- Neue Featuretests EditorialContentCapacityTest: News-Roundtrip mit 9991 mehrbyteigen Zeichen und gerendertem HTML, Abweisung über 9999 bzw. durch HTML-Escaping zu lang; Kommentare Web und API v3 mit 5000 Zeichen, negative Rohtext-/HTML-Limits, historischer Kommentar mit 12000 Zeichen speicherbar und LONGTEXT-Schema geprüft. Tests verwenden synthetische Fixtures, RefreshDatabase und vorhandene Test-Guards.
- DEV-Schema vor Ausführung per db:table geprüft: News VARCHAR(9999) und Kommentar LONGTEXT, jeweils NOT NULL. Effektiver DB-Host mariadb, Webcontainer ausschließlich im DEV-Netz, rmarchiv_db_dev mit Alias mariadb in demselben Netz. Datenbankname allein ist historisch und kein Isolationsnachweis. Nur diese neue Migration im DEV-Webcontainer ausgeführt: 2,21 ms erfolgreich, Batch 74. Bei diesem Schema kein ALTER und keine Umwandlung von Bestandsdaten. Keine zusätzliche Datenbank/Kopie. PHP-Lint beider Dateien erfolgreich, DEV /news und /games jeweils HTTP 200.
- Keine destruktiven PHPUnit-Tests im DEV-Webroot. Bekannte lokale Test-DB-Blockade nicht umgangen; neue Tests erst in isolierter GitHub-CI ausführen. Bis dahin #456 offen. Keine vollständige Live-Formularabnahme, keine Produktion.

## Fortsetzung / Rückrollpfad

CI des gemeinsamen Paketcommits und zuvor #502 prüfen. #456 erst schließen, wenn isolierte Regressionstests einschließlich frischer Migration bestanden sind. Falls CI fehlschlägt, Ursache korrigieren. Keine absichtliche Verkleinerung in down(): alte Anwendung bleibt mit größerer Kapazität kompatibel; Revert des Codes darf keine Spaltendaten kürzen. Auf anderen Installationen vor tatsächlichem ALTER Backup und DB-Schema prüfen. #455 Proxy-Vertrauensgrenze und authentifizierte Redirects, Drittinhalte/Consent, Sichtbarkeit/SEO und Browserabnahme bleiben offen. P01-04 weiterhin BLOCKED, DONE 3/52. Keine Produktionsfreigabe.

## CI-Nachtrag

CI 46777453532 (e769e549) und 46777921133 (dd2fa43a) beide vollständig success, PHPUnit success. #502 und #456 mit Evidenz geschlossen. Parent #396 bleibt IN_PROGRESS. Nachfolgende lesende DEV-Prüfung: HTTPS /login setzt Session- und XSRF-Cookies mit gemeinsamer Parent-Domain, Secure, SameSite=Lax und Session HttpOnly; DEV-Isolation der Cookie-Konfiguration unter #455 prüfen und korrigieren, ohne alte Produktionscookies zu löschen. Keine Cookie-Werte gespeichert. Proxy-Vertrauensgrenze und authentifizierte Redirect-Abnahme weiterhin offen.
