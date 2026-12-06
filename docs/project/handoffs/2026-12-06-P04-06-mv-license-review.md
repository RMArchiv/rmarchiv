# Handoff 2026-12-06 — P04-06 MV-Fixture-Rechteprüfung


## 2026-12-06 — #663 Variante B: Lizenzprüfung der echten MV-Fixture

Marcel hat Variante B am 06.12.2026 freigegeben. [Lizenzreview](MV-FIXTURE-LICENSE-REVIEW.md) mit Quellen und Kandidatenvergleich in #663 und neuem Befund #675 dokumentiert. Offizielle MV-CoreScripts v1.3b (182e31449707ba7e406db0485c44c2a9d11e2dcd) MIT; vollständige Rechtekette eines fertigen Testspiels inklusive Engine-Libraries, Assets, Fonts, Audio und Plugins nicht nachgewiesen. Keine Spiel-/Engine-Dateien importiert, keine Fremdarchive ausgeführt, keine neue Runtime oder Flagänderung. B1 empfohlen: eigene kleine RTP-freie Testmap mit echter MIT-Engine und separat lizenzierten/pin-verifizierten Bibliotheken sowie eigenen Daten/Grafiken nach Betreiberentscheidung. Alternativen B2 Hollow Mind nach vollständigem Rechte-/Quellnachweis, B3 GameDev: The Beginning/HP Bar nach vollständigem Drittkomponentennachweis. #663/#675 BLOCKED auf Auswahl/Rechteklärung; echte Zwei-Konten-MV-Abnahme nicht durchgeführt. Vorherige Remote-CI 47594079240 für c8632f70 completed/success; DEV /login lesend HTTP 200. Dieser reine Dokumentationscommit hat keine Laufzeitänderung; neue Remote-CI separat zu prüfen. #415 IN_PROGRESS, #646/#647/#652/#653/#662/#663/#675/#468 offen; #662 unabhängiger synthetischer Browsernachweis weiterhin offen. MV bleibt deaktiviert. [Handoff](handoffs/2026-12-06-P04-06-mv-license-review.md).

- Branch dev, Ausgang c8632f701d70015bec39218c43573cffe42e7d72; vorheriger Lauf 47594079240 verify/rar-worker grün.
- Änderungen: ausschließlich Lizenzreview, STATUS, Abnahme, Issue-Liste und Handoff. Keine Runtime-/Schema-/Flagänderung, kein Kauf und keine Übertragung fremder Spiele.
- GitHub #663 und #675 enthalten denselben Quellenreview. Kein Issue geschlossen; nicht als tatsächliche Engine-Abnahme zu zählen.
- Nächste Aktion: Marcel entscheidet B1/B2/B3; bei B1 vor Übernahme genaue Library-Versionen, Lizenztexte/Notices und Hash-Inventar, Lizenz der originären Fixture und isolierten Zwei-Konten-Start/Save/Continue/Tracking-Nachweis prüfen. #662 kann unabhängig gemäß bestehender Freigabe bearbeitet werden. Kein DEV-Spielstart und keine Aktivierung vor #468.
- Rollback: reiner Dokumentationscommit, keine Datenbank oder Bestandsdateien betroffen.
