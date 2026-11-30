# ADR-0001 — Entwicklungsprogramm und bestehende Plattform
Status: Accepted (Planungsgrundlage, vorbehaltlich ausdrücklicher Nutzeränderung)
Datum: 2026-11-30

Kontext: Bestehende Laravel/Blade-Anwendung mit vielen Archiv- und Community-Funktionen; Nutzer wünscht umfassenden Plan und nahtlose KI-Übergabe. Produktion und Dev sind getrennt. Kein Rewrite beauftragt.

Entscheidung: Evolutionärer modularer Monolith, bestehende Farben/URLs/Funktionen erhalten; Sicherheitsphase zuerst, danach UI und Features. Stabile Paket-IDs, STATUS als operativer Index, Handoffs und ADRs als dauerhafte Wissensbasis. Änderungen in dev, kein automatisches Produktionsdeployment. Neue externe Dienste und Frameworks nur nach dokumentiertem Spike; Meilisearch und Filament sind Optionen, nicht verbindliche Abhängigkeiten.

Folgen: Bestehende Altlasten werden schrittweise ersetzt; zusätzlicher Test-/Dokumentationsaufwand ist bewusst. Neue Entscheidungen werden in separaten ADRs begründet. Prioritäten und Zielwerte sind Planungsentscheidungen, keine bestätigten Nutzervorgaben.
