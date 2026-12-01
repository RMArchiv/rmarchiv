# Übergabe P01-03 — Archiv- und Katalogaktionen

Datum: 2026-12-01. Ausgangspunkt 5717c1d6805def1bc5068a116acf674388cfdfe2. Vorgänger-CI [#46597813314](https://github.com/RMArchiv/rmarchiv/actions/runs/46597813314) success; #444 mit Evidenz geschlossen, in-progress-Label entfernt. #445 in progress. Nur dev.

## Änderungen

- Fünf bisherige GET-Schreibaktionen auf POST migriert (GameFileController destroy/restore, UserCreditsController destroy, LogoController delete, TaggingController delete_gametag); bestehende URLs, Namen, Controller- und Berechtigungsregeln unverändert. GET/HEAD 405 ohne Mutation, POST ohne/falsches CSRF 419. Parent-/Relation-Checks bleiben erhalten.
- Native CSRF-Formulare für Freigabe, Tags, Credits und Logos. Gemeinsame Blade-Komponente common.confirm-delete für die bereits vorhandenen Löschbedienelemente: natives details/summary öffnet explizite Bestätigung, keine JS-Abhängigkeit, Übersetzungen de/en/es. Keine zusätzliche UI zum endgültigen Löschen einer Archivdatei geschaffen; vorhandener Controller-Endpunkt nur methodisch umgestellt. Freigabe leitet fest zur gamefiles.index-Route statt auf eine möglicherweise durch Bildabruf veränderte Session-URL.
- Bestehende AccessPolicyTest, ForumAccessPolicyTest und RemainingAccessPolicyTest auf POST angepasst. HttpMutationTest erweitert um echte CSRF-Prüfung aller fünf Pfade, Rechte/Parent-Beziehungen, 405/419, gerenderte Formulare, positiven und negativen DB-/Storage-Zustand und Redirect. Nur synthetische Dateien auf Fake-Disk verwendet.
- Browser-Script für Datei-Freigabe auf POST/CSRF angepasst; noch nicht erneut als Browser-E2E ausgeführt. Keine Browserabnahme behauptet; #448 bleibt offen.
- Neue Teilaufgabe P01-04.05 [#462](https://github.com/RMArchiv/rmarchiv/issues/462) für Originalerhalt, Löschworkflow, Fehlerkompensation und Wiederherstellung. Bestehende Datei-Löschsemantik nicht still verändert. Keine echte Archivdatei gelöscht. ISSUES.md ergänzt.

## Evidenz

- Vollständige isolierte PHPUnit-Suite: 95/95 Tests, 1002 Assertions, 42.112 s; PHP 8.4.27, PHPUnit 11.5.58. Bestehendes p01-01-test-workspace, MariaDB in internem Netz rmarchiv-p0103-test, Healthcheck erfolgreich. Keine Dev-Datenbank benutzt. Keine Migration, keine neuen Abhängigkeiten oder Asset-Builds erforderlich.
- Dev: route:clear, view:cache/view:clear erfolgreich. route:list zeigt POST-Datei- und Logoaktionen. GET /games/2759 und /tags 200; alte GET-Freigabe, Tag- und Logo-Löschpfade 405; POST-Freigabe ohne CSRF 419. Authentifizierte Dev-Browserabnahme nicht durchgeführt. git diff --check bestanden.
- Temporäre Test-DB und Netz nach Testabschluss entfernen. Git-Commit auf dev und regulärer Push; neue CI prüfen, #445 erst mit erfolgreicher CI und dokumentierter Evidenz schließen.

## Nächster Schritt

P01-03 / #393 bleibt IN_PROGRESS. Nach #445: #446 Forum-/Spielstandaktionen, #447 Test/Spielzeit, #448 Gesamt-Routen- und Browserabnahme. Archiv-Löschworkflow #462 bleibt P01-04. Keine Produktionsumgebung berührt.

Rollback: gezielter Revert auf dev, route:clear/view:clear. GET-Schreibaktionen nicht ungeschützt reaktivieren. Keine Migration.
