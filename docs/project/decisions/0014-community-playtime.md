# ADR-0014 — Freiwillige Community-Spielzeitstatistik (B3)

Status: Accepted — Betreiberentscheidung am 2026-12-05 (Marcel, B3). Bezug P04-05/#606, ADR-0013. Akzeptiertes Ziel: öffentliche aggregierte Statistik. **Keine Freigabe zur Erhebung oder Veröffentlichung**; eigenständige Datenschutzprüfung und ausdrückliche Betreiberfreigabe #646 erforderlich.

## Entscheidung und implementierter Kandidat

Private Spielzeiten bleiben default privat. Gesonderte, ausdrückliche, widerrufbare Einwilligung in die Verwendung vorhandener und zukünftiger bestätigter automatischer Zeiten je Spiel für Durchschnittswerte. Keine manuellen Zeiten, individuellen Werte, Kontonamen oder Aktivitätszeitpunkte veröffentlichen. Versionierte Einwilligung mit Revision und Generation verhindert Wiederholung alter Erteilungen nach Widerruf oder Löschung. Einwilligungsmetadaten im eigenen Export; nach Spielzeitlöschung bleibt nur der widerrufene Einstellungsdatensatz als Replay-Barriere. Physische Kontolöschung FK-Cascade. Keine Einwilligungen aus Bestand ableiten.

- Kandidat: ausschließlich allgemein sichtbare, nicht NSFW-Spiele mit zulässigen vorhandenen File-Zeilen; keine internen QA-Spiele; nicht gebannte Konten mit aktueller Einwilligung; positive bestätigte Sekunden terminaler automatischer Sessions. Pro Konto summieren und Konten gleich gewichten. Mindeststichprobe 20 verschiedene Konten, Durchschnitt auf 15 Minuten runden. Diese Parameter sind Prüfwerte, **keine nachgewiesene Anonymisierung**.
- Servergerenderte Statistik-Karte auf der bestehenden Spieledetailseite (DE/EN/ES), nur mit eigenem Veröffentlichungsflag zusätzlich zu Consent-, Aggregations-, Bibliotheks- und Spielzeitflags. Ohne ausreichende Stichprobe oder bei jeder fehlenden Freigabe keinerlei Karte oder Rohdaten im HTML. Kein öffentliches Statistik-API, keine beliebigen Nutzer-/Version-/Zeitfilter, kein geteilter Cache. Derzeit berechnet die Vorschau bei Abruf; das ist keine freigegebene Publikationsstrategie.
- Drei unabhängige Default-off-Flags: RMARCHIV_PLAYTIME_COMMUNITY_CONSENT_ENABLED, RMARCHIV_PLAYTIME_COMMUNITY_AGGREGATION_ENABLED, RMARCHIV_PLAYTIME_COMMUNITY_PUBLIC_ENABLED. DEV/Produktion bleiben aus. Ausschließlich isolierte CI mit synthetischen Konten darf die Kandidaten-Flags für die Tests einschalten. Widerruf bleibt bei abgeschaltetem Grant-Flag möglich.

## Freigabebedingungen

Siehe [Freigabecheckliste](../COMMUNITY-PLAYTIME-RELEASE.md) und #646. Betreiber-/Datenschutzprüfung der Rechtsgrundlage, Einwilligung, Zweckbindung, Zeitfenster, Mindeststichprobe, Rundung, Widerrufsfolgen, Differencing/Kohortenänderungen, Ausreißern und Mehrkonten-/Manipulationsschutz sowie Last-/Parallelitäts- und Disclosure-Nachweisen. Mindeststichprobe und Rundung allein verhindern Differencing nicht. Vor Veröffentlichung robuste Publikationsintervalle und Unterdrückungsregeln implementieren und belegen. Keine öffentliche Rangliste oder Anreize auf ungeprüften Werten. Datenretention A2, Backup/Restore #647, Auskunft gesperrter Konten und Betriebsabnahme beachten. Bereits extern kopierte Daten sind nicht rückholbar. Rechtliche Prüfung und Betreiberfreigabe sind nicht durch Code oder grüne CI ersetzt.

Rückrolle: alle drei Flags aus, keine öffentliche Ausgabe, Einwilligungs-/Widerrufsbarriere und privater Export erhalten. Keine Produktion.
