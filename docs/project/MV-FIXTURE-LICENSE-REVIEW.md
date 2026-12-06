# MV-Fixture-Lizenzprüfung — #663/#675

Lizenzrecherche vom 06.12.2026. Nur öffentliche Metadaten und Lizenztexte geprüft, keine Spielarchive importiert. Betreiberentscheidung B. Vollständige Rechte für Code, Daten, Bilder, Audio, Fonts, Plugins, Engine und Libraries erforderlich.

- Offizieller MV CoreScript v1.3b, Commit 182e31449707ba7e406db0485c44c2a9d11e2dcd: MIT, KADOKAWA/YOJI OJIMA. https://github.com/rpgtkoolmv/corescript/blob/182e31449707ba7e406db0485c44c2a9d11e2dcd/LICENSE . Echte Engine, aber kein vollständiges Spiel. Bibliotheken und Notices separat prüfen.
- GameDev: The Beginning und HP Bar: https://github.com/yancharkin/game_jams/tree/a3c3ec739071ca285045025f9b619d17877a7193 und https://yancharkin.itch.io/gamedev-the-beginning . MIT für eigenen Code und CC BY-SA 4.0 für eigene Assets. Credits nennen YEP/GALV/SRD, zusätzlich Freesound und Manaspace bei GameDev. https://yanfly.moe/wiki/Yanfly schränkt Redistribution außerhalb von Spielen ein. Rechtekette für CI-Repaket offen.
- Hollow Mind: https://bertobytes.itch.io/hollow-mind . MPL 2.0 Code, CC BY 4.0 Assets laut Autoren-Seite. Kein komponentengenauer Herkunfts-/Lizenznachweis für Desktop-ZIP, Engine, Fonts/Plugins/RTP oder MPL-Quellenpflicht. Bester fremder Klärungskandidat, noch keine Freigabe.
- Another Lux: https://doubledandev.itch.io/another-lux . MIT/CC0-Metadaten, zugleich SRD-Plugin, Time Fantasy und RPG-Maker-Musik genannt. https://finalbossblues.itch.io/tf-rpg-charactersprites-1/comments?after=29 dokumentiert Einschränkung direkter Weitergabe. Paket nicht als vollständig CC0 verifiziert.
- Mighty Games MV: https://kingpin-rbd.itch.io/mighty-games . MIT/CC BY 4.0 Metadaten, kostenpflichtig mit Mighty Mouse, dessen eigene Bedingungen unter https://kingpin-rbd.itch.io/rmmv-script-mighty-mouse abweichen. Kein Kauf.
- Phoria (Game Jam): https://nonbinarystelle.itch.io/phoriaold . MIT/CC BY-SA 4.0 Metadaten, Autor meldet Verlust der Projektquellen, kein komponentengenauer Nachweis.
- The Basement: https://github.com/fluxrider/The_Basement/tree/0aea82564bf84299441c6b285e04977f5f11a68a . MIT Repo, keine getrennte Assetlizenz. Inside_A1.png, Window.png, IconSet.png und Battle1.m4a deuten auf Defaultmaterial, Herkunft nicht verifiziert.
- Second Arrival: https://github.com/jefanko/second-arrival/blob/2c78a48b642c88be7852b00e7255fa2f11fb71f9/README.md . MIT Repo, Autor nennt ausschließlich Defaultassets und -plugins.
- Oasis-game: https://github.com/atillagallio/Oasis-game/tree/cb07cd1bf39406400ecd32e8c3c115a1987d8e45 . MIT Repo, Defaultmaterial-Verdachtsfälle und Fremdmusik, kein separates vollständiges Lizenzinventar.
- Pokémon Essentials MV: https://github.com/pokemon-essentials/pokemon-essentials/tree/99836e294e588411d44131e4ae878466d5fbbd3a . MIT Repo, Pokémon-IP und externe fehlende Grafiken, kein geeigneter Rechte-/Reproduzierbarkeitsnachweis.
- SRPGcore: https://github.com/RyanBram/SRPGcore . MIT Pluginprojekt, kein vollständiges eigenständig weiterverteilbares MV-Spiel.
- RPG Reactor: https://github.com/Psychronic-Games/RPGReactor . MIT, eigener Runtime-Kern, kein Nachweis echter MV-Engine.

Offizielle MV-EULA https://www.rpgmakerweb.com/eula (MV Game Distribution Terms Art. 2–3): Company Materials nur im Rahmen der eingeräumten Rechte, nicht frei extrahieren/weitergeben. Nicht gleichbedeutend mit einem allgemeinen Verbot legitimer fertiger Spielverteilung.

Marcel: B1 neues kleines RTP-freies Testspiel mit offizieller MIT-MV-Engine, originalen Testdaten und eigenen Grafiken, keine Fremdplugins, genaue Bibliotheks-/Lizenz-/Hash-Inventur vor Import. B2 Hollow Mind nach vollständigem Rechte-/Datei-/Quellnachweis des Autors. B3 GameDev/HP Bar nur nach sämtlichen Drittkomponenten-Nachweisen oder rechtsgeklärtem bereinigten Build. Keine Auswahl erzwingen, #663/#675 bleiben offen bis Freigabe und tatsächlicher Abnahme. MV bleibt aus, #468 bleibt unabhängige Freigabegrenze.

## Abnahme vor Import

- Exakte Upstream-Revision bzw. Release, SHA-256 aller tatsächlich verwendeten Bytes, vollständige Drittanbieter-Notices, Herkunft/Urheber/Lizenz pro Komponente, keine stillen Lizenzannahmen. Nicht benötigte Dateien nicht importieren. Auch bei Eigenfixture Copyright-/Lizenzentscheidung für neu verfasste Daten und Assets dokumentieren.
- Originale MV-CoreScript-Laufzeit mit echten SceneManager/Graphics/DataManager/StorageManager/JsonEx/LZString und normalen New Game/Save/Continue-Journeys, keine Simulation dieser Engine-APIs. Nur lesend verifizierte öffentliche Quellen bis zur Rechteklärung. Bei fehlender eindeutiger Lizenz oder ungeklärter Abhängigkeit fail closed.
- Nur isolierte CI mit zwei Konten, echtem Chromium, gepinntem TLS und Loopback-Egress-Grenze. Track OFF: null Requests und Credits. Track ON: echter Input, Frames, Heartbeat und terminale Receipts, exakte account/version-gebundene Saves/Load sowie DB-Cleanup. Zusätzlich #662 native Tab-Schließung und Laufzeitabbruch getrennt belegen. Keine Logs mit Capabilities. Kein DEV- oder PROD-Spielstart, keine Flagaktivierung; #468/ADR-0004 bleibt separat.
