# ADR-0003 — Laravel-12-Upgradepfad
Status: Accepted (Laravel 12.74.0 in Dev integriert; Legacy-Einschränkungen dokumentiert)
Datum: 2026-11-30

Kontext: Laravel 11 blockiert den sicheren Composer-Resolver. Laravel 12 benötigt weniger inkompatible Änderungen als Laravel 13 (TNTSearch v15 unterstützt 12, nicht 13); die geringere Migrationsbreite ist bewusst gewählt. Kein pauschales Ignorieren von Advisories oder Plattformanforderungen.

## Reproduzierbare Kandidaten-Constraints
Ausgehend vom aktuellen composer.json (graham-campbell/exceptions bereits entfernt), in separater Arbeitskopie:
- laravel/framework: ^12.0 (aufgelöst 12.74.0)
- diglactic/laravel-breadcrumbs: ^10.1 (10.1.0)
- genealabs/laravel-model-caching entfernen; mike-bronner/laravel-model-caching: ^13.2 (13.2.2, gleicher GeneaLabs-Namespace; Pivot Events 13.1.0)
- graham-campbell/markdown: ^16.1 (16.1.0)
- kyslik/column-sortable: ^8.2 (8.2.0)
- nunomaduro/collision: ^8.9 (8.9.6)
- require-dev phpunit/phpunit: ^11.5 (11.5.58)
- optimus/fineuploader-server entfernen; alter ServiceProvider und config/uploader.php erst bei vollständiger Legacy-Routen-Ablösung entfernen.
- Andere Root-Constraints unverändert. PHP 8.4.27 Plattform; keine künstlichen Replacements/Forks.

In isolierter Arbeitskopie mit alternativer Manifestdatei composer-upgrade-candidate.json: COMPOSER=composer-upgrade-candidate.json composer update --no-install --no-scripts --no-interaction; danach COMPOSER=... composer install --no-scripts --no-interaction --prefer-dist und composer audit --locked. 154 Pakete, keine Advisories. Für den Spike ausschließlich in dieser Kopie Optimus-ServiceProvider aus config/app.php entfernt und generierte packages.php/services.php erneuert. PHPUnit 11.5.58: 19/19, 57 Assertions. Keine Aussage über die drei noch auf Optimus verweisenden Routen. Kandidatenmanifest/-lock unter /home/docker/rmarchiv/dev/p01-01-test-workspace (nicht Git, kann über obige Schritte regeneriert werden).

## Ursprüngliche Integrationsanforderungen (historischer Plan)
- Webformulare in games/gamefiles, games/gamefiles_edit, resources/create nutzen ausschließlich Single-Part qqfile-Uploads, bereits auf native Storage-API umgestellt. Legacy /gameupload POST, /gameupload/delete/{uuid} DELETE, /gameupload/session GET referenzieren weiterhin Optimus. Keine aktuellen Referenzen aus Blade/JS gefunden; externe Nutzer und vorhandene Dateien nicht geprüft. Nicht einfach löschen, noch nicht als kompatibel behaupten.
- Legacy-Vertrag aus installierter 0.4.5-Quelle dokumentieren: request base_directory/sub_directory, qqfile, qquuid, optionale chunk-Parameter und Session optimus_uploader_files; response success/type/name/original_name/file_type/upload_path, ggf. thumbnailUrl. Alte Delete-Methode nimmt upload_path und nutzt Glob; durch strikte serverseitige IDs, Ownership und Pfadgrenzen ersetzen, niemals beliebige Pfade/Globs akzeptieren. Vorhandene Legacy-Dateien nur nach geklärter Eigentümerschaft einbinden, keine Löschung. Prüfen, welche Verträge tatsächlich weiter unterstützt werden; Sicherheitsänderungen dokumentieren und testen. Keine unüberprüfte Weitergabe von Client-Speicherpfaden.
- Aktive Uploads behalten temp/{server-uuid}/file und JSON-Felder. Nachgelagerte GameFile/Resource-Store- und Update-Methoden verwenden noch Client-uuid/ext; Eigentums-/Dateityp-/Quarantäneprüfung in P01-04 bzw. bei Legacy-Integration vor Freigabe ergänzen. Keine Behauptung vollständiger Upload-Sicherheit. Single-Part ist in allen drei aktuellen Formularen explizit konfiguriert; chunked an diesen Endpunkten wird 422 abgewiesen. Server-UUID statt Client-ID verhindert direkt vom Upload vorgegebene Pfade; mögliche verwaiste Uploads/Retry-Verhalten bei Browser-E2E prüfen.
- Vor Integration Tests für Legacy-Upload/Session/Delete, echte Auth/Web-Login, API, Berechtigungen, Cache-Invalidierung, Markdown/Sortierung/Breadcrumbs, Upload und Dateiverbrauch, vollständige Migration und neue Lockinstallation. PHPUnit-11-Konfiguration und QUALITY/ADR-0002 aktualisieren, CI remote bestätigen. Keine Deployment-Änderung ohne Freigabe.
- Rückrollpfad: separater Integrationscommit, alte Lockdatei und Paketversionen wiederherstellbar; keine Änderungen an alten Dateien oder Datenbank durch den Spike. Alte Routen bleiben bis kompatibler Ersatz implementiert ist.

## Umsetzung und verbleibende Grenzen
- Legacy-Routen behalten; eigener LegacyUploadController, privater Disk legacy_uploads, serverseitige UUID und pro Benutzer isolierter Storage, validierte logische Verzeichnisse, 20-MB-Grenze; kein Zugriff auf beliebige Clientpfade/Globs. Upload, Session und Delete mit positiven und negativen Tests. Altes storage/uploader enthält 0 Dateien; keine Migration oder Löschung erforderlich. Bestehende 2,7 GB aktive Temp-Dateien nicht verändert.
- Legacy-Adapter unterstützt einzelne Multipart-Uploads; alte Chunking-/Thumbnail-/Wiederaufnahme-Semantik nicht vollständig nachgebildet. Mehrteilige Uploads liefern ausdrücklich 422. Keine Website-Referenzen festgestellt; externe Clients nicht nachgewiesen. Vor allgemeiner Freigabe prüfen bzw. nachbauen; keine Behauptung vollständiger Legacy-Kompatibilität. Aktive Formulare verwenden ohnehin Single-Part. Nachgelagerte Eigentums-/Dateitypprüfung weiter P01-04.
- Manifest/Lock auf Laravel 12.74.0, PHPUnit 11.5.58 und passende Erweiterungen übernommen. Optimus-Paket, Provider, alte Konfiguration entfernt. Kandidaten-Vendor in bestehenden Dev-Webroot übernommen, alte Vendor-Version als Rückrollverzeichnis außerhalb Webroot umbenannt; Frontend direkt neu gebaut. Keine DB-Migration erforderlich. Tests 25/25, 91 Assertions. Live HTTP-Smoke erfolgreich. Beide Audits 0 bekannte Schwachstellen. Remote-CI und Browser-E2E offen.
