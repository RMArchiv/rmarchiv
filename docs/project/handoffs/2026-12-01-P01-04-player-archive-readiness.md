# Übergabe P01-04 — Player-Dateigrenzen und Backup-Readiness

Datum: 2026-12-01. Ausgangsrevision f8f55865 (P01-03 DONE, Vorgänger-CI 46611883093 grün). Nur dev; #394/#452 in progress, #449 offen mit externer Konfigurationsabhängigkeit.

## Änderungen

- Neue gemeinsame PlayerArchive-Leseroutine für RM2k- und MV-ZIP-Einträge: bestehende ArchiveDownload-Pfadprüfung im games-Unterbaum, read-only ZIP, exakte relative Eintragsnamen, keine absoluten Pfade/Traversal/Backslashes/Steuerzeichen/Symlink-/Unix-Spezialeinträge. Pro Eintrag maximal 64 MiB dekomprimiert, deklarierte und tatsächlich gelesene Größe geprüft, Stream und ZIP werden zuverlässig geschlossen; keine Extraktion auf Platte. Fehlerhafte/missing Archive und Indizes 404; Größenüberschreitung 413. Begrenzung bewusst als erste konservative Schutzgrenze gewählt; repräsentative reale Spielgrößen und aggregierte Ressourcen-/CPU-/Parallelitätslimits müssen noch in #452 geprüft werden. Keine neue Abhängigkeit.
- Player2k-RTP über kanonische ArchiveDownload-Pfadprüfung; Binärdaten octet-stream, nosniff, private no-store, Index JSON. MV JS/CSS behalten MIME-Vertrag, fehlender Index 404, private no-store, feste JS-Kompatibilitätsdatei nur bei regulärem kanonischem Pfad. Bestehende Auth/Play-Policy und URLs unverändert. MV-HTML- und Skriptausführung sind ausdrücklich noch nicht als sicher isoliert abgenommen; #465 angelegt, vor Freigabe priorisieren. Tatsächliche Spielausführung und Savegame-Integration noch offen.
- Backup-Readiness-Command mit Exitcode und Status ohne Secret-Ausgabe, dokumentierter Clientvertrag in BACKUP-DOWNLOAD.md. Readiness in Dev negativ (fehlende/ungültige Konfiguration), anonymer POST 403. Keine echten Credentials verändert. #449 bleibt bis externer Client-/Dev-Abnahme offen.
- Dev-Nginx geprüft: kein public/storage-Mapping vorhanden. Bestehende Attachment-/Ressourcen-URLs müssen kontrolliert und kompatibel ausgeliefert werden, ohne gesamten Storage freizugeben. #466 angelegt. Keine unüberlegte Symlink-Freigabe und keine Nginx-Änderung.

## Tests

- PlayerArchiveTest synthetische ZIP mit regulären Dateien, fehlenden/ungültigen Pfaden, ZIP-Symlink, übergroßem Eintrag (sparse 64 MiB + 1), fehlendem Index, RTP-Symlink, Archiv-Symlink, ungültigem ZIP, gesperrter Datei sowie MV HTML/JS/CSS-HTTP-Vertrag. Readiness positiv/negativ. ArchiveBoundaryTest um zu kurzen Backup-Token und abgelaufene/zukünftige Links mit unveränderten Zählern ergänzt.
- Gezielter finaler PlayerArchiveTest 2 Tests/46 Assertions; gesamte Suite 104/104 Tests, 1199 Assertions, 45.853 s, PHP 8.4.27/PHPUnit 11.5.58. Wiederverwendetes p01-01-test-workspace, MariaDB in internem rmarchiv-p0104-test-Netz, Healthcheck/Isolation bestätigt. Keine Dev-Datenbank oder Originalarchive verwendet. Temporäre Test-DB/Netz entfernt.
- Dev-Readiness Exit 1 wie erwartet; POST /tako/downlbla ohne Token 403; /games/2759 und /resources 200; geschützter Player-Index Gast 401. route:clear/view:clear und git diff --check erfolgreich. Keine echte Spielausführung oder authentifizierte Live-Client-Abnahme. Kein Asset-Build, keine Migration. Keine Routenänderung; RouteInventoryTest grün.
- Neue Remote-CI nach Commit/Push prüfen. #452 bleibt offen, da die gesamte Player-/Archivabnahme noch fehlt. Keine offenen Teilaufgaben als abgeschlossen markieren.

## Nächster Schritt

Priorität #465 (aktive Player-Inhalte sicher isolieren, bestehende Funktionen und Savegames erhalten) und #466 (kontrollierte Attachment-/Ressourcen-Auslieferung). Danach #450 Legacy-Upload-Client, #451 Inhalt/Quarantäne/Rate-Limit/Cleanup und #462 Originalerhalt/Löschworkflow; #449 nach autorisierter externer Konfiguration. Archiv-/Player-Verarbeitung einschließlich CLI-Indexer und Ressourcenlimits in #452 weiter prüfen. P01-04 IN_PROGRESS, 3/52 DONE. Keine Produktion.

Rollback: gezielter Revert auf dev, route:clear/view:clear, keine Originalarchive löschen oder unsichere Dateipfade reaktivieren. Keine Migration.
