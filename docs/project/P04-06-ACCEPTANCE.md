# P04-06 — Abnahmematrix persönliche Daten und Bibliothek

Stand: 2026-12-05. **Gate #415 bleibt IN_PROGRESS.** Die vorhandenen grünen Teiltests sind Belege für einzelne Verträge, ersetzen aber nicht die integrierte Gate-Abnahme mit zwei unabhängigen synthetischen Konten und der Regression alter Player-/Savegame-Pfade.

## Vorgängerpakete und Abhängigkeiten

| Paket | Technischer Stand | Noch fehlend für Paket-/Gate-DONE |
|---|---|---|
| P04-01 / #410 | #584–#588 geschlossen; Unique/FK/CHECK, private Status-/Favoriten-/Notizwerte, Unicode, Owner-Policy, Export/Remove, idempotente Updates und integrierte Zwei-Konten-Datenabnahme #625–#629 belegt. | Vorgelagertes P03-06 / #409 und vollständige Paketabnahme offen. |
| P04-02 / #411 | Private Bibliotheksübersicht, Katalogmarker und gebündelte Save-Metadaten umgesetzt; #586–#588 geschlossen. Owner-/Gast-/Fremdkonto- und Querytests vorhanden. | Kein positiver echter Save-/Player-Start auf DEV. Save-Zusammenfassung ist Metadaten-, nicht Spielbarkeitsnachweis. Manuelle Accessibility-/Mehrsprachigkeits-/Lastabnahme offen. |
| P04-03 / #412 | #589–#593 geschlossen. Bestehende öffentliche Listen und Items vor/nach gezielten Migrationen bytegleich, private Sichtbarkeit, explizite Freigabe/Widerruf, Owner-Policy, CSRF, Unicode, Reihenfolge und parallele Schreibpfade geprüft. | Paketabnahme nennt vollständige manuelle Screenreader-/Zoom-/Sprach- und repräsentative Performance-/Lastprüfung als offen. P04-01/02 sind nicht DONE. |
| P04-04 / #413 | #594–596/#598 und #601/#636–643 technisch abgenommen (CI 47555623377). A2 für #599 angenommen, Retention-/Export-/Erasure-Korrektur #645 und Tests im gemeinsamen Paketcommit, CI noch zu bestätigen. | #597 positive DEV-Browserabnahme der manuellen Oberfläche; #647 Backup-/Restore-Löschbarriere, gesperrte Konten; #602 MV-Laufzeit und ADR-0004/#468 Runtime-/Logging-Freigabe. Erfassungsflags bleiben default-off. |
| P04-05 / #414 | #605 lokale Jahreszusammenfassung und #603/#630–635 echte versionsgebundene Wiederaufnahme im getesteten EasyRPG-Umfang abgenommen. B3 (#606) angenommen; separate Default-off-Public-Vorschau implementiert, CI noch zu bestätigen. | #600 positive Browserabnahme bei zulässiger Flag-Aktivierung; #604 periodengenaue Datenabdeckung; #646 Datenschutzprüfung/Publikationsfreigabe. #644 intermittierender Resume-Canvas-Befund bleibt offen. Keine persistente Synchronisierung neuer Resume-Fortschritte, Community-Flags aus. |

## Kriterien aus dem Gate-Issue #415

