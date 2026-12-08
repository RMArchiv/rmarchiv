# #751 — Datenschutzprüfung der Backup-Sicherheitsdaten (08.12.2026)

Status: technische Auskunft und Löschgrenzen implementiert, isolierte CI-Abnahme ausstehend. Aufbewahrungsentscheidung durch Marcel offen. Keine rechtliche Freigabe und keine Live-Löschung.

## Zweck und Datenminimierung

Direkte Backup-Berechtigung in Laratrust. Audit ausschließlich actor_id, target_user_id, granted, created_at und technische Zeilen-ID. Zweck: nachvollziehbare privilegierte Rechtevergabe, Entzug und Untersuchung von Missbrauch. Kein Klartexttoken, Hash, IP, User-Agent, Dateipfad, Archiv-ID oder Downloadinhalt in der Audittabelle. In users nur aktueller zufälliger Credential-Hash, Erstellungs- und letzter erfolgreich autorisierter Nutzungszeitpunkt. Rotation, Widerruf, Entzug und Sperrung löschen/ersetzen alte Credential-Metadaten. Keine individuellen Downloadprotokolle aus dem Backup-Endpunkt. Normale User-Serialisierung/Revisionshistorie enthält keine Credential-Metadaten.

## Auskunft und Löschung

Bestehender privater P04-NDJSON-Export und derselbe autorisierte einmalige Auskunftsweg für gesperrte Konten enthalten jetzt backup_credential_metadata (eigene direkte Berechtigung, Vorhandensein eines aktuellen Hashs als Boolean, Kontosperrstatus, Erstellungs-/Nutzungszeit) und backup_permission_event (ob selbst gehandelt und/oder betroffen, grant/revoke, Zeitpunkt). Ausschließlich eigene Beteiligung, bounded keyset read, kein globaler Audit-ID-Wert, kein fremder Benutzername/ID, kein Hash oder Token. Bei begründetem weitergehenden Auskunftsbedarf bleibt die Betreiberprüfung des konkreten Falls erforderlich. Keine normale Sperrumgehung. Auskunft funktioniert unabhängig von Featureflag. Vor additiver Migration existiert keine solche Audittabelle.

Bibliothekslöschung P04 ist kein Kontolösch- oder Sicherheitsereignis: Audit und Backup-Zugang bleiben getrennt, UI erklärt den Umfang. Token kann gesondert widerrufen werden. Bei physischer Kontolöschung werden Userzeile inklusive Hash und Zeitstempeln sowie direkte Rechte entfernt, genau die eigenen actor_id/target_user_id-Referenzen auf null gesetzt. Historische Grant/Revocation-Ereignisse und fremde Referenzen bleiben im bestehenden isolierten Account-Erasure-Vertrag erhalten; durch verbleibende Zeitstempel bzw. fremde Referenzen sind diese Daten nicht pauschal als anonym zu betrachten. Kein neuer produktiver Kontolöschweg. Testet beide Beteiligungsrichtungen und fremde Credential-/Auditdaten. Restore-Journal-Replay der Account-Erasure bleibt Teil des bestehenden Betriebs-Gates.

## Aufbewahrung — Betreiberentscheidung erforderlich

Aktuell keine zeitgesteuerte Bereinigung. Das ist ein offener Releasepunkt, keine genehmigte unbegrenzte Aufbewahrung. ADR-0013 betrifft Spielsessions, nicht dieses Audit. ADR-0015 R1 betrifft personenbezogene Sicherungskopien, nicht die aktive Audittabelle.

Vorschlag A: 90 Tage rollierend für alle Backup-Berechtigungsereignisse, unabhängig vom Kontostatus, anschließend gezielte altersbasierte Bereinigung mit aggregiertem Nachweis. Konkrete Sicherheitsvorfälle nur mit dokumentierter Zweck-/Fristentscheidung als gesonderter Betreiberfall. Alternative B: 180 Tage bei belegtem längerem Untersuchungsbedarf. Marcel legt Frist, Zweck/Rechtsgrundlage, berechtigten Zugriff, ggf. Ausnahmen und Datenschutzhinweis fest. Keine Purge-Implementierung oder Ausführung ohne diese Entscheidung; keine älteren Sicherungskopien löschen. Hash und Metadaten eines noch aktiven Tokens bleiben nur für dessen Laufzeit erhalten. R1-Kopien verbleiben bis zum gesondert nachgewiesenen Ablauf; reale Sicherungsziele und Löschkontrolle #647/#733 bleiben beim Betreiber.

## Restore und Aktivierungsgrenze

Ältere DB-Sicherungen können einen damals gültigen inzwischen widerrufenen Hash und alte Berechtigungen enthalten. Daher bei jeder Wiederherstellung gemeinsame Backup-Funktion vor dem Start der Writer deaktivieren, niemals alte Token als gültig behandeln. Vor neuer Freigabe sämtliche wiederhergestellten Backup-Credential-Metadaten im quarantänisierten Restore gezielt invalidieren und aktuelle direkte Grants unabhängig vom alten Stand durch Marcel prüfen, Journal-Löschbarriere anwenden, neu ausstellen. Dieser Betriebsnachweis und automatisierte Restore-Invalidierung sind noch nicht abgenommen, keine Behauptung sicherer produktiver Restore-Reaktivierung. #751 nicht aktivieren/schließen, solange die erforderliche Entscheidung und sichere Freigabe fehlen. Keine neue PROD- oder DEV-Operation.

## Tests

BackupPrivacyTest: zwei Beteiligungsrichtungen, dritte fremde Identität, mehr als 100 Auditzeilen und ältere Ereignisse, eigene Metadaten, keine Geheimnisse/fremden Identitäten, Flag-off, P04-Löschgrenze, Tokenwiderruf. RestrictedPrivacyDeliveryTest: tatsächliche eingeschränkte Einmal-Auskunft enthält genau eigenes Auditereignis, fremdes Ereignis nicht enthalten. P04PrivacyTest: isolierte physische Kontolöschung entfernt Credential und direkte Berechtigung, nullt eigene Referenzen, fremde Daten bleiben. Vollständige isolierte CI noch ausstehend.

## 08.12.2026 — verpflichtende Restore-Invalidierung (#753)
Supervisor-Entscheidung umgesetzt: gemeinsamer Gate plus extern gehaltene Generation und bestätigter DB-Marker, verwaltete Restore-Pfade löschen sämtliche Backup-Credentials und schließen den Marker. Neue Generation, Writer-Fence, aktuelle Rechteprüfung und expliziter Reset vor Freigabe. Siehe BACKUP-RESTORE-EPOCH-RUNBOOK.md. Keine automatische Erkennung eines ungekennzeichneten Roh-Rollbacks mit gleicher externer Generation; Betriebsablauf zwingend. Remote-CI ausstehend. Aufbewahrungsentscheidung weiterhin offen, keine Purge-Aktivierung.
