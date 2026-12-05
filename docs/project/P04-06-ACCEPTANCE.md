# P04-06 — Abnahmematrix persönliche Daten und Bibliothek

Stand: 2026-12-05. **Gate #415 bleibt IN_PROGRESS.** Die vorhandenen grünen Teiltests sind Belege für einzelne Verträge, ersetzen aber nicht die integrierte Gate-Abnahme mit zwei unabhängigen synthetischen Konten und der Regression alter Player-/Savegame-Pfade.

## Vorgängerpakete und Abhängigkeiten

| Paket | Technischer Stand | Noch fehlend für Paket-/Gate-DONE |
|---|---|---|
| P04-01 / #410 | #584–#586 und Folgearbeiten #587/#588 geschlossen. Unique/FK/CHECK, private Status-/Favoriten-/Notizwerte, verlustfreier Unicode-Transport, Owner-Policy, Export/Remove und idempotente Updates isoliert geprüft. DEV-Sicherung und unveränderte Altlisten belegt. | Vorgelagertes P03-06 / #409 ist OPEN. Vollständige Paketabnahme und integrierte Zwei-Konten-Journey noch nicht erfolgt. |
| P04-02 / #411 | Private Bibliotheksübersicht, Katalogmarker und gebündelte Save-Metadaten umgesetzt; #586–#588 geschlossen. Owner-/Gast-/Fremdkonto- und Querytests vorhanden. | Kein positiver echter Save-/Player-Start auf DEV. Save-Zusammenfassung ist Metadaten-, nicht Spielbarkeitsnachweis. Manuelle Accessibility-/Mehrsprachigkeits-/Lastabnahme offen. |
| P04-03 / #412 | #589–#593 geschlossen. Bestehende öffentliche Listen und Items vor/nach gezielten Migrationen bytegleich, private Sichtbarkeit, explizite Freigabe/Widerruf, Owner-Policy, CSRF, Unicode, Reihenfolge und parallele Schreibpfade geprüft. | Paketabnahme nennt vollständige manuelle Screenreader-/Zoom-/Sprach- und repräsentative Performance-/Lastprüfung als offen. P04-01/02 sind nicht DONE. |
| P04-04 / #413 | #594–#596 und #598 geschlossen. Private Daten-/Session-Modelle, HTTP-Vertrag, manuelle Korrektur, Idempotenz, Export, Ablauf und parallele Löschung/Mutation isoliert geprüft. | #597 positive DEV-Browserabnahme der manuellen Oberfläche; #599 Retention-/Backup-/Restore-Vertrag; #601 echte EasyRPG-Aktivitäts-/Laufzeitprüfung; #602 echte MV-Laufzeitprüfung und ADR-0004/#468 Runtime-/Logging-Freigabe. Tracking- und Session-Flags bleiben default-off. |
| P04-05 / #414 | #605 lokale teilbare Jahreszusammenfassung geschlossen. Private Übersicht, versionsgebundener Resume-Kandidat, Jahresrückblick und Community-Consent/Aggregationskandidat implementiert und isoliert getestet. | #600 positive Browserabnahme bei zulässiger Flag-Aktivierung; #603 positiver echter Resume-/Player-Lauf; #604 periodengenaue historische Jahresdaten/Abdeckung; #606 Betreiber-/Datenschutzentscheidung und Disclosure-/Manipulationsprüfung. Keine öffentliche Community-Ausgabe. |

## Kriterien aus dem Gate-Issue #415

| Kriterium | Belegter Stand | Gate-Status |
|---|---|---|
| Zwei synthetische Konten und keine Ownership-Leaks | Zahlreiche isolierte Featuretests verwenden getrennte Owner-/Fremdkonten (Bibliothek, Sammlungen, Spielzeit, Saves, Resume, Export/Löschung). Es gibt noch keine einzige integrierte Gate-Journey über alle Datenbereiche. | PARTIAL |
| Alte Listen und historische Items unverändert | #589/#591 vergleichen Altlisten und Itembestände vor/nach additiven Migrationen; bestehende öffentliche/private Verträge und historische Duplikate bleiben erhalten. | PASS für die belegten Migrationen |
| Status und persönliche Notiz | #584/#585/#586: Statuswechsel, Favorit, Unicode-Notiz, Idempotenz, Export/Entfernung und Eigentümergrenze isoliert geprüft; DEV QA-Datensatz war ausdrücklich synthetisch. | PASS auf Komponentenebene |
| Sessions und Spielzeit | #594–#596/#598/#599: Session-/Zeitmodell, HTTP, CSRF, Sequenz/Generation, Zeitgrenzen, Export, Löschung und parallele Mutation getestet. | PARTIAL — reale Playeraktivität/Runtime und Retention offen |
| Private Listen | #589–#593: privat/public, Profil/API/Anhangsgrenzen, explizite Freigabe, Widerruf, CSRF/IDOR und historische Listen geprüft. | PASS auf Komponentenebene |
| Weiterspielen | #603 prüft Owner, exakte Version/Datei/Slot, ZIP-/LDB-/LMT-Struktur, Revalidierung und unveränderte Save-Daten. | PARTIAL — positiver echter Engine-/Browserstart fehlt |
| Datenauskunft und Löschung | Private Bibliotheks- und Spielzeitexporte sowie bestätigte Löschung, Generation/Replay-Schutz und Erasure-Parallelität isoliert geprüft; fremde Daten bleiben erhalten. | PARTIAL — keine integrierte Zwei-Konten-Gesamtauskunft, Backup-/Restore-Löschbarriere und Retention-Freigabe |
| Regression alter Savegames/Player | Bestehende Savegame-Manager-, ZIP-/Index- und MV-Sandbox-Regressionen laufen in den Teiltests. | PARTIAL — keine positive End-to-End-Spielstartabnahme alter Saves |
| Keine unvollständigen Spielzeitmethoden öffentlich erreichbar | Vorhandene Einzelprüfung testete nur GET der manuellen Spielzeitansicht. #624 ergänzt die vollständige manuelle UI-Routenmatrix: Gastgrenze sowie GET Index/Show/Add und POST Store mit jeweils deaktiviertem Parent-Flag, ohne Datenmutation. | IN_PROGRESS bis Remote-CI |

