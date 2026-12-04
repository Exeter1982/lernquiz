<?php
// Vorlage für die Einstellungen.
// Auf dem Webspace nach inc/config.php kopieren und ausfüllen.
// config.php gehört NIE ins Repository (steht in .gitignore).
return [
    // MySQL/MariaDB-Datenbank aus dem Netcup-Kundenpanel (Webhosting → Datenbanken)
    'db_host'     => 'localhost',
    'db_name'     => 'DATENBANKNAME',
    'db_benutzer' => 'DATENBANKBENUTZER',
    'db_passwort' => 'DATENBANKPASSWORT',

    // Vollständige Adresse der App mit Schrägstrich am Ende.
    // Daraus werden die Einladungslinks gebaut.
    'basis_url'   => 'https://sr-gesundheit.de/lernquiz/',

    // Einladungen, „Passwort vergessen“ und Erinnerungen per Mail verschicken (PHP mail()).
    // false: Du kopierst die Links im Admin-Bereich und gibst sie selbst weiter. Erinnerungen gibt es dann nicht.
    'mail_aktiv'    => false,
    'mail_absender' => 'lernquiz@sr-gesundheit.de',

    // Schlüssel für die Ersteinrichtung (install.php). Beliebigen langen Text eintragen,
    // bei der Einrichtung einmal eingeben. Danach auf '' setzen: install.php ist dann gesperrt.
    'install_schluessel' => '',

    // Gültigkeit der Links in Stunden
    'einladung_stunden' => 24 * 14,
    'reset_stunden'     => 24,
];
