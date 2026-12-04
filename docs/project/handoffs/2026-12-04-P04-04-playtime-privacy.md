# Übergabe P04-04 — privater Export und Session-Ablauf (#598)

Ausgang 51df1858, dev sauber und synchron. #596 CI 47241341046 läuft, #597 CI noch nicht sichtbar, Browserabnahme durch abgelehnte DEV-Flagaktivierung offen. #598 und #599 vor Umsetzung angelegt. Kein Paket-/Release-Gate DONE.

## Umsetzung

GET /playtime/data/export: authentifizierter eigener JSON-Dateidownload, Rate-Limit 6/min, keine Query-Parameter, private no-store/noindex/no-referrer. Auch wenn Library-/Playtime-Flags aus sind, für nicht gebannte Konten verfügbar. Frischer Actor, ausschließlich eigene Zeilen, keine Katalog-Joins (auch bei versteckten Spielen), keine fremde Owner-ID oder operativen Session-UUIDs. Manuelle Sekunden/Revision/Zeitpunkte und automatische Game-/File-ID, Sekunden, Zustand und Serverzeitpunkte. Bounded keyset reads je 200 Zeilen, kein unbeschränkter In-Memory-Export. Export ist kein transaktionaler point-in-time-Snapshot, bei gleichzeitigen Updates können Daten zeitlich abweichen; keine öffentliche Ausgabe. Gebannte Konten weiterhin durch bestehenden Web-Ban ausgeschlossen, alternativer Auskunftsweg noch zu definieren.

PlaySessionExpiry: offene Sessions mit aktivem Heartbeat-Abstand >45s oder Maximalalter >=12h auslaufen lassen, paused nur durch Maximalalter. Maximal 500 Zeilen pro Standardlauf, 1..5000 zulässig, Bedingung im atomaren Update erneut prüfen, keine bestätigten Sekunden/Sequenzen/Serverzeitpunkte verändern und keine Zeilen löschen. Kommando playtime:expire mit Mengenmeldung ohne Nutzerdaten. Scheduler jede Minute ohne Überlappung (5min) ausschließlich bei RMARCHIV_PLAYTIME_MAINTENANCE_ENABLED=true; default false unabhängig von Tracking. Bounded update, keine Aussage über große Tabellen-Scan-/Lastkosten, Index-/Lastabnahme folgt. Kein echter paralleler Expiry/Event-Prozessnachweis, bestehende Session-Mutationsparallelität weiterhin grün. Keine Migration und keine automatische Löschung.

## Nachweise / DEV

Isolierte Regression PlaytimePrivacyTest|PlaytimeUiTest|PlaytimeHttpTest|PlaySessionConcurrencyTest|PlaySessionsTest|ManualPlaytimeTest|LibraryHttpTest|HttpMutationTest|RemainingAccessPolicyTest|CollectionVisibilityTest|RouteInventoryTest final 32 Tests/864 Assertions erfolgreich. Export Gast, eigener/fremder Admin, leeres Array, deaktivierte Flags, verstecktes Spiel, keine UUID/Titel, Privacy-Header, Query-Abweisung. Ablaufgrenze exakt 45/46s, pausierte und frische Sessions, Flag deaktiviert trotz abgelaufener Lease, begrenzte Batchgröße, Wiederholung, Maximalalter, unveränderte bestätigte Summen. Test-DB/Netz entfernt. PHP-Lint, DEV route/config:clear, CLI bestätigt Maintenance deaktiviert, Gast-Export 401, / 200. Keine autorisierte DEV-Export-Browserprüfung und kein echter Ablauf- oder Löschvorgang auf DEV. Keine .env-Änderung oder Umgehung des vorherigen Toolblockers. Keine Produktion.

## Rest / Rückrolle

#598 CI und autorisierte Export-Abnahme offen. #599 vollständige eigene Löschung mit Schutz vor Replay alter Start-/Korrekturanfragen sowie explizite Aufbewahrung von Rohdaten und bestätigten Aggregaten. Keine willkürliche automatische Datenlöschung oder behauptete vollständige Datenschutzabnahme. Nächster Fokus Löschvertrag, danach Übersicht und Player-Integration. Rückrolle Maintenance-Flag aus lassen, Export-/Expiry-Code gezielt revertieren, bestehende private Daten erhalten. P04-04 IN_PROGRESS.
