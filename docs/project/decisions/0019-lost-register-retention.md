# ADR-0019 — Aufbewahrung von Wiederfundhinweisen und Moderationszuordnungen

Status: Accepted (13.12.2026), Betreiber Marcel: "Dein Vorschlag klingt gut. Bitte weiter" als Antwort auf 90 Tage für Hinweise nach Abschluss einer Suche und zwölf Monate für Moderationszuordnungen (#872). Bezug #420, #874, ADR-0015. Freigabe zur schrittweisen Implementierung, keine Live-Migration oder Produktionsaktivierung.

## Vertrag

- Hinweistext und persönliche Zuordnung 90 Tage nach Abschluss des jeweiligen Suchzyklus redigieren (Text leer, submitted_by NULL). Strukturzeile, Ereignisse und Belegverknüpfungen bleiben erhalten. Moderationszuordnung 12 Kalendermonate nach Abschluss des jeweiligen Zyklus entfernen (actor_id, proposed_by, reviewed_by NULL). Kein Löschen fremder Quellen, Originaldateien, weiterer P04-Daten oder Historienzeilen.
- Technische konservative Festlegung: ein Zyklus endet mit rejected/withdrawn/recovered. Für pending zählt das unmittelbar folgende rejected/withdrawn oder das nach unmittelbar folgendem searching eintretende recovered/withdrawn. Für searching und verknüpfte Hinweise/Reviews zählt genau die unmittelbar folgende recovered/withdrawn-Revision. Kein Überspringen fehlender Revisionen, kein Rückgriff auf das Alter des Spiels oder einen anderen Zyklus. Offene oder nicht eindeutig zuordenbare Vorgänge nicht automatisch bereinigen. Eine spätere neue Suche setzt die alte abgeschlossene Frist nicht zurück. Zeitpunkte müssen chronologisch plausibel sein.
- Ausführung tageweise im bestehenden Europe/Berlin-Wandzeitvertrag: exklusiv vor Mitternacht des Stichtages minus 90 Kalendertage bzw. minus zwölf Kalendermonate ohne Monatsüberlauf. Dadurch keine vorzeitige Bereinigung und bis zu einem zusätzlichen Kalendertag Verzögerung. Keine ungenehmigte Frist für andere Datenarten. Dokumentierte notwendige Aufbewahrungsausnahmen bzw. aktive Fälle bleiben Gegenstand einer separaten betrieblichen Prüfung, nicht einer heimlichen Verlängerung.
- Die vorhandenen unabhängigen Attributions-/Hint-Gates gelten unverändert: sobald ein erforderlicher Hinweis oder Actor-Beleg redigiert wird, entfällt die bisherige öffentliche Wiederfundbestätigung. Keine automatische Wiederfreigabe. Diese konservative technische Konsequenz wurde im #872-Vorschlag offengelegt. Kein Ersatz durch eine unbelegte Aussage, keine neue öffentliche Historie.
- Eigene Erasure bleibt unverändert früher möglich. P04-Selbsterasure umfasst eigene Hinweistexte, physische Kontolöschung nur im isolierten bisherigen Pfad. Retention ist enger als P04, darf nicht als vollständiger Account-Tombstone implementiert werden.

## Restore und Aktivierung

Vor destruktiver Implementierung/Freigabe: atomarer minimaler Retention-Tombstone mit genauer Zeilen-/Identitätsbindung, unabhängiger aktueller authentifizierter Head außerhalb älterer Sicherungen gemäß ADR-0015, replay auch wenn der Abschluss im älteren Backup fehlt, Schutz gegen ID-Reuse/Replay und keine Löschung neuer oder fremder Daten. Ohne Nachweis keine Bereinigung und keine Restore-Promotion. Kein Zurückspielen gelöschter Texte. Retention-Assessment und Kandidatenvorschau sind rein lesend. Scheduler/Live-Aktivierung erst nach getrennt geprüfter Lösch- und Restore-Implementierung, Ausnahme-/Betriebsverfahren und Betreiberabnahme. Backup-Aufbewahrung aus ADR-0015 bleibt unverändert.

## Abnahme/Rückrolle

Isolierte Tests der Fristen, exakten Revisionsgrenzen, Neuöffnung, alten aktiven Fälle, Monats-/Jahresgrenzen, redigierten/inkonsistenten Zeilen und vollständiger Fremddaten. Retention-Write, atomare Evidenz, Absturz-/Parallelitäts- und echter Restore-Nachweis als separate Arbeitspakete. Bei Fehler Flag aus und Quarantäne; keine Umkehr durch Wiederherstellung redigierter Daten.
