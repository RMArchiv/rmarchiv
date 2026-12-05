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


## Wiederkehrende Prüfung (P05-02.04 / #619)

Ergänzt den expliziten Backfill-Vertrag oben, ohne ihn zu ersetzen. Default aus, keine laufende automatische DEV-/Produktiv-Prüfung. Das Kommando `archive:recurring-fixity` führt pro Aufruf maximal einen fälligen Batch aus. Unterstützte Host-/Mount-/Init-/DB-Voraussetzungen wie oben. Für einen separat freigegebenen Betrieb ist ein Host-Timer alle fünf Minuten mit dem bestehenden read-only Init-Container-Aufruf geeignet (anstelle von `archive:backfill-fixity ...` genau `artisan archive:recurring-fixity`, zusätzlich die beiden Fixity-Flags setzen). Die Laravel-Schedulerregistrierung erfolgt ebenfalls alle fünf Minuten UTC, aber ausschließlich mit beiden Flags und geeignetem Init-Kontext. Nicht den gesamten bestehenden `schedule:run` im read-only Einzelcontainer starten: er enthält andere Wartungsaufgaben. Nur einen Betriebsweg aktivieren, keine zusätzliche Queue oder dauerhaften Worker provisionieren. Keine bestehende Webcontainer-Konfiguration ändern.

| Konfigurationsschlüssel | Default | Erlaubter Bereich |
|---|---:|---|
| RMARCHIV_FIXITY_ENABLED | false | true/false |
| RMARCHIV_FIXITY_RECURRING_ENABLED | false | true/false |
| RMARCHIV_FIXITY_BATCH_SIZE | 5 | 1–20 |
| RMARCHIV_FIXITY_RECURRING_MAX_READ_GIB | 4 | 2–8 |
| RMARCHIV_FIXITY_RECURRING_MIN_BATCH_MINUTES | 5 | 5–1440 |
| RMARCHIV_FIXITY_RECURRING_INTERVAL_DAYS | 30 | 1–365 |
| RMARCHIV_FIXITY_RECURRING_MIN_FREE_MIB | 128 | 64–65536 |

Batchgröße = min(configured batch size, floor(read GiB / 2 GiB)). Die maximale pro Datei lesbare Nutzdatenmenge ist 2 GiB, inklusive bei wachsender Datei (Reader liest höchstens anfänglich geprüfte Größe); je Aufruf höchstens 2–8 GiB je nach Konfiguration. Standard maximal zwei Dateien und 4 GiB; keine temporären Archivkopien, kein Entpacken, keine Änderung von Originaldateien. Das ist eine Obergrenze für gelesene Nutzdaten im Prozess, keine Zusicherung über physische Block-I/O/Readahead, Durchsatz oder DB-Volumen. Vor jedem fälligen Batch muss das Dateisystem unter storage/app messbar über dem Headroom-Limit liegen; Fehler/zu wenig Platz pausiert vor Versuch/Receipt. DB-Datenträger/Retention getrennt überwachen, vor Aktivierung Betreiberfreigabe. Ein init-gesicherter Reader zur Zeit; keine Queue-Jobs, kein Queue-Backlog. Manuelle Einzelprüfungen/Fixture-CLI und andere Archivlast während des Sweep-Fensters vermeiden; gemeinsame Sperre gilt zwischen manuellem Backfill und wiederkehrendem Sweep. Mehrhostbetrieb bleibt nicht freigegeben.

Persistenter interner Audit in archive_fixity_sweeps: UUID pro Sweep, obere Datei-ID zu Beginn (neue Dateien erst im nächsten Sweep), Cursor, Anzahl Versuche/Dateien/Befunde, Start/letzter Versuch/Abschluss. Versuche werden vor dem ersten Lesen persistent reserviert, auch ein abgebrochener Versuch unterliegt dem Mindestabstand. Gleicher Run und Datei ergeben die gleiche Receipt-ID; ein Receipt nach Crash vor Cursor-Commit wird wiederverwendet. Cursor, Anzahl Dateien und Findings werden gemeinsam aktualisiert. Nicht erfolgreiche Befunde (missing/mismatch/unreadable/limit/changed) bleiben Receipts und zählen als Findings, nicht als erfolgreiche Integrität. Nächster Sweep 30 Tage nach Abschluss (kein Nachholen unbegrenzter verpasster Intervalle). Exit 0: deaktiviert, nicht fällig, Cooldown, Lock belegt oder Batch verarbeitet; Exit 1: fehlende Betriebsbedingung, Speicherpause oder Unterbrechung; Exit 2: ungültige Limits. CLI meldet keine Hashes, Dateinamen oder Pfade. Zustand intern über Audit/Receipts überwachen; keine öffentliche Ausgabe.

