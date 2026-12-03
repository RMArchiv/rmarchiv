# Unterstützte Registrierung ohne Bild-CAPTCHA (#552)

## Entscheidung

Der bestehende Bild-CAPTCHA-Registrierungsweg bleibt Standard. Ein frei abrufbares Text-/Rechenrätsel wäre leicht automatisierbar und würde die bisherige Bot-Barriere abschwächen. Eine automatisch versendete E-Mail-Challenge würde einen neuen öffentlichen Mailversand und eine neue Missbrauchsfläche schaffen. Deshalb wird als nichtvisueller Zugang eine betreuergeprüfte Registrierung mit einmaliger privater Einladung angeboten. Das ist eine betreute Alternative, keine vollautomatische Self-Service-Challenge. Bestehende externe OIDC-Freigaben werden nicht verändert.

## Ablauf für Betreiber

1. Anfragen aus /register?method=assisted kommen an die vorhandene öffentliche Kontaktadresse webmaster@rmarchiv.de. Es sind weder Passwort noch medizinische Angaben erforderlich. Betreiber prüft die Anfrage und die beabsichtigte Empfängeradresse, lehnt verdächtige Anfragen ab. Keine Serienausgabe oder Weitergabe an Dritte.
2. Nur nach dieser Prüfung in der **Entwicklungsumgebung** interaktiv auf dem Server ausführen (gleicher Benutzer und persistenter Cache wie Webprozess):

   ```sh
   docker exec -it -u www-data rmarchiv_web_dev php /var/www/artisan security:registration-invite
   ```

   Adresse bei der Eingabeaufforderung eingeben, bewusste Bestätigung vor Ausgabe. Bei existierendem Konto auf bestehende Wiederherstellung verweisen. Den Code nicht in Shell-Argumente, Logs, Screenshots, Tickets oder Chats kopieren.
3. Den ausgegebenen Code privat ausschließlich an die geprüfte E-Mail-Adresse senden. URL des Formulars ohne Code: https://dev.rmarchiv.de/register?method=assisted. Kein Link mit Token im Querystring. Nutzer gibt selbst Benutzername, E-Mail, Passwort und Code ein.
4. Der Code ist einmalig und 24 Stunden gültig. Ist der Code abgelaufen, der Cache geleert oder die Registrierung nach Verbrauch gescheitert, Anfrage erneut prüfen und gegebenenfalls einen neuen Code ausstellen. Kein Klartextcode im persistenten Cache oder in Flash-Eingaben. Bei Verdacht auf Missbrauch keine weiteren Codes ausstellen. Codeausgabe ist ausschließlich zur privaten Zustellung bestimmt.

## Sicherheits- und Betriebsgrenzen

Beide Modi verwenden denselben POST-Registrierungsendpunkt mit CSRF, Honeypot und Honeytime, Validierung, gemeinsamem IP-Rate-Limit und transaktionaler sicherer Standardrollen-/Kontoinitialisierung. Expliziter Modus; gemischte Challenge-Felder nicht zulässig. Keine öffentliche Codeausgabe und keine automatische Mailzustellung. Einladung zufällig und an die Adresse gebunden; Prüfung und Verbrauch unter Cache-Lock, falscher Empfänger verbraucht nicht. Bei nicht verfügbarem Lock oder ungültigem Code kein Konto; nach Verbrauch auftretende Fehler erfordern neue geprüfte Einladung. Persistenter, vom CLI- und Webprozess gemeinsam verwendeter Cache mit Lock-Unterstützung ist zwingend; nicht mit flüchtigem Array-Cache im laufenden Betrieb. File-Cache nur bei tatsächlich gemeinsamem Dateisystem. Keine Migration, keine Produktionsfreigabe. DEV-Treiber: file, Mail log; keine realen Mails durch diese Funktion.

## Abnahme

DEV-Rendering, Sprach-/Theme-/Viewport-Prüfung und axe-Stichprobe bestanden; keine reale Einladung oder Kontoanlage auf DEV. Isolierte CI enthält echte synthetische Registrierung, falsche Empfängeradresse, Rollenprüfung und Feature-Negativfälle einschließlich Ablauf, Wiederverwendung, Honeypot und Rate-Limit. Die CI muss vollständig grün sein. Betreiber muss die manuelle Annahme, Prüfung und private Zustellung organisatorisch bestätigen und die Verantwortung dafür übernehmen, bevor der Ablauf als betriebsbereit gilt. Ein Betreiberprozess ist nicht durch einen Formular- oder Unit-Test nachgewiesen. Vollständige Screenreader- und Accessibility-Abnahme bleibt #549. #552 bis Nachweisen offen.

Rollback: gezielter Revert und view:clear; bestehender CAPTCHA-Pfad bleibt verfügbar. Keine Produktionsänderung.
