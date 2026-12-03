# Übergabe P02-04 — Sprachkatalog (#553)

Ausgang 3f5825f6, dev sauber und synchron. AGENTS, STATUS, Phase 02, vorheriger Handoff und DesignSystemTest geprüft. CI 47056750931 vollständig success: 246 Tests/9687 Assertions, isolierter Browser, Worker und Audits; #551 geschlossen.

## Umsetzung

Issue #553 vor Umsetzung angelegt. Alle 14 historischen TODO-Einträge in app.php (13 EN, 1 DE) durch echte Übersetzungen ersetzt. Read-only Schlüsselvergleich identifizierte 26 fehlende nutzbare Einträge (DE 1, EN 5, ES 20): Obyx-Aktivitäten, spanische Kontoeinstellungen und Meldungs-/Statuslabels. Ergänzt. Pro Sprache exakt 532 nutzbare Schlüssel, identische Mengen, keine leeren/TODO-Werte. Historisches leeres LLH:obsolete und absichtliches month.0 bleiben unverändert und werden ausdrücklich aus der Paritätsprüfung ausgeschlossen. Neue automatische Prüfung im DesignSystemTest, übrige neue Sprachdateien weiterhin geprüft. Keine Controller-/Berechtigungsänderung, keine Migration oder Assetänderung. Benutzerinhalte und Rechtstextoriginale nicht übersetzt.

## Nachweise / Rest

PHP-Lint aller drei Kataloge und Test, JS-Syntax, view:clear, diff --check. Temporäre read-only PHP-Datei ohne Laravel-/DB-Bootstrap zum Schlüsselvergleich genutzt und entfernt. DEV-Chromium-Smoke mit autorisiertem QA-Konto via scripts/dev-i18n-browser.cjs: 16 Gast- und 9 Owner-Routen je DE/EN/ES Browserprofil, 75 Aufrufe, kein erkennbarer roher Schlüssel aus geprüften Namespaces oder TODO-Muster in sichtbarem Text und beschriftenden Attributen. Gast-Sprache je Profil bestätigt, tatsächliche Owner-Sprache wird gemäß gespeicherter Präferenz respektiert, nicht umgeschaltet. Deshalb keine vollständige Owner-Sprachmatrix behauptet. Keine Inhaltsmutation oder Credential-Ausgabe; temporärer Browsercontainer entfernt. Neue CI noch nicht ausgeführt, #553 erst nach Erfolg schließen.

Manuelle Sprachqualität (auch hartcodierte Texte), axe-incomplete, echter nativer Zoom und Screenreader bleiben unter #549 offen; #552 sichere nichtvisuelle CAPTCHA-Alternative separat, keine Änderung der Registrierungsprüfung in diesem Paket. #547 fachliche Rechtstextprüfung. Nächster Fokus: CI, verbleibende Accessibility-/Sprachprüfung, #552 im Sicherheitsrahmen und P02-03-Restumfang nach ADR-0007. P02-01 BLOCKED, P02-02/03/04 IN_PROGRESS, keine Gate-/Produktionsfreigabe. Rollback gezielter Revert und view:clear.
