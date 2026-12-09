# Roadmap — vollständiger Umsetzungsplan

Stand 2026-12-02. 8 Phasen / 54 einzeln abnehmbare Pakete (52 ursprüngliche + 2 ausdrücklich gewünschte Event-/Contest-Pakete). Keine verbindlichen Termine oder Budgetannahmen. Reihenfolge nach Abhängigkeiten; bei blockierten Nachweisen unabhängige ursprüngliche Arbeit fortsetzen, siehe [ADR-0007](decisions/0007-pragmatic-program-scope.md). Paket- und Release-Abhängigkeiten für die Abnahme bleiben verbindlich. S/M/L/XL sind relative Aufwandsklassen, keine Dauerzusagen. Ein Paket kann intern in kleine Teilcommits zerlegt werden, aber bleibt IN_PROGRESS bis alle Kriterien erfüllt sind.

| Phase | Ziel | Pakete | Relativer Aufwand | Abhängigkeit |
|---|---|---:|---|---|
| 1 | [Stabilität und Sicherheit](phases/01-stability-security.md) | 8 | M–L | — |
| 2 | [UI und Navigation](phases/02-ui-navigation.md) | 5 | M–L | P01-08 |
| 3 | [Katalog und Suche](phases/03-discovery-search.md) | 6 | L | P02-05 |
| 4 | [Persönliche Bibliothek](phases/04-library.md) | 6 | L | P03-06 |
| 5 | [Digitale Archivierung](phases/05-preservation.md) | 7 | XL | P04-06 |
| 6 | [Administration](phases/06-administration.md) | 5 | L | P05-07 |
| 7 | [Community, Ressourcen und Events](phases/07-community-resources.md) | 10 | XL | P06-05 |
| 8 | [Player und Abschluss](phases/08-player-release.md) | 7 | XL | P07-08 |

## Paketregister
Status wird ausschließlich in [STATUS.md](STATUS.md) gepflegt. Die Phasendokumente enthalten detaillierte Umsetzung, Abnahme und Übergabe.

