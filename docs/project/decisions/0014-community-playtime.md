# ADR-0014 — Freiwillige Community-Spielzeitstatistik

Status: Proposed, 2026-12-04. Bezug P04-05/#606, ADR-0013. Keine Freigabe einer öffentlichen Statistik oder Erhebung.

## Vorschlag und Kandidat

Private Spielzeiten bleiben default privat. Eine gesonderte, ausdrückliche, widerrufbare Einwilligung in die Verwendung bereits vorhandener und zukünftiger bestätigter automatischer Zeiten je Spiel für Durchschnittswerte ist Voraussetzung. Keine manuellen Zeiten, individuellen Werte, Kontonamen oder Aktivitätszeitpunkte veröffentlichen. Versionierte Einwilligung mit Revision und Generation verhindert Wiederholung alter Erteilungen nach Widerruf oder Löschung. Einwilligungsmetadaten werden im eigenen Export aufgeführt; nach Löschung bleibt nur der widerrufene Einwilligungsdatensatz als Einstellung/Replay-Barriere, kein Spielzeitinhalt. Bei Account-Hard-Delete FK-Cascade. Keine Einwilligungen aus Bestand ableiten. Consent und interne Aggregation getrennt, standardmäßig deaktiviert.

Als interner Berechnungskandidat: nur derzeit allgemein sichtbare, nicht NSFW-Spiele und erlaubte vorhandene Dateizeilen; nicht gebannte Konten mit aktueller Einwilligung; positive bestätigte Sekunden terminaler automatischer Sessions. Pro Konto summieren und Konten gleich gewichten. Mindeststichprobe 20 unterschiedliche Konten, anschließend Durchschnitt auf 15 Minuten runden. Keine exakte Stichprobenzahl, kein Rohwert, keine öffentliche Route oder Anzeige. Die Werte sind Vorschläge, keine belegte Anonymisierung.

## Freigabebedingungen

Betreiberentscheidung zur rechtlichen Grundlage/Einwilligungstext, Zweck, Zeitfenster, Stichprobe, Rundung und Widerrufsfolgen. Mindeststichprobe und Rundung allein verhindern Differencing bei Änderungen der Teilnehmer oder Zeitwerte nicht. Vor Veröffentlichung begrenzte feste Veröffentlichungsintervalle, Disclosure-Kontrolle für wechselnde Kohorten, Ausreißer-/Mehrkonten-/manipulierte Player-Signale, Mindeststichprobe und Abfragegrenzen bewerten; keine beliebigen Nutzer-/Zeit-/Versionsfilter. Löschen und Widerruf müssen in zukünftigen Ausgaben wirksam werden, bereits extern kopierte Informationen sind nicht rückholbar. Session-Signale sind keine attestierte Aktivität; keine Ranglisten/Anreize auf ungeprüften Werten. Datenretention, Backup, gesperrte Konten, vollständiger Export, repräsentative Last-/Parallelitäts- und Browserabnahme bleiben offene Gates. Keine Aktivierung ohne Betreiberfreigabe und Nachweis. Rückrolle Flags aus, keine öffentliche Ausgabe, Einwilligungs-/Widerrufsbarriere und Export erhalten.
