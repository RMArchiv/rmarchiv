# Übergabe P01-04 — Eindeutige historische Asset-Auswahl

Datum 2026-12-01. Ausgangsrevision eb561fe5. Nur dev. Vorgänger-CI [46729822909](https://github.com/RMArchiv/rmarchiv/actions/runs/46729822909) verify und rar-worker success; #487 geschlossen. Einzeljob-Logabruf timeout, keine neue Assertion-Anzahl behauptet. #488 vor Umsetzung erstellt, Teil von #474/#452.

## Umsetzung

- Optionaler Operator-Modus player:createinfo <id> --reconcile --retain-collision-choice. Keine neue Wahl anhand von Dateiendung, Reihenfolge oder Heuristik. Nur für vorhandene Indizes, ausschließlich eine vorhandene Zeile pro normalisiert kollidierendem Schlüssel mit exakt kanonischem Key, exakt einem validierten Originalmember und äquivalentem Value. Bei fehlender, mehrfacher, abweichender oder mehrdeutiger Wahl Blockade des gesamten Plans, kein Token. Aggregierte Gründe missing_row, multiple_rows, key_variant, member_or_value_mismatch. Alle anderen Prüfungen, insbesondere ZIP-Pfad-/Case-Kollisionen, Engine-Wurzel, Größen, reguläre Member, bleiben unverändert.
- PlayerIndexBuilder sammelt Kandidaten ausschließlich im expliziten Reconcile-Modus; Standard, --apply, --review, Hash-Builder und RAR-Kandidatenprüfung bleiben streng. Die bestehenden IDs, Keys und Member bleiben unverändert; nur zulässige Value-Korrekturen und fehlende eindeutige kanonische Zeilen. Ungewählte Member verbleiben im Original. Mit --retain-native kombinierbar. Schema-3-Token bindet beide Modi, vollständiges Original-SHA256 und exakten aktuellen/ausgewählten Index; neue Vorschau für alte Tokens nötig. Kein automatischer Apply, keine Änderung der bisherigen HTTP-Auslieferung oder neue Player-Allowlist.
- Zwei neue Featuretests mit synthetischen kollidierenden Asset-Endungen, positiver expliziter Erhalt bestehender ID samt HTTP-Bytevergleich und No-op, strikter neuer Index weiterhin blockiert, fehlende/mehrdeutige/abweichende historische Auswahl ohne Mutation. Neue Tests noch nicht ausgeführt: vorherige lokale Test-DB-Startblockade nicht erneut versucht oder umgangen. CI prüfen.

## Tatsächliche DEV-Evidenz

Die zwei zuvor abgewiesenen Maker-11-Versionen einzeln lesend im kombinierten Erhaltungsmodus geprüft. Eine hat 3 kollidierende Schlüssel (1069 Altzeilen), die andere 1 (371 Altzeilen). Alle vier Konflikte fallen unter multiple_rows, keine davon eindeutig. Beide reconcile-blocked ohne Bestätigung, keine tatsächliche Änderung. Kein Schluss auf Gesamtbestand oder tatsächliche Spielbarkeit. Manuelle fachliche Auswahl bzw. sicherer Umgang mit mehreren alten IDs benötigt weiteren separaten Vertrag und echte Engine-Abnahme; kein automatisches last-wins oder Löschen. Keine produktiven Daten verwendet.

## Fortsetzung

CI des Teilcommits prüfen, #488 nur nach grünem Nachweis schließen. #474 bleibt für die realen mehrfachen historischen Zuordnungen, übrige Extras und Browser-/Engine-Abnahme offen. Weitere Betriebs-/RAR-/Backup-Gates siehe Abnahmematrix. Kein Paket-DONE, 3/52 DONE. Rollback gezielter Revert, keine echte Bestandsmutation. Keine Produktion.