Rollback: Timer stoppen, beide Flags für diesen CLI-Kontext deaktivieren, bestehenden Lock-Inode/Receipts/Audit erhalten. Nach Unterbrechung nächste fällige Batch-Ausführung fortsetzen, kein Reset des Cursors und keine Löschung. Additive Tabelle bleibt auch bei Code-Revert erhalten. Keine ungeprüfte Wiederherstellung. DEV-Migration in Batch 98 geprüft, keine Aktivierung und keine zusätzlichen Receipts. Betriebliche Kapazitäts-/Mehrhost-/DB-Volumen-Grenzen separat vor Freigabe.


## Einzelprüfung und Kapazitäts-Health-Check (P05-02.01 / #609 und P05-02.05 / #620)

`archive:check-fixity {file} {request-key}` verwendet jetzt denselben lokalen Lock-Inode und DB-Fence wie Backfill und Wiederholungsprüfung. Auch der explizite Force-Fixture-Lebenszyklus hält diesen Lock. Die CLI bleibt default-off und init-gebunden, einzelne Prüfbefunde und Referenzen bleiben additiv und privat. Ein belegter aktiver Sweep führt zum Abbruch, keine zweite parallele Prüfung aus einem unterstützten CLI-Einstieg. Race-Test: nach tatsächlicher Reader-Öffnung atomarer Pfadaustausch bei gestopptem Reader, Wiederaufnahme liefert changed ohne Hash, neuer Run liefert Referenz der neuen Bytes. Kein Anspruch auf Schutz vor beliebiger adversarieller gleichzeitiger lokaler Mutation oder nicht unterbrechbarem Kernel-I/O.

### Kapazitätsprüfung

`php artisan archive:capacity-health` liefert genau eine JSON-Zeile mit Gesamtzustand, Exitcode sowie DB-, Storage- und Archivmessungen in Bytes und Prozent (gerundete Anzeige, Schwellenvergleich ungerundet). Keine HTTP-Route, keine Mutation, kein Scheduler und keine Queue. Das DB-Dateisystem darf **nicht** aus dem lokalen Web-/Archiv-Dateisystem abgeleitet werden. Für den unterstützten Single-Host-Docker-Betrieb:

1. Effektive DB-Verbindung und tatsächliches MariaDB-Datadir im korrekten Umgebungscontainer prüfen, Host-Bind-Mount des Datadirs und Host-Dateisystem anhand Geräte-ID/df verifizieren. Andere Volumes (z.B. separate Logs/Temp/Tablespaces) separat überwachen.
2. Leeres, privates Probe-Verzeichnis auf genau demselben Dateisystem wie das DB-Datadir bereitstellen; hostseitig `stat -c '%d' <datadir-host-pfad> <probe-host-pfad>` vergleichen, Kapazität gegen `df -B1` im DB-Container verifizieren. Nicht das DB-Datenverzeichnis selbst in den App-Container mounten. Bei abweichendem Device, nicht belegbarer Zuordnung oder Remote-DB auf anderem Host keinen positiven Health-Status behaupten. Keine Docker-Socket-Freigabe an die Anwendung.
3. Separater CLI-Container wie oben mit read-only Webroot, korrektem DB-Netz und zusätzlichem read-only Bind-Mount des Probe-Verzeichnisses auf **/run/rmarchiv-db-space**. Kein Lock-Mount für den Health-Check nötig. Identitätsvariablen nur aus der verifizierten Betriebsumgebung setzen, keine Secrets in CLI/Logs. Beispiel (Hostvariablen vom Betreiber):
```bash
docker run --rm --init --read-only --network "$DEV_NETWORK" \
  --tmpfs /tmp:rw,noexec,nosuid,nodev,size=16m \
  --mount "type=bind,src=$DEV_WEBROOT,dst=/var/www,readonly" \
  --mount "type=bind,src=$DB_SPACE_PROBE,dst=/run/rmarchiv-db-space,readonly" \
  -w /var/www -e RMARCHIV_HEALTH_DB_HOSTNAME="$VERIFIED_DB_HOSTNAME" \
  -e RMARCHIV_HEALTH_DB_DATADIR="$VERIFIED_DB_DATADIR" \
  -e RMARCHIV_HEALTH_DB_DEVICE="$VERIFIED_DB_DEVICE" \
  --entrypoint php "$DEV_IMAGE" artisan archive:capacity-health
```
Fehlender, nicht eindeutig read-only gemounteter, falscher Device/DB-Identität oder nicht messbarer Probe => unknown (Exit 3). Die Anwendung prüft Mount, Geräte-ID und die laufende DB-Identität; die Zuordnung des Host-Probe-Verzeichnisses zum tatsächlichen Datadir-Dateisystem muss der Betreiber nach jedem Mount-/DB-Wechsel erneut verifizieren. Keine Datenbankdateien werden gelesen. Storage ist storage/app, Archiv der tatsächlich konfigurierte lokale games-Ordner; bei gemeinsamem Dateisystem sind die Werte nicht zu addieren.

