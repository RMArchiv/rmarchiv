# R1 — Backup-Inventar für zwei Zielsysteme (#647/#733)

Betreiberentscheidung 08.12.2026: genau zwei physische Ziele: `rmarchiv-local` (RMArchiv-Server), `rmarchiv-second-root` (zweiter Root-Server, ausschließlich durch Marcel verwaltet). DB-, Storage- und sonstige Sicherungskopien einschließlich zusätzlicher Kopien auf dem jeweiligen Ziel vollständig erfassen. Keine Verbindung zum zweiten Server durch den Entwicklungsagenten. Kein automatischer Löschjob, keine Änderung vorhandener Aufbewahrung, kein Löschen durch die Prüfung.

## 1. Bestand und Fristen (durch Marcel auf beiden Hosts)

- Alle Backup-Verzeichnisse, zusätzliche Kopien, Hardlinks, Snapshots, Papierkorb und Aufbewahrung des Sicherungsdienstes erfassen. Eindeutige, nicht personenbezogene IDs je Kopie und Ziel vergeben. Den vollständigen Soll-Zielregister-Pin getrennt aufbewahren. Ein leeres oder unvollständig kontrolliertes Ziel nicht als vollständig attestieren.
- R1: Originalerstellungszeit in UTC-Epoch, nicht Kopierzeit oder durch Kopieren geänderte mtime. Ablauf = Originalerstellungszeit + 2592000 Sekunden. Das gilt auch für eine später auf den zweiten Server kopierte ältere Sicherung.
- Gesonderte aktuelle Löschjournal-Kopie einschließlich Schlüssel-Verfügbarkeit und Head-Pin erhalten. Das Journal ist keine gewöhnliche historische Nutzdatenkopie und darf nicht nach einem bloßen 30-Tage-Alter gelöscht werden: maßgeblich sind alle davon betroffenen Sicherungen, der Recovery-Puffer nach ADR-0015 und nachweislich sichere Wiederherstellbarkeit. Bei unklarer Journal-/Backup-Abhängigkeit keine Löschung; als offener Befund dokumentieren.
- Verschlüsselung/Entschlüsselbarkeit nach Sicherungsformat und separater Schlüsselverwahrung prüfen, Zugriff und Freigaben kontrollieren. Dateimodus 0600 allein beweist weder Verschlüsselung noch vollständige Zugriffsbeschränkung.

## 2. SHA-256-Nachweise

Für jede explizit identifizierte Datei den bei Erstellung bzw. authentifizierter Quelle unabhängig aufbewahrten SHA-256 der verschlüsselten Bytes übernehmen. Auf jedem Ziel die tatsächlich vorhandene Datei bei ruhenden Schreibern mit `sha256sum -- "$artifact"` prüfen. Größe und Dateimetadaten vor/nach der Prüfung kontrollieren. Kein Hash einer anderen Kopie als beobachteten Hash ausgeben. Abweichung, fehlender Sollwert, instabile Datei oder fehlende Schlüsselprüfung sind Befunde, niemals PASS.

Die v2-Prüfung verlangt für vorhandene Dateien einen höchstens 24 Stunden alten Hash (gewähltes technisches Prüfintervall für große Sicherungen). Unmittelbar zur gemeinsamen Bestandsattestation erneut die unveränderten Metadaten und den unveränderten Zugriffsschutz prüfen. Bei Änderung erneut hashen; keine künstlich aktualisierten Zeitstempel. Die Bestandsattestation selbst bleibt höchstens fünf Minuten alt.

## 3. Löschkontrolle (nur Betreiber)

1. Vor einem Löschlauf eine vollständige Vorschau der tatsächlich abgelaufenen Kopien mit Originaldatum, ID, erwartetem/aktuellem Hash und Ziel erstellen. Aktuelle unabhängige Journal-Kopie, alle Aufbewahrungsvoraussetzungen, Recovery-Puffer und erforderliche Wiederherstellbarkeit prüfen. Bei Zweifel nicht löschen.
2. Nach separater Betreiberfreigabe ausschließlich konkret identifizierte abgelaufene Kopien entfernen, niemals Platzhalter, Wildcards, aktive Sicherung, Schlüssel oder aktuell benötigte Journal-Kopie. Löschung und Fehler dokumentieren.
3. Separat verifizieren, dass die betreffende Kopie tatsächlich nicht mehr vorhanden/abrufbar ist, einschließlich zusätzlicher Links, Snapshots, Versionen oder sonstiger Wiederherstellungsmöglichkeiten auf dem Ziel. Nur geprüfte Abwesenheit mit `verified_at` bestätigen.
4. Eine private minimale Löschquittung mit Kopie-ID, Ziel, Originaldatum, verschlüsseltem Datei-SHA-256, Löschzeit, Prüfzeit und Ergebnis erzeugen und SHA-256 der Quittung getrennt behalten. Keine Dateiinhalte, Schlüssel, Kontakte, Server-Adressen oder personenbezogenen Angaben im öffentlichen Issue. Eine Quittung ersetzt keine tatsächliche Prüfung der Abwesenheit.

