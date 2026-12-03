# Übergabe P04-01 — Unicode-Notizen (#585)

Ausgang 8a7a978c, dev sauber und synchron. AGENTS, STATUS, WORKFLOW, ARCHITECTURE, DESIGN, QUALITY, ROADMAP, Phase 04, ADR-0007/0011, letzter Handoff geprüft. CI 47190248289 vollständig success, #584 geschlossen. #585 bestehendes Folgeissue. Unabhängige Teilimplementierung, kein Gate DONE.

## Umsetzung

PersonalLibrary verwendet die vorhandene utf8mb4-TEXT-Spalte und die bestehende utf8mb3-Verbindung. Gebundene ASCII-Hex-Bytes für Note bei INSERT/UPDATE, serverseitig CONVERT(UNHEX(?) USING utf8mb4), lesende Owner-Projektion CAST(note AS BINARY) AS note. Keine globale oder Session-Charset-Änderung, keine separate Verbindung oder Migration. Sämtliche Locks und Writes auf derselben Transaktion, nach Mutation bytegenauer Rücklesevergleich, Abweichung führt zu Rollback. Null bleibt null, unveränderte Updates bleiben idempotent. Nur gültiges UTF-8 bis 2000 Codepoints, unerlaubte C0-Zeichen abweisen, bisherige Rand-Whitespace-Normalisierung. Model-Note-Reads/Writes ausschließlich über Dienst, keine direkte save/refresh-Abkürzung. Notiz bleibt normaler Text, Hex keine Verschlüsselung. Flag weiterhin false, keine öffentliche Route/UI. ADR-0011 ergänzt.

## Nachweise

Isoliertes vorhandenes Workspace, internes Docker-Netz + synthetische MariaDB, Healthcheck. PersonalLibraryTest|AccessPolicyTest|HttpMutationTest|CatalogQueryBudgetTest|GameVisibilityTest|RouteInventoryTest: 67 Tests/1625 Assertions erfolgreich. Exakte Bytes (HEX(note)), Emoji, ZWJ, supplementary characters, Umlaute/Japanisch/Arabisch, kombinierende Zeichen, Satzzeichen und Zeilenumbrüche, 2000 vierbyteige Codepoints erlaubt/2001 verweigert ohne Verlust, ungültiges UTF-8 und NUL abgewiesen, Null-Update, Save/Find/Export/Idempotenz, SQL-Mode und alle Session-Charsets unverändert. Isolierte DB/Netz entfernt. DEV read-only gebundener SQL-Transport-Roundtrip bytegleich, tatsächliche utf8mb3-Client-/utf8mb4-Spaltenkonfiguration, Flag false, 0 Bibliothekszeilen und 14/1434 Altlisten. Temporäres privates Probeskript entfernt. Drei PHP-Dateien lint, config:clear, diff --check grün, bestehende QA-Detail-HTTP-Ausgabe korrekt ohne rohe Props/Notizmarker. Keine Assets-/Schema-/Inhaltsänderung. Keine neue Bibliotheks-Browserjourney möglich ohne UI. #585 bis vollständige CI offen.

## Fortsetzung

P04-01 IN_PROGRESS, 4 DONE, 10 IN_PROGRESS, 4 BLOCKED, 36 TODO. Neue CI prüfen, #585 schließen bei success. Nächster Fokus private Bibliotheks-UI und eigene Export-/Lösch-Endpunkte, Featureflag erst nach geprüfter DEV-Abnahme; auf allen privaten Note-Pfaden PersonalLibrary-Projektion verwenden. Rückrollpfad Feature deaktivieren, gezielter Code-Revert, config:clear, Tabelle/Daten unverändert. Ältere BMP-Version nicht mit bereits vorhandenen Unicode-Notizen zum Schreiben freigeben. Keine Produktion.
