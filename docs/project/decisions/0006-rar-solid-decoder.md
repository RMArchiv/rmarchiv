# ADR-0006 — RAR4-Solid-Decoder-Kandidat

Status: Proposed, separater Entwicklungskandidat implementiert, keine Betriebsfreigabe. 2026-12-01, #493/#475. Ergänzt ADR-0005, ersetzt dessen aktiven Worker nicht.

## Vergleich

- Libarchive 3.8.5: bisherige Referenzen inklusive RAR4-Multiblock/RAR5-Solid erfolgreich; echte RAR4-Solid-Referenz scheitert nach erstem Member (#492, geschlossen). Ubuntu unrar-free nutzt ebenfalls libarchive, daher kein unabhängiger Decoder.
- UnRAR 7.2.4 (Ubuntu unrar 1:7.2.4-1, multiverse): beide Solid-Member korrekt im festen Offline-Test, aber Teilbytes vor Fehlercode bei beschädigter Eingabe. Originale unverändert. Separate UnRAR-Lizenzbedingungen; eine Integration/Weitergabe wäre gesondert zu prüfen. CLI-Text-/Namensauswahl und wiederholte Einzelextraktion nicht als allgemeines Protokoll verwenden.
- 7zip 26.00+dfsg-1 (universe) benötigt gesonderten 7zip-rar-Codec (multiverse, zusätzliche UnRAR-Lizenzrestriktion). Kein praktischer Test, kein zusätzlicher Vorteil gegenüber direktem UnRAR nachgewiesen.
- unarr (LGPL-3.0-or-later): upstream v1.2.1, aktuelle Sicherheitskorrekturen im 1.2-Zweig; kein geprüftes aktuelles Resolute-Paket/Build, daher nicht als integrierter Kandidat ausgewählt.
- nwaples/rardecode (BSD-2-Clause): Ubuntu-Quellpaket 2.2.2-1 (universe), Go 1.26.8; sequenzieller io.Reader mit typisierten Headern, MaxDictionarySize und kein CGO. Reale Offline-Referenz: zwei 2048-Byte-Member, komplette SHA256-Übereinstimmung mit separatem UnRAR, CRC und EOF, beschädigte Eingabe abgelehnt. Bekannte Dictionary-DoS-Schwachstelle CVE-2025-11579 betrifft <=2.1.1, Begrenzungsoption ab 2.2.0. Upstream-Version 2.4.5 bereits verfügbar; 2.2.2 ist nur Vergleichsstand, nicht Freigabe. GOMEMLIMIT ist weich, Docker-cgroup weiterhin harte Grenze. Universe/Multiverse unterliegen nicht automatisch demselben Standard-Sicherheits-Support wie main/restricted.

## Entscheidung für den nächsten technischen Schritt

Bevorzugter Kandidat: rardecode als separat prüfbarer **sequentieller** Adapter ausschließlich für nach validierter Header-Prüfung eindeutig erkannte RAR4-Solid-Archive, nicht als automatischer Ersatz oder Fehler-Fallback. Bestehende Libarchive-Pipeline und Vorabverweigerung bleiben aktiv, bis alle folgenden Nachweise vorliegen. Neue Abhängigkeit/Go-Toolchain nur im getrennten Worker, keine Host-/PHP-Installation. Testprobes unter tools/rar-worker/review, keine Decoder-Binaries oder Drittanbieter-Quellen ins Repository übernommen.

- Vor Implementierungsfreigabe gepflegte, gepinnte Version mit nachvollziehbarer Toolchain und Paket-/Modul-Integrität, dokumentierte Sicherheitsaktualisierung und Lizenzhinweise. Keine pauschale Abwesenheit bekannter CVEs oder Supportgarantie behaupten.
- Unabhängige vollständige RAR-Header-Prüfung einschließlich Namen/Typ/Größe/CRC/Anzahl und Solid-Flags; nur eindeutig unterstützte Header-/Encoding-Varianten. Kein Wiedereröffnen oder Auflösen weiterer Volumes, keine Passwörter, keine extrahierten Pfade, keine Ausführung, kein Shell-Aufruf aus Archivdaten. io.Reader über genau einen Input, jedes Mitglied vollständig und begrenzt in Reihenfolge lesen, CRC/Größe unabhängig prüfen; keine Teilergebnisse bei Fehler. Keine neuen Grenzen oberhalb bestehender Worker-/Supervisor-Limits. Sichere Ausgabe nur nach vollständigem EOF und Original-/ZIP-Verifikation. Alle bisherigen Safety-Tests müssen grün bleiben.
- Separat nachweisen: echter Solid-Referenzfall, beschädigte Payload und Header, fehlende/zusätzliche/mehrdeutige Member, Pfad-/Typgrenzen, Abbruch/Quoten, unabhängige App-Kandidatenprüfung; später vollständige Betriebsabnahme #475 und #476. Kein Aktivieren von Solid ohne diese Nachweise.

Quellen (geprüft 2026-12-01): https://packages.ubuntu.com/resolute/unrar-free ; https://packages.ubuntu.com/resolute/unrar ; https://packages.ubuntu.com/resolute/7zip-rar ; https://packages.ubuntu.com/resolute/golang-github-nwaples-rardecode-dev ; https://github.com/ip7z/7zip/blob/main/DOC/License.txt ; https://github.com/selmf/unarr/releases ; https://github.com/nwaples/rardecode ; https://pkg.go.dev/github.com/nwaples/rardecode/v2 ; https://pkg.go.dev/vuln/GO-2025-4020 ; https://documentation.ubuntu.com/security/security-updates/ .

## Entwicklungskandidat #494

Seit 2026-12-01 separater Docker-Target `solid-candidate`, rardecode v2.4.6 (Go-Modulproxy @latest, gepinnte go.sum, normales go mod verify), Go 1.26.8. Unabhängige streng begrenzte RAR4-Header-/Namen-/Typprüfung, nur initialer ASCII-/Standalone-Solid-Teilumfang, fester typisierter stdin/stdout-Stream mit exaktem Manifestvergleich und gemeinsamer CRC-/ZIP-/Originalprüfung. Keine Änderung des Default-Entrypoints; Kandidat hat separaten Entrypoint und wird vom Host-Supervisor noch nicht akzeptiert. 26 lokale Tests und echter CLI-Aufruf erfolgreich, 4096 Bytes vollständiger Referenzvergleich. Siehe [Teil 29](../handoffs/2026-12-01-P01-04-rar-solid-streaming.md) für Grenzen und Nachweise. CI ausstehend. Kein Nachweis aller historischen Varianten, vollständiger Security-/Snapshot-/Lizenzabnahme oder harter neuer Supervisor-/Orphan-/Quota-Nachweis. Kandidat nicht auf reale Archive anwenden.

Rollback: Review- und Kandidatenimages nicht einsetzen; kein Import/keine Datenänderung. ADR bleibt Proposed. #493 offen für weitere technische Abnahme und Umsetzung.
