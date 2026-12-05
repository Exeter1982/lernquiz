<?php
// Lernquiz: gemeinsamer Kern für alle Seiten.
// Enthält Konfiguration, Datenbank, Sitzung, Anmeldung, CSRF-Schutz, Links, Mail, Fragen und Layout.
declare(strict_types=1);

const LQ_FAECHER_STANDARD = [
    'Chemie', 'Lebensmittellehre (pflanzlich)', 'Lebensmittellehre (tierisch)', 'Lebensmitteltechnik',
    'Haushaltswissenschaften', 'BWL', 'Psychologie', 'Kommunizieren und Beraten',
];
// Symbol je Fach: auf den Fachkarten, in jeder Frage und in der Rangliste
const LQ_SYMBOLE = [
    'Chemie' => '🧪', 'Lebensmittellehre (pflanzlich)' => '🥕', 'Lebensmittellehre (tierisch)' => '🐄',
    'Lebensmitteltechnik' => '⚙️', 'Haushaltswissenschaften' => '🏠', 'BWL' => '📈', 'Psychologie' => '🧠',
    'Kommunizieren und Beraten' => '💬',
];
const LQ_MIN_PASSWORT = 10;
const LQ_SITZUNG_TAGE = 30;
const LQ_SCHEMA_VERSION = 5; // bei neuen Tabellen erhöhen, sie werden dann automatisch angelegt

date_default_timezone_set('Europe/Berlin');
mb_internal_encoding('UTF-8');
ini_set('display_errors', '0');

lq_sicherheitsheader();

/* ---------- Konfiguration und Datenbank ---------- */

function lq_config(): array
{
    static $c = null;
    if ($c === null) {
        $datei = __DIR__ . '/config.php';
        if (!is_file($datei)) {
            lq_fehlerseite('Noch nicht eingerichtet', 'Die Datei inc/config.php fehlt. Kopiere inc/config.beispiel.php nach inc/config.php und trage die Datenbankdaten ein.');
        }
        $geladen = require $datei;
        $c = (is_array($geladen) ? $geladen : []) + [
            'db_host' => 'localhost', 'db_name' => '', 'db_benutzer' => '', 'db_passwort' => '',
            'basis_url' => '', 'mail_aktiv' => false, 'mail_absender' => '', 'install_schluessel' => '',
            'einladung_stunden' => 24 * 14, 'reset_stunden' => 24,
        ];
    }
    return $c;
}

function lq_db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = lq_config();
        try {
            $pdo = new PDO(
                'mysql:host=' . $c['db_host'] . ';dbname=' . $c['db_name'] . ';charset=utf8mb4',
                (string)$c['db_benutzer'],
                (string)$c['db_passwort'],
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );
        } catch (PDOException $e) {
            error_log('Lernquiz: Datenbank nicht erreichbar: ' . $e->getMessage());
            lq_fehlerseite('Datenbank nicht erreichbar', 'Bitte die Datenbankdaten in inc/config.php prüfen.');
        }
    }
    return $pdo;
}

function lq_abfrage(string $sql, array $werte = []): PDOStatement
{
    $st = lq_db()->prepare($sql);
    $st->execute($werte);
    return $st;
}

function lq_jetzt(int $plusSekunden = 0): string
{
    return date('Y-m-d H:i:s', time() + $plusSekunden);
}

function lq_datum(?string $wert, bool $mitZeit = true): string
{
    if (!$wert) {
        return '–';
    }
    $t = strtotime($wert);
    return $t ? date($mitZeit ? 'd.m.Y, H:i' : 'd.m.Y', $t) : '–';
}

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function lq_email_normal(string $email): string
{
    return mb_strtolower(trim($email));
}