| Kriterium | Belegter Stand | Gate-Status |
|---|---|---|
| Zwei synthetische Konten und keine Ownership-Leaks | #625–629: integrierte Zwei-Konten-Web-/Bearer-API-Journey, Export und Erasure, CI 47535242077 success; getrennte echte EasyRPG-Resume-/Spielzeitkonten, Versions- und Fremdgrenzen zusätzlich CI 47552953821 success. | PASS im geprüften Umfang |
| Alte Listen und historische Items unverändert | #589/#591 vergleichen Altlisten und Itembestände vor/nach additiven Migrationen; bestehende öffentliche/private Verträge und historische Duplikate bleiben erhalten. | PASS für die belegten Migrationen |
| Status und persönliche Notiz | #584/#585/#586: Statuswechsel, Favorit, Unicode-Notiz, Idempotenz, Export/Entfernung und Eigentümergrenze isoliert geprüft; DEV QA-Datensatz war ausdrücklich synthetisch. | PASS auf Komponentenebene |
| Sessions und Spielzeit | #594–596/#598: Zeitmodell, CSRF, Sequenz/Generation, Export, Erasure und parallele Mutation; #601/#636–643: echte EasyRPG-Engine und terminale DB-Nachweise, CI 47555623377 success. ADR-0013 A2 Accepted, #645 Retention-/Export-/Account-Cascade-Tests im gemeinsamen Paketcommit. | PASS für automatische EasyRPG-Erfassung; PARTIAL insgesamt wegen #597/#647/#602 und Betriebsfreigaben |
| Private Listen | #589–#593: privat/public, Profil/API/Anhangsgrenzen, explizite Freigabe, Widerruf, CSRF/IDOR und historische Listen geprüft. | PASS auf Komponentenebene |
| Weiterspielen | #603/#630–635: exakte Version/Datei/Slot, zwei eigene Save-Maps, SHA-256, MEMFS, Engine-Map-Load und gerenderte Szene; CI 47543424893 und 47552953821 Versuch 2 success. | PASS im geprüften Umfang; #644 intermittierender Canvas-Befund weiter offen, keine dauerhafte Resume-Speicherung |
| Datenauskunft und Löschung | #625–629: integrierte getrennte Exporte und gezielte Erasure für Bibliothek, Sammlungen und Spielzeit, CI 47535242077 success. A2: alle Sessionzustände/Exportseiten, physischer Katalogerhalt, explizite Erasure und Account-FK-Cascade als neue isolierte Regression #645. | PARTIAL — aktive Datenbank nach grünem #645-Nachweis; Backup-/Restore-Löschbarriere und Auskunft gesperrter Konten (#647) offen |
| Regression alter Savegames/Player | Bestehende Savegame-Manager-, ZIP-/Index- und MV-Sandbox-Regressionen plus positive echte EasyRPG-Resume-Abnahme bestanden; CI 47552953821 Versuch 2 success. | PARTIAL — vollständige Legacy-/MV-Laufzeit- und Betriebsabnahme offen |
| Keine unvollständigen Spielzeitmethoden öffentlich erreichbar | #624 (e12a52a6, CI 47476443905 success) Gastgrenze und alle vier manuellen UI-Routen bei jedem deaktivierten Parent-Flag; CI 47552953821 Versuch 2: zwei echte EasyRPG-Läufe mit Engine-Flag aus, keine UI/Requests/Zeit, DB null Sessions. | PASS im geprüften Umfang |

## Neue Gate-Teilaufgabe #624

Die bestehende Implementierung ist fail-closed, wenn entweder `library.enabled` oder `playtime.enabled` deaktiviert ist. Die fehlende Evidenz war eine vollständige Regression über alle vier manuellen UI-Routen und beide unabhängigen Flag-Ausfallrichtungen. Der neue Test `PlaytimeUiTest::test_incomplete_manual_playtime_routes_fail_closed_for_each_disabled_parent_flag` prüft:

- Gastzugriff auf alle vier Routen wird vor dem Controller durch Auth auf Login umgeleitet.
- Mit `library.enabled=false` bei aktivem Playtime-Flag liefern alle vier Routen HTTP 501.
- Mit `playtime.enabled=false` bei aktivem Library-Flag liefern alle vier Routen HTTP 501.
- Gesperrte POSTs erzeugen weder manuelle Spielzeit noch Sessiondaten.
- Privacy-/Export-/Erasure-Routen bleiben separat und unabhängig von Erfassungsflags; deren vorhandene Tests werden nicht verändert.

Lokaler Lauf ausschließlich im bestehenden isolierten Testcontainer: `PlaytimeUiTest` — 2 Tests / 57 Assertions PASS. Kein DEV- oder Produktions-Schreibtest. Remote-CI 47476443905 für e12a52a6 vollständig success, vom Auftraggeber bestätigt; #624 geschlossen.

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


## 2026-12-05 — Integrierte Datenabnahme #625 / #626 / #627

