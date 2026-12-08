# Backup-Download — Dev-Vertrag und Abnahme

Stand 2026-12-01, P01-04.01 (#449). Kein produktiver Rollout.

## Dienstvertrag

Der Dienst verwendet HTTPS POST /tako/downlbla mit Authorization: Bearer <Dienstcredential> und JSON- oder Form-Feld id (positive numerische games_files-ID). Keine Client-Dateinamen oder freien Pfade. Nur aktive, erlaubte Dateien eines nicht gesperrten existierenden Spiels; fehlende/ungültige Dateien 404, fehlende/ungültige Dienstidentität 403, ungültige Parameter 422, serverseitig maximal 60 Requests pro Minute und Client-IP. Erfolgreicher Download enthält die Datei mit numerischer ID im Downloadnamen, private no-store, keine Downloadzählung. Der Client muss die HTTP-Antwort und Integrität prüfen, bevor er ein Backup als erfolgreich erfasst. Alte anonyme GET- oder Pfadverträge sind nicht wieder freizugeben.

## Sichere Einrichtung und Prüfung

- Betreiber richtet einen zufälligen, ausreichend starken Dienst-Token (mindestens 32 Zeichen) in der vorgesehenen privaten Dev-Konfiguration BACKUP_DOWNLOAD_TOKEN und im autorisierten externen Client ein. Nicht in Git, öffentliche Issues, Shell-Historie, Logs oder Chat kopieren; niemals produktive Credentials übernehmen. Konfigurationscache gemäß Deployment erneuern.
- Read-only auf Dev: docker exec rmarchiv_web_dev php artisan security:backup-readiness. Exit 0 bestätigt lediglich gültige Token-Länge/Konfiguration, Exit 1 fehlende/ungültige Konfiguration. Der Befehl gibt keine Credential-Werte aus.
- Externe Abnahme mit ausdrücklich autorisiertem Dev-Client und synthetischer Testdatei: erfolgreiche HTTP-Übertragung und Hashvergleich, Fehlerfälle (falscher Token, unbekannte/gesperrte Datei), keine Veränderung der Downloadzähler, korrekte Client-Fehlerbehandlung. Keine realen Archive für destructive tests. Kein Produktionszugriff.
- Stand heute: Dev-Readiness meldet nicht konfiguriert/ungültig; POST ohne Token 403. Isolierter HTTP-Vertrag (siehe P01-02/P01-03 Browserabnahme) und Featuretests einschließlich fehlender/zu kurzer/falscher Credentials, gültiger Dienstidentität, ID-/Pfad-/Symlink-/Sperrgrenzen grün. Tatsächlicher externer Client und Übertragung auf Dev nicht verifiziert. #449 bleibt offen. Kein Secret gesetzt oder geändert.

Eine echte Backup-/Restore-Probe des Gesamtsystems ist zusätzlich Teil des Phasen-Gates.

## Betreiberhinweis 2026-12-08

#449 remains a distinct HTTP client acceptance, not the R1 two-host backup inventory (#647/#733). Required server setting: BACKUP_DOWNLOAD_TOKEN in the private DEV deployment environment of rmarchiv_web_dev, mapped by config/services.php to services.backup_download.token. Marcel provisions a random DEV-only value of at least 32 characters and the same value in the authorized client's private credential configuration, refreshes the DEV config cache according to deployment, checks security:backup-readiness, and proves an authorized synthetic HTTPS transfer (size/SHA256, negative cases and unchanged counters). The actual client host is not documented. If it is on the second root server, Marcel alone configures/operates it; no agent access. No PROD token reuse, no values read or disclosed. R1-BACKUP-TARGET-RUNBOOK.md remains the separate two-host retention/inventory procedure. CI 48103174001 failed in the isolated transport probe despite fixture setup and unchanged cleanup PASS; no precise cause in prior generic failure output. Next CI includes fixed-stage/numeric-status/allowlisted error diagnostics and synthetic readiness check, exact numeric disposition parsing; no service security or integrity relaxation and no successful transport claim yet.

2026-12-08 CI regression correction: HTTP 200 and verified transfer bytes, but former Laravel download factory reproducibly changes private to public (no-store remains). Explicit private BinaryFileResponse construction preserves numeric attachment and no-store/private. Local pure test PASS 12 assertions, full CI pending. Operator task handed to Marcel; no further DEV backup operation until completed. No configuration or credential changes.
