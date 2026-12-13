<?php

return [
    'title' => 'Meine gesamten Bibliotheksdaten',
    'scope' => 'Bibliothek, Sammlungen und ihre Anhänge, Spielzeiten, Einwilligung und gespeicherte Spielstände. Dein Konto und andere Beiträge bleiben erhalten.',
    'export' => 'P04-Daten exportieren',
    'format' => 'Die NDJSON-Datei enthält pro Zeile einen Datensatz. Binärdaten sind verlustfrei als Base64 kodiert; fehlende oder nicht lesbare Anhänge werden gekennzeichnet. Der Export ist kein atomarer Schnappschuss. Bewahre ihn vertraulich auf.',
    'backup' => 'Die Löschung betrifft aktive Serverdaten. Ältere Sicherungen, bereits heruntergeladene Kopien und lokale Browser-Spielstände können weiterhin existieren. Eine Wiederherstellung muss Löschungen berücksichtigen; eine sofortige Löschung aus allen Backups wird nicht zugesichert.',
    'resource_favorites' => 'Soweit vorhanden, enthält der Export deine privaten Ressourcenfavoriten mit Ressourcen-ID und Speicherdatum. Die P04-Löschung entfernt auch diese Favoriten; die Ressourcen selbst bleiben erhalten.',
    'resource_collections' => 'Soweit vorhanden, enthält der Export auch deine privaten Ressourcensammlungen mit Namen und Zuordnungen. Die P04-Löschung entfernt diese Sammlungen und Zuordnungen, nicht die Ressourcen selbst.',
    'lost_game_export' => 'Soweit vorhanden, enthält der Export auch deine eigenen Wiederfundhinweise und dir zugeordnete Moderationsaktionen. Private Quellen und Hinweise anderer Personen sind ausgeschlossen. Die P04-Löschung entfernt deine Hinweistexte und deren persönliche Zuordnung. Verknüpfte Historienzeilen bleiben ohne Text und Zuordnung erhalten. Moderationsaktionen sind davon noch ausgenommen; wende dich dafür an den Betreiber.',
    'erase' => 'Alle P04-Daten löschen',
    'warning' => 'Dies entfernt auch öffentliche eigene Sammlungen, ihre Inhalte, eigene gespeicherte Anhänge und alle Server-Spielstände. Beende laufende Player und schließe andere Bearbeitungsfenster vorher. Die Community-Spielzeit-Einwilligung wird widerrufen.',
    'retry' => 'Bei einem Fehler können Datenbankeinträge bereits gelöscht sein, während einzelne Dateien noch bereinigt werden müssen. Lade die Seite neu und wiederhole die Löschung. Wende dich bei anhaltenden Fehlern an den Betreiber.',
    'confirm' => 'Ich bestätige die dauerhafte Löschung dieser Daten.',
    'erased' => 'Die P04-Daten wurden aus dem aktiven Speicher entfernt.',
    'suspended' => 'Datenauskunft oder Löschung trotz Kontosperre: Kontaktiere den Betreiber unter webmaster@rmarchiv.de. Sende keine Passwörter oder Spielstände per E-Mail.',
    'legacy' => 'Historische öffentliche Dateien ohne eindeutige Eigentümerzuordnung und widersprüchliche Zuordnungen erfordern eine Prüfung durch den Betreiber. Sie werden nicht automatisch einer Person zugerechnet.',
    'barrier' => 'Technisch notwendige Sperrwerte und der Widerruf der Einwilligung bleiben erhalten, damit alte Spielzeit-Anfragen nicht erneut wirksam werden.',
    'failed' => 'Die Löschung konnte nicht vollständig bestätigt werden. Prüfe den aktuellen Export und wiederhole die Löschung bei Bedarf. Bei anhaltenden Fehlern kontaktiere den Betreiber.',
];
