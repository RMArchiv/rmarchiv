# ADR-0012 — Sammlungen: explizite Sichtbarkeit ohne Bestandsänderung

Status: Accepted für DEV-Teilimplementierung 2026-12-03 (#589). P04-03, ADR-0007. Keine Produktionsfreigabe.

## Entscheidung

- Bestehendes UserList-Modell bleibt führend. Additives is_public NOT NULL DEFAULT true und Owner-/Visibility-Index erhalten alle historischen Listen öffentlich. Keine Liste wird stillschweigend privat gemacht, kein Titel/Item/ID geändert. Neues Webformular wählt ausdrücklich privat voraus; Auswahl public ist bewusste Freigabe. Historische Web-/API-POST-Clients ohne visibility behalten den bisherigen public-Vertrag; API akzeptiert explizit private/public bei Erstellung. Keine öffentliche API-GET-Projektion privater Listen, auch nicht bei angemeldetem Eigentümer. Private Verwaltung im Web; API-Mutationen mit Owner bleiben möglich, bestehende JSON-Felder erhalten. Spätere Änderung der Sichtbarkeit ausschließlich über expliziten geschützten Web-POST, Veröffentlichung mit Bestätigung.
- UserList::visibleTo plus Policy als gemeinsame Grenze für Web, öffentliche Profile, API und gebundene ContentAttachments. Eigentümer-only privat ohne Admin-Ausnahme, fremde private Ziele 404. Alte öffentliche Admin-Löschbefugnis bleibt, erneute Prüfung mit List-Zeilensperre. Private Titel nicht in Profil, öffentliche API-Suche/Index oder unberechtigte Dropdowns. Öffentliche Sichtbarkeit bedeutet Zugang über Profil/URL; vorsorglich alle Listenantworten no-store/noindex/no-referrer, private Views ohne Canonical/Matomo/Online-Ortsaktualisierung. Authentifizierte Spieledetails mit eigenem Listendropdown private no-store unabhängig vom Library-Flag. Bereits öffentlich heruntergeladene/kopierte Inhalte können nicht zurückgerufen werden. Bestehende Legacy-Revisionshistorie wird nicht öffentlich ausgegeben.
- Keine neue Tabelle, keine Backfill-Annahmen oder Entfernung von Duplikaten. Titel-/Beschreibungseditor, explizite Reihenfolge und serialisierte Schreibpfade zur Duplikatvermeidung folgen. Weitere öffentliche SEO-Entscheidung und vollständige manuelle Abnahme offen.

## Rückrollpfad

Niemals is_public droppen oder alte Controller/Policies wieder live schalten, solange private Listen existieren: das würde private Daten veröffentlichen. Bei Rückrollbedarf zuerst Listenoberflächen/API und List-Anhangszugriff sowie alle indirekten Profil-/Spieledetail-Listenausgaben geschlossen halten oder die geprüften Sichtbarkeitsfilter/Policies beibehalten, erst dann gezielt UI-Code rückrollen. Schema und Inhalte erhalten. Kein blindes down. Siehe Handoff.

## Ergänzung #590 — Metadaten bearbeiten

Titel/Beschreibung über getrennten Owner-Webeditor und gemeinsamen CollectionMetadata-Dienst mit API-PUT, aktuellem Actor/List-Lock und transaktionalem Attachment-Bind. Web-Fingerprint über Inhalt/Sichtbarkeit, stale 409, API-Teilupdate unter Lock, keine Änderung von Sichtbarkeit/Items. Private Bearbeitungen ohne neue Legacy-Revisionstexte, öffentliche Revisionsfunktion beibehalten; unveränderte Updates idempotent. Temporäre Validierung bestehender utf8mb3-/VARCHAR-Grenzen, vierbyteige Zeichen abweisen und verlustfreien Rücklesevergleich, #591 vor vollständiger Abnahme. Keine Schemaänderung. Rückrollschutz von ADR-0012 bleibt verbindlich, ältere Sichtbarkeits-Controller niemals ungeschützt aktivieren.

## Ergänzung #592 — Reihenfolge und Item-Schreibpfade

Additive nullable position, effektive Einfügereihenfolge COALESCE(position,id), kein Backfill oder Löschen historischer Items. Bei explizitem Move werden nur zwei benachbarte sichtbare Spielgruppen positionsmäßig getauscht, bestehende IDs bleiben. Web zeigt Spiele einmal, API behält historische Item-Zeilen. Alle bekannten Web/API-Item-Schreibpfade einschließlich Destroy nutzen denselben List-Lock; Add mit aktuellem Item-Locking-Read, kein zusätzlicher Unique-Zwang wegen möglicher historischer Duplikate. Diese Serialisierung gilt für Anwendungs-Schreibpfade, nicht beliebige direkte SQL-Änderungen. Echte Parallelitätsabnahme offen (Toolblock), sequenzielle Regression und DEV wiederholte Adds erfolgreich. Kein automatischer Backfill, Positionen bei Rückrolle nicht droppen; Sichtbarkeitsschutz bleibt verbindlich.
