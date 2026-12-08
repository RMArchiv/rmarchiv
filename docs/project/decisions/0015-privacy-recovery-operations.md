# ADR-0015 — Datenschutzbetrieb, Backup-Aufbewahrung und Wiederherstellung

Status: Accepted (06.12.2026), Betreiberentscheidung Marcel: R1, L1, S1. Umsetzung ausschließlich DEV/isolierte CI; keine Aktivierung realer Speicherziele, externe Übermittlung, Änderung bestehender Backups oder reale Löschung. Bezug #647/#677/#652/#653/#415. A2 in ADR-0013 bleibt aktive unbegrenzte Session-Aufbewahrung bis Löschung; B3 bleibt aus. Keine rechtliche Bewertung.

## R — Backup-Aufbewahrung (#647)

- R1 (empfohlen): 30 Tage rollierend für personenbezogene DB-/Storage-Sicherungen, verschlüsselt, eingeschränkter Zugriff, automatischer Ablauf mit dokumentierter Löschkontrolle. Kürzeres Wiederherstellungsfenster; RPO/RTO und rechtliche Erfordernisse vor Freigabe prüfen.
- R2: 90 Tage rollierend, mehr Zeit für spät erkannte Schäden, längere Restkopien und längere Erasure-Evidenz erforderlich.
- R3: 30 Tage personenbezogene Sicherungen, längere Archiv-Original-Sicherung ausschließlich nach nachgewiesener Trennung personenbezogener Inhalte (keine Annahme aus Dateityp); zusätzliche Inventarisierung, Trennung, Restore-Komplexität. Kann später mit R1 kombiniert werden.

Tatsächliche Backup-Ziele, Kopien einschließlich Offsite, Retention, Verschlüsselung, Schlüsselverwaltung, Ablauf und unabhängige Löschkontrolle zuerst inventarisieren. Bestehende Konfiguration ist kein Betriebsnachweis. Ausnahmen nur dokumentiert und genehmigt. Keine vorhandene Sicherung löschen oder verkürzen.

## L — Unabhängig aktueller Löschbeleg (#677)

- L1 (empfohlen): minimaler separat verwahrter, verschlüsselter append-only Erasure-/Kontostandsjournal mit stabiler pseudonymer Identität, monotoner Sequenz, authentifizierter unabhängiger Head-/Aktualitätsreferenz und getesteter Wiederanlauf-/Crash-Semantik. Erasure-Erfolg erst nach dauerhaftem Beleg und aktiver Löschung. Teilfehler fail closed, Retry idempotent, Wiederherstellung ohne unabhängig bestätigten aktuellen Stand bleibt quarantänisiert. Beleg bis Ablauf sämtlicher betroffener Sicherungen plus nachgewiesenem Recovery-Puffer; keine Titel, Saves, Mailadressen, Sperrgründe. Mehr Betrieb und Speicher, keine Kostenfreigabe.
- L2: ausschließlich Wiederherstellung aus unabhängig nachweislich aktueller vertrauenswürdiger Quelle. Weniger Infrastruktur, aber keine Freigabe älterer Sicherungen bei Verlust dieser Quelle.
- L3: separat abgesicherter synchron replizierter vollständiger aktueller Zustandscheckpoint mit monotonic fencing und unabhängigem Head, keine bloße periodische Kopie. Höhere Betriebs-/Ausfallkomplexität und mehr personenbezogene Metadaten; vollständige Account-/P04-Erasure und Wiederherstellung nachweisen.

Für jede Option unabhängige Vertrauensgrenze, Zugriff, Schlüsselrotation, Verlust/Replay, Writer-Fencing, Quarantäne und Promotion durch gesonderte Abnahme. Keine echte Integration oder Aufbewahrung genehmigt. Hash allein reicht nicht.

## S — Betreiberverfahren gesperrter Konten (#652)

- S1 (empfohlen): bestehender Betreiberkontakt, manuelle Identitätsprüfung über bereits verifizierten Kanal oder angemessenen alternativen Nachweis, kein Passwort oder Save per E-Mail. Separat autorisierter und protokollierter Auskunfts-/Löschauftrag mit minimalen Metadaten, sichere befristete Übergabe, Sperre bleibt bestehen; menschlicher Aufwand, auch bei verlorener Mail muss ein angemessener Ersatzweg bestehen.
- S2: isolierter, zeitlich begrenzter Datenschutz-Workflow nach eigener Identitätsprüfung, ausschließlich Auskunft/Erasure ohne normale Sitzung; bessere Selbstbedienung, erheblicher zusätzlicher Auth-/Replay-/Missbrauchsschutz und Browserabnahme.
- S3: beauftragte externe Datenschutzbearbeitung mit nachgewiesener Berechtigung und gesondertem Vertrags-/Datenschutz-/Kostenentscheid; weniger interner Aufwand, zusätzliche Datenfreigabe.

Keine Sperrumgehung, keine automatische Auskunft an unbestätigte Absender, kein normaler Login. Bei begründetem Konflikt keine fremden Daten freigeben, sichere manuelle Klärung. Fristen, Rechtsgrundlage, Dokumentation und Löschung des Vorgangs gesondert prüfen.

## Abnahme/Rückrolle

