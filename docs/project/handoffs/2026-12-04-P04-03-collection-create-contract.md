# Übergabe P04-03 — gemeinsamer Erstellungs-/Metadatenvertrag (#591, Teilstand)

Ausgang d9cb049c, dev sauber und synchron. Die zuvor parallele Bearbeitung von #592 ist committed/pushed; keine laufende zugehörige Test-DB festgestellt. CI 47227558135 vollständig success. #592 bleibt wegen des ausstehenden unabhängigen Parallelprozessnachweises offen. #591 in GitHub als übernommen vermerkt. Keine Gate-Freigabe.

## Umsetzung

CollectionMetadata bündelt Validierung, Markdown-Rendering und verlustfreien Rücklesevergleich für Create und Update. Web und API verwenden denselben Create-Dienst, mit aktuellem Actor/Policy, Transaktion und Attachment-Bindung. Web-Beschreibung weiterhin erforderlich, API darf sie weglassen; Legacy-Default public bleibt, neues Webformular private. Private Create ohne Revisionsevents, öffentliche bisherige Modellereignisse bleiben. Grenzen 255/5000/6000 Zeichen und bisheriger BMP-Vertrag unverändert, auch bei Create; vierbyteige Zeichen vorerst explizit abgewiesen, nie still beschädigt. Keine Charset-, Schema- oder Dependencyänderung. Vollständiges Unicode ist noch NICHT implementiert.

Web-Create bei ungültigen Werten direkte 422-Formularantwort mit begrenzten escaped Werten statt privater Entwürfe im Session-Flash. Expliziter lokaler Fehlerbag in gemeinsamer FormErrors-Komponente und Titel-Feld, Feld-/Sichtbarkeitsfehler verknüpft; auch Edit korrigiert. Bildhinweis in de/en/es an tatsächlich geltende Sammlungssichtbarkeit angepasst. Entscheidung: HTTP-422-Fehlervertrag wie bestehender Editor statt Redirect mit Session-Flash; erfolgreicher Redirect bleibt unverändert.

## Tests / DEV

Wiederverwendetes isoliertes Workspace, eigenes internes Netz und synthetische MariaDB, Healthcheck; keine DEV-Datenmutation. Erste Läufe deckten alte Redirect-Erwartung und fehlende Fehlerzusammenfassung bei explizitem View-Errorbag auf. Regressionstest auf direkten 422-Vertrag angepasst, ohne Accessibility-Anforderung zu entfernen. Final CollectionMetadataTest|CollectionVisibilityTest|CollectionItemsTest|ContentAttachmentTest|AccessPolicyTest|HttpMutationTest: 63 Tests / 1493 Assertions erfolgreich. Web/API-Ablehnung nicht darstellbarer Zeichen und zu langer HTML-Ausgabe, BMP-Roundtrip, private Revisionsgrenze, Legacy-API-Default/optionale Beschreibung, Session-Flash-Grenzen, vorhandene Rollen-/Item-/Attachment-Regressionen. Test-DB/Netz entfernt. DEV view:cache und Syntaxprüfung aller kompilierten Views grün, view:clear; drei geänderte PHP-Produktivdateien lint, diff --check grün. DEV /lists/create Gast 302 erwartungsgemäß. Autorisierte DEV-Browserprüfung (Classic/Modern, Viewports, 422-Draft) durch Werkzeug-Sicherheitsfilter blockiert, nicht erneut versucht; keine Live-Schreibtests oder Browserabnahme behauptet. Keine Zugangsdaten ausgegeben.

## Fortsetzung / Rückrolle

#591 bleibt offen: autorisierte Browserabnahme und vollständiger Unicode-Vertrag für Create/Update und sämtliche Leseprojektionen fehlen. Spalten- und Revisionsschema prüfen, gezielte verlustfreie Migration/Transportstrategie mit bytegenauem Roundtrip und Altbestandsvergleich vornehmen; keine globale Charset-Umstellung. #592 Parallelprozessnachweis offen, CI grün. P04-03 bleibt IN_PROGRESS. Rückrolle gezielter Code-Revert, View-Cache leeren, keine Daten-/Schemaänderungen aus diesem Schritt; private Sichtbarkeitsgrenze ADR-0012 erhalten. Keine Produktion.