| Schlüssel | Default | Bereich |
|---|---:|---|
| RMARCHIV_HEALTH_DB_HOSTNAME | nicht gesetzt | erwarteter tatsächlicher DB-Hostname |
| RMARCHIV_HEALTH_DB_DATADIR | nicht gesetzt | erwartetes absolutes DB-Datadir |
| RMARCHIV_HEALTH_DB_DEVICE | nicht gesetzt | dezimale Geräte-ID des verifizierten Host-Datadir-Dateisystems |
| RMARCHIV_HEALTH_DB_WARN_MIB | 2048 | 1–1048576 |
| RMARCHIV_HEALTH_DB_CRITICAL_MIB | 512 | 1–1048576 |
| RMARCHIV_HEALTH_STORAGE_WARN_MIB | 1024 | 1–1048576 |
| RMARCHIV_HEALTH_STORAGE_CRITICAL_MIB | 128 | 1–1048576 |
| RMARCHIV_HEALTH_WARN_PERCENT | 10 | 1–100 |
| RMARCHIV_HEALTH_CRITICAL_PERCENT | 5 | 1–100 |

Critical jeweils strikt kleiner als Warn. Eine erreichte oder unterschrittene Byte- **oder** Prozentgrenze löst die entsprechende Stufe aus. Exit 0 = alle Messungen ok, 1 = mindestens Warnung, 2 = mindestens kritisch, 3 = mindestens unbekannt oder Konfiguration ungültig (höchste Priorität; einzelne kritische Befunde bleiben im JSON sichtbar). Operator-Monitoring soll jeden Nichtnull-Exit alarmieren und vor geplanter Fixity-Ausführung auf Exit 0 bestehen. Zeitlimit für den Aufruf durch externen Runner, kein unbegrenztes Job-Backlog. Kein automatischer Timer installiert und kein stillschweigendes Aktivieren des bestehenden Schedulers. Freie Bytes sind Dateisystem-Headroom, keine Garantie über DB-Quota, Tablespace-Grenzen, freie Inodes, separate Mounts, Reservations oder Wachstum/Retention. Vor Dauerbetrieb diese Ressourcen und Audit-/Receipt-Wachstum samt Schwellen und Reaktionsweg gesondert prüfen.

DEV-Nachweis: tatsächlich gemessener DB-/Storage-/Archiv-Headroom jeweils 73,76 % (ein gemeinsames Dateisystem, unabhängiges df im DB-Container). Standardgrenzen Exit 0, temporär angepasste Prozentgrenzen Exit 1 und 2 ohne Speicherfüllung, fehlender Probe-Mount/falsches Device/falscher DB-Hostname jeweils Exit 3. Keine dauerhafte Konfiguration geändert. Rollback: Aufruf weglassen, optional Code-Revert, keine Schemaänderung; private Backups und Fixity-Receipts erhalten.
