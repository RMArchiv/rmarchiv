# Übergabe P02-02 — Redaktioneller Header (#515)

Datum 2026-12-02. Ausgang 3eef20fd, dev/origin/dev sauber. Nutzer findet die neue Landingpage gut und wünscht optisch passende Navigation. Default-Look ausdrücklich erst nach seiner Abnahme definieren. #515 vor Änderung erstellt. P02-02/P02-03 bleiben IN_PROGRESS, keine Gate-Freigabe.

## Umsetzung
- Gemeinsamer Header in 82rem-Geometrie und identischem responsiven Padding zum Hero, dezenter Verlauf mit bestehenden Tokens, rotierende Community-Logos und Urheberlink erhalten. Kompakte integrierte Suche mit goldenem Button, abgerundete Navigation und Pulldown-Panels, sichtbare aktive URL, Profilname/Icon, persönliche Ziele rechts, PN-Symbol/Zähler unverändert, mobile Offcanvas mit platzsparendem zugänglich beschriftetem Menü-Icon. Eine Navigation/ein Suchformular, keine JS-/API-/Routen-/Berechtigungsänderung. Beide Themes gleiche Formensprache, Default Classic unverändert.
- Visueller Review zeigte, dass Modern-Linkfarben den goldenen Landing-CTA unlesbar machten. CSS-Spezifität korrigiert. Mobile Kopfzeile um ca. 54px verkürzt.
- Vorherige CI 46889780032 failure (224 Tests, 4177 Assertions, ein Fehler in EditorialAccessPolicyTest: entfernte tagCloudHtml). Tag-Cloud auf ausdrückliche Nutzerentscheidung entfallen. Test prüft stattdessen, dass diese nicht mehr auf der Startseite erscheint, und dass die weiterhin aktiven Tag-Seiten Nutzertitel HTML-escaped ausgeben; bestehende Sicherheitsregeln bleiben unverändert.

## Nachweise / Grenzen
- Vite-Build erfolgreich, view:clear, DEV HTTP 200. PHP-Lint EditorialAccessPolicyTest, git diff --check. Browser-Tests nach finalem Build: scripts/browser-navigation.cjs und scripts/browser-home-discovery.cjs jeweils 320/390/768/1024/1440 Classic/Modern (20 Kombinationen). Keine horizontalen Überläufe, Dropdown-Geometrie, Tastatur/Escape/Fokus, Suchvorschläge/POST, CSS-Zoom bei 1440, No-JS-Fallback, drei Locales; Header/Hero-Kanten und CTA-Farbunterschied zusätzlich geprüft. Bei 1440 exakt x=96 bis x=1344 für beide Bereiche. Desktop-Screenshots beider Themes visuell geprüft, temporäre Dateien und Browsercontainer entfernt. Keine reale Kontoanmeldung, kein vollständiger Screenreader-/native Zoom-/Live-Rollen-Review.
- #514/#515 bleiben bis grüner CI offen, keine Produktionsänderung, keine Migration. Alte UI-Korrektur #513 und #512 bereits geschlossen; aktueller Default unverändert. Keine Behauptung vollständiger P02-02-/P02-03-Abnahme.

## Rückrolle / Fortsetzung
Gezielter Revert des Teilcommits, npm run build und view:clear. CI prüfen, konkrete Fehler beheben, #514/#515 nach belegtem Abschluss schließen. Nutzerabnahme abwarten, Default-Änderung nur nach Freigabe. Danach ursprünglichen Plan (historischer Rückblick, spielbare Auswahl, restliche Accessibility-/Performance-Nachweise) fortsetzen.