- #625: `PersonalDataGateTest` als HTTP-Journey mit zwei synthetischen Konten (Member/Admin), tatsächlichen Web-/Bearer-API-Mutationen, CSRF, eigener und fremder Liste, gemeinsamem Spiel mit unterschiedlichen Zuständen und Notizen, getrennten Spielzeiten/Session-IDs, öffentlichen Web-/API-Projektionen, Fremd-ID-Ablehnung, drei exakten JSON-Exporten, expliziter Einzelentfernung/Löschung, Generation-Replay-Schutz und unverändertem zweitem Konto/Altlisten-/Archivbestand. `RefreshDatabase` transaktionales Cleanup, bestehende Test-DB-Guards und zusätzliche GitHub-Actions-Bedingung vor Testaufbau. Kein lokaler oder DEV-Schreibtest.
- #626: fehlende Auskunft über eigene Sammlungen ergänzt. GET /lists/export, auth/Throttle, keine Zielnutzer-ID/Query, no-store/noindex/no-referrer, Debugbar aus. Eigenes JSON aus kanonischem Markdown, Sichtbarkeit, IDs/Zeitstempeln und geordneten Items (auch verborgene/historische), ohne fremde Konten- oder Katalogprojektion. Unicode über vorhandenen CollectionBuilder; öffentliche API-GETs bleiben public-only. Kein Binäranhang- oder vollständiger Kontoexport, keine Änderungen an alten öffentlichen Listen.
- #627: Bibliotheks-Export und bestätigte Einzelentfernung sind unabhängig vom Erfassungsflag zugänglich (frischer Actor, eigene Zeilen, keine Admin-Ausnahme). GET /library/privacy bietet paginierte eigene Spiel-IDs ohne Katalogdaten, Export und native bestätigte POST-Entfernung auch bei deaktivierter Bibliothek. Zugriff von bestehender Spielzeit-Datenschutzseite, DE/EN/ES, private Header. Normale Bibliotheks-/Playtime-Erfassungsrouten bleiben flag-gated. Keine Massenlöschung oder Löschung von Spielen, Saves, Sammlungen oder Zeiten durch Bibliotheksentfernung.
- Betreiberentscheidungen #599 und #606 wurden laut Auftraggeber Marcel vorgelegt, stehen noch aus; automatische Löschung, Consent-/Community-Aggregation bleiben aus. Keine Flag-/DB-/Schemaänderung auf DEV, keine Produktion.
- Remote-CI noch ausstehend vor Push. Gate #415 bleibt IN_PROGRESS: echte Player-/Resume-/Savegame-Laufzeit, Retention-/Backup-/Restore-/Community-Entscheidungen und vorgelagerte Paketgates sind separat offen. Kein Anspruch auf vollständige DSGVO-Auskunft oder Löschung außerhalb der drei geprüften Datenbereiche.

### Bestätigte Abnahme 0f6dfd18

