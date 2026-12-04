# Übergabe P04-04 — echte Session-Parallelität (#595)

Ausgang 02e1994b, dev sauber und synchron. #594 CI 47238323977 vollständig success, Issue geschlossen (abgegrenzter manueller Serverteil). #595 bleibt bis CI der neuen Regression offen; CI von 02e1994b bei letzter Prüfung noch nicht in Run-Liste sichtbar.

## Nachweis

PlaySessionConcurrencyTest und synthetischer Worker in regulärer PHPUnit-Suite. Dieselben zweistufigen Test-Isolationsguards wie vorhandener CollectionConcurrencyTest, zusätzlich exakt markierter synthetischer Actor. Separate PHP-Prozesse und DB-Verbindungen, Parent hält User-Zeilensperre bis beide eindeutigen Connection-IDs serverseitig am FOR-UPDATE auf users beobachtet werden. Begrenzte Warte-/Prozesszeiten, finally Cleanup. Deterministische synthetische Serverzeit je Worker, keine Clientzeit im Anwendungsvertrag. Vier tatsächliche Überlappungen: gleicher Startschlüssel 200/200 und genau eine Session-Zeile; gleicher Heartbeat 200/200 mit genau einmal 20 Sekunden; unterschiedliche Startschlüssel 200/200 und genau ein aktiver Slot, alte Zeit bleibt 20 Sekunden; konkurrierendes Heartbeat/End mit gleicher Sequenz 200/409, genau 15 weitere Sekunden, Gesamtsumme 35. Keine Last-/Deadlock-Abnahme aller Kombinationen behauptet. Keine Änderung am Anwendungscode, kein neuer HTTP-Pfad oder Tracking.

Isolierter Lauf PlaySessionConcurrencyTest|PlaySessionsTest|ManualPlaytimeTest|LibraryHttpTest|HttpMutationTest|RemainingAccessPolicyTest|CollectionVisibilityTest: 26 Tests/698 Assertions grün. PHP-Lint beider Testdateien, DEV / HTTP 200, Test-DB/Netz entfernt. Destruktive Test-Fixtures nur in isolierter DB. Keine Live-Spielsession, keine UI-Änderung, kein Produktionszugriff.

## Rest

#595 nach erforderlicher CI schließen; P04-04 weiter IN_PROGRESS. Nächster Fokus privater HTTP-Vertrag mit Featureflag, CSRF, Rate-Limits, ausschließlich vertrauenswürdiger Actor, strikte Eingabegrenzen und no-store. Danach manuelle UI, echte Player-Aktivitätsanbindung, Timeout-/Retention-/Lösch-/Exportvertrag und Browserabnahme. Beide Features bleiben deaktiviert, keine Produktivfreigabe. Rückrolle Testdateien gezielt revertierbar, Session-/Manual-Schema unverändert erhalten.
