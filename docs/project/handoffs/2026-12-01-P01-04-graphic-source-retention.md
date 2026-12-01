# Übergabe P01-04 — Historische Grafikquellen

Datum 2026-12-01. Ausgangsrevision edc1fdea. Nur dev. Vorgänger-CI [46732701605](https://github.com/RMArchiv/rmarchiv/actions/runs/46732701605) vollständig success; #489 geschlossen. #490 vor Umsetzung erstellt, Teil von #474/#452.

## Umsetzung

- Blockierte Restzeilen werden durch feste aggregierte blocked_reasons klassifiziert: doppelte Schlüssel, Member-/Value-Abweichung, fehlende/ungeeignete Referenz und feste Dateiendungsgruppen. Keine Namen, Pfade oder individuellen Inhalte in der Ausgabe. Endungsgruppen sind kein Inhaltstyp-/Malwarenachweis.
- Expliziter --retain-graphic-sources ausschließlich mit --reconcile; mit bisherigen Erhaltungsmodi kombinierbar. Nur exakt vorhandene, reguläre, begrenzte Member (64 MiB), exakt gleiche kanonische Spielwurzel, eine der vorhandenen Asset-Verzeichniskategorien und genau eine Dateiebene, feste Grafikquellen-Endung psd/psp/pspimage/xcf/pdn/ase/aseprite. Exakt historischer Key (abgeschnittene Endung) und äquivalenter Value, jeweils nur eine vorhandene normalisierte Key-Zuordnung und Member-Referenz, keine Kollision mit irgendeinem kanonischen Kandidaten einschließlich geschützter Gruppen. Keine Erstellung solcher Zeilen, keine Veränderung ihrer IDs/Keys/Values/Member, keine Änderung des HTTP-Vertrags, keine neue Player-Allowlist. Native Retention bleibt separat opt-in. Schema-5-Token bindet neuen Modus und vorhandene vollständige Zustände; frühere Tokens erneut erzeugen. Andere Altzeilen weiterhin blockiert.
- Zwei neue Featuretests: Erhalt bestehender Grafikquelle und Savegame-/ID-/Byte-/HTTP-Kompatibilität, Ergänzung fehlender regulärer Zeile, CLI-Option/Token/No-op; Ablehnung bei fremder Wurzel, Case-Variante, verschachtelter Datei, nativer Datei, falschem Key/Value, Key-Variante oder Kollision mit einem kanonischen Asset. PHP-Lint aller vier betroffenen PHP-Dateien und git diff --check erfolgreich. Isolierte DB-Tests nicht lokal ausgeführt (vorherige Sicherheitsblockade beim Test-DB-Start, nicht erneut versucht oder umgangen). Neue CI ausstehend.

## Tatsächliche DEV-Evidenz (lesend)

- Die vier verbleibenden blockierenden Altzeilen der Version mit 1069 Indexzeilen sind extra_image_source, d.h. sie zeigen auf Mitglieder mit Grafikquellen-Endungen. Der neue kombinierte Vorschauaufruf --reconcile --retain-native --retain-collision-set --retain-graphic-sources ergibt reconcile-ready, entries 1064, existing 1069, update_values 1058, insert_missing 0, retained_native 1, collision_keys 3, retained_collision_rows 6, retained_graphic_sources 4. Keine Veröffentlichung oder bestätigte Reparatur, keine konkreten Namen/Pfade oder Tokens dokumentiert. Die andere zuvor geprüfte Version hatte bereits eine bereite Vorschau (siehe Teil 24).
- DEV /games/2759 und /resources je HTTP 200. Keine Schema-/Asset-/Konfigurationsänderung erforderlich. Keine echte Engine-/Browser-Abnahme und kein Schluss auf den gesamten Bestand.

## Fortsetzung

CI des Teilcommits prüfen, #490 nur nach grünem Nachweis schließen. #474 bleibt für weitere repräsentative Stichproben und echte Player-/Engine-Abnahme offen. Nicht weitere hypothetische Endungslisten erweitern, sondern tatsächliche Nachweise und noch offene Betriebs-Gates priorisieren. Weitere offene Punkte in der Abnahmematrix. P01-04 IN_PROGRESS, 3/52 DONE. Rollback gezielter Revert; keine Datenrollback nötig, da kein realer Apply. Keine Produktion.