Remote-CI [47535242077](https://github.com/RMArchiv/rmarchiv/actions/runs/47535242077) completed/success, verify und rar-worker, 379 Tests / 22.926 Assertions; isolierte HTTPS-Browserregression und Composer-/NPM-Audit erfolgreich. Auftraggeber bestätigt. #625 bis #629 DONE/CLOSED. DEV lesend 90/90 Layouts, 36/36 scoped axe, 30/30 Löschdialoge. Integrierte Eigentümergrenzen, Sammlungsexport und Bibliotheks-Privacy, Dingo-CSRF 419 belegt. #415 IN_PROGRESS, #416 formal abhängig; #599/#606 Entscheidungen weiter ausstehend und Maintenance/Community aus.

## 2026-12-05 — P04-05 Resume-Laufzeitabnahme (#603, #630, #631)

#630 und #631 vor Änderung angelegt: bisherige Slot-Weitergabe lädt lokale Browserdaten statt des eigenen Server-Saves; Headerprüfung allein erkennt fehlende Save-Maps nicht. Expliziter Resume bindet Save-ID, Owner, File-ID und Slot auch am Player-Endpunkt, prüft begrenzte LCF-Struktur sowie gespeicherte Map im exakt gebundenen ZIP-Index und tatsächlichen Archivmember. Private Header, kein Matomo/Canonical, kein fremder Save oder Versionsfallback. Der vorhandene EasyRPG-Loader erhält nur die revalidierten Bytes im flüchtigen MEMFS; keine Übernahme aus oder Überschreiben des bisherigen IndexedDB-Save-Speichers, keine automatische Speicherung neuer Fortschritte in dieser Sitzung. Klarer Hinweis DE/EN/ES vor und nach Start. Legacy-Start bleibt unverändert. Keine allgemeine semantische Kompatibilitätsgarantie für beliebige LCF-Dateien.

CI-only Browserprobe mit original erzeugtem LCF-Spiel, zwei Versionen, Member/Admin, unterschiedlichen eigenen Save-Maps und inkompatiblem Map-Verweis. Echte WASM-Ausführung, Save-Hash und MEMFS, gebundener Map-Request und gerenderte fortschreitende Frames; Gast-, Fremd-, Direkt-, Slot-, Versions- und Inkompatibilitätsgrenzen sowie exakte unveränderte Save-Zeilen und Fixture-Cleanup. Nur isolierte CI, kein DEV-Schreibtest, keine echten Personendaten. Remote-Ergebnis vor Push ausstehend, #603/#630/#631 offen. Kein Flag-/Schema-/Produktionswechsel; #599/#606 ausstehend, beide bleiben aus. #415 bleibt IN_PROGRESS, weitere Player-/Tracking-/Backup-/Retention- und vorgelagerte Gate-Nachweise fehlen.

### Bestätigte Resume-Abnahme b8672655

[CI 47543424893](https://github.com/RMArchiv/rmarchiv/actions/runs/47543424893) completed/success, verify und rar-worker, 380 Tests / 22.982 Assertions; Composer-/NPM-Audit grün. Auftraggeber bestätigt: #603 und #630–635 DONE/CLOSED. Isolierte echte HTTPS/EasyRPG-WASM-Abnahme: zwei unabhängige Konten Member/Admin, eigener Slot 3 und exakt Version 1, unterschiedliche Karten 2/3, exakte SHA-256, MEMFS, fortschreitende Draw-Calls, kontospezifische gerenderte Farbe; Gast-, Fremd-, Direkt-, Versions-, Slot- und inkompatible Map-Starts abgelehnt. Cleanup und unveränderte Save-Zeilen PASS. Keine persistente Synchronisierung neuer Resume-Spielstände, keine allgemeine Legacy-/MV-Freigabe. #415 Resume-Kriterium im getesteten Umfang PASS, Gate insgesamt IN_PROGRESS. #599/#606 Entscheidungen weiter ausstehend und Maintenance/Community aus.

## 2026-12-05 — P04-04 echte EasyRPG-Spielzeit (#601/#636–638)

#636–638 vor Änderung angelegt. Asyncify-WASM schreibt den alten Emscripten-Mainloop-Zähler nicht fort; Adapter verwendet jetzt tatsächliche GL-Draw-Calls auf dem initialisierten aktiven Player-Canvas. Bewusste Aktivierung pro Launch, vertrauenswürdige Eingabe und Sichtbarkeit, 15s Heartbeat/30s Inaktivität bleiben erforderlich. Kein Client-Zeitwert, keine Änderung des WASM-Binaries. #637: bestehende EasyRPG-Start/Event-Routen verlangen zusätzlich zur Auth-/CSRF-/Parent-Flag-/Play-Policy-Grenze eine verschlüsselte authentifizierte Launch-Capability im Header (Konto, Websession, Game/File, Laufzeit 12h); EasyRPG-Flag sperrt auch alte Clients serverseitig. Generation, UUID, monotone Sequenz und Einzelslot bleiben im bestehenden Service, MV-Brücke unverändert. #638: POST sessions/close mit demselben Launch-Vertrag, idempotent terminal und ohne unbestätigten Zeitzuschlag; pagehide und tatsächlicher Runtimefehler senden best-effort keepalive auch bei normaler In-flight-Mutation. Keine garantierte Übertragung bei Prozess-/Netzverlust; ohne bestätigten Request kein zusätzlicher Zeitkredit, bestehende Lease/Supersession. Kein Beweis menschlicher Aktivität gegenüber vollständig manipuliertem eigenen Browser; serverseitiger Zeit-, Versions-, Generation- und Eigentümervertrag begrenzt Manipulation. Keine Migration und keine Flagaktivierung auf DEV/Produktion.

CI-only: vorhandene originale LCF-Fixture wiederverwendet, zweite eigene Version für Admin ergänzt; bisheriger Resume-Test bleibt erhalten. Separater echter Chromium-Lauf bei Parent-Flags an/EasyRPG aus und danach an, jeweils ausschließlich Loopback-HTTPS. Tatsächliche Engine-Karte und Produktions-Draw-Zähler, Eingabe ohne Opt-in/Opt-in ohne Eingabe, Start und 15s Heartbeat, echter Tabwechsel Pause/Resume, explizites Ende, tatsächlicher WebGL-Kontextverlust und echtes Tab-Schließen. Fremd-/Versions-/Capability-/CSRF-/Generation-/Sequenz-/Dauer-Manipulationen, exakt 3 terminale kontogetrennte DB-Zeilen, unveränderte Saves, isolierter Cleanup. Bestehende HTTP-/Privacy-/Gate-Regressionen auf den echten Launch-Vertrag angepasst, nicht abgeschwächt. Remote-CI noch ausstehend; #601/#636–638 IN_PROGRESS. #415 bleibt IN_PROGRESS, #416 formal abhängig. #599/#606 ausstehend, beide bleiben aus.

### Abnahme P04-04.07 — echte automatische EasyRPG-Spielzeit

[CI 47552953821](https://github.com/RMArchiv/rmarchiv/actions/runs/47552953821), Commit `1fde4b53`, Versuch 2 completed/success: verify und rar-worker, 382 PHPUnit-Tests / 23.041 Assertions, 14 Node-Tests, Blade-Lint/Build und Composer-/NPM-Audits grün. Zwei echte isolierte EasyRPG-Läufe mit Flag aus: keine UI, Requests, Zeit oder DB-Sessions. Flag an: zwei Konten, zwei exakte Versionen, drei reale Sessions; Start erst nach explizitem Opt-in und echter Eingabe, 15s Heartbeat, echter Tabwechsel Pause/Resume, reguläres Ende, tatsächlicher WebGL-Kontextverlust ohne Zusatzgutschrift, nativer Tab-Close mit Loopback-Backend HTTP 200 und terminalem DB-Receipt, getrennte Dateisummen. Fremdkonto/Version/Capability/CSRF/Generation/Sequenz/Dauer/Replay abgewehrt, exakte DB-Prüfung, Save-Bytes unverändert und Fixture-Cleanup PASS. #601/#636–639/#641–643 technisch DONE, zugehörige Issues nach grüner CI schließen. Zusatzregression prüft idempotente Trennung des nativen Unload-Transports vom beobachtbaren Runtime-Abbruch. Kein genereller Nachweis menschlicher Aktivität gegenüber vollständig manipuliertem Client und keine garantierte Beacon-Zustellung bei Prozess-/Netzverlust; Lease/Supersession und keine unbestätigte Zusatzgutschrift bleiben. Keine DEV-/Produktions-Flagaktivierung oder Bestandsdatenmutation. #644: erster Versuch desselben CI-Laufs scheiterte am nicht sichtbaren Resume-Canvas nach korrektem Map-Load, unveränderter zweiter Versuch grün; offen zur Ursachenklärung, keine abgeschwächte Screenshot-Assertion. #415 und #413 bleiben IN_PROGRESS, #416 formal abhängig. Nächster unabhängiger Schritt nach ADR-0007: #644 bei reproduzierbarem Befund beheben, sonst #604 periodengenaue Datenabdeckung; #602 nur mit separater MV-Sandbox-/Betreiberfreigabe. #599/#606 Entscheidungen weiter offen, beide Flags aus.

## 2026-12-05 — Nutzerentscheidungen A2/B3 (#599/#606, #645–647)

Ausgang `9e50daf5`, CI 47555623377 completed/success (382 Tests / 23.041 Assertions, 15 Node-Tests, echte Browser-/DB-Abnahme und Audits). ADR-0013 Accepted A2: automatische Session-Rohdaten unbegrenzt bis eigene Erasure oder physische Kontolöschung, kein Alters-Purge oder Compaction. Lease-Expiry nur Zustand. #645 beseitigt Katalog-Hard-Delete-Cascade mit gezielter Migration; historische IDs und User-Cascade/Checks/Indizes bleiben, keine Wiederverwendung von Katalog-IDs. Isolierte Tests mit 205 eigenen alten Sessions über zwei Exportseiten und fünf fremden, allen Zuständen, deaktivierten Erfassungsflags, Ablauf ohne Löschung, physischer Kataloglöschung, Erasure und Account-Cascade. Export enthält sämtliche eigenen Session-Zeilen, bewusst keine operativen Replay-IDs; bestehende Replay-/Parallelitätsregressionen unverändert. Backup-/Restore-/Ban-Auskunft #647 gesondert offen.

ADR-0014 Accepted B3 als Ziel, nicht als öffentliche Freigabe. #606 gerundete Community-Durchschnittskarte im bestehenden Game-Detail DE/EN/ES, getrenntes Default-off-Flag RMARCHIV_PLAYTIME_COMMUNITY_PUBLIC_ENABLED zusätzlich zu Consent-/Aggregation-/Parent-Flags, keine öffentliche API, keine exakten Stichproben oder Einzelwerte. #646 mit [Freigabecheckliste](COMMUNITY-PLAYTIME-RELEASE.md), Mindeststichprobe 20 und Rundung 15 Minuten nur Prüfwerte; Differencing, feste Publikationsfenster, Manipulation/Mehrkonten, Datenschutz/Einwilligung und ausdrückliche Betriebsfreigabe offen. CI-only Browser mit 20/19 synthetischen Konten, Flag-off/on, drei Locales und fünf Viewports in beiden Themes. Keine Live-Flagaktivierung, keine echten Personendaten. #599/#645 und technische #606-Abnahme bis grüner Remote-CI offen. #413/#414/#415 weiter IN_PROGRESS, #416 formal abhängig. Nächster Schritt nach Abnahme #604; #644 beobachten, #646/#647 als separate offene Freigabe-/Betriebsaufgaben.
