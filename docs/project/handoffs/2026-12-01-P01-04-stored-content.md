# Übergabe P01-04 — Kontrollierte Auslieferung von Anhängen und Ressourcen

Datum 2026-12-01. Ausgangsrevision dc6b02c06d2afde4b15daf04f04ce00b738e26e6, Vorgänger-CI [46615554523](https://github.com/RMArchiv/rmarchiv/actions/runs/46615554523) success. Ausschließlich dev. #466 in progress.

## Umsetzung und Entscheidungen

- Bestehende URL-Verträge /storage/attachments/{filename} und /storage/resources/{filename} explizit über StoredContentController statt Storage-Symlink. GET/HEAD, bestehende öffentliche URLs bleiben erhalten. Nur die beiden flachen Unterbäume. ArchiveDownload prüft kanonischen regulären Dateipfad, keine Symlinks/Traversal. Ressourcen nur bei exaktem bestehenden DB-Datensatz mit lokalem Inhaltstyp. Rastervorschau (JPEG/PNG/GIF/WebP) ausschließlich bei erkanntem Bildtyp und passendem finfo-MIME; kein aktives SVG/HTML als Bild. Andere Ressourcentypen als erzwungener Download octet-stream. no-store/private (BinaryFileResponse explizit setPrivate), nosniff und CSP sandbox. Keine neue Migration/Dependency/Assets. Keine pauschale public/storage-Verknüpfung anlegen; sie würde die kontrollierten Routen umgehen.
- Resource-Detailansicht zeigt Vorschau nur bei Bildressource, responsiv und mit Alt-Text; sonst Download. Historische externe URL nur bei http/https. Fehlende desc_md/comment_md in Detailabfrage ergänzt, damit vorhandenes sicheres Markdown-Rendering tatsächlich funktioniert.
- Bestehender Attachment-Uploadvertrag unverändert; Dateien sind historisch öffentlich per URL. Keine Behauptung, dass Anhänge in privaten Kontexten dadurch privat werden. Kontext-/Sichtbarkeitsmodell separat #467 (P01-05.03) angelegt, Zuordnung in ISSUES.md. Uploadgrößen-/Rate-Limit-/Quarantäne-Gesamtabnahme #451 weiterhin offen. #465 sichere Player-Laufzeit noch nicht umgesetzt; keine riskante Änderung an Spielstandfunktion. #449 externe Dienstkonfiguration fehlt.
- Read-only AuditAccessDefaults ergänzt um aggregierte Ressourcenpfade, keine Dateinamen oder Inhalte ausgegeben. Dev: 9 lokale Ressourcen, 0 außerhalb resources/, 0 verschachtelte Pfade. Kein Anspruch auf Prüfung aller historischen Dateiinhalte.

## Evidenz

- StoredContentTest: Upload und tatsächlicher Abruf, MIME/Cache-Header, HEAD, fehlende/falsche Bilder, SVG, Symlink, Traversal, veröffentlichte Ressourcen, fehlende Relation, direkter Archivpfad 404, HTML nur Download, DB-Löschung entzieht Zugriff. RouteInventoryTest grün; 315/315 (245 Web/Framework, 70 Dingo). Gezielter Lauf 3 Tests/51 Assertions. Gesamtsuite vor ergänztem read-only Audit-Command: 106/106 Tests, 1246 Assertions, 46.769 s (PHP 8.4.27, PHPUnit 11.5.58). Audit-Command anschließend tatsächlich auf Dev erfolgreich ausgeführt.
- Bestehendes p01-01-test-workspace, MariaDB in internem rmarchiv-p0104-test-Netz, Healthcheck/Isolation bestätigt. Keine Dev-Datenbank für Tests benutzt. Browser-Fixtures erweitert; browser-storage.cjs in Chromium/Playwright 1.56.1 ausgeführt: Bildvorschau naturalWidth 16 bei 320/390/768/1024/1440 px, echter Download mit Namen und Bytevergleich, synthetischer authentifizierter Attachment-Upload mit CSRF und anschließender anonymer Abruf mit Bytevergleich. Direkter Archivpfad 404. Kein öffentlich erreichbares Testkonto angelegt. Temporäre Web-/DB-/Browsercontainer und Netz entfernt, exakt erzeugte synthetische Dateien im Scratch-Workspace entfernt.
- Dev: route:clear, view:cache/view:clear erfolgreich; route:list --path=storage zeigt exakt die zwei neuen Routen. GET /resources 200, unbekannte Attachment-/Ressourcen-URLs und direkter Archivpfad 404. Kein public/storage-Mapping im Dev-Nginx. Keine echte Datei heruntergeladen, keine Originale geändert. Keine produktive Auslieferung. git diff --check bestanden.
- Neue Remote-CI nach Push prüfen, #466 bei Erfolg für den kontrollierten öffentlichen Auslieferungsvertrag schließen. Kontextbezogene Medienprivatheit ist bewusst in #467 getrennt; keine vollständige Dateisicherheitsabnahme.

## Nächster Schritt

P01-04 IN_PROGRESS. #465 sichere Player-Isolation priorisieren, #452 Archiv-/Indexer-/Ressourcenlimits, #450 Legacy-Upload, #451 Upload-Inhalt/Quarantäne/Cleanup, #462 Originalerhalt/Löschworkflow. #449 erst nach autorisierter externer Dienstkonfiguration und Client-Abnahme. #467 in P01-05. Keine Produktion.

Rollback: gezielter Revert auf dev, route:clear/view:clear, keine pauschale Storage-Freigabe wiederherstellen. Keine Migration und keine Löschung historischer Medien.
