# Übergabe P02-04 — CI-Abnahme und Ressourcen-Dateizweig (#520)

2026-12-02. Ausgang HEAD 3b58df32, dev synchron und sauber. AGENTS, ROADMAP, WORKFLOW, ARCHITECTURE, QUALITY, DESIGN, TESTING, ADR-0007 und letzten Handoff gelesen. P02-04 IN_PROGRESS, Gates unverändert.

## Abnahme früherer Teilaufgaben
CI 46924329328 auf 39ad6e51 vollständig success: 229 Tests/4437 Assertions, kompilierte Blade-Views, Worker, Composer/NPM-Audits und isolierter HTTPS-Browser. Log bestätigt PN-Reflow und Upload, News-Upload, FAQ-Editor/Save/Keyboard/No-JS, URL-Wizard, Game-/Event-/Comment-/List-Editor und Session-Regressionsprüfungen. Nach Vergleich mit den Teilaufgaben und vorhandener DEV-Browser-Evidenz #518/#519/#521 via gh mit Nachweis geschlossen. #520 bleibt offen (Dateizweig), #522/#523 bleiben offen (CI der jeweiligen Commits noch nicht sichtbar). Phasenweite Accessibility und Performance sowie echte DEV-Session-Abnahme bleiben getrennt offen.

## Umsetzung #520
FineUploader-Dateizweig mit Theme-Tokens für Dropzone, Auswahlbutton und Fokus, lokalisierte statische Bedienelemente und Dialoge de/en/es, zugänglicher initialer nativer Dateieingabename und dekoratives Thumbnail. Vorhandene Staging-, Rechte-, Format-, Größen- und Publish-Regeln unverändert. Legacy-Fehlertexte der Bibliothek/des Servers können weiterhin Englisch enthalten. Neuer isolierter HTTPS-CI-Browserfall navigiert alle Schritte mit image, lädt synthetisches PNG über echtes File-Input/multipart hoch, prüft UUID/Extension und Eindeutigkeit der Hidden-Inputs, responsive Layout vor/nach Upload und tatsächliche Veröffentlichung in Ressourcenliste. Kein echtes Konto und kein Upload auf DEV. Keine Migration oder Dependency.

## Nachweise / Grenzen
DEV Vite-Build erfolgreich mit bekannten Warnungen, view:cache und PHP-Lint 224 kompilierter Views (auch nach abschließender Anpassung der statischen Beschriftung), view:clear, JS-Syntax des Browser-Skripts, /resources HTTP 200. Wiederverwendetes isoliertes Testworkspace und temporäre MariaDB im internen Netz, EditorialAccessPolicyTest/ArchiveBoundaryTest/UploadCompatibilityTest/StagedUploadSafetyTest zusammen 21 Tests/304 Assertions erfolgreich vor letzter rein statischer Label-Angleichung; danach erneuter Blade-Lint erfolgreich. Test-DB und Netz entfernt. Neue Datei-Browserprüfung noch nicht gelaufen. #520 erst bei belegter erfolgreicher CI und vollständiger Teilabnahme schließen. Keine Produktion oder DEV-Daten verändert.

Nächster Schritt: CI der jüngsten Commits prüfen, insbesondere tatsächlichen Datei-Upload, Shoutbox und Verzeichnisregressionen; konkrete Fehler beheben, restliche Communityansichten/P02-03-Restumfang bearbeiten. Rückrolle gezielter Revert, npm run build, view:clear; keine Migration.
