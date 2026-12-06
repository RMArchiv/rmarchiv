# P05-02 – Staff-Archiv und historische Generalprobe

Status: IN_PROGRESS (#696/#690/#617); Branch dev, Ausgang a184588c, CI 47689555298 success.

## Ziel und Änderungen


## 2026-12-06 — #696 Staff-Archiv / #690 Generalprobe

Marcel entschied: normale Kataloge und Suchpfade schließen klassifizierte QA-Spiele/-Entwickler für jede Rolle aus; bestehende NSFW-Präferenzen bleiben erhalten. Separates `/staff/archive` ausschließlich für nicht gesperrte Admin/Owner, mit eigener Filterung und Pagination, no-store/noindex/no-referrer. Geschützte direkte Details und bestehende private QA-Arbeitsabläufe bleiben erreichbar. Öffentliche API und Autocomplete schließen QA aus. Isolierte Browserprobe ergänzt Admin in DE/EN/ES × Classic/Modern × fünf Breiten; Generalprobe erweitert um öffentliche Vorher-Suchtreffer und vollständige Byte-Inventur einschließlich öffentlicher Referenzdatei und Screenshots. #696/#690 IN_PROGRESS bis grüne Remote-CI und vollständige Abnahme; #690 historische Einzelskript-Äquivalenz noch prüfen. DEV `migrate:status` bestätigt beide additiven Migrationen Batch 102/103 bereits ausgeführt; #699 bleibt bis Gesamtprüfung offen. DEV /games 200, Gast /staff/archive 404; PHP-Lint und Blade-Cache erfolgreich. Angemeldete Live-Browsermatrix wegen Chromium ERR_NETWORK_CHANGED nicht vollständig; keine Klassifikation oder Bestandsdatenänderung. Ausgang a184588c / CI 47689555298 success. #617 echte Überführung bleibt gesperrt ohne neue Backup-Evidenz und explizite Betreiberfreigabe. #415 unverändert. [Handoff](handoffs/2026-12-06-P05-02-staff-archive.md).

## Test und Rollback
Keine Schemaänderung in diesem Schnitt. Code-Rollback nur über regulären Revert auf dev, keine Datenrollback-Aktion. Isolierte Tests ausschließlich synthetische DB/Storage. Live-Browserprüfung read-only, nach Netzwerkabbrüchen nicht vollständig; keine Zugangsdaten protokolliert. Neue Remote-CI nach Push prüfen, Fehler beheben und erst dann Abnahmen schließen. Vollständigkeit der historischen Skriptmatrix einzeln nachweisen. Keine PROD-Änderung, keine echte Überführung.

## CI follow-up #700
47707584823: verify failed only RouteInventoryTest, all other jobs including isolated historical browser green. New route documented with exact middleware and controller gate. Added negative API path tests, unchanged inventory assertion. New commit/CI pending.
