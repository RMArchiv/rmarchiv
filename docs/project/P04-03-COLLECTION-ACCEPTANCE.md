# P04-03 — Fachliche Teilabnahme Sammlungen

Stand 2026-12-04, Implementierungsstand 87ba5dc5. Kein Paket-DONE, keine Produktionsfreigabe. Die formalen Abhängigkeiten P04-01/02 bleiben IN_PROGRESS.

| Anforderung aus Phase 04 | Nachweis | Stand |
|---|---|---|
| Bestehende Listen erhalten | #589 Migration: 14 historische Listen unverändert öffentlich, 1434 Altitems bytegleich. #591: 15 Listen, 1436 Items, 22603 Revisionen vor/nach gezielter Unicode-Migration bytegleich | Belegt |
| Titel/Beschreibung und CRUD | #590 Editor mit Owner-Gate, Konfliktprüfung, Anhängen; #591 gemeinsamer Web/API-Vertrag und Unicode; HttpMutationTest isoliert Create/Add/Remove/Delete | Belegt |
| Individuelle Reihenfolge und Duplikatvermeidung | #592 historische Item-IDs und vorhandene Duplikate erhalten, gemeinsame Parent-Locks; unabhängige DB-Sitzungen Add/Add und Move/Move, CI 47234138076 success | Belegt |
| Sichtbarkeit und bewusstes Teilen | #589 private/public, Owner-only private, explizite Publikationsbestätigung und Widerruf; #593 kopierbare öffentliche URL, Gast/No-JS/Clipboard in beiden Themes, Widerruf 404 | DEV belegt, #593 CI 47236288439 success |
| Kein Private-Index/Profil/API/Suche | CollectionVisibilityTest, ContentAttachmentTest, Scope-/Policy-Review; Suchpfade besitzen keine Sammlungssuche, öffentliche API und Profile public-only | Belegt im geprüften Umfang |
| IDOR/CSRF, Entfernen löscht nicht Spiel | AccessPolicyTest, HttpMutationTest, CollectionItemsTest, CollectionMetadataTest; destruktive Tests nur isoliert | Belegt |
| Responsive UI | Handoffs #589–593, fünf Breiten 320/390/768/1024/1440, Classic/Modern, scoped axe; zuletzt 40 Layouts/4 Audits | DEV Chromium belegt |

## Verbleibende Bedingungen

- #593 abschließende CI 47236288439 success, Issue geschlossen.
- P04-01/02 und deren vorgelagerte Abhängigkeiten vollständig abnehmen.
- Vollständige manuelle Sprach-/Screenreader-/Zoom- und repräsentative Performance-/Lastabnahme gemäß QUALITY/DESIGN; scoped axe ersetzt diese nicht.
- Kein generisches Publikations-/SEO-Gate: öffentliche Sammlungen bleiben per URL und Profil erreichbar, noindex/no-store bleibt entsprechend ADR-0012.
- Rückrolle nur unter Erhalt der Sichtbarkeitsgrenze, bestehenden Positionen und utf8mb4-Werte; kein verlustbehafteter Schema-Down.

Die Fachimplementierung nicht durch zusätzliche, nicht geforderte Spezialfunktionen künstlich verlängern. Nächster unabhängiger Teilumfang nach ADR-0007: P04-04 Spielzeit-Datenmodell und serverseitiger Vertrag, ohne Aktivierung ungeprüfter Sessions/Player. P04-01/02/03 und sämtliche Gates bleiben offen bis zu ihren tatsächlichen Abnahmen.
