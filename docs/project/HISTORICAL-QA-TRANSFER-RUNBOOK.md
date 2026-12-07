# Historische QA-Überführung – Betreiber-Gate (#617)

**Betreiberfreigabe für DEV vom 07.12.2026, 00:45 CET.** Der neue separate atomare DEV-Ausführungsweg darf erst nach vollständig grüner CI, frischem Beleg und geprüftem Rückrollweg genutzt werden. `qa:historical-fixtures --force` bleibt ausschließlich im isolierten Testkontext möglich. Die normalen Einzelmarkierungsbefehle sind kein Ersatz. Kein PROD-Zugriff, keine Flag-Änderung.

## Vorbedingungen und offene Betreiberpunkte

1. Marcel bestätigt schriftlich das konkrete DEV-Ziel, den tatsächlich vorgesehenen synthetischen Owner, die exakten vier Elternobjekte und das separate Wartungsfenster. Unbekannte zusätzliche Beziehungen oder Audit-/Flag-Zustände bleiben unverändert und benötigen eine neue Prüfung. Frühere Vorschau-Digests sind nach einer Vertragsänderung nicht wiederverwendbar.
2. Verifizierte CI der freigegebenen Revision, Audit-Migrationen vollständig angewandt, gesunder DEV-HTTP-Read-only-Smoke, vollständige historische Rollen-/Skriptmatrix. #690 und #699 sind getrennte Abnahmen, kein Ersatz für einen aktuellen Betriebsnachweis.
3. Betreiber identifiziert Quelle, DB-Name, exakten Container/Image-Digest, alle DB-/Medienpfade, Eigentümer, Berechtigungen und verfügbaren Speicher. Quiesce **alle** Writer, einschließlich Web/Queue/Scheduler, externer Clients, Imports, Dateiänderungen. Die historische Datenbank enthält auch nichttransaktionale Tabellen; ein Single-Transaction-Dump allein gewährleistet deren Konsistenz nicht. Die Anwendung darf bis zum Ende der Entscheidung nicht wieder schreiben. Kein Wartungsmodus oder Stopp ohne separate Betreiberfreigabe.
4. Neue vollständige logische DEV-Anwendungsdatenbank-Sicherung, unabhängiger leerer Restore auf kompatiblem identischen MariaDB-Stand, SHA-256 und vollständige Tabellen-/Schema-/Zeileninventur. Keine Wiederverwendung des früheren #615-Wartungsbelegs. Für andere SQL-Objekte, externe Tabellen, Speicher-/Verschlüsselungsabhängigkeiten oder inkonsistente Backup-Inventare: STOP und eigenes Reconciliation-Issue.
5. Originaldateien bleiben unverändert. Verifizierter Rückrollweg, ausreichend Speicher und unabhängige geschützte Backup-Aufbewahrung. Bestehende Medien-Sicherungsabdeckung durch Betreiber bestätigen; der neue Prüfer vergleicht sieben historische Medienpositionen (sechs Originale und die bekannte fehlende Version) und ist **kein** Nachweis einer vollständigen Medien-Sicherung oder eines Storage-Restores.

## Rein lesende Inventur

Die gewöhnliche Vorschau erzeugt einen Digest und Counts, keine Datensätze oder Pfade. Kein `--force` auf DEV. Nach unabhängiger DB-Identitätsprüfung in einem Betreiberterminal:

```bash
php artisan qa:historical-fixtures "$VERIFIED_OWNER"
```

Ermittle die Server-Fingerprint und den Datenbanknamen über eine **unabhängig identifizierte** MariaDB-Verbindung, nicht durch blindes Übernehmen aus dem zu prüfenden Beleg. Die Abfrage gibt keine Zugangsdaten aus:

```sql
SELECT DATABASE(), LOWER(SHA2(CONCAT_WS(':', @@hostname, @@port, @@server_id),256)), VERSION();
```

Der Fingerprint schützt vor versehentlich falschem Ziel, ist keine kryptografische Server-Authentisierung. Verifizierte Container-/Image-Identität, Zugriffskontrolle und physische Isolation bleiben Betreiberpflicht. Für die Vollinventur müssen alle Writer quiesced sein und alle Anwendungstabellen sichtbar sein. `--backup-inventory` prüft das erwartete Ziel vor der historischen Inventur, verwendet eine dedizierte Read-only-Transaktion, vergleicht die exakten bekannten Beziehungen, Flag-/Audit-Zustände und erfasst alle Basistabellen (SHOW CREATE TABLE SHA-256, CHECKSUM TABLE EXTENDED, COUNT), beide Audit-Migrationen und bekannte Medienbytes. Eine neue unerwartete Abhängigkeit ist kein Auftrag, sie zu löschen oder zu klassifizieren. Alle unbekannten SQL-Objekte und fehlende/inkonsistente Belege führen zum Abbruch. Die SQL-Tabellenchecksummen sind logische Konsistenzkontrollen, keine kryptografischen Einzelzeilenbeweise. Es werden keine DB-Zugangsdaten oder Inhalte ausgegeben.

