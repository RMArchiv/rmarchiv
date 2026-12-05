# Übergabe P04-06 — integrierte persönliche Daten (#625–627)

Ausgang e12a52a6, dev sauber und synchron. #624 CI 47476443905 success bestätigt, CLOSED. #415 bleibt IN_PROGRESS; vorgelagerte P04-01 bis P04-05 sowie #409 weiterhin nicht DONE. #625, #626 und #627 vor Umsetzung angelegt.

## Code

- CI-only PersonalDataGateTest: zwei synthetische Konten (Member/Admin), ein gemeinsam verwendetes Spiel, zusätzlich ein später verborgenes Spiel, eine unveränderte historische öffentliche Liste. Echte HTTP-Web-/Bearer-API-Pfade mit unterschiedlichen Status/Favoriten/Unicode-Notizen, manuellen und serverseitig bestätigten Sessionsekunden, privaten Listen und exakten Exporten. Gast-/CSRF-/Fremd- und Zielnutzergrenzen, öffentliche Web/API-Antworten, Fremd-Session, Entfernen und Löschen getrennt je Bereich, alte Generation abgewiesen, fremde Daten bytegleich, öffentliche Altlistenzeilen und Archivspiel/Datei bleiben erhalten. RefreshDatabase-Transaktionsrollback auch bei Fehler; GitHub-Actions-Guard vor Testaufbau und bestehende isolierte DB-Guards. Kein lokaler/DEV-Schreibtest.
- #626: GET /lists/export authentifiziert, throttled, eigene Listendaten (public/private) inklusive Titel, kanonischem Markdown, Sichtbarkeit, IDs/Zeitstempeln und geordneten Item-Referenzen auch verborgen/historisch. Unicode-Builder, kein HTML-/Katalog-Join, keine Fremdakteur-ID, keine Query. Streaming JSON. Keine öffentliche private API-GET-Freigabe oder Änderung an vorhandenen Listen. Binäranhänge und andere Kontodaten außerhalb dieses Exports.
- #627: GET /library/privacy mit paginierten eigenen Spiel-IDs und nativ bestätigter Einzelentfernung; Export und Remove bleiben auch bei library.enabled=false zugänglich, über separate Policy und frischen Actor, kein Admin-Bypass. Normale Bibliotheks-/Erfassungsrouten unverändert fail-closed. Links über private Datenschutzseite und eigene Sammlungsübersicht; DE/EN/ES, no-store/noindex/no-referrer und Debugbar aus. Routeninventar aktualisiert.

## Nachweise / Abnahme

Vor Push noch keine Remote-CI, bewusst keine lokale Schreibtest-Ausführung. Nach grünem Lauf #625/#626/#627 schließen und #415 kommentieren; genaue CI-Evidenz ergänzen. Gezielte reale DEV-Prüfung nur lesend; keine privaten Exporte auf DEV herunterladen. Keine echte Engine-/Savegame-/Runtime-Abnahme oder DSGVO-Gesamtfreigabe behauptet.

## Entscheidungen und Rückrolle

#599 (ADR-0013) und #606 (ADR-0014) laut Auftraggeber Marcel vorgelegt; bis Entscheidung automatische Löschungen und Community-Statistiken weiter aus. Keine Migration, keine Änderungen an .env/Flags, keine tatsächlichen Datenmutationen auf DEV/Produktion. Bei Rückrolle gezielten Codecommit revertieren; keine private Sichtbarkeitsgrenze aufweichen, keine gespeicherten Daten entfernen. Backup-Retention/Restore-Löschbarriere, echte Player-/Resume-/Tracking-Abnahme und alle vorgelagerten Gates bleiben offen. #415 nicht DONE, #416 bleibt formal abhängig.

CI 47534146614 (c958c62f): verify vor Testausführung bei Discovery mit fehlenden PHP-Namespace-Trennzeichen in PersonalDataGateTest abgebrochen. #628 vor Korrektur angelegt; Imports korrigiert, keine Assertions oder Anwendungspolicies abgeschwächt. Vollständige neue CI erforderlich, #625–628 offen.

CI 47534476866 (1234b9af): 379 Tests / 22.772 Assertions, ein Fehler in PersonalDataGateTest am echten CSRF-Negativtest nach Bearer-API-Aufrufen: 500 statt 419. #629 angelegt. Dingo-Handler ergänzt um expliziten generischen 419-Vertrag für TokenMismatchException, ohne Token/Details und mit privaten Headern; fokussierte Dingo-Regression erweitert. Integrierte CSRF-Assertion unverändert. DEV lesend: 90 Layouts (3 Ansichten × de/en/es × Classic/Modern × 5 Breiten), 36 scoped axe-Audits, 30 Löschdialog-Auf-/Zuklappprüfungen erfolgreich; kein Download, keine Löschung, keine Testdatenmutation. Neue vollständige CI erforderlich, #625–629 offen.

### Bestätigte Abnahme 0f6dfd18

Remote-CI [47535242077](https://github.com/RMArchiv/rmarchiv/actions/runs/47535242077) completed/success, verify und rar-worker, 379 Tests / 22.926 Assertions; isolierte HTTPS-Browserregression und Composer-/NPM-Audit erfolgreich. Auftraggeber bestätigt. #625 bis #629 DONE/CLOSED. DEV lesend 90/90 Layouts, 36/36 scoped axe, 30/30 Löschdialoge. Integrierte Eigentümergrenzen, Sammlungsexport und Bibliotheks-Privacy, Dingo-CSRF 419 belegt. #415 IN_PROGRESS, #416 formal abhängig; #599/#606 Entscheidungen weiter ausstehend und Maintenance/Community aus.
