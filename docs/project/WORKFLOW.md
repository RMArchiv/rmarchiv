# Verbindlicher Arbeitsprozess

## Sitzung beginnen
1. Lies AGENTS.md, STATUS.md, ROADMAP.md, ARCHITECTURE.md, DESIGN.md, QUALITY.md, relevante ADRs und letzten Handoff.
2. Prüfe Branch, HEAD, git status, laufende Änderungen und Remote (fetch nur wenn erlaubt). Keine fremden Änderungen überschreiben. Abweichungen zur Doku notieren. Nur dev bzw. Featurebranch, niemals master.
3. Wähle genau das erste freigegebene TODO oder fortsetzbare IN_PROGRESS-Paket, dessen Abhängigkeiten DONE sind. Falls ein kritischer Sicherheitsfund entdeckt wird, erfasse ihn ohne Details zu echten Geheimnissen, priorisiere P01 und dokumentiere die Abweichung.
4. Paket auf IN_PROGRESS setzen (STATUS/Arbeitsnotiz), Dateien, bestehende Tests, Datenmodell und Rollen prüfen; konkrete Akzeptanzkriterien in einen Testplan überführen. Unbekannte Anforderungen als offene Entscheidung erfassen. Bei irreversiblen Aktionen, externen Kosten, Datenfreigabe, Produktionszugriff oder Lizenz-/Datenschutzentscheidungen Freigabe einholen.

## Umsetzung eines Pakets
- Kleine vertikale, funktionsfähige Änderungen. Bestehende Patterns bevorzugen, gemeinsame Services/Komponenten statt Kopien. Keine neue Abhängigkeit ohne begründete ADR bei wesentlicher Entscheidung.
- Bestehende URLs/API-Verträge beibehalten, Daten migrationssicher ergänzen, alte Felder erst nach separater Freigabe entfernen. Neue Schreiboperationen autorisieren und validieren. Featureflags bei größeren oder unvollständigen Funktionen.
- Tests zuerst oder zusammen mit Änderung; keine Tests auf produktiver oder gemeinsam genutzter Dev-DB mit destruktivem Reset. Testdaten nur synthetisch. Keine echte E-Mail, Discord, externe Analytics, Downloadzähler oder OAuth-Konten aus Tests ansprechen.
- Keine Geheimnisse, Zugangsdaten, Dumps, persönliche Daten, ungewollte Log-/Cache-/IDE-/Build-Dateien in Commits. Prüfe staged diff und git diff --check.
- Dokumentiere Änderungen an Schema, Konfigurationsschlüsseln (nur Namen/Defaults), API und UI; migrations- und rollback-Anleitung ergänzen.

## Dev-Laufzeit (Nutzervorgabe)
- Direkt im bestehenden Dev-Webroot arbeiten, Dev-Paketstände/Assets nach geprüften Änderungen tatsächlich übernehmen. Additive Migrationen bei Bedarf nach Prüfung und Sicherung auf die vorhandene Dev-Datenbank anwenden; keine DB-Resets. Caches gezielt aktualisieren, anschließend echte HTTP-/UI-Prüfung auf https://dev.rmarchiv.de. Änderungen sollen dort sichtbar sein; nicht bloß committen. Bei temporärem Wartungsmodus Website abschließend wieder freigeben.
- Keine unnötigen Vollkopien oder zusätzlichen Datenbanken; bestehendes Test-Workspace wiederverwenden. Destruktive automatisierte Tests weiterhin ausschließlich mit isolierter synthetischer Test-DB/Storage, niemals mit Dev-Bestandsdaten. Begrenzte Sicherung oder Umbenennung von Paketverzeichnissen für konkretes Upgrade-Rollback zulässig. Keine Produktion berühren.

