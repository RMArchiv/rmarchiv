# Projektstatus — operative Wahrheit

Stand: 2026-12-01. P01-01 bis P01-03 abgeschlossen. Baseline: dev 051efcf9. 48 Pakete TODO, 1 IN_PROGRESS, 3 DONE. Nächster Schritt: **P01-04 fortsetzen: CI des Asset-Kollisions-Erhaltungsmodus prüfen; #481/#482/#483/#484/#485/#486/#487 geschlossen (CI 46729822909 success); #488 expliziter Erhalt einer eindeutig passenden historischen Auswahl, DEV-Vorschauen beide blockiert (vier Kollisionskeys mit mehreren Altzeilen), CI ausstehend; #476 Veröffentlichung und Player-Auflösung bleiben von #475 abhängig; #469 sechs historische Formate zuvor lokal geprüft, 142/142 Tests; [P01-04-Abnahmematrix](P01-04-ACCEPTANCE.md) mit Restkriterien. #450/#451/#469 Browser-/Legacy-/Ingress-/Retention-Abnahme, #462 Browserabnahme, #449 externe Dienstkonfiguration, #471 fehlendes Original, #465/#468 sichere MV-Betriebsfreigabe, #452/#474/#470/#475/#476/#477 Player-/RAR-Restarbeiten offen. #478/#479/#480 geschlossen**, siehe [Phase 01](phases/01-stability-security.md). Keine Produktionsfreigabe. Vor Umsetzung erneut git status, aktuellen Branch und Isolation der Test-DB prüfen.

## Fortschritt
GitHub-Issues ergänzen diesen Status: [Zuordnung und Pflege](ISSUES.md).
DONE 3/52; IN_PROGRESS 1; BLOCKED 0; TODO 48; SKIPPED 0. Zähler bei jeder Statusänderung aktualisieren. Statuswerte: TODO, IN_PROGRESS, BLOCKED, DONE, SKIPPED (nur explizit freigegeben). DONE nur gemäß QUALITY und Paketabnahme. Nach jedem Schritt Handoff verlinken; keine Teilerledigung als DONE.