## Neue Gate-Teilaufgabe #624

Die bestehende Implementierung ist fail-closed, wenn entweder `library.enabled` oder `playtime.enabled` deaktiviert ist. Die fehlende Evidenz war eine vollständige Regression über alle vier manuellen UI-Routen und beide unabhängigen Flag-Ausfallrichtungen. Der neue Test `PlaytimeUiTest::test_incomplete_manual_playtime_routes_fail_closed_for_each_disabled_parent_flag` prüft:

- Gastzugriff auf alle vier Routen wird vor dem Controller durch Auth auf Login umgeleitet.
- Mit `library.enabled=false` bei aktivem Playtime-Flag liefern alle vier Routen HTTP 501.
- Mit `playtime.enabled=false` bei aktivem Library-Flag liefern alle vier Routen HTTP 501.
- Gesperrte POSTs erzeugen weder manuelle Spielzeit noch Sessiondaten.
- Privacy-/Export-/Erasure-Routen bleiben separat und unabhängig von Erfassungsflags; deren vorhandene Tests werden nicht verändert.

Lokaler Lauf ausschließlich im bestehenden isolierten Testcontainer: `PlaytimeUiTest` — 2 Tests / 57 Assertions PASS. Kein DEV- oder Produktions-Schreibtest. Remote-CI nach Commit ist noch ausstehend; #624 und Gate-Kriterium bleiben bis dahin offen.

## Offene Betreiberentscheidungen

### ADR-0013 — Retention privater Spielzeitdaten (#599)

Keine automatische Verdichtung oder Löschung aktivieren, bevor Marcel die Aufbewahrung festlegt:

1. **Vorschlag bestätigen:** 90 Tage detaillierte terminale Sessions, danach private Nutzer-/Spiel-/Datei-Summen in UTC-Kalenderperioden. Die Periodengranularität und periodengenaue Gutschrift müssen den Jahresrückblick in Europe/Berlin unterstützen; über Periodengrenzen laufende Sessions dürfen nicht nachträglich pauschal zugeordnet werden. Manuelle und verdichtete Summen bleiben bis zur Nutzer-/Kontolöschung.
2. **Keine automatische Verdichtung/Löschung:** detaillierte Sessions bleiben bis zur bewussten Nutzer-/Kontolöschung erhalten.
3. **Abweichende Frist/Aggregation:** Marcel legt Dauer und benötigte Zeitgranularität fest.

Zusätzlich sind Backup-Retention, Wiederherstellung mit Löschbarriere und ein Auskunftsweg für gesperrte Konten vor Aktivierung zu entscheiden. Bis dahin bleibt die Maintenance deaktiviert.

### ADR-0014 — Community-Spielzeit (#606)

1. **Nicht veröffentlichen:** Einwilligungs-/Aggregationsflags bleiben aus; keine Community-Auswertung.
2. **Nur interne/private Aggregation nach Prüfung:** Zweck, Einwilligungstext, Rechtsgrundlage, Zeitfenster, Mindeststichprobe, Rundung und Widerrufsfolgen vorab festlegen; kein öffentlicher Wert.
3. **Öffentliche Statistik grundsätzlich erwägen:** nur nach gesonderter Disclosure-/Differencing-/Manipulationsprüfung, festen Veröffentlichungsfenstern, Abfragegrenzen und dokumentierter Betreiberfreigabe.

Die vorhandene Mindeststichprobe 20 und Rundung auf 15 Minuten sind ausdrücklich nur technische Vorschläge, kein Nachweis von Anonymität. Keine Aktivierung ohne Entscheidung und Prüfung.

### DEV-Laufzeitabnahmen

#597/#600 sowie #601/#602 benötigen positive Browser-/Runtime-Abnahmen. Die bisherigen Versuche, Tracking-Flags für DEV zu aktivieren, wurden durch die bestehende Sicherheitsrichtlinie blockiert; es wurde weder umgangen noch eine Flagänderung vorgenommen. Für einen späteren Lauf ist ein ausdrücklich autorisierter, klar gekennzeichneter QA-Testdatensatz und eine eng begrenzte DEV-only Aktivierung mit anschließendem Zurücksetzen erforderlich. MV bleibt zusätzlich an ADR-0004/#468 gebunden.

## Abschlussbedingung

#415 bleibt OPEN, bis P04-01 bis P04-05 und die vorgelagerten Abhängigkeiten einschließlich #409 tatsächlich abgenommen sind, alle Gate-Kriterien PASS haben, die offenen Betreiberentscheidungen geklärt und die vollständige integrierte Zwei-Konten-/Savegame-/Player-/Export-/Erasure-Regression samt Remote-CI grün ist. Keine Produktionsfreigabe.
