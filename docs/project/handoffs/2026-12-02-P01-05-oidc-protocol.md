# Übergabe P01-05 — OIDC-Protokollgrenzen (#505)

Datum 2026-12-02. Ausgangsrevision 8f4e244d, Branch dev sauber. CI 46786926705 und 46787517613 vollständig success, 189 PHPUnit-Tests/3072 Assertions und echte isolierte HTTPS-Session-Browserabnahme. P01-06 BLOCKED (autorisierte reale DEV-Anmeldung fehlt, #455/#396 bleiben offen). P01-04 BLOCKED. Gemäß ADR-0007 unabhängige OIDC-Teilaufgabe von P01-05 begonnen, keine Abhängigkeit von Datei-/Player-Freigaben für diese isolierte Protokollkorrektur; P01-05-Gesamtgate unverändert, #453/#395 bleiben offen.

## Änderungen

- OidcController: Discovery vor Verwendung aller Endpunkte auf exakte konfigurierte Issuer-Identität prüfen; konfigurierte Issuer-URL muss HTTPS ohne Query/Fragment sein. Discovery-Endpunkte HTTPS ohne Userinfo, Steuerzeichen oder Fragment. Query am Authorization-Endpoint korrekt erhalten. Keine erzwungene Same-Origin-Beschränkung, da legitime OIDC-Metadata verschiedene Hosts angeben kann. Nur konfigurierte vertrauenswürdige Provider-Discovery bleibt Vertrauenswurzel.
- Provider-HTTP-Aufrufe Discovery, Token, JWKS, UserInfo folgen keinen HTTP-Redirects und akzeptieren nur erfolgreiche JSON-Antworten. Discovery-Fehler bei Loginstart lokalisiert auf Login zurück, vorherige State-/Nonce-Werte gelöscht. Logs nur Exception-Klasse; keine Claims, Tokens oder Zugangsdaten. Nonce vor UserInfo prüfen, fehlende Nonce vor Netzwerkaufruf verwerfen.
- RS256 bleibt unverändert. Audience muss String oder Liste nichtleerer Strings mit Client-ID sein; bei mehreren Audiences oder vorhandenem azp exakte Client-ID erforderlich. exp und iat ganzzahlige NumericDate, exp strikt in Zukunft, iat vor exp und max. 60 s in Zukunft; optionales nbf ganzzahlig/max. 60 s in Zukunft. Nur eindeutig passender JWKS-Key, optionale use/alg/key_ops müssen Verifikation erlauben. Vorhandene Bindung issuer/sub, verified-email-Linking, Passwort-Hashes, Rollen und lokale Logins unverändert. Keine neue Runtime-Dependency oder DB-Migration. Provider-Kompatibilität mit tatsächlichem Betreiber erst #453.
- RegistrationAccessTest: vorhandene RSA-Fixtures um verpflichtendes iat erweitert, zwei zusätzliche Tests für ungültige Discovery und Endpunkte vor Tokenübermittlung, sichere Query-/State-/Nonce-Erzeugung, negative Zeit-/Audience-/Key-/Nonce-/HTTP-Statusfälle und erfolgreichen Multi-Audience-Token mit passendem azp. Ausschließlich Fake-Provider mit preventStrayRequests, synthetische DB. PHP-Lint und Diff-Prüfung bestanden, CI ausstehend; keine lokalen destruktiven Tests wegen bestehender Test-DB-Blockade.

## DEV und Restabnahme

OIDC auf DEV weiterhin deaktiviert (effektive Konfiguration geprüft). Keine Provider-Anfragen, keine Kontoänderung, keine Produktionsänderung. Nach geprüfter Änderung Login und deaktivierte OIDC-Endpunkte auf DEV prüfen. #505 erst nach erfolgreicher isolierter CI schließen. Reale Provider-/SSO-Konfiguration und autorisierte Live-Anmeldung #453 offen, kein automatisches Aktivieren. Vollständige Sichtbarkeits-/NSFW-/Dateiverträge #454/#467 und P01-04-Abhängigkeit bleiben offen. Nächster Fokus: CI prüfen, danach unabhängige P01-05-Teilaufgaben. Gezielter Revert des Commits und view/config clear bei Bedarf, keine Datenrückmigration. Keine Produktionsfreigabe.

DEV-Nachweis vor Commit: PHP-Lint beider geänderten PHP-Dateien grün, effektives oidc.enabled=false, /login HTTP 200, /auth/oidc und /auth/oidc/callback jeweils HTTP 404. Kein Cache-/Asset-/Schema-Update erforderlich. git diff --check grün.

## CI-Abnahme

CI 46788819625 für e19737b1 vollständig success; Verify-Log: PHPUnit 191 Tests/3192 Assertions, isolierte HTTPS-Browser-Session bestanden, rar-worker success. #505 geschlossen. Reale Provider-Abnahme #453 offen, OIDC auf DEV deaktiviert. Nächste Teilaufgabe #454 Game-Sichtbarkeit/NSFW.
