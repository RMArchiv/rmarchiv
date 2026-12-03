# Übergabe P02-04 — Community-Übersichten (#541)

Ausgang 0ee663ca. Vorhandene uncommittete Änderungen für #541 nach zuvor ausdrücklich mitgeteilter Konfliktlage und erneutem Fortsetzungsauftrag übernommen; Diff geprüft, bestehende Implementierung und Tests nicht verworfen. Keine parallelen Änderungen im erneut geprüften Arbeitsstand. AGENTS, STATUS, vorherige Übergaben und TESTING berücksichtigt, unabhängige UI-Arbeit nach ADR-0007.

CI 46994339623 für 0ee663ca vollständig success, 243 PHP-Tests/4928 Assertions, isolierter Historienbrowser erfolgreich, Worker und Audits grün. #540 bereits geschlossen, jetzt auch in STATUS dokumentiert.

## Umsetzung und Review

Community-Benutzerliste, Online- und Aktivitätsansichten mit redaktionellen Seitenköpfen, gemeinsamer Quernavigation, responsiven Karten, nativen Details, realer Beitragszahl, Rollenanzeige und bestehender PN-Route für berechtigte Benutzer. Alte funktionslose Adminbuttons entfernt. Online-Ziele ausschließlich über bestehende publicPlace-Allowlist, keine privaten Pfade oder Queryparameter. Zeitformat lokalisiert, fehlende Benutzer/Obyx-Einträge mit Fallback, Leerzustände und 25 Einträge je Seite. Stabile Sortierung und gebündelte Rollen/Beitrags-/Benutzerabfragen. de/en/es. Keine Migration, keine Assetänderung, keine neuen Berechtigungen. Echte Rollen-/Berechtigungsverwaltung bleibt getrennt.

## Nachweise / Rest

PHP-Lint Controller, Test und drei Sprachdateien, 240 kompilierte Views und JS-Syntaxprüfungen erfolgreich, view:clear. Reale DEV-Chromium-Prüfung aller drei Seiten als Gast und mit autorisiertem QA-Konto bei 320/390/768/1024/1440 Classic/Modern (60 Kombinationen), ohne horizontalen Überlauf; aktive Quernavigation, Tastatur-Details, Gast ohne PN-Aktion und sanitierte Online-Links geprüft. Reproduzierbar mit scripts/dev-community-browser.cjs und separater schreibgeschützt gemounteter QA-Credential-Datei. Keine Zugangsdaten, personenbezogene Daten oder Screenshots ausgegeben. Keine Inhaltsmutation. Eigener Browsercontainer entfernt. Bereits existierender Containername war belegt, deshalb separater temporärer Container genutzt, fremder Container nicht verändert.

Vorhandene isolierte Feature- und Browserregressionen zu Leerzustand, Beitragszahl, zulässigen PN-Aktionen, privaten Pfaden und Layout geprüft und übernommen. Neue CI noch nicht ausgeführt; #541 offen bis grün. Keine destruktiven Tests auf DEV. Rückrollpfad gezielter Revert und view:clear. Nächster Schritt: CI auswerten, #541 nach belegtem Erfolg schließen; restliche Rollen-/Berechtigungs-/Benutzerverwaltungsansichten sowie Übersetzung modernisieren. P02-04 bleibt IN_PROGRESS und alle Gate-Abhängigkeiten bleiben unverändert. Keine Produktion.