```bash
php artisan qa:historical-fixtures "$VERIFIED_OWNER" --backup-inventory --expected-database="$APP_DB" --expected-server="$SOURCE_FINGERPRINT" > "$BACKUP/source.json"
```

Dateien nur in einer neuen, außerhalb Git liegenden kanonischen privaten Backup-Directory (0700, Eigentümer Betreiber, alle fünf Dateien 0600, keine Symlinks/Hardlinks) erzeugen; umask 077; Exitcodes kontrollieren. Keine Ausgabe, keine Pfade und keine Dumps in öffentliche Issues oder Git. Für Quell- und Restore-Beleg zusätzlich aus einer privilegierten, independently verified Verbindung die sortierte vollständige Basistabellenliste und Anzahl von Views/anderen TABLE_TYPE, ROUTINES, TRIGGERS und EVENTS erheben. Aktueller unterstützter Vertrag: ausschließlich Basistabellen, alle vier Objektzahlen null. Sichtbarkeit via App-Account allein genügt nicht. Bei einer Abweichung STOP.

## Vollbackup und Restore (erst nach Betreiberfreigabe des Sicherungsfensters)

Geschützte Client-Optiondatei statt Passwörtern in Argumenten/Logs; keine Verwendung alter Dumps. Siehe auch [#615-Runbook](MARIADB-1558-RUNBOOK.md). Mit quiesced Writers einen vollständigen Dump inklusive Routinen/Events/Trigger, Hex-BLOB und Schema/Data erzeugen und Exitcode null prüfen. Beispiel für separat verifizierte DEV-Identitäten in einem Betreiberterminal:

```bash
docker exec "$DEV_DB" mariadb-dump --defaults-extra-file="$CLIENT_CNF" --protocol=socket --single-transaction --routines --events --triggers --hex-blob "$APP_DB" > "$BACKUP/backup.sql"
sha256sum "$BACKUP/backup.sql"
```

Kein Teildump, kein Restore in die Quelle. Neue unabhängige kompatible Instanz mit leerer gleichnamiger Anwendungsdatenbank, ohne externe Erreichbarkeit/Jobs/Events oder gemeinsame beschreibbare Live-Mounts. Vollständigen Dump mit Exitcode null importieren; SHA-256 vor und nach Import prüfen. Restore-App-Konfiguration auf diese Instanz (DEV-URL, isolierter DB-Host, identischer geprüfter Code, separate temporäre Konfiguration) richten und **nur lesend** `--backup-inventory` mit dem unabhängig verifizierten Restore-Fingerprint ausführen. Die historischen Medien für diesen Vergleich ausschließlich aus einer read-only Kopie oder kontrolliertem read-only Zugriff bereitstellen, nicht Live-Storage beschreibbar mounten. Speichere das Ergebnis als `restore.json`. Prüfe privilegierte SQL-Objektinventur ebenfalls auf dem Restore; gleiche Basistabellenliste/Objektanzahlen erforderlich. Der echte Restore und die Identitäts-/Quiescence-Prüfung werden vom Betreiber durchgeführt, nicht von einem JSON-Feld bewiesen.

## Belegformat und offline Prüfung

Erzeuge erst nach beobachtetem Erfolg `receipt.json` in derselben privaten Directory. Alle Werte aus tatsächlicher Evidenz, keine Platzhalter oder erfundenen Zeitpunkte. Exakte v1-Felder:

| Feld | Inhalt |
|---|---|
| version / scope | Integer 1 / historical-qa-dev |
| revision | volle 40-stellige geprüfte DEV-Commit-ID |
| source_sha256 / restore_sha256 | SHA-256 der exakten JSON-Dateien |
| dump_sha256 / dump_bytes / restore_input_sha256 | SHA-256 des tatsächlichen vollständigen SQL-Dumps, exakte Dateigröße als Integer und vor/nach Import geprüfter identischer SHA-256 |
| dump_exit / restore_exit | tatsächlich beobachtete Integer-Exitcodes, beide 0 |
| writers_quiesced / restore_isolated / source_identity_verified / restore_identity_verified | echte Betreiberattestierungen, jeweils JSON true nur nach unabhängiger Prüfung |
| dump_completed_at / restore_completed_at / created_at | tatsächliche UTC-Zeitpunkte im Format YYYY-MM-DDTHH:MM:SSZ |
| expected_tables | sortierte eindeutige vollständige Basistabellenliste aus privilegierter Quell- und Restore-Prüfung |
| sql_objects | JSON-Objekt mit Integer-Zahlen views, routines, triggers, events, jeweils 0 für aktuell unterstützten Vertrag |

Berechne SHA-256 von `receipt.json` und bewahre ihn unabhängig geschützt mit Zielidentität, Revision und Betreiberfreigabe auf. Der Hash schützt vor unbeabsichtigter/ungenehmigter Änderung; er beweist ohne vertrauenswürdige unabhängige Aufbewahrung weder Herkunft noch echte Freigabe. Neue Vollinventur der weiterhin quiesced Quelle als `current.json` aufnehmen, danach den nativen, offline arbeitenden Artisan-Prüfer im regulären Laravel-PHP-Kontext starten (Linux, POSIX-Erweiterung):

```bash
php artisan qa:verify-historical-backup "$BACKUP" --expected-source "$SOURCE_FINGERPRINT" --expected-database "$APP_DB" --expected-owner "$VERIFIED_OWNER" --expected-revision "$VERIFIED_REVISION" --receipt-sha256 "$INDEPENDENT_RECEIPT_SHA256"
```

Der Prüfer öffnet nur private reguläre Dateien im kanonischen Verzeichnis, prüft Original-SHA/Größe, unveränderte Dateistatistik, Belegpin, Zeitreihenfolge, Quell-/Restore-Identität, gleiche DB-Version, vollständige Basistabellen, exakten Digest und Medien-Hashvergleich. Konservativer Startvertrag: höchstens 60 Minuten seit Quellinventur und höchstens fünf Minuten seit aktueller Inventur, auch nach dem Hashing. Bei Ablauf neue vollständige frische Evidenz erzeugen, nicht Uhr/Beleg ändern. Ein PASS bedeutet ausschließlich übereinstimmende Evidenz; die Ausgabe enthält immer `transfer_authorized: false`. Kein Netzwerk, keine DB-Zugriffe, keine Schreiboperation auf Backup oder Datenbank. Die fünf Artefakte müssen im PHP-Kontext unter einem privaten kanonischen Pfad außerhalb des Webroots/Repository verfügbar sein, mit demselben Betreiber-UID. Keine Änderung der rm-shell-Richtlinie. PHP-Streams bieten kein openat/O_NOFOLLOW bzw. keine Nanosekunden-stat-Felder; die Implementierung prüft stat/lstat vor und nach dem Öffnen/Lesen und erneut alle Pfadidentitäten. Der Betreiber muss während der Prüfung Änderungen durch den eigenen UID ausschließen; private Verzeichnisrechte verhindern Fremdzugriff. Das Python-Skript bleibt ausschließlich CI-Referenz, mit Paritätsprüfung an einem echten isolierten SQL-Restore und Manipulations-Negativtest. Der native Prüfer startet keine Unterprozesse.

## Separat gegateter tatsächlicher DEV-Transfer

Die schriftliche Marcel-Freigabe vom 07.12.2026 00:45 CET gilt ausschließlich für diesen DEV-Vorgang. Der alte Code verweigert DEV-Force weiterhin. Der native neue Befehl `qa:transfer-historical-dev` ist absichtlich nicht im normal vernetzten Webcontainer ausführbar. Er verlangt eine geprüfte DEV-Revision auf Branch dev, exakt HTTPS-DEV-URL, MySQL-Verbindung nur zu 127.0.0.1, Linux-Netznamespace mit ausschließlich Loopback, den fest gebundenen synthetischen Owner, unabhängig bestätigte Server-/DB-Identität, den Belegpin und expliziten Freigabebezeichner. Der Freigabebezeichner ist eine Vorgangsbindung, **kein** Passwort oder Ersatz für Betreiberidentität.

Betreiber stoppt die verifizierten DEV-Web-/Nginx-/Worker-/DB-Prozesse sauber und sichert das vollständige kalte DEV-Datadir (inkl. Eigentümer/Rechte, ACLs/xattrs, Hash und Vergleich). Unabhängigen kalten Rollback-Klon mit gepinntem Originalimage und vollständiger Inventur prüfen; zusätzlich den oben beschriebenen **frischen logischen Restore** in separater leerer Instanz durchführen. Kein Zugriff auf produktive Mounts, keine Portfreigaben. Ausschließlich das verifizierte DEV-Datadir mit unverändertem Image in einer netzlosen Wartungsinstanz öffnen; alle anderen Writer bleiben gestoppt. PHP-CLI teilt nur deren Loopback-Namespace, mit read-only Code-/Medien-/Beleg-Mounts. Unabhängige Identität der tatsächlich verwendeten DB und privilegierte Objektinventur vor dem Backup bestätigen. Keine Geheimnisse in CLI-Argumenten/Logs.

Nach erfolgreichem separatem Artisan-Belegcheck und noch frischen Zeitgrenzen:

```bash
php artisan qa:transfer-historical-dev "$BACKUP" --expected-source "$SOURCE_FINGERPRINT" --expected-database "$APP_DB" --expected-revision "$VERIFIED_REVISION" --receipt-sha256 "$INDEPENDENT_RECEIPT_SHA256" --expect "$VERIFIED_PREVIEW_DIGEST" --approval=617-2026-12-07T00:45:00+01:00
```

Der Dienst verifiziert den Beleg erneut, gleicht die **tatsächliche** vollständige DB-/Medieninventur mit dem aktuellen Beleg ab, verlangt InnoDB für alle vier Zieltabellen, hält eine äußere Transaktion und prüft nach der Mutation sämtliche nicht betroffenen Tabellen, nicht betroffene Zeilen in Zieltabellen, Schema, exakte Audits, Bytebelege, positive öffentliche Kontrollen sowie vier Rollen-/Katalog-/Suchscopes. Admin/Owner ausschließlich nach tatsächlicher Laratrust-Berechtigung, gewöhnliche Konten unabhängig von `member`-/`user`-Rollennamen. Gültigkeitsfrist auch vor dem Commit; Fehler führen zum Abbruch. Die zweite Ausführung verwendet denselben frischen Beleg, `--expect` mit dem ausgegebenen `after_digest` und zusätzlich `--expect-state` mit dem ausgegebenen `state_digest`; nur der vollständig identische Zustand kann als `verified-no-op` bestätigt werden. Keine zusätzliche Auditzeile. Der Scope-Test ersetzt nicht die Browser-/HTTP-Abnahme. Bei Abbruch können Auto-Increment-Zähler trotz transaktionalem Rollback weiterstehen; exakten physischen Rückrollstand gegebenenfalls aus dem geprüften kalten Klon wiederherstellen, fehlgeschlagenes Datadir getrennt erhalten. Keine Einzelmarkierung zur Umgehung, keine manuelle SQL-Änderung. Vor und nach Überführung gleiche Quiescence und Bindung an frischen Digest, nur 2 Spiel- und 2 Entwicklerklassifikationen plus vier Auditbelege, keine Daten-/Dateilöschung. Abnahme: erwartete neue Digest-/Audit-Zustände, unveränderte übrige Daten/Medien, öffentliche positive Kontrollen, Staff-Zugriff, private Sammlungen und öffentliche API-Ausblendung, danach regulärer Dienstwiederanlauf und dokumentierte Live-Read-only-Kontrolle. Bei Fehler STOP; niemals unmark/reclassify als pauschaler Rollback, da dies QA-Daten publizieren könnte. Verifizierte frische Sicherung in separatem Restore erhalten; echter Restore/Target-Switch nur im freigegebenen DEV-Fenster und ohne Verlust zwischenzeitlicher Writes.

## Isolierte CI

`scripts/ci_historical_qa_backup.py` ist **nur** für die zwei synthetischen MariaDB-CI-Services und nimmt keine Live-Parameter an. Quellinventur, tatsächlicher SQL-Dump, leerer unabhängiger Restore, privilegierte Objektinventur, Restore- und aktuelle Inventur, offline Prüfer und Manipulations-Negativtest liegen vor dem isolierten Transfer. Die Python-Tests prüfen Zeit-, Hash-, Schema-/Medien-, Identitäts-, Vollständigkeits- und Dateisystemgrenzen. Die historischen Browser- und Feature-Tests bleiben verbindlich und unverändert aktiv. Der CI-Backup-Beleg ist synthetisch und wird nicht als realer DEV-Nachweis verwendet.
