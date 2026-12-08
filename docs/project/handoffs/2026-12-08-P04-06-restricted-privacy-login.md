# Übergabe — 2026-12-08 / P04-06
- Status: IN_PROGRESS (#734/#652), #415 unverändert offen.
- Ausgangsrevision: dev 7913bb1e. Implementierung im begleitenden Commit.
- Entscheidung: Marcel Variante A, separater zeitlich begrenzter Datenschutz-Zugang nur für einmaligen Export. #736 und #647 reale Nachweise durch Marcel.
- Code: PrivacyDeliveryStore, RestrictedPrivacyExport, Controller, dedizierte POST/GET-Routen und Header, lokalisierte Views, minimaler read-only Grant im bestehenden P04-Export. Keine normale Anmeldung, Erasure oder Entsperrung. Private tmpfs, Einzelruntime, keine Backups/Promotion.
- Test: PHP-Lint der beiden Service-Klassen, Controller und Feature-Test im DEV-Container PASS. Vollständige Remote-CI und DEV-Matrix ausstehend. Kein echtes Konto und kein Geheimnis ausgegeben.
- Runbook und ADR ergänzt. Feature in Produktion standardmäßig aus, DEV nur reservierte synthetische Konten und QA-Owner.
- Nächste Aktion: CI auswerten, DEV-synthetische Fixture und Browserabnahme (DE/EN/ES, Classic/Modern, Desktop/Mobile) mit geschützten Credentials ohne Ausgabe. Keine Produktion.