L1: erster ausschließlich isolierter Journal-/Restore-Kandidat, CI 47622458776 success. R1/S1: isolierte Soll-Konfiguration/Inventarprüfung und synthetischer Betreiberablauf, CI 47623969101 success. Tatsächliches Backup-Inventar, unabhängiger Journalbetrieb und Betreiberidentitätsprüfung bleiben ausdrücklich bei Marcel (#647/#677/#652), keine Produktionsarbeiten durch Entwicklungsagenten. Keine reale Aktivierung. Vor realer Aktivierung isolierte synthetische Recovery- und Betreiberworkflow-Tests einschließlich Stale-/Crash-/Replay-Fällen, vollständige P04-Scope- und Account-Grenzen, dokumentierte Freigabe. Bei Fehler Quarantäne, Flags aus, keine Wiederbelebung gelöschter Daten. #415 bleibt IN_PROGRESS.

## MV-Fixture (B1, Betreiberentscheidung 06.12.2026)

Marcel genehmigt ein eigenes weiterverteilbares synthetisches MV-Testspiel auf Basis der MIT-CoreScripts ohne fremde Assets. #663/#675 nicht mehr durch die Auswahlentscheidung blockiert; konkrete Rechtekette, gepinnte Quellen/Hashes, echte Engine-Abnahme und separate Runtime-Freigabe #468 bleiben erforderlich. Keine MV-Flag-Aktivierung.

## DEV-Nachtrag 07.12.2026 14:55

Marcel genehmigt jetzt Code, native Artisan-Befehle, frisches reales DEV-Backup und quarantänisierten isolierten DEV-Restore einschließlich Tombstones/Re-Apply. R1/L1/S1 bleiben maßgeblich; keine Produktion, externen Ziele, Löschung vorhandener Sicherungen oder echten Konten im Rahmen der Probe. #717 implementiert einen explizit isolierten CLI-Teilschnitt, keine Live-Erasure-Integration oder Promotion. #718 erfasst die konsistente Sicherung bei gemischten Storage-Engines. Tatsächlicher unabhängiger Head-/Journalbetrieb und vollständige Betreiber-/Scope-Abnahme bleiben erforderlich. #415 bleibt offen, #646 erst nach bestandenem Gate auf DEV.

## Betreiberentscheidung 08.12.2026 — L1 innerhalb der Datenbank

Marcel genehmigt das Löschjournal in derselben MariaDB (kein zusätzlicher Dienst). Journalereignis und DB-Erasure committen atomar, P04-Dateibereinigung bleibt separat und muss vor Erfolg abgeschlossen sein. Authentifizierte Kette mit eigener zufälliger Genesis, stabilem Accountbezug, Scope und Generation, ohne Inhaltsdaten. Vor einem Restore alle Writer stoppen, neuesten Journalstand aus der aktuellen DB separat verschlüsselt sichern und Head sowie Datei-SHA unabhängig festhalten. Älteres vollständiges DB-/Storage-Backup ausschließlich in Quarantäne wiederherstellen, Inventar prüfen, aktuellen Journal-Suffix automatisch erneut anwenden und Journalstand erhalten. Kein Zurücksetzen durch normalen unterstützten Restore; vor Einführung des Journals entstandene Backups ohne belegbare Kettenherkunft bleiben quarantänisiert (#735). Sind aktueller Stand und unabhängiger Pin verloren, kein sicherer Restore behauptbar. Keine zusätzliche Infrastruktur, vorhandene zwei Backup-Ziele für getrennte Journal-Kopien. APP_KEY-Verlust/-Rotation erfordert gesonderten Nachweis, kein automatisches Neuinitialisieren. DEV-/CI-Replay ausschließlich synthetische benannte Klone, keine Promotion. R1: zwei tatsächliche Zielsysteme (RMArchiv lokal, zweiter Root-Server durch Marcel), keine Verbindung zum zweiten Server. S1: manuelle Community-Identitätsprüfung über bekannte verifizierte Kontakte oder nachvollziehbare alternative Community-Verifikation; bevorzugt einmaliger befristeter authentifizierter Download, niemals gewöhnliche Mail-Anhänge oder normale Entsperrung.


## Betreiberentscheidung 08.12.2026 — S1 Variante A (#652/#734)

Marcel genehmigt den dedizierten zeitlich begrenzten Datenschutz-Zugang ausschließlich für den einmaligen Export eines gesperrten Kontos, keine normale Sitzung oder Entsperrung. Identität und konkrete Freigabe bleiben Betreiberaufgabe. Technischer Vertrag: Owner (in Produktion zusätzlich exakt konfigurierter Betreiber), erneute Passwortbestätigung, explizite verifizierte Fallfreigabe, kryptographisch zufälliger Einmalcode, keine Mail-/URL-Übertragung, eigenständige Gast-Session-Bindung ohne Auth-Guard-Login, serverseitig maximal 30 Minuten ab Ausgabe, einmaliger atomarer Claim vor Export, Widerruf/Ersetzen, keine Löschrechte. Authentifizierter Journalstand, Kontoidentität und Generation müssen noch stimmen. Private flüchtige tmpfs-Freigaben außerhalb Datenbank/Storage-Backups, keine persistierten Exportarchive. Vor jedem Restore bzw. Wiederaktivierung sämtliche Freigaben verwerfen. Ein einzelner Web-Runtime-Container ist Voraussetzung; kein Fallback auf persistente Datei oder ungesicherte Replikation. DEV ausschließlich reservierte synthetische Konten und RMArchiv-QA. Produktion bleibt deaktiviert bis gesonderter Freigabe und Betriebsnachweis. #736 und reale #647-Nachweise liefert Marcel selbst nach den Runbooks, kein alternativer Entwicklungsagent-Zugriff.