## Abnahme und Abschluss
Ein Paket ist DONE nur, wenn alle paketbezogenen Kriterien und die gemeinsame DoD erfüllt sind, automatisierte Tests tatsächlich erfolgreich gelaufen sind, notwendige Browser-/Rollen-/Migrationsprüfungen dokumentiert sind, Review keine offenen kritischen Fehler enthält und keine Teilimplementierung als fertig ausgegeben wird. Fehlende Zugriffe oder gescheiterte Tests => BLOCKED bzw. IN_PROGRESS, mit Reproduktionsweg und verbleibendem Umfang. SKIPPED nur nach expliziter Entscheidung; kein heimliches Streichen.
- STATUS.md aktualisieren (Paket, Status, Evidenz, nächster Schritt); Handoff nach Vorlage schreiben, auch bei Blockade.
- Commit pro abgeschlossenem Paket (oder klar abgegrenztem Teilcommit bei Unterbrechung): z. B. feat(P03-02): add catalog filters. Nur eigene Änderungen stagen. Im Handoff Commit-Referenz des Implementierungsstands oder Verweis auf den gemeinsamen Paketcommit; keine selbstreferenzielle Hash-Pflicht.
- Push nach jedem geprüften Commit regulär auf origin dev (Nutzerfreigabe 01.12.2026); Remote-CI prüfen und Status dokumentieren. Nicht automatisch master mergen/deployen; bei divergierendem Remote nicht force-pushen.
- Bei Phasenende Gate ausführen, sämtliche Pakete und Regressionen prüfen, Zustand festhalten. Erst dann Folgeschritt.

## Status und Übergabe
STATUS.md ist die einzige operative Statusliste. Phasendateien definieren Anforderungen, nicht dynamischen Fortschritt. Handoffs sind chronologisch, Dateinamen YYYY-MM-DD-Pxx-yy-kurzname.md. Jede Sitzung beginnt und endet mit nachvollziehbarem Zustand. Bei Unterbrechung: letzte funktionierende Revision, uncommittete Dateien, letzte Befehle und Ergebnisse, nächste kleinste Aktion, Blocker und Rückrollpfad. Niemals auf Kontext früherer Chats angewiesen sein.

## GitHub-Issue-Pflege (Nutzerfreigabe 01.12.2026)
- GitHub Issues sind die zusätzliche öffentliche Aufgabenverwaltung; STATUS.md bleibt operative Wahrheit über Paketstatus. Zuordnung stabiler Paket- und Teilaufgaben-IDs in [ISSUES.md](ISSUES.md). Vor Arbeitsbeginn `gh issue list --state all --limit 500` und Status/Handoff abgleichen; keine Duplikate oder automatische Schließung alter fremder Issues. Bei Bedarf paginieren bzw. gezielt nach ID suchen.
- Für jedes neue offene Thema, auch kleine separat abnehmbare Aufgabe oder Regression, vor Umsetzung ein Issue via `gh issue create` mit ID im Titel, Ziel, Parent/Abhängigkeit und Abnahmekriterien erstellen. Bei bestehendem passendem Issue dieses verwenden; Zuordnung aktualisieren. Bei Beginn Label `in progress` verwenden. Teilaufgaben durch `Pxx-nn.xx` stabil identifizieren, Parent über #Nummer referenzieren.
- Nach vollständiger Abnahme und geprüftem Commit/Push sowie erforderlicher grüner CI das konkrete Issue mit Evidenz (Commit, CI, Tests, verbleibende bewusst getrennte Themen) schließen (`gh issue close <Nummer>`). Auch kleinteilige Themen schließen; Parent erst bei vollständiger Paketabnahme und erledigten zugehörigen Teilaufgaben. Nicht belegte Restaufgaben offen halten; Zwischenstand als Kommentar, neue Befunde/Regressionen als verknüpftes Issue oder begründetes Reopening dokumentieren. Keine Schließung allein aufgrund eines Commit-Titels oder einer geplanten Änderung. Default-Branch-Auto-Close nicht voraussetzen (dev ist Arbeitsbranch).
- Das Repository ist öffentlich. Keine Geheimnisse, personenbezogenen Daten, vertraulichen Systemdetails oder ausnutzbaren Details offener Sicherheitsbefunde publizieren; öffentliche Tickets auf sicheren Ziel-/Abnahmeumfang beschränken. Sensible Befunde nur über geeigneten privaten Sicherheitskanal. Bei fehlender gh-Autorisierung bzw. Rate-Limit den ausstehenden Sync im Handoff dokumentieren und bei nächster Gelegenheit nachholen; keine Issues oder Ergebnisse erfinden.

## Planänderungen
IDs niemals wiederverwenden. Neue Aufgaben als Pxx-nn ergänzen, Abhängigkeiten und Status aktualisieren. Umfang, Reihenfolge, Datenmodell, UI-Konvention oder Technologieänderung begründen; bei wesentlichen Änderungen ADR (Proposed/Accepted/Superseded) anlegen. Umfang nicht eigenmächtig kürzen. Entscheidung des Nutzers dokumentieren, keine stillen Annahmen als Vorgaben ausgeben.
