# Private RAR-Ableitung: unabhängige Kandidatenprüfung

Stand 2026-12-01, P01-04.25, #485 (vorbereitende Teilaufgabe von #476/#475). ADR-0005 bleibt Proposed. Diese Funktion ist **keine Betriebs-, Malware-, Rechte- oder Engine-Freigabe**, keine Veröffentlichung, kein Player-Resolver und keine automatische Konvertierung. Der ursprüngliche RAR-Download bleibt unverändert. Keine echten Kandidaten auf DEV importiert oder verifiziert.

## Vertrauensgrenze und Übergabe

Erst nach tatsächlicher Worker-Betriebsfreigabe (#475) und einem vollständig beendeten, erfolgreich abgenommenen Supervisor-Lauf darf ein vertrauenswürdiger Operator eine Kopie seines Ergebnisses in den privaten Anwendungsbereich übergeben. Voraussetzung: Supervisor Exit 0 UND passender rootseitiger accepted.json-Marker, keine pending-/aborted-/unklaren Zustände. Rootseitige Betriebsprüfung und kontrollierte Übergabe erfolgen außerhalb des Webcontainers. Das Websystem darf weder den Docker-Socket noch den rootseitigen Scratch-Mount erhalten. Kein Webupload dieses Formats, keine automatische Übergabe oder Bereinigung.

Privater Disk-Name rar_candidates, Wurzel storage/app/private/rar-candidates. Der Operator richtet ausschließlich für eine explizite Run-ID (32 kleine Hexzeichen) ein privates Verzeichnis ein und kopiert genau die zwei geprüften Dateien accepted.json (Original-Supervisormarker) und derived.zip (unveränderte Ergebnisbytes) dorthin. Root-/Jobverzeichnis kanonisch, keine Symlinks, kein Schreibrecht für Gruppe und keine Rechte für sonstige Benutzer; beispielsweise 0750, Dateien regulär mit einem Hardlink und beispielsweise 0440. Vertrauenswürdige Eigentümer, unveränderlicher Original-/Kandidatenstorage und ein sicherer Übergabepfad sind zusätzliche betriebliche Voraussetzungen. Diese App-Prüfung attestiert nicht die Herkunft des kopierten Markers kryptografisch und kann den Supervisor-Exit nicht selbst beobachten. Image-ID ausdrücklich aus dem separat genehmigten Image-Stand übernehmen, nicht aus ungeprüften Kandidatenmetadaten ableiten. Kein automatischer Installer oder Host-/Berechtigungsänderung.

## Read-only-Vertrag

Im isolierten ressourcenlimitierten Operator-CLI-Kontext, als Anwendungsbenutzer mit ausschließlich den erforderlichen Rechten:

```sh
php artisan player:verify-rar-derivative <gamefile-id> <run-id> <approved-sha256-image-id>
```

- Nur aktiver, ungesperrter RAR-Originaldatensatz mit aktiver Parent-Game-Relation und EasyRPG-Maker 2/3/9/11. MV separat (#465/#468). Keine freien Dateipfade oder Auflösung via Dateinamen aus Quittung. Parent-/File-Row-Locks wie beim Indexer, kein Update/Insert.
- Vollständige kanonische private Verzeichnisstruktur, reguläre Single-Link-Dateien, begrenzte Markerdatei 4096 Bytes. Exaktes Image und Receipt-Schema 1 mit typisierten, begrenzten Werten, ASCII-Digestkonvention, kanonischer sorted-key Supervisor-JSON-Vertrag; doppelte Keys und unbekannte Felder verweigert. Nur RAR4/5-Signatur (keine erneute RAR-Dekodierung). Metadaten-Dateigröße und tatsächliche Originalgröße müssen mit Quittung übereinstimmen.
- Original maximal 2.147.483.647 Bytes, ZIP maximal 1100 MiB, 20.000 reguläre unverschlüsselte deflate-Mitglieder, 20.000 implizite Verzeichnisse, 64 MiB je Mitglied, 1 GiB tatsächliche entpackte Summe, 1024 Pfadbytes/32 Komponenten. Keine Symlinks, Traversal, ambigen casefold-Pfade/Directory-Konflikte, Verzeichniseinträge oder Sonderdateien. ZIP-Verzeichnis CHECKCONS. Alle Mitglieder werden größen- und CRC-geprüft gelesen, auch nicht für EasyRPG ausgewählte Mitglieder; keine Ausführung, kein Entpacken auf Platte. Bestehende Engine-Wurzel-/Manifestprüfung separat wiederverwendet (genau eine gültige EasyRPG-Metadatenwurzel, erlaubte Asset-Mappings). Quittung muss Zählung und tatsächliche expandierte Bytes bestätigen.
- SHA256 beider vollständigen Dateien vor und nach Verarbeitung, Identitäts-/Stat-Abgleich einschließlich Inode, Größe, Zeitstempel, Modus und Linkanzahl; Markerbytes erneut vergleichen. Kooperative 120-s-Grenze zwischen Operationen (kein harter I/O-/CPU-/RAM-Timeout, externe Isolation nötig). Keine Garantie bei böswilligen externen Änderungen oder ausgetauschtem Storage zwischen Checks. Keine dauerhaft publizierte Quittung oder persistente DB-Zuordnung.
- Erfolg: candidate-verified mit Original-ID, Datei-/Byte-/Player-Entry-Zahlen und beiden SHA256. Kein Pfad/Dateiname im Ergebnis. Exit 1 bei Abweichung, fixe Validierungsfehler, kein öffentlicher Zugriff. Ein erfolgreicher Review ist nur ein Kandidatennachweis zu diesem Zeitpunkt; er belegt nicht erneut die vollständige Äquivalenz der RAR-Dekodierung, der die vorgelagerte Worker-/Supervisor-Prüfung zugrunde liegt.

## Noch offen

#485 CI-Abnahme der synthetischen Kandidatenprüfungen. Synthetische RAR-Signatur im PHP-Test ist bewusst kein Decoder-Nachweis; echte Worker-Tests separat. #475/#477 Betriebs-/Decoder-/Image-Freigabe, tatsächlicher sicherer Übergabeprozess, #476 atomare/idempotente private Veröffentlichung, persistente Provenienzzuordnung und ausschließlich autorisierte Player-Pfad-Auflösung, Widerruf bei Replacement/Sperre/Withdrawal, echte Engine-Abnahme und Original-/Savegame-Erhalt. Nicht vor Erfüllung der Abhängigkeiten aktivieren. Keine Änderung der alten deaktivierten Konvertierungs-CLI. Rollback gezielter Code-Revert, Disk-Konfigurationscache löschen, keine unbekannten Kandidaten/Originale löschen.
