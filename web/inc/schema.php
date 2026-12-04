<?php
// Datenbanktabellen. install.php führt diese Befehle aus.
// Alle Befehle sind wiederholbar (IF NOT EXISTS).
return [
    "CREATE TABLE IF NOT EXISTS nutzer (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        email VARCHAR(190) NOT NULL,
        name VARCHAR(100) NOT NULL DEFAULT '',
        passwort VARCHAR(255) NULL,
        rolle ENUM('nutzer','admin') NOT NULL DEFAULT 'nutzer',
        gesperrt TINYINT(1) NOT NULL DEFAULT 0,
        sitzung_version INT UNSIGNED NOT NULL DEFAULT 1,
        erstellt DATETIME NOT NULL,
        letzter_login DATETIME NULL,
        UNIQUE KEY uq_email (email)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    "CREATE TABLE IF NOT EXISTS nutzer_faecher (
        nutzer_id INT UNSIGNED NOT NULL,
        fach VARCHAR(100) NOT NULL,
        PRIMARY KEY (nutzer_id, fach),
        CONSTRAINT fk_faecher_nutzer FOREIGN KEY (nutzer_id) REFERENCES nutzer(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    "CREATE TABLE IF NOT EXISTS tokens (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        nutzer_id INT UNSIGNED NOT NULL,
        hash CHAR(64) NOT NULL,
        zweck ENUM('einladung','reset') NOT NULL,
        ablauf DATETIME NOT NULL,
        erstellt DATETIME NOT NULL,
        UNIQUE KEY uq_hash (hash),
        CONSTRAINT fk_tokens_nutzer FOREIGN KEY (nutzer_id) REFERENCES nutzer(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    "CREATE TABLE IF NOT EXISTS freigaben (
        frage_id VARCHAR(80) NOT NULL,
        version INT UNSIGNED NOT NULL,
        status ENUM('entwurf','geprueft','verworfen') NOT NULL,
        geaendert DATETIME NOT NULL,
        PRIMARY KEY (frage_id, version)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    "CREATE TABLE IF NOT EXISTS meldungen (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        nutzer_id INT UNSIGNED NULL,
        frage_id VARCHAR(80) NOT NULL,
        version INT UNSIGNED NOT NULL,
        text TEXT NOT NULL,
        erstellt DATETIME NOT NULL,
        erledigt DATETIME NULL,
        KEY ix_frage (frage_id),
        CONSTRAINT fk_meldungen_nutzer FOREIGN KEY (nutzer_id) REFERENCES nutzer(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    "CREATE TABLE IF NOT EXISTS fortschritt (
        nutzer_id INT UNSIGNED NOT NULL,
        frage_id VARCHAR(80) NOT NULL,
        richtig INT UNSIGNED NOT NULL DEFAULT 0,
        falsch INT UNSIGNED NOT NULL DEFAULT 0,
        letzte TINYINT(1) NOT NULL,
        version INT UNSIGNED NOT NULL,
        geaendert DATETIME NOT NULL,
        PRIMARY KEY (nutzer_id, frage_id),
        CONSTRAINT fk_fortschritt_nutzer FOREIGN KEY (nutzer_id) REFERENCES nutzer(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    "CREATE TABLE IF NOT EXISTS login_versuche (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        schluessel CHAR(64) NOT NULL,
        zeit DATETIME NOT NULL,
        KEY ix_schluessel (schluessel, zeit)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    "CREATE TABLE IF NOT EXISTS vorschlaege (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        nutzer_id INT UNSIGNED NULL,
        fach VARCHAR(100) NOT NULL,
        einheit VARCHAR(150) NOT NULL DEFAULT '',
        frage TEXT NOT NULL,
        antwort TEXT NOT NULL,
        quelle VARCHAR(200) NOT NULL DEFAULT '',
        anmerkung TEXT NULL,
        status ENUM('offen','angenommen','abgelehnt') NOT NULL DEFAULT 'offen',
        begruendung VARCHAR(500) NOT NULL DEFAULT '',
        erstellt DATETIME NOT NULL,
        geaendert DATETIME NULL,
        KEY ix_status (status),
        CONSTRAINT fk_vorschlaege_nutzer FOREIGN KEY (nutzer_id) REFERENCES nutzer(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    "CREATE TABLE IF NOT EXISTS einstellungen (
        schluessel VARCHAR(50) NOT NULL PRIMARY KEY,
        wert VARCHAR(255) NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
];
