# Community-Spielzeit: Freigabecheckliste (#646)

Stand 2026-12-05 — B3 als Ziel Accepted, Datenschutzprüfung und Veröffentlichung **nicht freigegeben**. Alle Community-Flags in DEV/Produktion aus. Technische Kandidatenabnahme ist keine rechtliche Freigabe.

## Vor jeder Veröffentlichung zu erfüllen

- [ ] Betreiber und zuständige Datenschutzprüfung bestätigen Rechtsgrundlage, freiwillige und informierte Einwilligung, Zweckbindung, Text/Version, Transparenz, Widerruf und keine Benachteiligung bei Nichtteilnahme; A2-Rohdatenaufbewahrung und Backup-/Restore-Löschbarriere (#647) berücksichtigen.
- [ ] Prüfwert 20 unterschiedliche einwilligende Konten evaluieren und verbindliche Mindeststichprobe festlegen; Mehrfachsessions zählen nicht als weitere Personen. Unter Schwelle keine Ausgabe, kein exakter Count oder Hinweis auf individuelle Teilnahme.
- [ ] Prüfwert 15-Minuten-Rundung bewerten und verbindliche Granularität/Unterdrückung für sehr kleine oder extreme Werte festlegen. Keine Veröffentlichung individueller Sekunden, Zeitpunkte, Konten, Rohsummen oder Stichprobenzahlen.
- [ ] Differencing-Prüfung mit wechselnden Kohorten, Erteilung/Widerruf/Löschung, Zeitänderung, wiederholten Abfragen und mehreren Spielen. Feste Publikationsintervalle und Disclosure-Regeln implementieren und adversarial prüfen; kein live neu berechneter Wert bei jeder Abfrage ohne bewerteten Schutz. Keine frei wählbaren Nutzer-/Datei-/Zeitfilter, Query- und Rate-Limits prüfen.
- [ ] Manipulationsschutz: Mehrkonten/Sybil, ausreißende Gesamtdauern, automatisierte oder veränderte Player-Signale, Session-Replay und gezielte Änderung von Kohorten prüfen; geeignete begrenzte Beitrags-/Outlier-Regeln festlegen. Kein Anspruch auf attestierte menschliche Spielzeit, keine Ranglisten/Anreize.
- [ ] Widerruf/Erasure/Account-Löschung und Sperrung wirken in künftigen Veröffentlichungen; frühere externe Kopien nicht rückholbar. Aktualisierungs-/Löschfristen, Restore-Schutz, alternative Auskunft/Widerruf für gesperrte Konten definieren. Keine unerwünschten Shared-Caches, Logdaten oder Telemetrie.
- [ ] Isolierte positive/negative Tests einschließlich Grenzstichprobe, Rundung, Sichtbarkeit/NSFW/QA, Manipulation, Differencing, Parallelität, Ausfall, Last und Browser-/Accessibility-Abnahme dokumentieren. Unabhängige Datenschutz-/Threat-Review dokumentieren.
- [ ] Separate schriftliche Betreiberfreigabe des konkreten Veröffentlichungskonzepts und der Flags. Deployment- und Rückrollplan (alle drei Flags aus), Monitoring ohne Personendaten; kein implizites Produktionsdeployment.

## Technischer Kandidat

Die Spieledetailseite kann hinter dem neuen Public-Flag einen gerundeten, nicht individuell auflösbaren Wert aus dem bereits vorhandenen internen Berechnungskandidaten rendern. Die gegenwärtige Vorschau hat noch keine geprüfte Differencing-/Manipulationsstrategie und darf nicht live aktiviert werden. Isolierte synthetische Feature- und Browsertests prüfen die vorhandenen Schutzgrenzen; keine echten Teilnehmerdaten. Die Entscheidung B3 akzeptiert die Zielrichtung, nicht die endgültigen Schwellenwerte oder das Datenschutzergebnis.