| ID | Status | Evidenz / Commit / Handoff |
|---|---|---|
| P01-01 | DONE | [CI #46536042319](https://github.com/RMArchiv/rmarchiv/actions/runs/46536042319), [Abnahme](handoffs/2026-12-01-P01-01-ci-acceptance.md) |
| P01-02 | DONE | [Abnahme](handoffs/2026-12-01-P01-02-final-acceptance.md), [CI #46593533804](https://github.com/RMArchiv/rmarchiv/actions/runs/46593533804), [Zugriffsmatrix](ACCESS-MATRIX.md), [Shoutbox-Cache](handoffs/2026-12-01-P01-02-shoutbox-cache.md), [Community-Regressionen](handoffs/2026-12-01-P01-02-community-regressions.md), [Browser- und Rollenabnahme](handoffs/2026-12-01-P01-02-browser-acceptance.md), [Ausgabe und API-Cache](handoffs/2026-12-01-P01-02-content-boundaries.md), [Registrierung und Profile](handoffs/2026-12-01-P01-02-registration-profile.md), [Download und Staging](handoffs/2026-12-01-P01-02-archive-boundaries.md) |
| P01-03 | DONE | [CI #46611883093](https://github.com/RMArchiv/rmarchiv/actions/runs/46611883093), [Abschluss](handoffs/2026-12-01-P01-03-final-acceptance.md), [#393](https://github.com/RMArchiv/rmarchiv/issues/393), [Teil 1: Konto, Listen und CSRF](handoffs/2026-12-01-P01-03-account-list-csrf.md), [Teil 2: Admin/Moderation und Issue-Pflege](handoffs/2026-12-01-P01-03-admin-moderation-issues.md), [Teil 3: Archiv- und Katalogaktionen](handoffs/2026-12-01-P01-03-archive-catalog-mutations.md), [Teil 4: Forum und Spielstände](handoffs/2026-12-01-P01-03-forum-savegames.md), [Teil 5: Test- und Spielzeit-Routen](handoffs/2026-12-01-P01-03-test-playtime.md), [Teil 6: Routen- und Browserabnahme](handoffs/2026-12-01-P01-03-http-browser-acceptance.md), [HTTP-Vertrag](HTTP-SEMANTICS.md) |
| P01-04 | IN_PROGRESS | [#394](https://github.com/RMArchiv/rmarchiv/issues/394), [Teil 1: Player-Dateigrenzen und Backup-Readiness](handoffs/2026-12-01-P01-04-player-archive-readiness.md), [Backup-Vertrag](BACKUP-DOWNLOAD.md), [Teil 2: kontrollierte Datei-Auslieferung](handoffs/2026-12-01-P01-04-stored-content.md), [Teil 3: MV-Isolation](handoffs/2026-12-01-P01-04-mv-isolation.md), [ADR-0004](decisions/0004-mv-runtime-isolation.md), [Teil 4: Upload-Grenzen und Fehlerkompensation](handoffs/2026-12-01-P01-04-upload-safety.md), [Teil 5: Originalerhalt und Wiederherstellung](handoffs/2026-12-01-P01-04-archive-lifecycle.md), [Teil 6: ZIP-Metadatenindexer](handoffs/2026-12-01-P01-04-zip-index.md), [Teil 7: Hash-Indexer](handoffs/2026-12-01-P01-04-hash-index.md), [Teil 8: RAR-Worker](handoffs/2026-12-01-P01-04-rar-worker.md), [ADR-0005](decisions/0005-rar-worker.md), [Teil 9: Worker-Build-Korrektur](handoffs/2026-12-01-P01-04-rar-build.md), [Teil 10: Altindex-Review](handoffs/2026-12-01-P01-04-index-review.md), [Teil 11: RAR-Decoder-Integrität](handoffs/2026-12-01-P01-04-rar-decoder.md), [Teil 12: RAR-Format- und CLI-Tests](handoffs/2026-12-01-P01-04-rar-runtime.md), [Teil 13: RAR-Ressourcenlimits und Startvertrag](handoffs/2026-12-01-P01-04-rar-limits.md), [Teil 14: Host-Supervisor](handoffs/2026-12-01-P01-04-rar-supervisor.md), [Teil 15: Scratch und Abbruch-Reconciliation](handoffs/2026-12-01-P01-04-rar-reconciliation.md), [Teil 16: EasyRPG-Reindex](handoffs/2026-12-01-P01-04-index-reconcile.md), [Reindex-Vertrag](PLAYER-INDEX-RECONCILIATION.md), [Teil 17: Upload-Abnahme](handoffs/2026-12-01-P01-04-upload-acceptance.md), [Teil 18: Player-Kapazität](handoffs/2026-12-01-P01-04-player-capacity.md), [Teil 19: Hash-Reconcile](handoffs/2026-12-01-P01-04-hash-reconcile.md), [Hash-Reconcile-Vertrag](PLAYER-HASH-RECONCILIATION.md), [Teil 20: RAR-Kandidatenprüfung](handoffs/2026-12-01-P01-04-rar-candidate-review.md), [RAR-Kandidatenvertrag](RAR-DERIVATIVE-REVIEW.md), [Teil 21: Index-Stichproben](handoffs/2026-12-01-P01-04-index-samples.md), [Teil 22: Native Altzeilen](handoffs/2026-12-01-P01-04-native-index-retention.md), [Teil 23: Asset-Kollisionen](handoffs/2026-12-01-P01-04-collision-retention.md), [Abnahmematrix](P01-04-ACCEPTANCE.md) |
| P01-05 | TODO | [#395](https://github.com/RMArchiv/rmarchiv/issues/395) |
| P01-06 | TODO | [#396](https://github.com/RMArchiv/rmarchiv/issues/396) |
| P01-07 | TODO | [#397](https://github.com/RMArchiv/rmarchiv/issues/397) |
| P01-08 | TODO | [#398](https://github.com/RMArchiv/rmarchiv/issues/398) |
| P02-01 | TODO | [#399](https://github.com/RMArchiv/rmarchiv/issues/399) |
| P02-02 | TODO | [#400](https://github.com/RMArchiv/rmarchiv/issues/400) |
| P02-03 | TODO | [#401](https://github.com/RMArchiv/rmarchiv/issues/401) |
| P02-04 | TODO | [#402](https://github.com/RMArchiv/rmarchiv/issues/402) |
| P02-05 | TODO | [#403](https://github.com/RMArchiv/rmarchiv/issues/403) |
| P03-01 | TODO | [#404](https://github.com/RMArchiv/rmarchiv/issues/404) |
| P03-02 | TODO | [#405](https://github.com/RMArchiv/rmarchiv/issues/405) |
| P03-03 | TODO | [#406](https://github.com/RMArchiv/rmarchiv/issues/406) |
| P03-04 | TODO | [#407](https://github.com/RMArchiv/rmarchiv/issues/407) |
| P03-05 | TODO | [#408](https://github.com/RMArchiv/rmarchiv/issues/408) |
| P03-06 | TODO | [#409](https://github.com/RMArchiv/rmarchiv/issues/409) |
| P04-01 | TODO | [#410](https://github.com/RMArchiv/rmarchiv/issues/410) |
| P04-02 | TODO | [#411](https://github.com/RMArchiv/rmarchiv/issues/411) |
| P04-03 | TODO | [#412](https://github.com/RMArchiv/rmarchiv/issues/412) |
| P04-04 | TODO | [#413](https://github.com/RMArchiv/rmarchiv/issues/413) |
| P04-05 | TODO | [#414](https://github.com/RMArchiv/rmarchiv/issues/414) |
| P04-06 | TODO | [#415](https://github.com/RMArchiv/rmarchiv/issues/415) |
| P05-01 | TODO | [#416](https://github.com/RMArchiv/rmarchiv/issues/416) |
| P05-02 | TODO | [#417](https://github.com/RMArchiv/rmarchiv/issues/417) |
| P05-03 | TODO | [#418](https://github.com/RMArchiv/rmarchiv/issues/418) |
| P05-04 | TODO | [#419](https://github.com/RMArchiv/rmarchiv/issues/419) |
| P05-05 | TODO | [#420](https://github.com/RMArchiv/rmarchiv/issues/420) |
| P05-06 | TODO | [#421](https://github.com/RMArchiv/rmarchiv/issues/421) |
| P05-07 | TODO | [#422](https://github.com/RMArchiv/rmarchiv/issues/422) |
| P06-01 | TODO | [#423](https://github.com/RMArchiv/rmarchiv/issues/423) |
| P06-02 | TODO | [#424](https://github.com/RMArchiv/rmarchiv/issues/424) |
| P06-03 | TODO | [#425](https://github.com/RMArchiv/rmarchiv/issues/425) |
| P06-04 | TODO | [#426](https://github.com/RMArchiv/rmarchiv/issues/426) |
| P06-05 | TODO | [#427](https://github.com/RMArchiv/rmarchiv/issues/427) |
| P07-01 | TODO | [#428](https://github.com/RMArchiv/rmarchiv/issues/428) |
| P07-02 | TODO | [#429](https://github.com/RMArchiv/rmarchiv/issues/429) |
| P07-03 | TODO | [#430](https://github.com/RMArchiv/rmarchiv/issues/430) |
| P07-04 | TODO | [#431](https://github.com/RMArchiv/rmarchiv/issues/431) |
| P07-05 | TODO | [#432](https://github.com/RMArchiv/rmarchiv/issues/432) |
| P07-06 | TODO | [#433](https://github.com/RMArchiv/rmarchiv/issues/433) |
| P07-07 | TODO | [#434](https://github.com/RMArchiv/rmarchiv/issues/434) |
| P07-08 | TODO | [#435](https://github.com/RMArchiv/rmarchiv/issues/435) |
| P08-01 | TODO | [#436](https://github.com/RMArchiv/rmarchiv/issues/436) |
| P08-02 | TODO | [#437](https://github.com/RMArchiv/rmarchiv/issues/437) |
| P08-03 | TODO | [#438](https://github.com/RMArchiv/rmarchiv/issues/438) |
| P08-04 | TODO | [#439](https://github.com/RMArchiv/rmarchiv/issues/439) |
| P08-05 | TODO | [#440](https://github.com/RMArchiv/rmarchiv/issues/440) |
| P08-06 | TODO | [#441](https://github.com/RMArchiv/rmarchiv/issues/441) |
| P08-07 | TODO | [#442](https://github.com/RMArchiv/rmarchiv/issues/442) |

## Aktuelle Blocker / offene Entscheidungen
- P01-04 Teil 23: CI 46729822909 beide Jobs success, #487 geschlossen. #488 expliziter --retain-collision-choice-Modus nur für eindeutige exakte historische Wahl, Schema-3-Token bindet Modi. Beide realen Maker-11-Vorschauen bleiben blockiert: vier kollidierende Schlüssel mit jeweils mehreren Altzeilen. Keine Heuristik oder Bestandsmutation. Zwei neue Tests, CI ausstehend; lokale isolierte Test-DB nach vorheriger Sicherheitsblockade nicht erneut gestartet. #474 weitere fachliche Auflösung und echte Engine-Abnahme.
- P01-04 Teil 22: CI 46726345754 success (158 Tests/2480 Assertions), #486 geschlossen. #487 --retain-native nur im bestätigten Reconcile, exakte historische Root-EXE/DLL-Zuordnungen unverändert erhalten, Schema-2-Token und resultierende Zeilengrenze, Standard weiterhin strikt. DEV-Vorschau 1583 äquivalente Value-Korrekturen/1 erhaltene Altzeile/0 Inserts, kein Apply. Zwei frühere Ablehnungen sind kanonische Key-Kollisionen; 8 sonstige Extras (3 Root, 5 eine Verzeichnisebene). Drei neue Tests, PHP-Lint grün, CI ausstehend. Lokale isolierte Test-DB nach vorheriger Sicherheitsblockade nicht erneut gestartet. Keine Auslieferungsänderung, keine Bestandsmutation. #474 bleibt für weitere Extras/Key-Kollisionen/echte Spielabnahme offen.
- P01-04 Teil 21: CI 46724372693 vollständig success (155 Tests/2441 Assertions), #485 geschlossen. #486 lesender zusätzlicher Review mit exaktem ZIP-Verzeichnis und begrenztem Sample-CLI. DEV 12 Versionen aus vier Maker-Gruppen ausgewählt, 10 geprüft, 2 abgewiesen, 7655 passende Key-/Member-Zeilen mit äquivalenter Value-Schreibweise, 20 zusätzliche tatsächlich vorhandene Member (12 native Endung, 8 sonstige), keine fehlenden Keys oder unerwarteten Fehler. Keine Datenmutation. Drei neue Tests, PHP-Lint grün, CI ausstehend. Lokale isolierte Test-DB nach vorheriger Sicherheitsblockade nicht erneut gestartet. #474 bleibt für Klassifizierung sonstiger Member/abgewiesener Archive, sichere Altzeilenbehandlung und tatsächliche Spielabnahme offen.
- P01-04 Teil 20: CI 46721733748 vollständig success (150 Tests/2303 Assertions), #484 geschlossen. #485 unabhängige private RAR-Kandidatenprüfung (explizite Original-ID/Run-ID/genehmigte Image-ID, Marker-/SHA256-/ZIP-CRC-/Manifest-/Größenprüfung, keine Veröffentlichung). Fünf neue Featuretests, PHP-Lint grün, lokale DB-Ausführung nach vorheriger Sicherheitsblockade nicht erneut versucht, CI ausstehend. Keine echten Kandidaten, keine Freischaltung, #475/#477 Betriebs-/Decoderabnahme und #476 persistente Zuordnung/Player-Auflösung bleiben offen. Details im RAR-Kandidatenvertrag und Handoff.
- P01-04 Teil 19: CI 46719345946 vollständig success, #483 geschlossen. #484 expliziter Hash-Reconcile für exakte historische Teilmengen, lesende Vorschau mit aggregierten Konfliktkategorien, vollständiger Original-SHA256 und Bestätigung an Relations-/Hash-IDs und Blob-Plan gebunden. Bestehende IDs/Originale erhalten, nur Ergänzungen und fehlende verifizierte Blobs. Vier Featuretests ergänzt, PHP-Lint grün; lokale Test-DB nicht erneut gestartet (vorherige Sicherheitsblockade), bestehende Standard-CI prüfen. Keine echten Apply-Aufrufe; #474 und #452 bleiben offen für abweichende historische Zuordnungen, weitere Stichproben und Betriebs-/Player-Abnahme.
- P01-04 Teil 18: CI 46712982123 vollständig success, #482 geschlossen. #483 gemeinsamer lokaler Slot-Vertrag für ZIP-Lese- und Indexoperationen (4 Slots, nicht blockierend), Index 20000 Zeilen/8 MiB rohe Schlüsselbytes. DEV FPM max_children=5 als Ausgangspunkt; reale Last-/Browserverträglichkeit offen. Vier Regressionstests ergänzt, PHP-Lint grün, lokaler Test-MariaDB-Start durch Sicherheitsprüfung verweigert, leeres Testnetz entfernt. Keine Umgehung; bestehende Standard-CI prüfen, #483 offen. Keine Bestandsmutationen. Abnahmematrix aktualisiert.
- P01-04 Teil 17: Vorgänger-CI 46706376923 success, #481 geschlossen. #482 private Legacy-Slotgrenzen (16/Owner, 256 insgesamt), globaler Lock, sichere Zielidentität/Dateilayout, 120/min; sechs echte synthetische Archivformate für #469 (RAR4/5, 7z, LZH, gzip, ZIP) durch Upload/Publish/Download geprüft. 12/12 gezielte Tests/325 Assertions, 142/142 Gesamtsuite/2139 Assertions. DEV Nginx-/FPM-Konfigurationswerte 2048M, kein echter Grenzupload, Shared Ingress unvollständig; Backup weiterhin nicht konfiguriert, 1 zurückgezogenes Original nicht verfügbar. Browser-Testkandidat geschrieben, Ausführung/Einrichtung durch Sicherheitsprüfungen blockiert, kein Browser-Erfolg. [Abnahmematrix](P01-04-ACCEPTANCE.md) enthält alle verbleibenden Gates. #482 bis grüner CI offen; kein Parent-DONE, keine Original-/DB-/Produktivänderung.
- P01-04 Teil 16: CI 46702833022 vollständig success, #479/#480 geschlossen (9 echte Host-Tests inkl. ENOSPC und Abbruch). #481 eindeutiger EasyRPG-Reindex als expliziter CLI-Vertrag mit SHA256-Bestätigung, stabilen IDs, rein äquivalenten value-Korrekturen und Ergänzungen, keine Löschung/Key-/Member-Änderung. 11/11 gezielte Tests, 237 Assertions; 136/136 Gesamtsuite, 1874 Assertions. HTTP-Index und Member-Bytes synthetisch geprüft; DEV CLI help/HTTP-Smoke 200, kein echter Reconcile. Neue CI prüfen. #474 bleibt offen für Zusatzzeilen/Alt-Hash-Mappings, weitere Stichproben und echte Spielabnahme; #475/#477/#476 weiter offen.
- P01-04 Teil 15: CI 46699700129 verify success, 7/8 echte Host-Tests grün (inkl. tatsächlichem ZIP-Bytevergleich und Deadline/Kill), ext4 f_bavail=3 statt 0; korrigierter ENOSPC-Test mit spezifischem Exitcode nach synchronen Schreibvorgängen. #480 explizite Abbruch-Reconciliation mit Lock, verifizierter Identität und Abbruchmarker; zusätzlicher realer Host-Test mit SIGKILL und Sentinel. Neue CI prüfen. #479/#480 offen, keine DEV-Host-Provisionierung, keine Betriebsfreigabe; #475/#477/#476 weiter offen.
- P01-04 Teil 14: CI 46694844448 vollständig success, #478 geschlossen. #479 host-only Supervisor-Kandidat mit gepinnter lokaler Image-ID, privatem Eingabesnapshot, dediziertem ext4-Scratch, Deadline/Kill, unabhängiger Quittung, 8/8 lokale Offline-Tests erfolgreich. Tatsächliche Docker/ext4-Host-Abnahme in neuer CI (MCP verweigert lokale Host-Python-/Mount-Befehle); kein DEV-Mount oder Docker-Recht geändert, keine echten Daten konvertiert. #479 offen bis CI. #475 Security/Snapshot, DEV-Provisionierung und Recovery, #477 Kompatibilität, #476 Player-Anbindung weiter offen. Keine Betriebsfreigabe.
- P01-04 Teil 13: Vorgänger-CI 46683088290 success. Frischer signaturgeprüfter Build aktualisiert Basispakete, keine weiteren APT-Upgrades, vollständiges Paketmanifest. 13/13 synthetische, 5/5 Referenztests, 5/5 CLI-Szenarien und 2 Entrypoint-Checks lokal erfolgreich. Strengere geerbte Limits erhalten, tatsächliche CPU-/Alarm-/FD-/Dateigrößen-/OOM-/PID-Grenzen geprüft, Swap aus. #478 Startvertrag mit Docker-init und Ablehnung PID 1, neue CI prüfen. #477 alternativer nativer Blockreader bestätigt CRC-Ablehnung, Kompatibilität weiterhin offen. Primärspiegel-/Security-Abdeckung und exakter Snapshot, persistentes Scratch-Quota sowie unabhängiger Supervisor vor Betriebsfreigabe offen (#475/#476/#470). Keine Änderungen echter Archivdaten oder DB.
- P01-04 Teil 12: Vorgänger-CI 46675105442 success. RAR5 bekannte Header mit Update-Hinweisflag 0x04 zulässig, Split-/unbekannte Service-Header bleiben gesperrt. 13 synthetische, 5 gepinnte libarchive-Referenztests und 3 echte CLI-Szenarien lokal bestanden. Positive komprimierte RAR4-Einzeldatei, komprimierte und Solid-RAR5; RAR4-Multi-LZSS wird vom aktuellen Decoder mit CRC-Fehler verworfen, sichere Ablehnung belegt, Kompatibilität in #477 offen. Tatsächlicher Scratch-Quota-Fehler, schreibgeschützte Eingabe, unveränderte Originale, keine Fähigkeiten/Netzwerk, cgroup- und Prozesslimit-Konfiguration geprüft. Keine volle Hard-Limit-Erschöpfungs-/Security-Freshness-Abnahme; neue CI prüfen. #475/#470/#476/#452 offen; keine Betriebsfreigabe.
- P01-04 Teil 11: offizieller DE-Ubuntu-Spiegel inklusive Security-Suite mit unveränderten APT-Signatur-/Gültigkeitsprüfungen, lokaler Worker-Build erfolgreich. 11/11 echte isolierte stored-RAR4/RAR5-Tests grün (inklusive unabhängiger CRC-/Header-/Ende-Prüfung, siehe Handoff). Vorgänger-CI 46673967499 verify success, rar-worker failure beim alten Build; neue CI prüfen. #475 bleibt offen für komprimierte/solid Fixtures, weitere Formatvarianten, CLI-/Runtime-/Scratch-Limits und Sicherheitsaktualität. #476 weiterhin abhängig, keine Betriebsfreigabe, keine realen Archive/DB geändert.
- P01-04: Kanonischer Archiv-/RTP-Pfad für Player, begrenzte ZIP-Eintragslesung (64 MiB entpackt, nur reguläre Dateien, keine Traversal-/Symlink-Einträge), eindeutige private MIME-/Cache-Header; fehlende oder ungültige Archive/Indizes 404. Isoliert 104 Tests/1199 Assertions grün, Dev-Smoke 200/401/403. #452 bleibt IN_PROGRESS: vollständige Archiv-/Player-Verarbeitung, aggregierte Ressourcenlimits und echte Spielekompatibilität offen; aktive Inhalte separat #465 priorisiert. #449: Readiness-Command meldet fehlende/ungültige Dienstkonfiguration, externer Client nicht abgenommen, kein Secret verändert. #466: kontrollierte Attachment-/Ressourcen-Auslieferung; im Dev-Nginx fehlt public/storage, keine pauschale Symlink-Freigabe anlegen. #450 Legacy-Client, #451 Upload-Inhalt/Quarantäne/Cleanup, #462 Originalerhalt/Löschworkflow offen. Keine vollständige Dateisicherheitsabnahme behauptet. CI #46615554523 success. Teil 2: bestehende Attachment-/Ressourcen-URLs über zwei kontrollierte Laravel-Routen wieder nutzbar; keine globale Storage-Freigabe. Raster-MIME, kanonischer Pfad, veröffentlichte Ressourcenrelation, Download statt aktiver Inhaltsausführung, no-store/nosniff. 315 Runtime-Routen, 106 Tests/1246 Assertions grün; isolierter Chromium: Bildvorschau in fünf Breiten, Datei-Download mit Inhaltsvergleich, Attachment-Upload und Abruf. Dev-Aggregat: 9 lokale Ressourcen, alle mit flachem resources/-Pfad. CI #46617455452 success, #466 geschlossen. Historische Attachment-URLs bleiben bewusst öffentlich; kontextbezogene private Medienabnahme #467 in P01-05, keine Privatheitsgarantie für bestehende Links. Teil 3: MV-Sandbox-/Savebridge-Kandidat hinter Featureflag, 109 Tests/1306 Assertions; neue Browserfixture erstellt, Start des isolierten Webcontainers durch Sicherheitsprüfung blockiert, kein Browser-Erfolg. Dev MV vorübergehend 503, Flag false geprüft; echte Spielstände und EasyRPG unverändert. #465 offen, neue Dev-Betriebsfreigabe #468 (Ingress-Logging und Browserabnahme); keine unsichere alte MV-Ausführung als Fallback. CI #46646478996 success. Teil 4: UploadContent mit Format-/Größen-/Pixelprüfung, Staging-Quoten und Rate-Limits, DB-gekoppelte Veröffentlichung mit Fehlerkompensation, Screenshot-Slot transaktional ersetzt und Logo-/Screenshot-Fehlerkompensation, opt-in Cleanup-Befehl. 115 Tests/1390 Assertions erfolgreich; Dev-Report 0 Staging-Dateien/0 Kandidaten, 200/419-Smoke grün. #451 bleibt IN_PROGRESS: echte Upload-/historische Format-/Ingress-Abnahme und Aufbewahrungsfreigabe in #469, Legacy #450, Malware-/Quarantäne-Pipeline #418. Keine Originale oder temporären Dev-Dateien gelöscht, kein automatischer Cleanup, keine echte Browserabnahme. CI #46649845403 success. Teil 5: #462 logische Ausblendung per SoftDelete statt physischer Löschung; getrennte Restore-Route mit kanonischer Originalprüfung, Sperren bleiben erhalten; transaktionale Audit-Events, Admin-UI und eigene Savegame-Exporte aus ausgeblendeten Versionen. 119 Tests/1459 Assertions grün, Dev 200/405/419. Read-only Audit 52 zurückgezogene Versionen, 51 verfügbar, 1 nicht verfügbar (#471). Alte destruktive CLI-Konvertierung deaktiviert, Ersatz #470. #462 bleibt bis UI-Abnahme offen; keine echten Datensätze/Originale verändert. CI #46652677749 success. Teil 6: #472 begrenzter ZIP-Metadatenindexer (Einzeldatei-Vorschau, expliziter atomarer Import, keine Überschreibung historischer Indizes), CRC/Größenprüfung der Player-Lesung, stale Index-/Hash-Verknüpfungen bei Replacement entziehen, MV-Ticket an Archivpfad gebunden. 125 Tests/1577 Assertions, 319 Routen. Dev-Stichproben: 1 bestehender abweichender Index, 2 Ablehnungen; keine Dev-Indizes publiziert/verändert. Alter Hash-Indexer deaktiviert (#473), Altindex-Abgleich #474, Konvertierung #470 offen. CI #46656570730 success, #472 geschlossen. Teil 7: #473 kontrollierter Einzeldatei-Hash-Indexer (Vorschau/Apply, SHA-1-Vertrag und SHA-256-/Größenvergleich, Deduplikation, sichere atomare Dateierzeugung, DB-Transaktion, Reparatur fehlender identischer Blobs, Lock und Budget). 131 Tests/1750 Assertions im isolierten ressourcenlimitierten Container. Dev-Vorschau 453 Einträge, 451 eindeutige fehlende Blobs, keine Veröffentlichung. CI #46665188839 success, #473 geschlossen. Teil 8: separater RAR-Worker-Kandidat mit schreibgeschütztem Einzelfile-Input, Streaming-ZIP/Provenienzquittung, begrenzten Pfad-/Daten-/Prozessressourcen und eigener CI. 3 Vorprüfungs-Tests im isolierten Container erfolgreich, native RAR4-/RAR5-Fixtures separat gelesen; vollständiger Worker-Image-Build zweimal Timeout (120/45 s), kein fertiges Image, keine echte Konvertierungsabnahme. #470 IN_PROGRESS, #475 Build/Decoder-Abnahme und #476 Player-Anbindung offen. Alte CLI bleibt deaktiviert; keine realen Archive, DB- oder Player-Zuordnungen verändert. PHP-Suite unverändert, Vorgänger-CI grün; neue CI prüfen. #452 bleibt IN_PROGRESS.
- P01-03: Logout, Widget-Einstellungen und drei Listenaktionen auf POST + CSRF umgestellt; Attachment/Player-Wildcard aus CSRF-Ausnahmen entfernt. Teil 1: 93 Tests/893 Assertions, CI #46595182032 success; GitHub-Teilissue #443 geschlossen. Teil 2: Rollenberechtigungsentfernung, News-Freigabe/Rücknahme und Spielmeldungsaktionen (inkl. Remark-Redirect) auf POST + CSRF umgestellt; 94 Tests/943 Assertions grün, Dev-Smoke 405/419/200. CI #46597813314 success, #444 geschlossen. Teil 3: fünf Archiv-/Katalogaktionen #445 auf POST + CSRF umgestellt, native Bestätigung vorhandener Löschbedienelemente und fester Freigabe-Redirect; 95 Tests/1002 Assertions, Dev-Smoke 200/405/419. CI #46599384991 success, #445 geschlossen. Teil 4: Kategorie-Sortierung, Themen schließen/wieder öffnen und Spielstand löschen auf POST + CSRF umgestellt; 96 Tests/1066 Assertions, Dev-Smoke 200/405/419, Spielstand-Redirect korrigiert. CI #46601363467 success, #446 geschlossen. Teil 5: Debug-Schalter POST + CSRF und nur isoliertes testing; Spielzeit-store POST + CSRF, weiterhin explizit 501. 98 Tests/1106 Assertions, Dev-Smoke 200/405/419. Spielzeit-Funktion bleibt in P04-04 (#413); CI #46606332407 success, #447 geschlossen. Teil 6: 313/313 Runtime-Routen abgeglichen, automatischer RouteInventoryTest; HEAD-Nebenwirkungen begrenzt, bewusste GET-Nebenwirkungen in HTTP-SEMANTICS.md klassifiziert, Listen-Löschdialog-Regressionsbefund #464 korrigiert. 102 Tests/1147 Assertions grün; vollständiger isolierter Chromium-Lauf mit sechs synthetischen Konten, 19 Formular-POSTs, Login und Listendialog bei fünf Bildschirmbreiten; Dev-Gastbrowser sowie 200/404/405-Smoke grün. Neu: Archiv-Löschworkflow/Originalerhalt in #462 (P01-04.05), nicht als fertig gewertet. CI #46611883093 success für 55ebe6fc; #448/#464 sowie Parent #393 geschlossen, alle sieben Teilissues abgeschlossen. Authentifizierte Browserabnahme isoliert erfolgreich, keine realen Live-Konten verwendet; externe Client-/Provider-Integrationen und vollständige Live-Integrationsprüfung in Folgepaketen offen. Spielmeldungsnotizen sind eigenständige offene Funktion #461 (P06-02.01). Funktionsloser Kategorie-Löschlink im Forum als #463 (P07-05.01) erfasst.
- P01-01: GitHub CI für ecb56da8 vollständig grün; Paket-Abnahmekriterien erfüllt. Externe Legacy-Client- und Browser-E2E-Prüfungen nicht ausgeführt; als funktionsbezogene Prüfpunkte in P01-04 bzw. P01-08 festgehalten. Kein Produktionsrelease.
- P01-02: 314 Runtime-Routen (244 Web, 70 Dingo). Private Upload-Staging-Bindung an Benutzer/Ziel/Endung und einmaliger Verbrauch; DownloadPolicy für Archiv/Player, Backup-Token und Hash-Relation; v3 eigene Downloadhistorie no-store. Registrierung mit erlaubter Standardrolle und Transaktion, Legacy-Auth repariert, OIDC-Identitätsbindung gehärtet, öffentliche Profil-Kommentare gefiltert, Tagcloud escaped; 79 weitere Routen klassifiziert. 90 Tests/834 Assertions erfolgreich; Shoutbox-Cache nach erfolgreichem Speichern gezielt invalidiert, Startseitenanzeige für Verfasser und anderen Benutzer sofort beim nächsten Seitenaufruf geprüft; Nutzer-Findings vorgezogen: CKEditor LTS 47.7.6 wies GPL-Schlüssel zurück, reguläre 49.1.0 mit erfolgreicher Chromium-Eingabe und Formularübermittlung installiert; nativer Textarea-Fallback; HTTPS-URL-Erzeugung bei HTTPS-APP_URL auch local; korrekter games.edit-Routenparameter und feste Settings-Redirects; synthetischer Admin: Shoutbox/Forum/News-Kommentar/PN erfolgreich getestet. Keine Benutzerrechte geändert; Nutzer meldet übrige Community-Fixes funktionieren. Shoutbox-Cache-Fix automatisiert erfolgreich; keine ausdrückliche Nutzerbestätigung dieses letzten Fixes. echte Chromium-Logins aller sechs synthetischen Konten sowie Gast-/Rollen-/Backup-HTTP-Prüfung im isolierten Netz bestanden, Dev-Gastbrowser fünf Breiten ohne Overflow; 314/314 Runtime-Routen abgeglichen; private Meldungsziele und Moderationskontext abgesichert. Historische HTML-Ausgabe an geprüften Web-/API-Grenzen aus Markdown neu gerendert, Legacy-Farbmarkup begrenzt, Inline-Spielvorschau abgesichert, private API-Antworten no-store ohne ETag/304. Keine DB-Migration. Live-Gast-Smoke erfolgreich. Vorgänger-CI [#46590131918](https://github.com/RMArchiv/rmarchiv/actions/runs/46590131918) grün. Rollen-/Browserabnahme isoliert erfolgreich; echte Dev-Gastbrowserprüfung erfolgreich. Kein Testkonto auf öffentlich erreichbarer Dev-DB angelegt. Externer Backup-Client/Secret nicht verfügbar, realer HTTP-Dienstvertrag isoliert bestanden; externe Konfiguration und Client-Kompatibilität gehören gemäß Phasenplan P01-04. Reale OIDC-Provider-Abnahme P01-05. Paketbezogene Abnahme abgeschlossen, CI #46593533804 grün; verbleibende Live-Integrationsprüfung transparent in P01-04/P01-08. GET/CSRF P01-03, Dateiinhalte/Download/ZIP-Pfade und DB/Storage-Atomarität P01-04, Sichtbarkeit/NSFW P01-05. Externen Telegram-Webhook erst nach Secret-Konfiguration prüfen; möglichen historischen Zugangswert auf Gültigkeit prüfen und ggf. rotieren. News/Comments-Schemaabweichungen separat offen.
- MCP-Shell: safe.directory, Git-Autor-/Committer-Identität und gh-Authentifizierung am 01.12.2026 erneut erfolgreich geprüft; Remote dev vor diesem Arbeitsschritt auf 1de9f109. Git-Abschluss und CI-Evidenz siehe letzte Übergabe.
- Browser-Testverfahren eingerichtet (Chromium/Playwright 1.56.1, temporärer Container); isolierte authentifizierte Rollenabnahme bestanden. Echte Dev-Gastbrowserprüfung bestanden; öffentlich erreichbare Dev-Konten bewusst nicht angelegt. Live-Integrationsprüfung vor Phasengate P01-08 mit autorisierten Testkonten.
- GitHub-Authentifizierung und Push durch Nutzer eingerichtet. Regulärer Push nach origin dev nach geprüftem Commit freigegeben; keine Produktion.

## Letzte Übergabe
[P01-04 Worker-Build-Korrektur](handoffs/2026-12-01-P01-04-rar-build.md)

[P01-04 RAR-Worker](handoffs/2026-12-01-P01-04-rar-worker.md)

[P01-04 Hash-Indexer](handoffs/2026-12-01-P01-04-hash-index.md)

[P01-04 ZIP-Metadatenindexer](handoffs/2026-12-01-P01-04-zip-index.md)

[P01-04 Originalerhalt und Wiederherstellung](handoffs/2026-12-01-P01-04-archive-lifecycle.md)

[P01-04 Upload-Grenzen und Fehlerkompensation](handoffs/2026-12-01-P01-04-upload-safety.md)

[P01-04 MV-Isolation](handoffs/2026-12-01-P01-04-mv-isolation.md)

[P01-04 kontrollierte Datei-Auslieferung](handoffs/2026-12-01-P01-04-stored-content.md)

[P01-04 Player-Dateigrenzen und Backup-Readiness](handoffs/2026-12-01-P01-04-player-archive-readiness.md)

[P01-03 Abschluss](handoffs/2026-12-01-P01-03-final-acceptance.md)

[P01-03 Routen- und Browserabnahme](handoffs/2026-12-01-P01-03-http-browser-acceptance.md)

[P01-03 Test- und Spielzeit-Routen](handoffs/2026-12-01-P01-03-test-playtime.md)

[P01-03 Forum und Spielstände](handoffs/2026-12-01-P01-03-forum-savegames.md)

[P01-03 Archiv- und Katalogaktionen](handoffs/2026-12-01-P01-03-archive-catalog-mutations.md)

[P01-03 Admin/Moderation und Issue-Pflege](handoffs/2026-12-01-P01-03-admin-moderation-issues.md)

[P01-03 Konto, Listen und CSRF](handoffs/2026-12-01-P01-03-account-list-csrf.md)

[P01-02 Abschlussabnahme](handoffs/2026-12-01-P01-02-final-acceptance.md)

[Shoutbox-Cache](handoffs/2026-12-01-P01-02-shoutbox-cache.md)

[Community-Regressionen und Editor](handoffs/2026-12-01-P01-02-community-regressions.md)

[Browser- und Rollenabnahme](handoffs/2026-12-01-P01-02-browser-acceptance.md)

[Ausgabegrenzen und privater API-Cache](handoffs/2026-12-01-P01-02-content-boundaries.md)

[Registrierung, Legacy-Auth und öffentliche Profile](handoffs/2026-12-01-P01-02-registration-profile.md)

[Download und Staging](handoffs/2026-12-01-P01-02-archive-boundaries.md)

[Awards, FAQ, Logos, Uploads und Player](handoffs/2026-12-01-P01-02-remaining-content.md)

[Events, Webhooks und API](handoffs/2026-12-01-P01-02-integrations.md)

[Administration, Einstellungen und Nachrichten](handoffs/2026-12-01-P01-02-accounts-messages.md)

[News, Entwickler, Ressourcen und Kommentare](handoffs/2026-12-01-P01-02-editorial-content.md)

[Forum, Tags und Credits](handoffs/2026-12-01-P01-02-forum-tags.md)

[Meldungen, Spielstände und Kontosperren](handoffs/2026-12-01-P01-02-private-content.md)

[Erste zentrale Policies](handoffs/2026-12-01-P01-02-core-policies.md)

[CI-Abnahme P01-01](handoffs/2026-12-01-P01-01-ci-acceptance.md)

[Legacy-Upload und Regressionen](handoffs/2026-12-01-P01-01-legacy-upload.md)

[Laravel 12 live auf Dev](handoffs/2026-11-30-P01-01-laravel12-live.md)

[Framework-Vorbereitung](handoffs/2026-11-30-P01-01-framework-preparation.md)

[P01-01 Teilimplementierung](handoffs/2026-11-30-P01-01-build-tests.md)

[Planungsübergabe 2026-11-30](handoffs/2026-11-30-planning.md)

### RAR-Build-Nachtrag

CI #46670397470: Web-Job success, Worker-Job failure in APT-Update (Verbindungsfehler/Timeout Ubuntu-Archiv und Security-Archiv; Decoder-Tests skipped). Basisimage auf beobachteten Digest festgelegt, APT-Retries begrenzt auf 3, 20 s HTTP-Timeout, vollständige signierte Paketindizes bleiben zwingend. RAR5-Korruptions-/Pfad-/Case-Konfliktfälle und deterministischer ZIP-/Receipt-Test ergänzt, RAR-VINT begrenzt und ZIP-Kompressionslevel explizit. 3 Vorprüfungen im isolierten Container erfolgreich; echte Decoder-Abnahme weiterhin ausstehend. #475 IN_PROGRESS, #476 abhängig; keine neue Freigabe. Parallel #474 lesenden Altindex-Abgleich bearbeiten.

### Altindex-Review

CI #46672205163: verify success, rar-worker erneut APT Exit 100 (Verbindungstimeout). HTTPS-Stichproben zu beiden offiziellen Ubuntu-Quellen auf Dev ebenfalls Timeout; keine Paketquellen-/TLS-/Security-Abschaltung. #475 bleibt offen. #474: `player:createinfo <id> --review` lesende, aggregierte Differenzklassifizierung mit unverändertem bisherigen Apply-Vertrag; --review/--apply schließen sich aus. Dev-Stichprobe: 453 erwartete/454 historische Zeilen, alle 453 übereinstimmenden Schlüssel und Original-Member mit ausschließlich Case-/Trennzeichenabweichung im value-Feld, 1 zusätzliche Zeile, 0 fehlende exakte Schlüssel und 0 doppelte Schlüssel. Historischer Controller verwendet für EasyRPG die stabile Index-ID als Wert, MV verwendet andere Semantik. Keine pauschale Reindex-Freigabe. 132 Tests/1773 Assertions, Dev-HTTP-Smoke 200, keine Datensatzänderung. Weitere Stichproben, expliziter Reindex-Vertrag und tatsächliche Spielabnahme #474 ausstehend. Neue CI prüfen.
