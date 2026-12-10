# Abhängigkeits-Audit — 2026-11-30

P01-01, isolierte Arbeitskopie, Composer 2.10.3, PHP 8.4.27. Initiales `composer audit --locked`: 39 Hinweise in neun Paketen; ein verlassenes Paket. Durch kompatible Updates (27 weitere Paketupdates nach Testpaketkorrektur) wurden 33 Hinweise beseitigt. Guzzle 7.17.0, CommonMark 2.10.10, Flysystem 3.36.0, Symfony HTTP Foundation/Kernel 7.4.25, Mailer/Mime/Routing 7.4.24. Die neue Lockdatei wurde erfolgreich installiert; die laufende Dev-Vendor-Installation wurde nicht ersetzt.

## Historische Risiken des Laravel-11-Locks (durch Upgrade ersetzt)
Laravel Framework v11.54.0, sechs Advisory-Einträge (teilweise doppelte Meldung zum selben Sachverhalt):

| Advisory | Schwere laut Audit | Folge |
|---|---|---|
| GHSA-f9x3-7vq9-cph6 / CVE-2026-114509 | critical | Authentifizierung; höchste Priorität, Upgrade und Regressionstests |
| GHSA-5vg9-5847-vvmq / CVE-2026-48019 | high / nicht klassifiziert (zwei Einträge) | Eingabevalidierung, Upgrade |
| GHSA-crmm-hgp2-wgrp | medium | Signierte URLs, Upgrade und Tests |
| GHSA-63hm-g96r-2m2q / CVE-2026-128083 | low | Concurrency, Upgrade |
| GHSA-jh5r-qr3c-85q8 / CVE-2026-102279 | low | Debug-Ausgabe, Upgrade |

Die Advisory-Meldungen stammen aus Composer/Packagist. Betroffenheit der konkreten Anwendung wurde noch nicht aktiv geprüft. `composer update laravel/framework --with-all-dependencies --dry-run --no-scripts --no-interaction` liefert Exit 2: alle verfügbaren Laravel-11-Versionen werden durch den Advisory-Resolver blockiert. Keine Security-Policy deaktiviert. Nächster Schritt: kompatiblen Laravel-12-/13-Pfad in einer separaten Arbeitskopie prüfen (composer prohibits, Upgrade-Guide, Dependency-Constraints), insbesondere Breadcrumbs, FineUploader-Server, Modellcache, Dingo/Scout und Middleware/Auth. GeneaLabs Laravel Model Caching ist als verlassen markiert; Nachfolger oder Ablösung prüfen und Cache-Semantik testen. Kein ungeprüfter Framework-Wechsel oder Deployment.

## Frontend — Aktualisierung nach zweitem Implementierungsschritt
Die vorherigen Registry-Timeouts konnten mit expliziter Registry https://registry.npmjs.org behoben werden. NPM-Audit vor Aktualisierung: 62 betroffene Paket-Einträge (59 low, 3 high, 0 critical; transitiv mehrfach gezählte Befunde). CKEditor 47.6.0 → 47.7.6 (GHSA-v6mg-96c6-gmpq, GHSA-rh54-vffm-5fvp), Vite 8.0.16 → 8.4.0. npm ci und Vite-Build erfolgreich. Erneuter Audit: 0 bekannte Schwachstellen. Lock/Manifest im dev-Repository aktualisiert; laufende Assets nicht ersetzt. Bestehende Sass-Deprecations und Build-Warnungen bleiben Folgethemen P01-07/P02-01.

## Framework-Kandidat (historischer Zwischenstand)
Der aktuelle Laravel-11-Lock bleibt bei sechs Advisories; GrahamCampbell Exceptions wurde durch native Laravel-Fehlerbehandlung ersetzt. Eine separate Laravel-12.74.0-Kombination ist aufgelöst, installiert und mit composer audit --locked ohne bekannte Advisories geprüft. 19 Tests/57 Assertions unter PHPUnit 11.5.58 erfolgreich (keine Legacy-Upload-Tests). Noch nicht integriert: alte /gameupload-Routen; Details und exakte Constraints in [ADR-0003](decisions/0003-laravel12-upgrade.md). Kein Sicherheitsbefund als behoben darstellen, solange das Upgrade nicht im eigentlichen Lock und der Zielruntime übernommen wurde.

