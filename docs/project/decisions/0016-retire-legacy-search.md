# ADR-0016 — Historische Suchlaufzeit stilllegen

Status: Accepted für DEV durch Owner Marcel am 10.12.2026 (Variante B, #791). Ersetzt die Legacy-Index-/Paketentscheidung in ADR-0009 und dessen Nachtrag #573; SQL bleibt maßgebliche Suche. Keine Produktionsfreigabe.

## Kontext

CI 48520491735 (#790) und 48526802829 scheiterten am Composer-Audit für Predis 2.4.1. Die getestete Aktualisierung auf die 3.x-Reihe war durch widersprüchliche Upstream-Advisory-Metadaten blockiert. Predis ist direkt und indirekt über TNTSearch 4.4.0 eingebunden; der Scout-Treiber benötigt Scout. Kein öffentlicher Suchpfad nutzt den Index. DEV verwendet File-Cache, Datenbank-Sessions, Sync-Queue, Log-Broadcasting, MariaDB; keine Redis-PHP-Erweiterung. Anwendungscode enthält keine direkten Redis-Facade-Aufrufe, der Registrierungs-Einladungscode akzeptiert Redis weiterhin als optionalen Cache-Backend-Typ. Produktionskonfiguration nicht geprüft.

## Entscheidung

- Entferne ausschließlich Predis, Laravel Scout, TNTSearch und dessen Scout-Treiber aus Composer-Laufzeit und Lock. Kein anderes Paket aktualisieren, kein Audit umgehen. Keine Ersatzsuchmaschine oder neue Infrastruktur.
- Game/Developer verlieren den Scout-Observer, die Scout-Suchmakros und den optionalen manuellen Importpfad. Die alten Scout-CLI-Kommandos sind nicht mehr registriert; das historische leere `search:index` gibt eine verständliche Stilllegungsmeldung und Exit 1 zurück, nie vorgetäuschten Erfolg. Alte Scout-Umgebungsvariablen haben keine Wirkung; keine Änderung privater .env-Dateien. Die SQL-Abfrageverträge, Relevanz, Rechte, Aliasverwaltung und öffentliche URLs bleiben erhalten.
- Historische Indexdateien und historische Datenbank bleiben unverändert. Kein Flush, Import, Rebuild, Löschkommando oder Migration. Der alte synthetische Spike bleibt historische Evidenz und ist nicht Teil der Laufzeit; nicht mit den betroffenen alten Paketen neu ausführen. Generierte IDE-Hilfen sind keine Laufzeitverträge.
- Laravel-Redis-Konfigurationsoptionen bleiben als optionale Backend-Schnittstelle erhalten, ausschließlich mit explizitem Client phpredis. Kein Redis-Dienst und keine PHP-Erweiterung installiert. Aktivierung benötigt getrennte Betreiberfreigabe, gepatchte native Erweiterung und Abnahme. Vor jedem künftigen Deployment aktuelle effektive Cache-/Queue-/Session-/Broadcast- und Debugbar-Treiber prüfen; keine automatische Umstellung auf andere Speicher.
- Isolierte Regression behält Schreib-, Lese-, Sichtbarkeits- und Datei-Unversehrtheitsprüfungen. Die zwei früheren Tests für manuellen Import und Observer-Opt-in werden durch explizite Retirement-Vertragstests ersetzt. Kein Weglassen dieser früheren Funktion als stillschweigendes Testabschwächen.

## Rollback und Abnahme

Code/Lock-Rückrolle ausschließlich bei konkreter Regression und neuer Sicherheitsfreigabe: alter Lock enthält bekannte Sicherheitslücken und darf nicht als normaler Produktionsrollback installiert werden. Eine sichere neue Abhängigkeit/ADR ist für Wiederaktivierung nötig. Keine Datenrückrolle, historische Dateien nicht verändern. DEV-Installation aus geprüftem Lock, gezielt generierte Paket-/Service-/Config-/View-Caches erneuern, echte Website und isolierte Tests. Langlebige Prozesse bei einem späteren Deployment kontrolliert neu starten. Vollständige Remote-CI weiterhin Pflicht, Produktionskonfiguration und Deployment durch Owner separat. Siehe [Handoff](../handoffs/2026-12-10-retire-legacy-search.md).
