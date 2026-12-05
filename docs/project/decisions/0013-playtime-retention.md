# ADR-0013 — Unbegrenzte nutzerkontrollierte Spielsession-Aufbewahrung (A2)

Status: Accepted — Betreiberentscheidung am 2026-12-05 (Marcel, A2). Bezug P04-04/#599/#645, P04-05; separate Backup-/Restore-Abnahme #647.

## Entscheidung

- Automatische Spielsessions (alle Zustände, auch abgelaufene, terminale, Nullsekunden-Sessions und Rohdaten) bleiben in der aktiven Datenbank ohne zeitliche Löschfrist erhalten, bis der Nutzer seine Spielzeitdaten ausdrücklich löscht oder das Konto physisch gelöscht wird. Keine automatische Verdichtung, keine altersabhängige Löschung, kein Backfill. Der am 04.12. vorgeschlagene 90-Tage-Verdichtungsvertrag wird nicht umgesetzt.
- Lease-/Maximalalter-Ablauf bleibt ausschließlich ein Zustandswechsel ohne Gutschrift oder Löschung. Wartungsschalter weiterhin default-off. Manuelle kumulative Zeiten bleiben getrennt; deren bestehender Katalog-FK-Vertrag wird hier nicht geändert.
- Historische numerische Game-/File-IDs bleiben auch bei physischer Kataloglöschung in Sessions erhalten. #645 entfernt nur die beiden katalogseitigen Cascade-FKs, nicht Zeilen, User-FK, Unique, Checks oder Indizes. Neue Starts und Ereignisse prüfen und sperren weiterhin lebende autorisierte Game-/File-Zeilen. Historische IDs dürfen nicht wiederverwendet werden. Ausgeblendete/fehlende Katalogdaten nicht öffentlich auflösen oder aggregieren; der private Rohdatenexport ist unabhängig von der Katalogsichtbarkeit.
- Eigene Erasure bleibt auch bei abgeschalteter Sammlung verfügbar, mit User-Lock, ausdrücklicher Bestätigung, Generation, Widerruf der Community-Teilnahme und atomarer Entfernung sämtlicher Session- und manueller Zeilen. Die Generation bleibt als Replay-Barriere erhalten. Physische Kontolöschung entfernt Sessions, manuelle Werte, Generation und Consent via User-FK-Cascade; kein neuer destruktiver Account-Endpunkt.
- Eigener JSON-Export enthält jede eigene Session mit Game-/File-ID, bestätigter Dauer, Zustand und Server-Start-/Last-seen-Zeitpunkt, auch ältere, ausgeblendete und verwaiste Historie sowie alle Seiten. Operative Replay-UUID/Sequenz werden weiterhin nicht als personenbezogener Client-Vertrag veröffentlicht, keine fremden Daten oder Katalogtitel. Export ist begrenzt per Keyset und kein atomarer Snapshot gegenüber parallelen Mutationen.
- Community-Nutzung bleibt privat/default-off; eigenständige B3-Freigabe nach ADR-0014/#646. Keine Erfassungs- oder Produktionsfreigabe aus dieser Entscheidung.

## Abnahme und Rückrolle

Isolierte Regressionen aller Sessionzustände, altersunabhängiger Erhalt, mehr als eine Exportseite, physische Kataloglöschung, eigene Löschung trotz Flag-off, Kontolöschung, Fremdkontogrenze und bisherige Replay-/Parallelitätsprüfungen. Backup-Retention, Wiederherstellung mit Löschbarriere, Auskunftsweg für gesperrte Konten und repräsentative Langzeitlast sind weiterhin separate Betreiber-/Betriebsaufgaben (#647); keine Behauptung vollständiger Löschung alter Backups. Keine automatische Restore-Reaktivierung gelöschter Daten.

Rollback: Flags aus, Code gezielt zurücknehmen. Migration down absichtlich nicht destruktiv; keine erneute Cascade auf Kataloglöschung und kein Zurückspielen gelöschter Sessions. Katalog-FKs nicht wiederherstellen, sobald historische IDs ohne Katalogzeile vorhanden sein können. Keine Produktion.