function lq_email_gueltig(string $email): bool
{
    return strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/* ---------- Pfade und Links ---------- */

// Pfad der App auf dem Server, z. B. "/lernquiz/". Funktioniert auch aus admin/ heraus.
function lq_basis_pfad(): string
{
    static $p = null;
    if ($p === null) {
        $skript = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
        $datei = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: '';
        $wurzel = realpath(__DIR__ . '/..') ?: '';
        $rel = ($wurzel !== '' && strpos($datei, $wurzel) === 0) ? str_replace('\\', '/', substr($datei, strlen($wurzel))) : '';
        if ($rel !== '' && substr($skript, -strlen($rel)) === $rel) {
            $p = substr($skript, 0, strlen($skript) - strlen($rel)) . '/';
        } else {
            $p = rtrim(dirname($skript), '/') . '/';
            $p = preg_replace('~admin/$~', '', $p);
        }
    }
    return $p;
}

function lq_url(string $ziel = ''): string
{
    return lq_basis_pfad() . $ziel;
}

function lq_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443')
        || (strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

// Vollständiger Link für Einladungen und Mails
function lq_absolut(string $ziel): string
{
    $basis = trim((string)lq_config()['basis_url']);
    if ($basis === '' && PHP_SAPI === 'cli') {
        // Kommandozeile (cron.php) kennt keine Adresse: die zuletzt im Admin-Bereich gesehene nehmen
        $basis = lq_einstellung('basis_url_gemerkt');
    }
    if ($basis === '') {
        $host = preg_replace('/[^A-Za-z0-9.:\-\[\]]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
        $basis = (lq_https() ? 'https://' : 'http://') . $host . lq_basis_pfad();
    }
    return rtrim($basis, '/') . '/' . $ziel;
}

function lq_weiter(string $ziel): void
{
    header('Location: ' . $ziel, true, 303);
    exit;
}

/* ---------- Sicherheit ---------- */

function lq_sicherheitsheader(): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'; object-src 'none'");
    header('Cache-Control: no-store, private');
}

function lq_sitzung_starten(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    // Eigener Ordner für Sitzungsdateien, damit der Server sie nicht nach 24 Minuten aufräumt
    $ordner = __DIR__ . '/../daten/sitzungen';
    if (is_dir($ordner) || @mkdir($ordner, 0700, true)) {
        if (is_writable($ordner)) {
            session_save_path($ordner);
            ini_set('session.gc_probability', '1');
            ini_set('session.gc_divisor', '100');
        }
    }
    $sicher = lq_https() || stripos((string)lq_config()['basis_url'], 'https://') === 0;
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', (string)(LQ_SITZUNG_TAGE * 86400));
    session_name($sicher ? '__Host-lernquiz' : 'lernquiz');
    session_set_cookie_params([
        'lifetime' => LQ_SITZUNG_TAGE * 86400,
        'path' => $sicher ? '/' : lq_basis_pfad(),
        'secure' => $sicher,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function lq_csrf(): string
{
    lq_sitzung_starten();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function lq_csrf_feld(): string
{
    return '<input type="hidden" name="csrf" value="' . h(lq_csrf()) . '">';
}

function lq_csrf_ok(): bool
{
    $t = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF'] ?? '');
    return is_string($t) && $t !== '' && hash_equals(lq_csrf(), $t);
}

function lq_csrf_pruefen(): void
{
    if (!lq_csrf_ok()) {
        lq_fehlerseite('Sitzung abgelaufen', 'Bitte die Seite neu laden und es noch einmal versuchen.', 400);
    }
}

function lq_ist_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

// Bremse gegen Passwort-Raten: zählt Fehlversuche je Schlüssel (IP oder Adresse)
function lq_bremse_aktiv(string $art, string $wert, int $max, int $minuten): bool
{
    $n = (int)lq_abfrage(
        'SELECT COUNT(*) FROM login_versuche WHERE schluessel = ? AND zeit > ?',
        [hash('sha256', $art . '|' . $wert), lq_jetzt(-60 * $minuten)]
    )->fetchColumn();
    return $n >= $max;
}

function lq_bremse_merken(string $art, string $wert): void
{
    lq_abfrage('INSERT INTO login_versuche (schluessel, zeit) VALUES (?, ?)', [hash('sha256', $art . '|' . $wert), lq_jetzt()]);
    if (random_int(1, 50) === 1) {
        lq_abfrage('DELETE FROM login_versuche WHERE zeit < ?', [lq_jetzt(-2 * 86400)]);
    }
}

function lq_bremse_loeschen(string $art, string $wert): void
{
    lq_abfrage('DELETE FROM login_versuche WHERE schluessel = ?', [hash('sha256', $art . '|' . $wert)]);
}

function lq_ip(): string
{
    return (string)($_SERVER['REMOTE_ADDR'] ?? '');
}

/* ---------- Nutzer und Anmeldung ---------- */

function lq_faecher(): array
{
    $tb = lq_fragen_daten()['teilbereiche'] ?? null;
    return is_array($tb) && $tb ? array_values($tb) : LQ_FAECHER_STANDARD;
}

function lq_symbol(string $fach): string
{
    return LQ_SYMBOLE[$fach] ?? '📘';
}

function lq_faecher_von(int $nutzerId): array
{
    $alle = lq_faecher();
    $hat = lq_abfrage('SELECT fach FROM nutzer_faecher WHERE nutzer_id = ?', [$nutzerId])->fetchAll(PDO::FETCH_COLUMN);
    return array_values(array_filter($alle, fn($f) => in_array($f, $hat, true)));
}

// Fächer, in denen ein Nutzer als Prüfer (Co-Admin) Fragen freigeben darf
function lq_pruef_faecher_von(int $nutzerId): array
{
    $hat = lq_abfrage('SELECT fach FROM pruefer_faecher WHERE nutzer_id = ?', [$nutzerId])->fetchAll(PDO::FETCH_COLUMN);
    return array_values(array_filter(lq_faecher(), fn($f) => in_array($f, $hat, true)));
}

// Der angemeldete Nutzer oder null. Prüft bei jedem Aufruf die Datenbank:
// gesperrte oder entfernte Nutzer sind sofort abgemeldet.
function lq_nutzer(bool $neuLaden = false): ?array
{
    static $cache = false;
    if ($cache !== false && !$neuLaden) {
        return $cache;
    }
    lq_sitzung_starten();
    $cache = null;
    $id = (int)($_SESSION['nid'] ?? 0);
    if ($id > 0) {
        $u = lq_abfrage('SELECT * FROM nutzer WHERE id = ?', [$id])->fetch();
        if ($u && !(int)$u['gesperrt'] && $u['passwort'] !== null && (int)$u['sitzung_version'] === (int)($_SESSION['sv'] ?? -1)) {
            lq_schema_aktualisieren();
            $u['admin'] = $u['rolle'] === 'admin';
            $u['faecher'] = $u['admin'] ? lq_faecher() : lq_faecher_von((int)$u['id']);
            $u['pruefen'] = $u['admin'] ? lq_faecher() : lq_pruef_faecher_von((int)$u['id']);
            $cache = $u;
        } else {
            lq_abmelden();
        }
    }
    return $cache;
}

// Legt neue Tabellen aus inc/schema.php an, wenn die Datenbank älter ist als der Code
function lq_schema_aktualisieren(): void
{
    if ((int)lq_einstellung('schema_version', '1') >= LQ_SCHEMA_VERSION) {
        return;
    }
    foreach (require __DIR__ . '/schema.php' as $sql) {
        lq_db()->exec($sql);
    }
    lq_einstellung_setzen('schema_version', (string)LQ_SCHEMA_VERSION);
}

function lq_anmelden(array $u): void
{
    lq_sitzung_starten();
    session_regenerate_id(true);
    $_SESSION['nid'] = (int)$u['id'];
    $_SESSION['sv'] = (int)$u['sitzung_version'];
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    lq_abfrage('UPDATE nutzer SET letzter_login = ? WHERE id = ?', [lq_jetzt(), $u['id']]);
    lq_nutzer(true);
}

function lq_abmelden(): void
{
    lq_sitzung_starten();
    $flash = $_SESSION['flash'] ?? [];
    $_SESSION = ['flash' => $flash];
    session_regenerate_id(true);
}

function lq_login_noetig(): array
{
    $u = lq_nutzer();
    if (!$u) {
        lq_weiter(lq_url('login.php'));
    }
    return $u;
}

function lq_admin_noetig(): array
{
    $u = lq_login_noetig();
    if (!$u['admin']) {
        lq_fehlerseite('Kein Zugriff', 'Dieser Bereich ist nur für den Admin.', 403);
    }
    return $u;
}

// Admin oder Prüfer mit mindestens einem Fach
function lq_pruefer_noetig(): array
{
    $u = lq_login_noetig();
    if (!$u['pruefen']) {
        lq_fehlerseite('Kein Zugriff', 'Dieser Bereich ist nur für den Admin und für Prüfer.', 403);
    }
    return $u;
}

function lq_passwort_pruefen(string $pw, string $wdh): ?string
{
    if (mb_strlen($pw) < LQ_MIN_PASSWORT) {
        return 'Das Passwort muss mindestens ' . LQ_MIN_PASSWORT . ' Zeichen lang sein.';
    }
    if (strlen($pw) > 200) {
        return 'Das Passwort ist zu lang (höchstens 200 Zeichen).';
    }
    if ($pw !== $wdh) {
        return 'Die beiden Passwörter stimmen nicht überein.';
    }
    return null;
}

/* ---------- Einladungs- und Reset-Links ---------- */

// Erzeugt einen neuen Link. Alte Links des Nutzers werden ungültig.
// In der Datenbank liegt nur der Hash, der Link selbst ist nur dieses eine Mal bekannt.
function lq_link_erzeugen(int $nutzerId, string $zweck): string
{
    $c = lq_config();
    $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    $stunden = (int)($zweck === 'einladung' ? $c['einladung_stunden'] : $c['reset_stunden']);
    lq_abfrage('DELETE FROM tokens WHERE nutzer_id = ?', [$nutzerId]);
    lq_abfrage(
        'INSERT INTO tokens (nutzer_id, hash, zweck, ablauf, erstellt) VALUES (?, ?, ?, ?, ?)',
        [$nutzerId, hash('sha256', $token), $zweck, lq_jetzt(max(1, $stunden) * 3600), lq_jetzt()]
    );
    return lq_absolut('passwort.php?t=' . $token);
}

function lq_link_finden(string $token): ?array
{
    if (!preg_match('/^[A-Za-z0-9_-]{40,60}$/', $token)) {
        return null;
    }
    $t = lq_abfrage(
        'SELECT t.zweck, t.ablauf, n.* FROM tokens t JOIN nutzer n ON n.id = t.nutzer_id WHERE t.hash = ? AND t.ablauf > ?',
        [hash('sha256', $token), lq_jetzt()]
    )->fetch();
    return ($t && !(int)$t['gesperrt']) ? $t : null;
}

function lq_mail_moeglich(): bool
{
    $c = lq_config();
    return !empty($c['mail_aktiv']) && lq_email_gueltig(trim((string)$c['mail_absender']));
}

// $zusatz: weitere Kopfzeilen, z. B. ['List-Unsubscribe' => '<https://…>']
function lq_mail(string $an, string $betreff, string $text, array $zusatz = []): bool
{
    $c = lq_config();
    $absender = trim((string)$c['mail_absender']);
    if (!lq_mail_moeglich() || !lq_email_gueltig($an)) {
        return false;
    }
    $kopf = "From: Lernquiz <$absender>\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit";
    foreach ($zusatz as $name => $wert) {
        $kopf .= "\r\n" . preg_replace('/[^A-Za-z-]/', '', (string)$name) . ': ' . str_replace(["\r", "\n"], '', (string)$wert);
    }
    return @mail($an, mb_encode_mimeheader($betreff, 'UTF-8'), $text, $kopf, '-f' . $absender);
}

function lq_link_mailen(array $nutzer, string $link, string $zweck): bool
{
    $hallo = trim((string)$nutzer['name']) !== '' ? 'Hallo ' . trim((string)$nutzer['name']) . ',' : 'Hallo,';
    if ($zweck === 'einladung') {
        $betreff = 'Einladung zum Lernquiz';
        $text = "$hallo\n\ndu wurdest zum Lernquiz eingeladen. Über diesen Link legst du dein Passwort fest:\n\n$link\n\n"
            . 'Der Link ist ' . lq_dauer((int)lq_config()['einladung_stunden']) . " gültig und funktioniert nur einmal.\n";
    } else {
        $betreff = 'Neues Passwort für das Lernquiz';
        $text = "$hallo\n\nüber diesen Link legst du ein neues Passwort fest:\n\n$link\n\n"
            . 'Der Link ist ' . lq_dauer((int)lq_config()['reset_stunden']) . " gültig und funktioniert nur einmal.\n"
            . "Hast du das nicht angefordert, kannst du diese Mail ignorieren.\n";
    }
    return lq_mail((string)$nutzer['email'], $betreff, $text);
}

function lq_dauer(int $stunden): string
{
    if ($stunden >= 48 && $stunden % 24 === 0) {
        return ($stunden / 24) . ' Tage';
    }
    return $stunden === 1 ? '1 Stunde' : $stunden . ' Stunden';
}

/* ---------- Einstellungen ---------- */

function lq_einstellung(string $schluessel, string $standard = ''): string
{
    $w = lq_abfrage('SELECT wert FROM einstellungen WHERE schluessel = ?', [$schluessel])->fetchColumn();
    return $w === false ? $standard : (string)$w;
}

function lq_einstellung_setzen(string $schluessel, string $wert): void
{
    lq_abfrage('INSERT INTO einstellungen (schluessel, wert) VALUES (?, ?) ON DUPLICATE KEY UPDATE wert = VALUES(wert)', [$schluessel, $wert]);
}

function lq_entwuerfe_sichtbar(): bool
{
    return lq_einstellung('entwuerfe_sichtbar', '1') === '1';
}

/* ---------- Fragen ---------- */

// Fragen aus daten/fragen.json.php (erzeugt von werkzeuge/baue_app.py).
// Die Datei beginnt mit einer PHP-Zeile, die sofort beendet: Im Browser aufgerufen, kommt nichts zurück.
function lq_fragen_daten(): array
{
    static $d = null;
    if ($d === null) {
        $datei = __DIR__ . '/../daten/fragen.json.php';
        $roh = is_file($datei) ? (string)file_get_contents($datei) : '';
        $p = strpos($roh, "\n");
        $j = $p === false ? null : json_decode(substr($roh, $p + 1), true);
        $d = is_array($j) && isset($j['fragen']) && is_array($j['fragen']) ? $j : ['stand' => '', 'fragen' => []];
    }
    return $d;
}

// Freigaben des Admins: "id|version" => entwurf/geprueft/verworfen
function lq_freigaben(): array
{
    $m = [];
    foreach (lq_abfrage('SELECT frage_id, version, status FROM freigaben')->fetchAll() as $r) {
        $m[$r['frage_id'] . '|' . $r['version']] = $r['status'];
    }
    return $m;
}

// Geltender Status: Entscheidung des Admins für genau diese Version, sonst der Status aus dem Repository.
// Neue Version einer Frage → wieder Entwurf, bis der Admin sie erneut freigibt.
function lq_status(array $q, array $freigaben): string
{
    return $freigaben[$q['id'] . '|' . $q['version']] ?? (string)$q['status'];
}

// Setzt den Status einer Frage (genau diese Version) und merkt, wer ihn gesetzt hat
function lq_status_setzen(string $frageId, int $version, string $status, int $nutzerId): void
{
    $jetzt = lq_jetzt();
    lq_abfrage(
        'INSERT INTO freigaben (frage_id, version, status, geaendert) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE status = VALUES(status), geaendert = VALUES(geaendert)',
        [$frageId, $version, $status, $jetzt]
    );
    lq_abfrage('INSERT INTO pruefungen (frage_id, version, nutzer_id, status, erstellt) VALUES (?, ?, ?, ?, ?)', [$frageId, $version, $nutzerId, $status, $jetzt]);
}

// Letzte Statusänderung je "id|version": nutzer_id, status, erstellt, email, rolle
function lq_letzte_pruefungen(): array
{
    $m = [];
    $sql = 'SELECT p.frage_id, p.version, p.nutzer_id, p.status, p.erstellt, n.email, n.rolle FROM pruefungen p
            JOIN (SELECT MAX(id) AS id FROM pruefungen GROUP BY frage_id, version) l ON l.id = p.id
            LEFT JOIN nutzer n ON n.id = p.nutzer_id';
    foreach (lq_abfrage($sql)->fetchAll() as $r) {
        $m[$r['frage_id'] . '|' . $r['version']] = $r;
    }
    return $m;
}

function lq_fragen_fuer(array $u): array
{
    $freigaben = lq_freigaben();
    $entwuerfe = $u['admin'] || lq_entwuerfe_sichtbar();
    // Prüfer sehen in ihren Fächern auch Entwürfe, sonst könnten sie sie im Quiz nicht ausprobieren
    $entwurfFach = array_flip($u['pruefen'] ?? []);
    $erlaubt = array_flip($u['faecher']);
    $aus = [];
    foreach (lq_fragen_daten()['fragen'] as $q) {
        if (!isset($erlaubt[$q['teilbereich']])) {
            continue;
        }
        $s = lq_status($q, $freigaben);
        if ($s === 'verworfen' || ($s === 'entwurf' && !$entwuerfe && !isset($entwurfFach[$q['teilbereich']]))) {
            continue;
        }
        $q['status'] = $s;
        $aus[] = $q;
    }
    return $aus;
}

// Lernkataloge (nur Nummern und eigene Kurztitel) der Fächer des Nutzers
function lq_kataloge_fuer(array $u): array
{
    $alle = lq_fragen_daten()['kataloge'] ?? [];
    $aus = [];
    foreach ($u['faecher'] as $f) {
        if (isset($alle[$f]) && is_array($alle[$f])) {
            $aus[$f] = $alle[$f];
        }
    }
    return $aus;
}

function lq_frage_finden(string $id): ?array
{
    foreach (lq_fragen_daten()['fragen'] as $q) {
        if ($q['id'] === $id) {
            return $q;
        }
    }
    return null;
}

/* ---------- Vorschläge von Nutzern ---------- */

// Fragen, die aus einem Vorschlag entstanden sind: Vorschlagsnummer => [Fragen-IDs]
function lq_vorschlag_fragen(): array
{
    $m = [];
    foreach (lq_fragen_daten()['fragen'] as $q) {
        if (!empty($q['vorschlag'])) {
            $m[(int)$q['vorschlag']][] = $q['id'];
        }
    }
    return $m;
}

// Prüft Eingaben für einen Vorschlag. Gibt [Fehlertext oder '', bereinigte Daten] zurück.
function lq_vorschlag_pruefen(array $e, array $erlaubteFaecher): array
{
    $d = [
        'fach' => (string)($e['fach'] ?? ''),
        'einheit' => mb_substr(trim((string)($e['einheit'] ?? '')), 0, 150),
        'frage' => trim((string)($e['frage'] ?? '')),
        'antwort' => trim((string)($e['antwort'] ?? '')),
        'quelle' => mb_substr(trim((string)($e['quelle'] ?? '')), 0, 200),
        'anmerkung' => trim((string)($e['anmerkung'] ?? '')),
    ];
    if (!in_array($d['fach'], $erlaubteFaecher, true)) {
        return ['Bitte ein Fach wählen.', $d];
    }
    if (mb_strlen($d['frage']) < 10) {
        return ['Bitte die Frage eingeben (mindestens 10 Zeichen).', $d];
    }
    if ($d['antwort'] === '') {
        return ['Bitte die richtige Antwort eingeben.', $d];
    }
    foreach (['frage' => 'Die Frage', 'antwort' => 'Die Antwort', 'anmerkung' => 'Die Anmerkung'] as $k => $name) {
        if (mb_strlen($d[$k]) > 1500) {
            return [$name . ' ist zu lang (höchstens 1500 Zeichen).', $d];
        }
    }
    return ['', $d];
}

/* ---------- Kurzmeldungen (nach Weiterleitung einmal anzeigen) ---------- */

function lq_meldung(string $text, string $art = 'ok'): void
{
    lq_sitzung_starten();
    $_SESSION['flash'][] = [$art, $text];
}

function lq_meldungen_html(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['flash'])) {
        return '';
    }
    $html = '';
    foreach ($_SESSION['flash'] as [$art, $text]) {
        $html .= '<div class="banner ' . ($art === 'fehler' ? 'bad' : 'ok') . '" role="status">' . h($text) . '</div>';
    }
    $_SESSION['flash'] = [];
    return $html;
}

/* ---------- Layout ---------- */

function lq_kopf(string $titel, ?array $u = null, string $bereich = '', array $optionen = []): void
{
    $b = lq_basis_pfad();
    echo '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex, nofollow">'
        . (isset($optionen['csrf']) ? '<meta name="csrf" content="' . h($optionen['csrf']) . '">' : '')
        . '<title>' . h($titel) . ' · Lernquiz</title>'
        . '<link rel="stylesheet" href="' . h($b) . 'assets/stil.css?v=6"></head><body>';
    echo '<header class="leiste"><div class="leiste-innen"><a class="marke" href="' . h($b) . '">Lernquiz</a>';
    if ($u) {
        echo '<nav class="nav" aria-label="Hauptmenü">';
        if ($u['admin']) {
            $punkte = ['' => 'Quiz', 'admin/' => 'Übersicht', 'admin/nutzer.php' => 'Nutzer', 'admin/fragen.php' => 'Fragen', 'admin/meldungen.php' => 'Meldungen', 'admin/vorschlaege.php' => 'Vorschläge'];
            foreach ($punkte as $ziel => $name) {
                $aktiv = $bereich === $ziel ? ' aria-current="page"' : '';
                echo '<a href="' . h($b . $ziel) . '"' . $aktiv . '>' . h($name) . '</a>';
            }
        } elseif (!empty($u['pruefen'])) {
            echo '<a href="' . h($b) . 'admin/fragen.php"' . ($bereich === 'admin/fragen.php' ? ' aria-current="page"' : '') . '>Prüfen</a>';
        }
        echo '<a href="' . h($b) . 'rangliste.php"' . ($bereich === 'rangliste' ? ' aria-current="page"' : '') . '>Rangliste</a>';
        echo '<a href="' . h($b) . 'konto.php"' . ($bereich === 'konto' ? ' aria-current="page"' : '') . '>Konto</a>';
        echo '<form method="post" action="' . h($b) . 'logout.php" class="inline">' . lq_csrf_feld() . '<button class="link" type="submit">Abmelden</button></form>';
        echo '</nav>';
    }
    echo '</div></header><main' . (!empty($optionen['breit']) ? ' class="breit"' : '') . '>';
    echo lq_meldungen_html();
}

function lq_fuss(array $skripte = []): void
{
    echo '</main>';
    echo '<footer class="fuss"><a href="https://sr-gesundheit.de/impressum/">Impressum</a>'
        . '<a href="https://sr-gesundheit.de/datenschutz/#lernquiz">Datenschutz</a></footer>';
    foreach ($skripte as $s) {
        echo '<script src="' . h(lq_basis_pfad() . $s) . '"></script>';
    }
    echo '</body></html>';
}

function lq_fehlerseite(string $titel, string $text, int $code = 500): void
{
    if (!headers_sent()) {
        http_response_code($code);
    }
    lq_kopf($titel);
    echo '<section class="card"><h1>' . h($titel) . '</h1><p>' . h($text) . '</p><p><a href="' . h(lq_basis_pfad()) . '">Zur Startseite</a></p></section>';
    lq_fuss();
    exit;
}

require __DIR__ . '/spiel.php';
require __DIR__ . '/lernen.php';
