# Abhängigkeits-Audit — 2026-11-30

P01-01, isolierte Arbeitskopie, Composer 2.10.3, PHP 8.4.27. Initiales `composer audit --locked`: 39 Hinweise in neun Paketen; ein verlassenes Paket. Durch kompatible Updates (27 weitere Paketupdates nach Testpaketkorrektur) wurden 33 Hinweise beseitigt. Guzzle 7.17.0, CommonMark 2.10.10, Flysystem 3.36.0, Symfony HTTP Foundation/Kernel 7.4.25, Mailer/Mime/Routing 7.4.24. Die neue Lockdatei wurde erfolgreich installiert; die laufende Dev-Vendor-Installation wurde nicht ersetzt.

## Verbleibende Risiken im neuen Lock
Laravel Framework v11.54.0, sechs Advisory-Einträge (teilweise doppelte Meldung zum selben Sachverhalt):

| Advisory | Schwere laut Audit | Folge |
|---|---|---|
| GHSA-f9x3-7vq9-cph6 / CVE-2026-114509 | critical | Authentifizierung; höchste Priorität, Upgrade und Regressionstests |
| GHSA-5vg9-5847-vvmq / CVE-2026-48019 | high / nicht klassifiziert (zwei Einträge) | Eingabevalidierung, Upgrade |
| GHSA-crmm-hgp2-wgrp | medium | Signierte URLs, Upgrade und Tests |
| GHSA-63hm-g96r-2m2q / CVE-2026-128083 | low | Concurrency, Upgrade |
| GHSA-jh5r-qr3c-85q8 / CVE-2026-102279 | low | Debug-Ausgabe, Upgrade |

Die Advisory-Meldungen stammen aus Composer/Packagist. Betroffenheit der konkreten Anwendung wurde noch nicht aktiv geprüft. `composer update laravel/framework --with-all-dependencies --dry-run --no-scripts --no-interaction` liefert Exit 2: alle verfügbaren Laravel-11-Versionen werden durch den Advisory-Resolver blockiert. Keine Security-Policy deaktiviert. Nächster Schritt: kompatiblen Laravel-12-/13-Pfad in einer separaten Arbeitskopie prüfen (composer prohibits, Upgrade-Guide, Dependency-Constraints), insbesondere Breadcrumbs, FineUploader-Server, Modellcache, Dingo/Scout und Middleware/Auth. GeneaLabs Laravel Model Caching ist als verlassen markiert; Nachfolger oder Ablösung prüfen und Cache-Semantik testen. Kein ungeprüfter Framework-Wechsel oder Deployment.

## Frontend
NPM-Audit zweimal nicht abgeschlossen (80s und 25s Timeout, zweiter Lauf mit fetch-retries=0/fetch-timeout=10000). Keine Aussage über Zahl der NPM-Schwachstellen möglich. CI soll Audit wiederholen, Netzwerk-/Registry-Fehler prüfen. Vite-Build erfolgreich, Warnungen zu Sass-Deprecations, FineUploader eval und großen Chunks; Folgethemen P01-04, P01-07 und P02-01. @parcel/watcher Install-Script wurde von NPM 11 nicht automatisch freigegeben, nativer Build nicht benötigt für den erfolgreichen getesteten Vite-Build.

## Freigabestatus
P01-01 bleibt IN_PROGRESS; CI und Audits nicht vollständig grün. Keine Produktionsfreigabe. Kritische Befunde vor P01-08 zwingend beheben; nicht als behoben darstellen, solange Lock, Tests und Audit nicht verifiziert sind.
