# Übergabe P04-05 — Resume (#603/#630/#631)

### Bestätigte Abnahme 0f6dfd18

Remote-CI [47535242077](https://github.com/RMArchiv/rmarchiv/actions/runs/47535242077) completed/success, verify und rar-worker, 379 Tests / 22.926 Assertions; isolierte HTTPS-Browserregression und Composer-/NPM-Audit erfolgreich. Auftraggeber bestätigt. #625 bis #629 DONE/CLOSED. DEV lesend 90/90 Layouts, 36/36 scoped axe, 30/30 Löschdialoge. Integrierte Eigentümergrenzen, Sammlungsexport und Bibliotheks-Privacy, Dingo-CSRF 419 belegt. #415 IN_PROGRESS, #416 formal abhängig; #599/#606 Entscheidungen weiter ausstehend und Maintenance/Community aus.

## 2026-12-05 — P04-05 Resume-Laufzeitabnahme (#603, #630, #631)

#630 und #631 vor Änderung angelegt: bisherige Slot-Weitergabe lädt lokale Browserdaten statt des eigenen Server-Saves; Headerprüfung allein erkennt fehlende Save-Maps nicht. Expliziter Resume bindet Save-ID, Owner, File-ID und Slot auch am Player-Endpunkt, prüft begrenzte LCF-Struktur sowie gespeicherte Map im exakt gebundenen ZIP-Index und tatsächlichen Archivmember. Private Header, kein Matomo/Canonical, kein fremder Save oder Versionsfallback. Der vorhandene EasyRPG-Loader erhält nur die revalidierten Bytes im flüchtigen MEMFS; keine Übernahme aus oder Überschreiben des bisherigen IndexedDB-Save-Speichers, keine automatische Speicherung neuer Fortschritte in dieser Sitzung. Klarer Hinweis DE/EN/ES vor und nach Start. Legacy-Start bleibt unverändert. Keine allgemeine semantische Kompatibilitätsgarantie für beliebige LCF-Dateien.

CI-only Browserprobe mit original erzeugtem LCF-Spiel, zwei Versionen, Member/Admin, unterschiedlichen eigenen Save-Maps und inkompatiblem Map-Verweis. Echte WASM-Ausführung, Save-Hash und MEMFS, gebundener Map-Request und gerenderte fortschreitende Frames; Gast-, Fremd-, Direkt-, Slot-, Versions- und Inkompatibilitätsgrenzen sowie exakte unveränderte Save-Zeilen und Fixture-Cleanup. Nur isolierte CI, kein DEV-Schreibtest, keine echten Personendaten. Remote-Ergebnis vor Push ausstehend, #603/#630/#631 offen. Kein Flag-/Schema-/Produktionswechsel; #599/#606 ausstehend, beide bleiben aus. #415 bleibt IN_PROGRESS, weitere Player-/Tracking-/Backup-/Retention- und vorgelagerte Gate-Nachweise fehlen.

Rückrolle: gezielt Resume-Code/Loader revertieren, keine Datenbankmigration oder Save-Mutation. Keine persistente Speicherbrücke in diesem Schnitt. Nicht als bestanden melden, bis Remote-CI die echte Runtime und Negativtests bestätigt.
