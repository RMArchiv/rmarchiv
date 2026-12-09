# 2026-12-09 — #465 absolute MV-Launch-Gültigkeit

## Ausgangslage

DEV 337ae73d, CI 48253375287 komplett grün (4/4). #751/#752/#753/#758 nach GitHub-Abgleich CLOSED/DONE im vom Owner freigegebenen technischen DEV-Umfang. Keine Aktivierung der Backup-Funktion, keine Änderung der externen Restore-Epoch, kein echter Token. #449 externe Betriebsabnahme und #394 Gesamtgate bleiben offen. #465 gemäß Nutzerauftrag fortgesetzt.

## Änderung

MvPlayerSession speichert neben der Cache-TTL eine absolute Integer-Ablaufzeit. Normale Launches maximal 7200 tatsächliche Sekunden; die begrenzte DEV-QA-Probe übernimmt ihre bestehende exakte Frist. Gemeinsamer Resolver verweigert ab der Frist und bei fehlender oder nicht-integer Frist mit 404. Alte gecachte Tickets benötigen einen Reload. Ressourcen, Save-Bridge und Tracking nutzen denselben Resolver. Session-, Origin-, Policy-, Archiv-/Index- und Generation-Guards unverändert. Kein Eingriff in Schema, Konfiguration, Assets oder echte Archivdaten.

## Tests und DEV

Synthetische MvPlayerIsolationTest-Regression: Cache-TTL absichtlich über die ursprüngliche Frist verlängert, Ressource und Save-Lesen eine Sekunde vor Ablauf positiv, ab Deadline Ressourcen, Save-Lesen/Schreiben und Tracking-Start verweigert; keine Spielstand-/Tracking-Mutation. Alt-Record ohne Ablaufzeit verweigert, neuer Launch erfolgreich. QA-Probe speichert genau die konfigurierte Frist. PHP lint 2/2 PASS, git diff --check PASS, DEV /games HTTP 200. Datenbankgestützte Tests nicht auf DEV ausgeführt; vollständige isolierte Remote-CI einschließlich Browser noch ausstehend. Keine tatsächliche authentifizierte DEV-Player-Probe in dieser Runde.

## Rollback / nächster Schritt

Bei Regression zielgerichteten Code-Revert prüfen; keinen Rückfall auf alte unsichere same-origin MV-Ausführung. Keine Datenmigration. CI-Run anhand des Paketcommits prüfen, dann nächste offene #465-Abnahmekriterien auswerten. #465 IN_PROGRESS, #468 bleibt DEV-spezifisch DONE. #757 nach den festgelegten Abhängigkeiten. Keine PROD-/Proxy-Änderung, keine Credentials ausgegeben.
