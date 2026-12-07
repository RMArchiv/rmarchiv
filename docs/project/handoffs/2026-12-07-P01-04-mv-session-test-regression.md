# Übergabe #720 — 2026-12-07

- 93938a97 / 47870428582 failure: zwei MV PHPUnit-Assertions, übrige drei Jobs success. Laravel Feature-Client behält Cookies nicht automatisch, actingAs wechselt Konto auf derselben DB-Session. Fix nur Testfixture: Session-Cookie fortführen, getrennte persistierte zweite Session, zusätzliche positive Ressourcen- und Session-Identitätsassertions, ursprüngliche strikte Statuscodes unverändert.
- Isolierter Docker-Test (network none, eigene MariaDB 10.11, synthetische DB, Archiv-Checkout ohne DEV-Konfig, vendor read-only): 5/5, 165 Assertions PASS. Keine DEV-Schreibtests oder Flags, keine Proxy-/Prod-Änderung. Neue Remote-CI erforderlich. Danach #468/#716 authentifizierte Logging-/Browser-Matrix, anschließend #717/#647/#652/#677. #415 gesperrt.
