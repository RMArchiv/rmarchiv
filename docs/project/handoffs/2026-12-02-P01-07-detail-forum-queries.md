# Übergabe P01-07 — Detail-/Forum-Queries und EXPLAIN

Datum 2026-12-02. Ausgangsrevision 2a0fed05, dev sauber und origin/dev identisch. CI 46837995075 vollständig success (208 Tests/3710 Assertions, isolierter HTTPS-/Medien-Browser und Worker). #506 in progress. P01-04/05/06 weiterhin BLOCKED.

## Umsetzung

- GameController show lädt die sichtbare Spielentität mit Maker, Entwicklerlabels, Dateityp/Sprache, Lizenz, Tags, Nutzer, Awards und Credits gesammelt. Sichtbare Kommentare werden einmal geladen und für Bewertung und Darstellung wiederverwendet; Game::votesFromVisibleComments erhält neueste nicht moderierte/nicht gelöschte Stimme je Benutzer, bei gleichem Zeitstempel höchste ID, Kommentare ohne Stimme überschreiben keine frühere Stimme. Gemeinsame Summenberechnung mit bisherigem Votes-Accessor. Release-Fallback aus vorhandenen nicht gelöschten Dateimetadaten auch bei fehlendem Release-Datum; Popularität und bestehende Sperrhinweisprüfung vor Blade vorbereitet. Download-/Player- und Berechtigungsverträge unverändert.
- Forum-Übersicht nutzt withCount(posts) statt acht einzelne Blade-Zähler und ungenutzte Thread-Modelle. Kategorieliste withCount(posts) und withExists(votes), lädt nur notwendige Userfelder, keine vollständigen Post-/Poll-Sammlungen. BoardUnread::ids ermittelt Lesestatus einmal pro sichtbarer Threadmenge und angemeldetem Konto; gemeinsame Nutzung auf Startseite, Gäste ohne Trackerabfrage. Keine Änderung der Schreib-/Lesemarkerregeln. Umfrage-Antworten zählen per DB; nur eigene Stimme wird geladen, nicht die Stimmen sämtlicher Nutzer.
- Öffentliche Beitragsstatistik an den bereits vorhandenen öffentlichen Katalogvertrag gebunden: keine NSFW-/gesperrten/gelöschten Spiele oder gesperrten/gelöschten Dateien im öffentlichen Zähler, unabhängig vom persönlichen Opt-in. Bestehende #454-Sichtbarkeitsanforderung, keine neue Sichtbarkeitssemantik der Foreninhalte.
- Zwei weitere Featuretests in CatalogQueryBudgetTest: Stimmen/Tie-Breaker/Moderation/SoftDelete/fehlendes Release-Datum/NSFW, eine Kommentarabfrage und Detailbudget <=26; zwölf Threads, Post-/Poll-Zähler, zwei Konten mit unterschiedlichem Lesestatus, Gäste ohne Trackerabfrage, öffentliche Beitragszahlen. Keine echte Anmeldung oder destruktiver Test auf DEV.
- Messskripte erweitert um feste /board/cat/1-Gastroute und optionales Plain EXPLAIN (max. acht SELECT-Formen pro Aufruf, nur Hash und Plan, keine SQL-Texte/Bindings). Sechs Routen mit vorhandenen Indizes analysiert. Keine Schema-/Index-/Assetänderung.

## Nachweise / Betrieb

- 8 PHP-Dateien Lint grün, Node-Syntaxprüfung grün, git diff --check; gezieltes view:clear. 5 DEV-Smokes /, /games/2759, /board, /board/cat/1, /board/thread/115?page=1 jeweils 200. Detail 42→20–21 SQL-Abfragen, Forum 15→6, Kategorie 9 (neue Stichprobe), größte Wiederholung 2; 77/77 HTTP-Messabrufe. Vollständige Matrix und EXPLAIN-Befunde in P01-07-BASELINE.md. Wiederholte Suche-p95 109.4 ms wieder innerhalb Baseline, Detail-p95 185.9 ms weiterhin oberhalb 10%-Ziel. Keine vollständige Performance-Abnahme.
- 6 Desktop- und 6 Mobilnavigationen erfolgreich; erste gedrosselte Detailnavigation mit 30-s-Timeout, erfolgreich wiederholt. LCP der erfolgreichen Proben <2.5s, kein Overflow; Desktop-Detail-CLS 0.396–0.415, #507. Temporäre Container entfernt. Keine Produktion.
- Neue CI ausstehend. #506 bleibt bis CI und begrenztem Abgleich der Querybudgets offen; keine weitere allgemeine N+1-Umgestaltung ohne konkreten Nachweis. #507 Seitengewicht/CLS/INP und nachvollziehbare Cache-/Bildvergleichsmessung offen. Keine vollständige Freigabe P01-07.

## Fortsetzung / Rückrolle

Neue CI prüfen. Bei Erfolg #506-Teilumfang gegen ursprüngliche Kriterien abschließen und #507 beginnen, insbesondere stabile Bildabmessungen und Gewicht in Katalog/Startseite/Detail, Tags-Markup und Browserinteraktion. Full-Scan-Befunde begründet in P01-07-BASELINE.md; nicht ungeprüft indizieren oder Suchsemantik ändern. Bei Rollback gezielter Code-Revert und view:clear, keine DB-Rückmigration. Keine Produktionsfreigabe.

## CI-Abnahme

CI 46840271836 für dfe3837f vollständig success (210 Tests/3740 Assertions, HTTPS-/Medien-Browser und Worker). #506 mit konkreter Evidenz geschlossen, in-progress-Label entfernt. HTTP-Ausreißer/Bildgewicht/CLS/Interaktionen bleiben in #507, Suchstrategie in P03. Kein vollständiger Paketabschluss.