## Aktueller Stand — Laravel 12 live in Dev
Laravel 12.74.0 integriert, PHP 8.4.27, PHPUnit 11.5.58; ursprüngliches GeneaLabs-Paket und Optimus entfernt. Composer-Audit des identischen, per SHA-256 abgeglichenen regulären Locks: 0 bekannte Advisories; NPM-Audit direkt im Dev-Verzeichnis: 0 bekannte Schwachstellen. Dev-Vendor und Frontend tatsächlich aktualisiert, Composer-Plattformprüfung erfolgreich. Die sechs Laravel-11-Hinweise sind im neuen Lock nicht mehr gemeldet. Dies ist kein Beweis allgemeiner Anwendungssicherheit. Nachgelagerte Upload-Ownership/Dateitypprüfung, Legacy-Kompatibilität, Berechtigungsprüfung und weitere Phase-01-Themen bleiben offen.

## Freigabestatus
P01-01 DONE: GitHub CI #46536042319 auf ecb56da8 vollständig erfolgreich, einschließlich beider Audits. Browser-/Legacy-Client-E2E nicht ausgeführt, funktionsbezogene Prüfungen P01-04/P01-08; keine Produktionsfreigabe. P01-02 in Umsetzung.

## Korrektur CKEditor (01.12.2026)
Das frühere Update auf 47.7.6 (LTS) verursachte trotz grünem Audit einen reproduzierbaren Browserfehler `license-key-lts-not-allowed` mit dem bestehenden GPL-Schlüssel. Reguläre Ausgabe 49.1.0 exakt gepinnt, Lock und Dev-Assets aktualisiert. npm audit --audit-level=high --json meldet 0 bekannte Schwachstellen. Chromium-Test der gebauten Editor-Assets (Texteingabe, tatsächliches Formular-POST und nativer Textarea-Fallback) bestanden. Keine Umgehung der Lizenzprüfung.

## 10.12.2026 — Laravel 13 priority and resolver blocker

#803 CI 48573608225 audit red on Laravel 12.74.0, 33 advisories. #805: target 12.76.0 blocked by Composer. Owner now prioritizes complete upgrade #806 to Laravel 13.46.0 (latest GitHub release 08.12.2026), ADR-0017. Isolated candidate manifest ^13.0, exact target update with --with-all-dependencies --no-install --no-scripts --no-plugins --no-interaction exited 2, all 13.x blocked. Packagist API confirms PKSA-4hy6-m98j-dz9f affected >=12.45.0|<13.27.0, vendor GHSA-5wcm-3v2w-8362 patched >=12.68.0 and >=13.27.0; inconsistent range covers current latest 13.x too. No claim all advisories false positives. No bypass, no install, original manifest/lock checksums unchanged in DEV and restored isolated workspace. PHP 8.4.27 compatible, current Laravel-dependent locked packages declare 13 support but solver/runtime validation blocked. Full upgrade and audit still open at that earlier checkpoint. See ADR-0017 and #806.

## 10.12.2026 — resolver recovered
Packagist corrected PKSA-4hy6-m98j-dz9f to >=12.45.0,<12.68.0|>=13.0.0,<13.27.0. Unmodified Composer policy now resolves Laravel 13.46.0 and PHPUnit 12.5.48; isolated install, platform check, strict validation and composer audit --locked successful (no known advisories). Tested manifest/lock promoted to dev source; live DEV vendor still 12.74.0. Full local suite found one SQL alias assertion mismatch, fixed and targeted retest green on Laravel 12 and 13. Remote full acceptance and DEV runtime migration remain open. No audit exceptions. See [handoff](handoffs/2026-12-10-laravel13-resolved.md).
