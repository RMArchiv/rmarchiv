# Fixity-CLI — Betriebsvertrag (P05-02.02)

## Unterstützter Betrieb

Ein Linux-Host und gemeinsamer persistenter Storage pro Umgebung. Der bestehende Webcontainer bleibt unverändert. Die Fixity-CLI läuft explizit in einem kurzlebigen Container mit demselben bereits geprüften Anwendungsimage, Init-Reaper, schreibgeschütztem Webroot einschließlich Originalarchiven und separatem beschreibbarem Bind-Mount ausschließlich für die gemeinsame Sperrdatei. Kein Scheduler, kein automatischer Backfill, kein Produktionsaufruf. Kein Mehrhostbetrieb ohne neue Architekturentscheidung.

Konfiguration: RMARCHIV_FIXITY_ENABLED (Default false), RMARCHIV_FIXITY_BATCH_SIZE (Default 5, gültig 1–20). Aktivierung nur im CLI-Container. Vorher sicherstellen, dass kein gecachter Config-Stand die explizite Einstellung überschreibt; keine Änderung der Web-Konfiguration. DB-Zugang aus vorhandener privater DEV-Konfiguration, keine Credentials als CLI-Argumente oder in Git. DEV-Netz, DB-Identität, Image, Mounts und Init vor Ausführung prüfen. Keine abweichende Storage-Konfiguration oder schreibbaren Unter-Mounts unter dem Archivpfad zulassen.

Beispiel (Betreiber setzt DEV_WEBROOT, DEV_NETWORK, DEV_IMAGE auf verifizierte lokale Werte; keine Geheimnisse):

```bash
touch "$DEV_WEBROOT/storage/app/.fixity-backfill.lock"
docker run --rm --init --read-only \
  --network "$DEV_NETWORK" \
  --tmpfs /tmp:rw,noexec,nosuid,nodev,size=16m \
  --mount "type=bind,src=$DEV_WEBROOT,dst=/var/www,readonly" \
  --mount "type=bind,src=$DEV_WEBROOT/storage/app/.fixity-backfill.lock,dst=/var/www/storage/app/.fixity-backfill.lock" \
  -w /var/www -e RMARCHIV_FIXITY_ENABLED=true \
  --entrypoint php "$DEV_IMAGE" artisan archive:backfill-fixity \
  "$RUN_UUID" --after=0 --limit=3
```

RUN_UUID ist eine neu gewählte UUIDv4 pro Sweep. Ausgabe enthält pro Datei Receipt-ID, Status und Prüfzeit sowie next_after/more. Bei Fortsetzung gleiche Run-ID und zuletzt bestätigten Cursor verwenden. Bei unklarer Ausgabe vorherigen Cursor erneut verwenden. Gleiche Run-ID erzeugt keine zweite Beobachtung pro Datei. Für erneute tatsächliche Prüfung neue Run-ID. Ein Limit-/Fehler-Receipt ist ein Befund, kein erfolgreicher Hashnachweis. Ein erfolgreicher CLI-Exit bestätigt den Batch, nicht die Integrität aller Dateien.

Vor dem ersten Betriebsprobelauf vollständige logische Sicherung von archive_file_checks einschließlich Schema sowie Metadaten der ausgewählten Dateien privat erstellen und verifizieren. Keine Dumps ins Repository. Originale bleiben read-only, der Backfill schreibt ausschließlich additive Receipts. Keine automatische Löschung. Lock-Datei niemals während oder zwischen konkurrierenden Läufen ersetzen oder löschen. MariaDB-Sperre und lokaler Lock schützen den gemeinsamen Ausführungskontext. Bei Abbruch stoppt der Watchdog den Reader, DB-Transaktion wird zurückgerollt oder vorhandener Receipt beim Retry erkannt. Nicht unterbrechbare Kernel-I/O bleibt technische Grenze. Rollback: keine weiteren CLI-Aufrufe, Featureflag bleibt standardmäßig aus, bei Bedarf gezielter Code-Revert; bestehende Receipts und Originale erhalten. Keine ungeprüfte Wiederherstellung oder Löschung.

## DEV-Betriebsabnahme 2026-12-04

CI 47351547385 auf 050a31c5 vollständig success. Vor dem ausdrücklich freigegebenen operativen Probelauf: private logische Sicherung der vollständigen Prüftabelle samt Schema und Metadaten der drei ausgewählten Dateien, exklusiv erstellt, fsync, Hashvergleich erfolgreich, Dateimodus 0600. Vorher 0 Receipts. Separate Init-Container mit read-only Webroot, beschreibbarem Lock-Inode und privatem Evidence-Mount. Preflight verifizierte effektive DEV-DB-Adresse, DEV-App-URL, Init und Mount-Flags. Probe-RUN eindeutig der Abnahme zugeordnet. Zwei unabhängige Aufrufe mit gleicher Run-ID und --after=0 --limit=3: jeweils Exit 0, drei reference-Receipts, gleicher Cursor und more=true, exakt gleiche Receipt-IDs und Prüfzeitpunkte, insgesamt 3 statt 6 Receipts. Alle drei Hashes vorhanden; ausgewählte Dateimetadaten unverändert. Keine Archivänderung möglich über read-only Mount. Keine öffentliche Ausgabe von Hashes, Originalnamen oder privaten Sicherungsdaten. DEV HTTPS 200. Kein Webcontainer-Umbau, keine dauerhafte Aktivierung. Destruktive Tests blieben isoliert synthetisch; dieser Lauf war eine ausdrücklich autorisierte additive Betriebsprüfung, kein destruktiver Test.

P05-02.02 abgenommen. P05-02 insgesamt bleibt IN_PROGRESS: Duplikatkandidaten/Review, planbare Wiederholung, Audit/öffentliche Freigaberegeln und übergeordnete Paket-/Gate-Abnahme offen.
