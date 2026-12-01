# Übergabe P01-04 — Vollständige historische Kollisionsgruppen

Datum 2026-12-01. Ausgangsrevision bdb2fe7e0f6a3d3dbede12826355df23c6f3d625. Nur dev. Vorgänger-CI [46731487990](https://github.com/RMArchiv/rmarchiv/actions/runs/46731487990) vollständig success (verify und rar-worker). #488 geschlossen. #489 vor Umsetzung erstellt, Teil von #474/#452.

## Umsetzung

- Expliziter Operator-Modus player:createinfo <id> --reconcile --retain-collision-set, mit --retain-native kombinierbar, jedoch nicht mit --retain-collision-choice oder --apply/--review. Strikte Neuanlage, Hash-Indexer, RAR-Review und normale Vorschau unverändert.
- Pro kollidierendem kanonischem Schlüssel muss eine vollständige Bijektion aller validierten Kandidaten und aller vorhandenen historischen Zeilen vorliegen: gleiche Anzahl, exakter kanonischer Schlüssel (auch normalisierte Key-Varianten zählen bei der Gruppenauswahl), exakter Member, äquivalenter Value, jeder Member genau einmal. Bei unvollständiger/überzähliger Gruppe, doppeltem Member, Key-Variante oder Member-/Value-Abweichung Blockade des gesamten Plans ohne Token. Keine Auswahl nach Priorität, Endung oder Archiv-Reihenfolge.
- Gültige Kollisionsgruppen vollständig aus dem Update-/Insert-Plan herausnehmen; alle vorhandenen IDs, Keys, Values und Member bleiben unverändert. Kein neuer Eintrag für diesen Schlüssel. Der aktuelle HTTP-Index iteriert nach aufsteigender ID und verwendet für identische Keys den letzten Wert. Dieser bereits vorhandene Vertrag wird nicht verändert oder zur Auswahl einer neuen Datei eingesetzt; direkte ID-Downloads behalten ihre Zuordnung. Keine Behauptung tatsächlicher Engine-Kompatibilität. Andere nicht zulässige Extras bleiben blockiert. Schema-4-Bestätigung bindet alle Modi, Original-SHA256, vollständige Kandidaten, bisherige Zeilen und geschützte IDs; frühere Tokens erneut erzeugen. Ergebnis retained_collision_rows. Bestehende Transaktions-, Stat-, Hash- und Zeilengrenzen unverändert.
- Zwei neue Featuretests: vollständige Gruppe mit HTTP-Index vor/nach, beide direkten ID-Downloads, Original- und Savegame-Erhalt, fehlende eindeutige Einträge ergänzen, CLI-Modus und staler Token/No-op; Ablehnung bei unvollständiger/überzähliger Gruppe, doppeltem Member, Key-Variante und falschem Member/Value. PHP-Lint aller drei betroffenen PHP-Dateien sowie git diff --check erfolgreich. Isolierte DB-Tests nicht lokal ausgeführt (vorherige Sicherheitsblockade beim Test-DB-Start, nicht erneut versucht oder umgangen). Neue CI nach Push prüfen.

## Tatsächliche DEV-Evidenz (lesend)

- Beide zuvor blockierten Maker-11-Versionen mit --reconcile --retain-native --retain-collision-set erneut geprüft. Bei Version mit 371 Altzeilen: reconcile-ready, entries 370, existing 371, update_values 368, insert_missing 0, retained_native 1, collision_keys 1, retained_collision_rows 2. Die bestehende Kollisionsgruppe kann damit ohne Änderung irgendeiner ihrer Zeilen erhalten bleiben.
- Bei Version mit 1069 Altzeilen: reconcile-blocked, entries 1064, existing 1069, blocked 4, collision_keys 3. Die drei vollständigen Kollisionsgruppen bestehen die neue Gruppenprüfung; vier andere Altzeilen blockieren weiterhin den Gesamtplan. Genaue weitere Ursachen noch zu untersuchen. Kein Token in Doku, kein bestätigter Apply. Keine Änderung realer Indizes oder Originale, keine echte Spiel-/Browserabnahme.
- DEV /games/2759 und /resources je HTTP 200. Keine Schema-/Asset-/Konfigurationsänderung erforderlich.

## Fortsetzung

CI des Teilcommits prüfen, #489 nur nach grünem Nachweis schließen. #474 bleibt für die vier nicht zulässigen Altzeilen, weitere Extras und tatsächliche Spielkompatibilität offen. Keine neuen historischen Zuordnungen oder willkürliche Dateiauswahl. Weitere Gates siehe [Abnahmematrix](../P01-04-ACCEPTANCE.md). P01-04 IN_PROGRESS, 3/52 DONE. Rollback gezielter Revert; keine Datenrollback nötig, da kein realer Apply. Keine Produktion.
