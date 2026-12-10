# P07-05 — Gesamt-Abnahmematrix (#432)

Stand 10.12.2026. Grundlage: neun Originalkriterien aus #432 und phases/07-community-resources.md. Unabhängige Teilabnahmen nach ADR-0007; keine Freigabe des Gesamtpakets oder der Produktion.

| Originalkriterium | Teilissue / Nachweis | Abgrenzung und Restnachweis |
|---|---|---|
| Bestehende Zitate und Nutzerstatistiken erhalten | #768, CI 48397487508; erneute Browserregression in 48422597794. Markdown-Zitat, verschachteltes Zitat, nativer Fallback, Fokus, abgesendeter synthetischer Beitrag. Bestehende Nutzerstatistik und ihre Darstellung unverändert. | Bestehende Statistiken nicht als neue Fachfunktion abgenommen; Gesamtregression bleibt erforderlich. |
| Ungelesene Themen / erster ungelesener Beitrag | #770/#771/#772, CI 48455361439; exakter Lesefortschritt, zwei Konten, gleichzeitige Leser, gleiche Sekunde, gelöschte Beiträge, Export/Erasure/Journal. | Historische Zeitstempel konservativ interpretiert; keine Live-Kontolöschung. |
| Abos | #783, CI 48486961089; zwei private Listen, exakter erster ungelesener Beitrag, native Abmeldung, Export/Erasure/Journal. | In-App-Liste; kein E-Mail-/Push-/Benachrichtigungsversand. P07-04 offen. |
| Reaktionen | #782, CI 48479732487; idempotente Hilfreich-Reaktion, zwei Konten, aggregierte Anzahl, native Rücknahme, Export/Erasure/Journal. | Eine positive Reaktionsart; keine öffentliche Namensliste. |
| Lokale/private Entwürfe mit Löschen | #781, CI 48475135131; neue Themen/Antworten, CKEditor/nativ, Kontowechsel, Löschung und Überschreibschutz. | Explizit tab-lokal, unverschlüsselt, kein geräteübergreifender Speicher; keine Garantie für andere Tabs oder deaktiviertes JS. |
| Spielvorschaukarten | #774, CI 48458311288; historischer :ID:-Marker, gültiges HTML, Sichtbarkeit, responsive Tastaturnavigation. | Begrenzung 30 verschiedene IDs pro Text; keine separate Screenreader-/Zoomprüfung. |
| Spiel-Diskussion verknüpfen | #779/#780, CI 48472107753; gegenseitige Navigation Spiel/Forenverweis, exakter Treffer, Kontrastkorrektur und historische Axe-Matrix. | Textverweise auf historische Marker, keine redaktionell festgelegten offiziellen Threads. |
| Forumssuche | #775, CI 48460652541; Kategorie-/Gesamtsuche, exakte Treffer, stabile Pagination, Isolation und native Navigation. | SQL-Textsuche in gespeichertem Markdown, Tippfehlertoleranz für Titel; P03-03 offen. |
| Barrierefreie Moderationsaktionen | #776/#777, CI 48464206588; native Schließen-/Öffnen-/Verschieben-Journeys, Rechte, Fehlerfeedback, responsive und ohne JS. | Keine separate Screenreader- oder 200-Prozent-Zoom-Abnahme; keine vollständige WCAG-Zertifizierung. |

## Querschnitt und Abschlussentscheidung

Alle neun unabhängigen Funktionsbereiche sind implementiert und die jeweiligen Teilissues geschlossen. Vorhandene responsive DEV-Nachweise umfassen Classic/Modern, DE/EN/ES und fünf Breiten; Schreib- und Datenschutztests in isolierter CI, DEV nur öffentliche Lesewege oder autorisierte QA-Sitzung und QA-Lesemarker. CI 48486961089 auf ca912e5a (4/4) enthält 548 PHPUnit-Tests/28931 Assertions, native Forum-Browserregression und tatsächlichen isolierten DB-/Storage-Restore mit Journal-Replay. Frühere CI-Nachweise bleiben pro Teilkriterium maßgeblich; keine Aussage über vollständige manuelle Screenreader-Prüfung, Live-Kontolöschung oder Betriebsfreigabe.

#432/P07-05 bleibt IN_PROGRESS: P07-04 (#431) und P03-03 (#406) beide OPEN, daher Originalabhängigkeiten und Gesamtgate nicht erfüllt. Keine Schließung aufgrund der Teilmatrix. Beim abschließenden Gate alle ursprünglichen Anforderungen und die dokumentierten Einschränkungen erneut abgleichen; keine vorgezogene Produktion.
