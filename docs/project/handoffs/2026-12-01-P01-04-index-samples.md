# Übergabe P01-04 — Historische Index-Stichproben

Datum 2026-12-01. Ausgangsrevision ec75e7e5823a76dd0ca278dc42eb9ed4280455f2. Nur dev. Vorgänger-CI [46724372693](https://github.com/RMArchiv/rmarchiv/actions/runs/46724372693) vollständig success (verify: 155 Tests/2441 Assertions, rar-worker success). #485 geschlossen. #486 vor Umsetzung angelegt, Teil von #474/#452.

## Umsetzung

- Bestehendes player:createinfo --review um extra_detail erweitert, ohne die bisherigen Kategorien zu ändern. Wiederverwendet exakt das bereits validierte ZIP-Verzeichnis in derselben Inspektion und bestehenden Parent-/File-Row-Locks. Kein Entpacken, Hashing oder Codeausführen; keine zusätzliche Archivöffnung für den Review. Unterkategorien disjunkt: fehlende Referenz, exakter Member fehlt, Verzeichnis, native Dateiendung, Savegame-Endung, übergroßer Member oder sonstiger nicht ausgewählter Member. Dateiendungen sind reine Metadatenklassifikation, kein Inhaltstyp-/Malware-Nachweis. Case-Varianten werden nicht aufgelöst. Nur zusätzliche Zeilen ohne kanonischen Key, Key-Variante oder Alias zu erwartetem Member; Summe extra_detail entspricht extra_rows. Keine automatische Löschung, kein Reconcile-Apply, keine Erweiterung der Allowlist.
- Neuer Operator-CLI player:review-index-sample --maker=2 --after=0 --limit=3 (Maker 2/3/9/11, maximal 5 Versionen, exklusiver numerischer Cursor). Nur aktive ungesperrte ZIP-Versionen aktiver nicht-NSFW-Spiele mit vorhandenem Index. Deterministische ID-Reihenfolge, Ausgabe ausschließlich aggregierte Zahlen, Cursor und Zustand. Erwartete Ablehnungen zählen, unerwartete Fehler brechen ab, Cursor bleibt bei letzter abgeschlossener Prüfung. Kooperative 30-s-Grenze zwischen Archiven, kein harter DB-/I/O-Timeout. Keine automatische Pagination, keine repräsentative Zufallsstichprobe. Exit 1 bei Abweichung, Ablehnung oder unvollständiger Stichprobe. Kein Massenimport oder neue Webroute.
- Drei neue Tests: reale synthetische ZIP-Member-/Directory-Klassifikation mit fehlender/null/abweichender Referenz, stabile Bestands-IDs und Originalbytes, blockierter Reconcile; begrenzte Stichprobe/Cursor/Filter/Ablehnung und ungültige Optionen; Größenklassifikation mit synthetischen Metadaten. Vorhandener Review-Test ergänzt. PHP-Lint grün; neue isolierte DB-Tests noch nicht ausgeführt (vorherige Sicherheitsblockade beim Start der Test-DB, nicht erneut versucht oder umgangen). Bestehende CI nach Push prüfen. DEV CLI-Hilfe erfolgreich, /games/2759 und /resources je HTTP 200, git diff --check grün. Keine Migration, Konfigurations-/Assetänderung notwendig.

## Tatsächliche DEV-Stichprobe (lesend)

Je drei erste vorhandene geeignete Indizes je Maker, jeweils als www-data. Alle vier Stichproben vollständig abgearbeitet; Exit 1 aufgrund der erwarteten Abweichungen bzw. Ablehnungen. Keine unerwarteten Fehler. Keine konkreten Originalnamen/Pfade, Titel oder private Spielinhalte ausgegeben oder dokumentiert.

| Maker-ID | ausgewählt | geprüft | abgewiesen | erwartet | alt | nur Value-Schreibweise | extra | native Endung | sonstiger ausgeschlossener Member |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| 2 | 3 | 3 | 0 | 2786 | 2790 | 2786 | 4 | 4 | 0 |
| 3 | 3 | 3 | 0 | 2179 | 2186 | 2179 | 7 | 4 | 3 |
| 9 | 3 | 3 | 0 | 1845 | 1853 | 1845 | 8 | 3 | 5 |
| 11 | 3 | 1 | 2 | 845 | 846 | 845 | 1 | 1 | 0 |
| Summe | 12 | 10 | 2 | 7655 | 7675 | 7655 | 20 | 12 | 8 |

Alle 7655 erwarteten Zeilen der zehn geprüften Indizes haben exakt gleiche Schlüssel/Member; nur Value-Groß-/Klein-/Separator-Schreibweise abweichend. Keine fehlenden kanonischen Schlüssel, doppelten Schlüssel, Key-Varianten oder abweichenden Member. Alle 20 zusätzlichen Zeilen zeigen auf tatsächlich vorhandene nicht ausgewählte ZIP-Member. Historischer Generator (Baseline 051efcf9) hatte breitere Pfad-/Suffixlogik und EXE/DLL in der Rootliste. Dies erklärt die Klasse, nicht die tatsächlichen Inhalte/Spielbarkeit. Zwei Maker-11-Versionen abgewiesen, genaue Ursache in dieser aggregierten Stichprobe nicht erhoben. Stichprobe nicht repräsentativ für Gesamtbestand. Keine Bestandsmutation, kein bestätigter Reconcile und kein echter Spiel-/Browserlauf.

## Fortsetzung / Rückrollpfad

CI prüfen, #486 nur bei grüner Abnahme schließen. #474 bleibt für gezielte Klassifizierung der sonstigen ausgeschlossenen Member und abgewiesenen Archive, Entscheidung zum Erhalt und zur Auslieferung historischer Zusatzzeilen, weitere Stichproben und echte Player-Kompatibilität offen. Keine IDs umhängen oder ungeprüft löschen. #475/#477 Worker-Betriebs-/Decoderfreigabe, #476 private Veröffentlichung/Resolver, #452 echte Last-/Browserabnahme; weitere offene Gates in [Abnahmematrix](../P01-04-ACCEPTANCE.md). P01-04 IN_PROGRESS, 3/52 DONE. Rollback gezielter Revert; keine Datenrollback nötig. Keine Produktion.
