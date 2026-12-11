# P07-03 — #845/#847 isolierter authentifizierter Ingress-Audit

## Änderung

Der containerlokale Storage-tmpfs des bestehenden DEV-QA-Klons lässt sich nicht in einen separaten Prüfcontainer einbinden. Der versionierte temporäre Compose-Stack erhält daher eine eigene PHP-FPM-App mit unverändertem lokalem Image, schreibgeschütztem Repository, eigener Hostname-/Flag-Sperre und einem gemeinsam nutzbaren, RAM-basierten lokalen Docker-Volume. Der bestehende QA-Klon und dessen Datenbank bleiben erhalten; nur die bereits freigegebene isolierte QA-Datenbank wird verwendet. Keine Ports veröffentlicht, kein Docker-Socket, kein externer Netzwerkzugang. Die Probe liest das Volume ausschließlich schreibgeschützt. Keine Änderung des bestehenden DEV-/PROD-Ingresses oder der Live-Flags.

## Tatsächlicher Nachweis (11.12.2026)

- Compose-Validierung ohne Ausgabe der aufgelösten Umgebung erfolgreich; PHP-Lint und sechs Node-Regressionen erfolgreich.
- Temporäre App, Nginx und Traefik erfolgreich gestartet. Der erste Fixture-Setup-Versuch verweigerte wegen fehlender expliziter Clone-Flag die Einrichtung; keine Fixture angelegt. Flag nur für die dedizierte QA-App gesetzt, Stack neu gestartet.
- Setup: zwei synthetische Sammlungen, eine synthetische Ressource, keine Favoriten oder Mitgliedschaften.
- Authentifizierter HTTP-Audit: 10/10 erwartete Szenarien, 10/10 Nginx- und 10/10 Traefik-Receipts, vier Logquellen, null Canary-Treffer, vier geprüfte private Redirects, Download-HEAD 200, keine Original-GETs. App-Log unverändert (0 angehängte Bytes).
- Datenbank-Verify: zwei Sammlungen, null Mitgliedschaften, genau ein Favorit; exakte Identitäts- und Revisionsprüfung bestanden.
- Cleanup: null Sammlungen, Mitgliedschaften und Favoriten, synthetische Ressource/Konto/Datei und Receipt nachweislich entfernt.
- Nachlauf im selben Probeprozess: 10/10 und 10/10 Receipts, vier Quellen, null Canary-Treffer, Receipt fehlt; Prozess Exit 0.
- Probe, temporäre App, beide temporären Proxies und RAM-Volume entfernt; anschließende Container-/Volume-Abfrage ohne Treffer.

Es wurden keine Logzeilen, privaten Werte, IDs oder Zugangsdaten ausgegeben oder versioniert. Der Nachweis betrifft den autorisierten isolierten HTTP-Audit, nicht die produktive oder aktive DEV-Proxy-Konfiguration und nicht eine erneute Browser-Matrix. Die ursprüngliche reale DEV-Gastbaseline bleibt ein separater Nachweis. #845/#847 bleiben bis 4/4 grüner CI für diese Korrektur offen. Keine Freigabe zur Aktivierung der privaten Ressourcenfunktionen auf der aktiven DEV-Datenbank.
