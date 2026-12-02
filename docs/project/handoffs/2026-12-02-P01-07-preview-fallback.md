# Übergabe P01-07 — Screenshot-Fallback und Zugriffssperren (#511)

Datum 2026-12-02, DEV, Ausgangscommit 33045473. Nutzer meldete HTTP 403. Bestätigter Befund: CrowdSec http-probing reagierte auf eine Serie von 404 bei regulären Screenshot-Vorschauen für sichtbare Spiele. Auf ausdrückliche Nutzerfreigabe genau die bestätigte Fehlentscheidung entfernt und keine aktive Entscheidung für diese IP mehr vorgefunden. Keine globalen Regeln geändert, keine Whitelist, keine IP-Adresse in Repository/Issue. DEV-Gastzugriff auf /, /login, /games jeweils HTTP 200.

## Umsetzung
- Bei sechs konkret betroffenen Spielen read-only geprüft: Screenshot-Datensatz vorhanden, erwarteter Storage-Ordner und Elternordner vorhanden, tatsächliche Datei fehlt. Kein Löschen oder Ändern der Bestandsdaten.
- ArchiveDownload::path bleibt strikt. Neue pathOrMissing-Methode liefert null ausschließlich bei nicht vorhandener Datei in existierendem kanonischem Elternordner innerhalb des vorgesehenen Storage-Subtrees. Pfadsyntax, kanonischer Root, Symlinks und bestehende reguläre Dateien weiterhin validiert. ScreenshotController::preview prüft zuerst Sichtbarkeit und Größen-/Slot-Allowlist, nutzt bei sicher fehlender Datei vorhandenes no_image.png. JPEG-Transformation, Dimensions-/Dateigrößenlimits, private/no-store und Sicherheitsheader unverändert. Kein Originaldownload-Fallback, keine Berechtigungsänderung. Ungültige Pfade, unzulässige oder nicht dekodierbare Bilder bleiben fail-closed.
- ScreenshotPreviewTest um fehlende physische Datei bei vorhandenem Datensatz, identischen Platzhalterinhalt, unveränderten Storage, ungültige Pfade, defekten Symlink und gesperrtes Spiel erweitert. CI ausstehend, keine destruktiven Tests auf DEV-Bestand.

## Nachweise / Restrisiken
- PHP-Lint der drei geänderten PHP-Dateien grün, git diff --check grün. DEV: alle 11 konkreten Vorschau-URLs aus dem Alert liefern jetzt HTTP 200 image/jpeg, eine nicht vorhandene Game-ID liefert weiterhin 404. Keine Live-Login-, Produktions- oder Originaldateiänderung. Nutzerseitiger Wiederaufruf nach Bouncer-Synchronisation nicht selbst verifizierbar.
- Keine Garantie gegen andere CrowdSec-Fehlentscheidungen. Weitere legitime 404 etwa bei ungültigen oder defekten Bildern müssen separat belegt werden. Historische fehlende Dateien werden nicht rekonstruiert. Keine Migration, Konfigurations- oder Dependencyänderung.
- #511 offen bis grüne CI, #397/P01-07 BLOCKED wie bisher. #510 nach grüner CI 46864812204 geschlossen, #400 bleibt offen. Nächster ursprünglicher unabhängiger UI-Schritt P02-03 nach ADR-0007, ohne Gates freizugeben.

## CI-Nachtrag

CI [46865999839](https://github.com/RMArchiv/rmarchiv/actions/runs/46865999839) für edd2f529 vollständig success (verify und rar-worker). #511 geschlossen. Erneute gezielte CrowdSec-Abfrage: keine aktive Entscheidung für die bestätigte IP. Parent #397 bleibt BLOCKED.

## Rückrolle
Gezielter Revert des Fixcommits (keine DB-Rückmigration oder Asset-Neubuild nötig). Rückrolle würde den bekannten 404-Fehlentscheidungs-Auslöser wieder einführen. CrowdSec unverändert aktiv lassen.