| ID | Arbeitspaket | Abhängigkeiten |
|---|---|---|
| P01-01 | [Test- und Build-Fundament](phases/01-stability-security.md) | — |
| P01-02 | [Zugriffsmatrix und zentrale Policies](phases/01-stability-security.md) | P01-01 |
| P01-03 | [HTTP-Verben und CSRF](phases/01-stability-security.md) | P01-02 |
| P01-04 | [Datei-, Upload- und Download-Sicherheit](phases/01-stability-security.md) | P01-02,P01-03 |
| P01-05 | [Sichtbarkeit, NSFW, OIDC und Session](phases/01-stability-security.md) | P01-02,P01-04 |
| P01-06 | [Fehlerseiten, HTTPS und SEO/Dev-Isolation](phases/01-stability-security.md) | P01-02 |
| P01-07 | [Performance- und Datenzugriffs-Baseline](phases/01-stability-security.md) | P01-01,P01-05,P01-06 |
| P01-08 | [Gate: stabile Grundlage](phases/01-stability-security.md) | P01-01,P01-02,P01-03,P01-04,P01-05,P01-06,P01-07 |
| P02-01 | [Design-Tokens und gemeinsame Komponenten](phases/02-ui-navigation.md) | P01-08 |
| P02-02 | [Header, Navigation und mobiler Aufbau](phases/02-ui-navigation.md) | P02-01 |
| P02-03 | [Startseite: Entdecken und personalisierte Widgets](phases/02-ui-navigation.md) | P02-01,P02-02 |
| P02-04 | [Einheitliche Detailseiten- und Formularmuster](phases/02-ui-navigation.md) | P02-01,P02-02 |
| P02-05 | [Gate: Design und Navigation](phases/02-ui-navigation.md) | P02-01,P02-02,P02-03,P02-04 |
| P03-01 | [Gemeinsame Katalog-Query und Filter](phases/03-discovery-search.md) | P02-05 |
| P03-02 | [Listen-/Kachelansicht und Entdeckungsfunktionen](phases/03-discovery-search.md) | P03-01 |
| P03-03 | [Globale Suche und Suchindex](phases/03-discovery-search.md) | P03-01 |
| P03-04 | [Spieledetail: Galerie und primäre Aktionen](phases/03-discovery-search.md) | P03-01,P02-04 |
| P03-05 | [Spieledetail: Kontext und Empfehlungen](phases/03-discovery-search.md) | P03-03,P03-04 |
| P03-06 | [Gate: Entdecken](phases/03-discovery-search.md) | P03-01,P03-02,P03-03,P03-04,P03-05 |
| P04-01 | [Bibliotheks-Datenmodell und Zustände](phases/04-library.md) | P03-06 |
| P04-02 | [Bibliotheks-UI und Detailintegration](phases/04-library.md) | P04-01 |
| P04-03 | [Sammlungen und öffentliche Listen](phases/04-library.md) | P04-01,P04-02 |
| P04-04 | [Spielzeit und Session-Vertrag](phases/04-library.md) | P04-01 |
| P04-05 | [Bibliothek mit Spielständen und Jahresrückblick](phases/04-library.md) | P04-02,P04-03,P04-04 |
| P04-06 | [Gate: persönliche Daten und Bibliothek](phases/04-library.md) | P04-01,P04-02,P04-03,P04-04,P04-05 |
| P05-01 | [Archivstatus und Provenienzmodell](phases/05-preservation.md) | P04-06 |
| P05-02 | [Integrität, Hashes und Duplikate](phases/05-preservation.md) | P05-01 |
| P05-03 | [Sichere Upload-Pipeline und Malware-Scan](phases/05-preservation.md) | P05-02,P01-04 |
| P05-04 | [Archiv-Inhaltsanalyse und Maker-Erkennung](phases/05-preservation.md) | P05-02,P05-03 |
| P05-05 | [Archivierungs-Dashboard und verschollene Spiele](phases/05-preservation.md) | P05-01,P05-02,P05-04 |
| P05-06 | [Versions- und Erhaltungshistorie](phases/05-preservation.md) | P05-01,P05-04,P05-05 |
| P05-07 | [Gate: Archivierung und Wiederherstellung](phases/05-preservation.md) | P05-01,P05-02,P05-03,P05-04,P05-05,P05-06 |
| P06-01 | [Admin-Architektur und Dashboard](phases/06-administration.md) | P05-07 |
| P06-02 | [Moderations- und Freigabe-Workflow](phases/06-administration.md) | P06-01 |
| P06-03 | [Katalogpflege, Bulk und Merge](phases/06-administration.md) | P06-01,P06-02 |
| P06-04 | [Audit, Systemstatus und Wiederherstellung](phases/06-administration.md) | P06-01,P06-02,P06-03 |
| P06-05 | [Gate: Administration](phases/06-administration.md) | P06-01,P06-02,P06-03,P06-04 |
| P07-01 | [Entwicklerprofile, Aliase und Teams](phases/07-community-resources.md) | P06-05 |
| P07-02 | [Entwickler-Netzwerk und historische Entdeckung](phases/07-community-resources.md) | P07-01 |
| P07-03 | [Ressourcen als Asset-Bibliothek inkl. Bewertungs-/Kommentarparität (#757)](phases/07-community-resources.md) | P06-05,P03-04,P03-05 |
| P07-04 | [Benachrichtigungen, Abos und Erwähnungen](phases/07-community-resources.md) | P06-05 |
| P07-05 | [Forum: Lesefluss, Entwürfe und Spielbezug](phases/07-community-resources.md) | P07-04,P03-03 |
| P07-06 | [Obyx, Auszeichnungen und Community-Anerkennung](phases/07-community-resources.md) | P07-01,P07-05,P05-05 |
| P07-07 | [Discord und externe Community-Integration](phases/07-community-resources.md) | P07-04,P07-05 |
| P07-09 | [Eventplattform: Sichtbarkeit, Organisation und Teilnahme](phases/07-community-resources.md) | P06-05,P07-04,P01-05 |
| P07-10 | [Contests, Game Jams und verknüpfte Spiele](phases/07-community-resources.md) | P07-09,P07-06,P03-04 |
| P07-08 | [Gate: Community und Ressourcen](phases/07-community-resources.md) | P07-01,P07-02,P07-03,P07-04,P07-05,P07-06,P07-07,P07-09,P07-10 |
| P08-01 | [Player-Shell und Kompatibilitätsmatrix](phases/08-player-release.md) | P07-08 |
| P08-02 | [Steuerung, Vollbild und mobile Nutzung](phases/08-player-release.md) | P08-01 |
| P08-03 | [Cloud-Spielstände und Wiederherstellung](phases/08-player-release.md) | P08-01,P04-05 |
| P08-04 | [Player und Bibliothek integrieren](phases/08-player-release.md) | P08-02,P08-03,P04-04 |
| P08-05 | [PWA und sichere Caching-Strategie](phases/08-player-release.md) | P08-04 |
| P08-06 | [Gesamtintegration, Performance und Betriebsdokumentation](phases/08-player-release.md) | P08-01,P08-02,P08-03,P08-04,P08-05 |
| P08-07 | [Gate: Release-Kandidat und Projektübergabe](phases/08-player-release.md) | P08-06 |

## Abdeckung der ursprünglichen Analyse

| Thema | Umsetzung |
|---|---|
| Startseite, Widgets, Historie, Zufall, Spieleempfehlungen | P02-03, P03-02/05 |
| Katalog, Mehrfachfilter, Grid/List, A–Z, Sortierung, gespeicherte Filter | P03-01/02 |
| Globale Suche, Tippfehler, Alias, Kategorien, Strg+K, Relevanz | P03-03, P07-01 |
| Detail, Screenshots, Versionen, Reviews, Share, Kompatibilität | P03-04/05, P05-06, P08-01 |
| Bibliothek, Status, Favoriten, Spielzeit, Notizen, Sammlungen, Jahresrückblick | P04-01 bis P04-06, P08-04 |
| Archivstatus, Hash, Duplikat, Originalname, Maker-Erkennung, Inhaltsverzeichnis, Provenienz, Webarchive, Virenscan, verlorene/wiedergefundene Spiele | P05-01 bis P05-07 |
| Admin, Filament-Option, Reports, Einreichung, Bulk, Merge, Audit, Wiederherstellung | P06-01 bis P06-05 |
| Entwicklerprofile, Alias, Teams, Chronologie, Claim, Netzwerk | P07-01/02 |
| Ressourcen, Animation, Zoom, Audio, Skripte, Lizenzen, Tools, getrennte Bewertungen und Kommentare (#757) | P07-03 |
| Forum, Nachrichten, Erwähnung, Abos, Reaktionen, Entwürfe, Spielekarten, ungelesen, Discord | P07-04/05/07 |
| Obyx und Qualitätsauszeichnungen | P07-06 |
| Events, Organisation, Teilnahme, Kalender, Galerie, verknüpfte Spiele, Contests und Platzierungen | P07-09/10 |
| Player, Kompatibilität, Touch, Gamepad, Spielzeit, Cloud-Saves, Backups, PWA | P08-01 bis P08-05 |
| UI, Navigation, Header, Themes, Lesbarkeit, Formulare, i18n, Accessibility | P02-01 bis P02-05 und alle UI-Pakete |
| 404, HTTPS, Canonical, Dev-Matomo, Methoden, Policies, Upload/Download, Ownership, NSFW, OIDC | P01-02 bis P01-06 |
| Tests, Abhängigkeiten, Build, DB, Performance, Query-Budgets, HTML-Größe | P01-01/07/08, P03-06, P08-06/07 |

## Nicht automatisch entschieden
Suchengine (TNTSearch/Meilisearch), Admin-Framework (Blade/Filament), Scanner-Runtime, Datenretention, öffentliche Sichtbarkeit bestehender Listen und Rechts-/Lizenzfragen sind explizite ADR-/Freigabepunkte. Keine kostenpflichtigen Dienste oder neue externe Datenübermittlungen ohne Freigabe. Die Vorschläge werden geprüft, nicht ungeprüft umgesetzt. Jede Abweichung vom Umfang mit Nutzerentscheidung und Alternativlösung dokumentieren.