## 4. Maschinell lesbare Nachweise

Je Ziel privat eine JSON-Datei `local.json` / `second-root.json` mit den Schlüsseln `attestations` (genau ein Objekt) und `copies` (alle eigenen Kopien) erstellen. Gemeinsamen Zeitpunkt `as_of` abstimmen; ausschließlich tatsächlich überprüfte Werte eintragen. Kopie-ID global eindeutig. Die Objekt-Reihenfolge ist Teil des bestehenden strikten Prüfvertrags.

Attestation:

```json
{"target":"rmarchiv-local","complete":false,"as_of":1800000000}
```

Beispiel einer vorhandenen Kopie (ausschließlich synthetische Schema-Werte, kein echter Nachweis):

```json
{
  "id":"local-example-1",
  "target":"rmarchiv-local",
  "created_at":1799913600,
  "encrypted":true,
  "restricted_access":true,
  "state":"present",
  "deleted_at":null,
  "verified_at":null,
  "bytes":4096,
  "expected_sha256":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa",
  "observed_sha256":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa",
  "hash_verified_at":1800000000,
  "deletion_evidence_sha256":null
}
```

Für `state: "deleted"` ursprüngliche Dateigröße/Hashes behalten, tatsächlichen `deleted_at`, separat geprüften `verified_at` und SHA-256 der privaten Löschquittung eintragen. Hash-Beobachtung muss spätestens beim Löschen stattgefunden haben. Bei fehlendem beobachtetem Hash beide Beobachtungsfelder auf null setzen. Keine fiktiven Nachweise. `complete: true` nur nach vollständiger Zielprüfung.

Marcel überträgt ausschließlich die private Nachweisdatei des zweiten Servers über seinen vorhandenen sicheren Kanal. Kein Zugriff des Assistenten auf den zweiten Root-Server erforderlich. Auf dem RMArchiv-Server beide Dateien in einem privaten 0700-Verzeichnis zusammenführen (Dateien 0600):

```bash
umask 077
jq -n --argjson ts "$AS_OF" --slurpfile local local.json --slurpfile remote second-root.json '
  {version:2,as_of:$ts,expected_targets:["rmarchiv-local","rmarchiv-second-root"],
   attestations:($local[0].attestations+$remote[0].attestations),
   copies:($local[0].copies+$remote[0].copies)}
' > retention-inventory.json
sha256sum retention-inventory.json
printf '%s\n' rmarchiv-local rmarchiv-second-root > expected-targets.txt
sha256sum expected-targets.txt
```

Soll-Zielregister und Manifest-Hash getrennt und vertrauenswürdig behalten, nicht aus unbekanntem Manifest nachträglich als Soll ableiten. Die bestehende Offline-CLI wird mit dem privaten, read-only gemounteten Manifest, unabhängigem Manifest-SHA, Zielregister-SHA und exakt getestetem DEV-Commit aufgerufen:

```text
php artisan privacy:retention-assess /evidence/retention-inventory.json
  --expected-sha256=<manifest-sha256>
  --expected-targets-sha256=<target-register-sha256>
  --expected-revision=<tested-dev-commit>
```

Ein `declared_inventory_pass` bestätigt nur den deklarierten Bestand nach R1, inklusive Zielabdeckung, Fristen, Prüfsummen, Löschquittungen und mindestens einer aktuell nachgewiesenen vorhandenen Kopie je Ziel. `actual_inventory_verified=false` und `cleanup_authorized=false` bleiben unverändert. Vollständigkeit, Schlüsselverwahrung, tatsächliche Löschung und das zweite Ziel bleiben separat durch Marcel nachzuweisen. Historisches v1 ist nur für alte synthetische Prüffälle vorgesehen und akzeptiert die echten Ziel-IDs nicht.

## #766 — Current historical media policy artifact

Native v2 backup bundles include a validated private policy sidecar in addition to SQL and manifest. Include all three files when retaining a bundle and attest the actual complete private copy. Separately retain the independently current policy and its current trusted digest on the authorized targets, outside historical DB restore points and ordinary expired bundle deletion. Never overwrite it from an older DB backup or use a content rescan to recreate deleted-context bindings. Use the recovery procedure in DATABASE-BACKUP-RUNBOOK.md. Apply the existing access/encryption and target attestations. No claim of second-root copying, R1 completion or promotion from the code/CI proof.
