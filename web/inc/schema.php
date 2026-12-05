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

    // Spielstand: Spielname für die Rangliste (freiwillig), Tagesziel, richtige Antworten in Folge
    "CREATE TABLE IF NOT EXISTS spieler (
        nutzer_id INT UNSIGNED NOT NULL PRIMARY KEY,
        spielname VARCHAR(30) NULL,
        rangliste TINYINT(1) NOT NULL DEFAULT 0,
        tagesziel SMALLINT UNSIGNED NOT NULL DEFAULT 10,
        folge INT UNSIGNED NOT NULL DEFAULT 0,
        folge_best INT UNSIGNED NOT NULL DEFAULT 0,
        UNIQUE KEY uq_spielname (spielname),
        CONSTRAINT fk_spieler_nutzer FOREIGN KEY (nutzer_id) REFERENCES nutzer(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    // Punkte: pro Frage und Tag höchstens ein Eintrag (erste richtige Antwort). Bonus: frage_id beginnt mit #
    "CREATE TABLE IF NOT EXISTS punkte (
        nutzer_id INT UNSIGNED NOT NULL,
        frage_id VARCHAR(80) NOT NULL,
        tag DATE NOT NULL,
        fach VARCHAR(100) NOT NULL DEFAULT '',
        punkte SMALLINT UNSIGNED NOT NULL,
        zeit DATETIME NOT NULL,
        PRIMARY KEY (nutzer_id, frage_id, tag),
        KEY ix_tag (tag),
        CONSTRAINT fk_punkte_nutzer FOREIGN KEY (nutzer_id) REFERENCES nutzer(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    // Aktivität je Tag: Grundlage für Tagesziel und Lernserie
    "CREATE TABLE IF NOT EXISTS aktivitaet (
        nutzer_id INT UNSIGNED NOT NULL,
        tag DATE NOT NULL,
        beantwortet INT UNSIGNED NOT NULL DEFAULT 0,
        richtig INT UNSIGNED NOT NULL DEFAULT 0,
        ziel TINYINT(1) NOT NULL DEFAULT 0,
        PRIMARY KEY (nutzer_id, tag),
        CONSTRAINT fk_aktivitaet_nutzer FOREIGN KEY (nutzer_id) REFERENCES nutzer(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    "CREATE TABLE IF NOT EXISTS abzeichen (
        nutzer_id INT UNSIGNED NOT NULL,
        code VARCHAR(140) NOT NULL,
        erhalten DATETIME NOT NULL,
        PRIMARY KEY (nutzer_id, code),
        CONSTRAINT fk_abzeichen_nutzer FOREIGN KEY (nutzer_id) REFERENCES nutzer(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    // Verteiltes Wiederholen: Stufe 0–6 und Tag, an dem die Frage wieder fällig ist
    "CREATE TABLE IF NOT EXISTS wiederholung (
        nutzer_id INT UNSIGNED NOT NULL,
        frage_id VARCHAR(80) NOT NULL,
        stufe TINYINT UNSIGNED NOT NULL DEFAULT 0,
        faellig DATE NOT NULL,
        geaendert DATETIME NOT NULL,
        PRIMARY KEY (nutzer_id, frage_id),
        KEY ix_faellig (nutzer_id, faellig),
        CONSTRAINT fk_wiederholung_nutzer FOREIGN KEY (nutzer_id) REFERENCES nutzer(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    // Eigene Klausurtermine je Fach (für Countdown und Empfehlung fürs Tagesziel)
    "CREATE TABLE IF NOT EXISTS klausuren (
        nutzer_id INT UNSIGNED NOT NULL,
        fach VARCHAR(100) NOT NULL,
        datum DATE NOT NULL,
        PRIMARY KEY (nutzer_id, fach),
        CONSTRAINT fk_klausuren_nutzer FOREIGN KEY (nutzer_id) REFERENCES nutzer(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    // Erinnerung per Mail (freiwillig): Uhrzeit, seit wann eingeschaltet, Tag der letzten Mail
    "CREATE TABLE IF NOT EXISTS erinnerung (
        nutzer_id INT UNSIGNED NOT NULL PRIMARY KEY,
        aktiv TINYINT(1) NOT NULL DEFAULT 0,
        stunde TINYINT UNSIGNED NOT NULL DEFAULT 19,
        seit DATE NULL,
        letzte DATE NULL,
        CONSTRAINT fk_erinnerung_nutzer FOREIGN KEY (nutzer_id) REFERENCES nutzer(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    // Prüfer (Co-Admins): Wer darf in welchem Fach Fragen freigeben?
    "CREATE TABLE IF NOT EXISTS pruefer_faecher (
        nutzer_id INT UNSIGNED NOT NULL,
        fach VARCHAR(100) NOT NULL,
        PRIMARY KEY (nutzer_id, fach),
        CONSTRAINT fk_pruefer_nutzer FOREIGN KEY (nutzer_id) REFERENCES nutzer(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    // Protokoll der Freigaben: wer hat wann welchen Status gesetzt (für „freigegeben von …“)
    "CREATE TABLE IF NOT EXISTS pruefungen (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        frage_id VARCHAR(80) NOT NULL,
        version INT UNSIGNED NOT NULL,
        nutzer_id INT UNSIGNED NULL,
        status ENUM('entwurf','geprueft','verworfen') NOT NULL,
        erstellt DATETIME NOT NULL,
        KEY ix_frage (frage_id, version),
        CONSTRAINT fk_pruefungen_nutzer FOREIGN KEY (nutzer_id) REFERENCES nutzer(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
];
