# Übergabe P01-05 — Kommentar- und Listenmedien, Abnahmematrix

Datum 2026-12-02. Ausgangsrevision 4de1691d, dev sauber und origin/dev identisch. CI 46831900500 vollständig success (203 PHPUnit-Tests/3622 Assertions, RAR-Worker und echte isolierte PN-/News-/Report-/Game-/Event-Editor- und HTTPS-Session-Browserprüfungen). Frühere News-JSON-Regression erfolgreich korrigiert.

## Umsetzung

- Bestehende ContentAttachments-Registry/Disk um Kommentar- und Listen-Kontexte erweitert. Neue additive Migration 2026_12_02_084500_extend_content_attachments_to_comments_and_lists erweitert enum und ergänzt nullable FK comment_id/list_id; on delete set null mit bestehendem bound_at verhindert Wiederfreigabe als Draft. Kein Backfill, keine Daten-/Dateilöschung. Maximal 32 aktive Drafts pro Konto in den sechs Kontexten, unveränderte Upload- und Pfadgrenzen.
- Kommentar-Upload nur mit vorhandener CommentPolicy create-Berechtigung (gleicher Berechtigungsvertrag für game/news/resource/event). Medien nach Speicherung nur wenn Kommentar nicht moderiert/soft-deleted, aktuelle Referenz vorhanden und Parent gemäß CommentTarget::findForViewer sichtbar. Expliziter Viewer statt ambient Auth für Medienprüfung. Web- und API-Kommentar speichern Bindung atomar, Parent wird nach Lock erneut geprüft. Moderationswiderruf und Wiederherstellung folgen aktuellem Kommentarstatus; kein impliziter Moderator-/Admin-Bypass.
- Liste: bisherige öffentliche Semantik ausdrücklich erhalten, keine Einführung privater Listen. UserListPolicy create/view, Draft-Upload nur aktiver Eigentümer; nach Speichern öffentlich, aktuelle Referenz erforderlich, Löschung widerruft. Web-Anlage und API-Anlage/Update atomar mit Bindung; bestehende Owner-Policy bleibt. Listenzähler berücksichtigen sichtbare Game-Zuordnungen statt versteckter Inhalte. Neue Hilfetexte in de/en/es; CKEditor-Uploads für alle vier Kommentar-Kontexte und Listenanlage, keine Änderung der Assets. Öffentliche Altanhänge unverändert.
- Abnahmematrix P01-05-ACCEPTANCE.md mit konkreten Originalkriterien, CI-Belegen, verbleibenden Abhängigkeiten und begrenztem Restreview. Keine eigenmächtige Änderung der 52 Pakete. Keine pauschale Neuentwicklung öffentlicher Forum-/FAQ-/Ressourcen-Editoren; verbleibende konkret nachgewiesene Zugriffslücken separat prüfen. P01-04, #453 und #455 bleiben blockiert. P01-05/#454/#467 bleiben offen; nach CI und konkreter Abschlussprüfung unabhängige Performance-Baseline gemäß ADR-0007 möglich, ohne vollständiges Gate freizugeben.

## Nachweise / Betrieb

- DB-Host, DEV-Netz, FK-Typen und migrate --pretend geprüft; gezielte Migration Batch 79 erfolgreich. route:clear/view:clear. 14 PHP-Dateien Lint grün, git diff --check grün. Sechs echte DEV-HTTP-Prüfungen: /, /games/2759, /news 200; /lists/create Gast 302, /events Gast 403, unbekannte Medien-UUID 404 mit no-store. Keine authentifizierten Live-Uploads, keine Produktion.
- Zwei neue ContentAttachmentTest-Regressionen zu Web-/API-Bindung, Fremd-Draft, NSFW/Spielsperre, Kommentar-Moderation/-Wiederherstellung/SoftDelete, Listenanlage, aktueller Referenz und Löschwiderruf. Isolierter Browser um Kommentar-/Listen-Upload und Fremdkonto-Ablehnung erweitert. CI ausstehend. Keine destruktiven Tests auf gemeinsam genutzter DEV-DB.
- Bewusste Einschränkung: historische öffentliche Medien bleiben öffentlich; eindeutige Klassifikation und Aufbewahrungs-/Cleanup-Entscheidung nicht automatisiert. Private Listen wären eigenes späteres Feature, nicht ungefragt neue Zugriffsbeschränkung. Rollback gezielter Code-Revert, route/view clear, additive Spalten und Dateien erhalten; keine ungeschützte Veröffentlichung oder blindes down.

## Nächster Schritt

CI prüfen, konkrete Regressionen beheben. Restprüfung gemäß neuer Abnahmematrix abschließen, Status anhand tatsächlicher Blocker setzen. Anschließend unabhängige P01-07-Baseline (reine Messung) gemäß ADR-0007, keine Produktivfreigabe.

## CI-Abnahme

CI 46833901738 für 4fb40c1f vollständig success (205 Tests/3675 Assertions, beide Jobs und isolierter HTTPS-Browser mit sieben Medienkontexten, einschließlich Kommentar-/Listen-Drafts und Fremdkonto-Ablehnung). P01-05 BLOCKED bis ursprüngliche Datei-/Player-Abhängigkeit, reale Provider-/Session-Abnahme und historische Medienentscheidung geklärt sind. #454/#467 nicht voreilig geschlossen. Unabhängige P01-07-Messung gemäß ADR-0007 begonnen.
