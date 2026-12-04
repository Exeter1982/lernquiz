<?php
// Spielelemente: Punkte, Level, Tagesziel, Lernserie, Abzeichen und die freiwillige Rangliste.
//
// Regeln (stehen auch auf der Seite „Rangliste“):
// - Der Server wertet die gewählten Optionen selbst aus. Die App kann keine Punkte behaupten.
// - Richtige Antwort: 10 / 15 / 20 Punkte (leicht / mittel / schwer).
// - Pro Frage und Tag zählt nur die erste richtige Antwort. Wiederholen lohnt sich, Durchklicken nicht.
// - War die letzte Antwort auf diese Frage falsch: +5 Punkte („Fehler ausgebügelt“).
// - Tagesziel erreicht: einmal am Tag +50 Punkte.
// - Gruppenziel der Woche geschafft: +25 Punkte für alle, die mitgelernt haben (siehe lernen.php).
// - Die Rangliste zeigt nur, wer mitmacht, und nur den selbst gewählten Spielnamen.

const LQ_TAGESZIELE = [5, 10, 20, 30, 50, 100];
const LQ_ZIEL_BONUS = 50;
const LQ_KORREKTUR_BONUS = 5;

function lq_punkte_fuer(array $q): int
{
    return 10 + 5 * (max(1, min(3, (int)($q['schwierigkeit'] ?? 1))) - 1);
}

// Level L beginnt bei 50·L·(L−1) Punkten: Level 2 ab 100, 3 ab 300, 4 ab 600, 5 ab 1.000 …
function lq_level(int $xp): array
{
    $l = 1;
    while (50 * ($l + 1) * $l <= $xp) {
        $l++;
    }
    return ['level' => $l, 'xp' => $xp, 'von' => 50 * $l * ($l - 1), 'bis' => 50 * ($l + 1) * $l];
}

function lq_heute(): string
{
    return date('Y-m-d');
}

function lq_zeitraum_start(string $zeitraum): string
{
    if ($zeitraum === 'woche') {
        return date('Y-m-d', strtotime('monday this week'));
    }
    if ($zeitraum === 'monat') {
        return date('Y-m-01');
    }
    return '1970-01-01';
}

function lq_spieler(int $nid): array
{
    $s = lq_abfrage('SELECT * FROM spieler WHERE nutzer_id = ?', [$nid])->fetch();
    if ($s) {
        return $s;
    }
    lq_abfrage('INSERT IGNORE INTO spieler (nutzer_id) VALUES (?)', [$nid]);
    return lq_abfrage('SELECT * FROM spieler WHERE nutzer_id = ?', [$nid])->fetch();
}

function lq_xp(int $nid): int
{
    return (int)lq_abfrage('SELECT COALESCE(SUM(punkte), 0) FROM punkte WHERE nutzer_id = ?', [$nid])->fetchColumn();
}

// Lernserie: Tage in Folge mit erreichtem Tagesziel. Ist das Ziel heute noch offen, zählt die Serie bis gestern.
function lq_lernserie(int $nid): int
{
    $tage = lq_abfrage('SELECT tag FROM aktivitaet WHERE nutzer_id = ? AND ziel = 1 ORDER BY tag DESC LIMIT 400', [$nid])->fetchAll(PDO::FETCH_COLUMN);
    $erwartet = new DateTimeImmutable('today');
    $serie = 0;
    foreach ($tage as $i => $t) {
        if ($i === 0 && $t !== $erwartet->format('Y-m-d')) {
            $erwartet = $erwartet->modify('-1 day');
        }
        if ($t !== $erwartet->format('Y-m-d')) {
            break;
        }
        $serie++;
        $erwartet = $erwartet->modify('-1 day');
    }
    return $serie;
}

function lq_spielname_pruefen(string $name, int $nid): array
{
    $name = trim((string)preg_replace('/\s+/u', ' ', $name));
    $laenge = mb_strlen($name);
    if ($laenge < 3 || $laenge > 20) {
        return ['Der Spielname braucht 3 bis 20 Zeichen.', ''];
    }
    if (!preg_match('/^[\p{L}\p{N} ._-]+$/u', $name) || !preg_match('/\p{L}/u', $name)) {
        return ['Erlaubt sind Buchstaben, Ziffern, Leerzeichen, Punkt, Binde- und Unterstrich.', ''];
    }
    $belegt = lq_abfrage('SELECT nutzer_id FROM spieler WHERE spielname = ? AND nutzer_id <> ?', [$name, $nid])->fetchColumn();
    if ($belegt) {
        return ['Diesen Spielnamen hat schon jemand. Bitte einen anderen wählen.', ''];
    }
    return ['', $name];
}

// Rangliste: nur Teilnehmende (Spielname gesetzt, nicht gesperrt) mit Punkten im Zeitraum.
// $fach = '' zählt alle Fächer und die Tagesziel-Boni, sonst nur Fragen dieses Fachs.
function lq_rangliste(string $zeitraum, string $fach = '', int $limit = 100): array
{
    $sql = 'SELECT p.nutzer_id, s.spielname, SUM(p.punkte) AS punkte
        FROM punkte p
        JOIN spieler s ON s.nutzer_id = p.nutzer_id AND s.rangliste = 1 AND s.spielname IS NOT NULL
        JOIN nutzer n ON n.id = p.nutzer_id AND n.gesperrt = 0
        WHERE p.tag >= ?' . ($fach !== '' ? ' AND p.fach = ?' : '') . '
        GROUP BY p.nutzer_id, s.spielname
        HAVING SUM(p.punkte) > 0
        ORDER BY punkte DESC, s.spielname
        LIMIT ' . max(1, $limit);
    $werte = [lq_zeitraum_start($zeitraum)];
    if ($fach !== '') {
        $werte[] = $fach;
    }
    $liste = lq_abfrage($sql, $werte)->fetchAll();
    // Platz mit Gleichstand: 1, 2, 2, 4
    $platz = 0;
    $vorher = null;
    foreach ($liste as $i => &$r) {
        $r['punkte'] = (int)$r['punkte'];
        if ($r['punkte'] !== $vorher) {
            $platz = $i + 1;
            $vorher = $r['punkte'];
        }
        $r['platz'] = $platz;
    }
    unset($r);
    return $liste;
}

function lq_eigener_rang(int $nid, string $zeitraum = 'woche', string $fach = ''): ?array
{
    $liste = lq_rangliste($zeitraum, $fach, 1000);
    foreach ($liste as $r) {
        if ((int)$r['nutzer_id'] === $nid) {
            return ['platz' => $r['platz'], 'von' => count($liste)];
        }
    }
    return null;
}

function lq_spielstand(array $u): array
{
    $nid = (int)$u['id'];
    $s = lq_spieler($nid);
    $heute = lq_abfrage('SELECT beantwortet, richtig, ziel FROM aktivitaet WHERE nutzer_id = ? AND tag = ?', [$nid, lq_heute()])->fetch()
        ?: ['beantwortet' => 0, 'richtig' => 0, 'ziel' => 0];
    $woche = (int)lq_abfrage('SELECT COALESCE(SUM(punkte), 0) FROM punkte WHERE nutzer_id = ? AND tag >= ?', [$nid, lq_zeitraum_start('woche')])->fetchColumn();
    $teilnahme = (int)$s['rangliste'] === 1 && $s['spielname'] !== null;
    return [
        'level' => lq_level(lq_xp($nid)),
        'woche' => $woche,
        'heute' => ['beantwortet' => (int)$heute['beantwortet'], 'richtig' => (int)$heute['richtig'], 'ziel' => (int)$s['tagesziel'], 'geschafft' => (bool)$heute['ziel']],
        'serie' => lq_lernserie($nid),
        'folge' => (int)$s['folge'],
        'folgeBest' => (int)$s['folge_best'],
        'rangliste' => $teilnahme,
        'spielname' => $teilnahme ? $s['spielname'] : null,
        'rang' => $teilnahme ? lq_eigener_rang($nid) : null,
        'abzeichen' => (int)lq_abfrage('SELECT COUNT(*) FROM abzeichen WHERE nutzer_id = ?', [$nid])->fetchColumn(),
        'gruppe' => lq_gruppenziel(),
        'tagesziele' => LQ_TAGESZIELE,
    ];
}

// Antwort verbuchen. $vorherFalsch: Die letzte Antwort auf diese Frage war falsch.
function lq_spiel_ergebnis(array $u, array $q, bool $richtig, bool $vorherFalsch): array
{
    $nid = (int)$u['id'];
    $tag = lq_heute();
    $jetzt = lq_jetzt();
    $s = lq_spieler($nid);
    $levelVorher = lq_level(lq_xp($nid))['level'];

    $punkte = 0;
    $korrektur = 0;
    if ($richtig) {
        $p = lq_punkte_fuer($q) + ($vorherFalsch ? LQ_KORREKTUR_BONUS : 0);
        $neu = lq_abfrage(
            'INSERT IGNORE INTO punkte (nutzer_id, frage_id, tag, fach, punkte, zeit) VALUES (?, ?, ?, ?, ?, ?)',
            [$nid, $q['id'], $tag, $q['teilbereich'], $p, $jetzt]
        )->rowCount() > 0;
        if ($neu) {
            $punkte = $p;
            $korrektur = $vorherFalsch ? LQ_KORREKTUR_BONUS : 0;
        }
    }

    $folge = $richtig ? (int)$s['folge'] + 1 : 0;
    lq_abfrage('UPDATE spieler SET folge = ?, folge_best = GREATEST(folge_best, ?) WHERE nutzer_id = ?', [$folge, $folge, $nid]);

    lq_abfrage(
        'INSERT INTO aktivitaet (nutzer_id, tag, beantwortet, richtig, ziel) VALUES (?, ?, 1, ?, 0)
         ON DUPLICATE KEY UPDATE beantwortet = beantwortet + 1, richtig = richtig + VALUES(richtig)',
        [$nid, $tag, $richtig ? 1 : 0]
    );
    $bonus = 0;
    $zielNeu = lq_abfrage(
        'UPDATE aktivitaet SET ziel = 1 WHERE nutzer_id = ? AND tag = ? AND ziel = 0 AND beantwortet >= ?',
        [$nid, $tag, (int)$s['tagesziel']]
    )->rowCount() > 0;
    if ($zielNeu) {
        $bonus = lq_abfrage(
            "INSERT IGNORE INTO punkte (nutzer_id, frage_id, tag, fach, punkte, zeit) VALUES (?, '#tagesziel', ?, '', ?, ?)",
            [$nid, $tag, LQ_ZIEL_BONUS, $jetzt]
        )->rowCount() > 0 ? LQ_ZIEL_BONUS : 0;
    }

    $team = lq_gruppe_belohnen($u);
    $neueAbzeichen = lq_abzeichen_pruefen($u, $q['teilbereich']);
    $stand = lq_spielstand($u);
    return [
        'punkte' => $punkte,
        'korrektur' => $korrektur,
        'schonGewertet' => $richtig && $punkte === 0,
        'bonus' => $bonus,
        'zielErreicht' => $zielNeu,
        'team' => $team,
        'folge' => $folge,
        'levelAuf' => $stand['level']['level'] > $levelVorher,
        'neueAbzeichen' => $neueAbzeichen,
        'stand' => $stand,
    ];
}

/* ---------- Abzeichen ---------- */

function lq_abzeichen_feste(): array
{
    return [
        'fragen10' => ['🌱', 'Erste Schritte', '10 Fragen beantwortet'],
        'fragen100' => ['📚', 'Fleißig', '100 Fragen beantwortet'],
        'fragen500' => ['🏃', 'Ausdauernd', '500 Fragen beantwortet'],
        'fragen1000' => ['🏅', 'Unermüdlich', '1.000 Fragen beantwortet'],
        'folge10' => ['🎯', 'Treffsicher', '10 richtige Antworten in Folge'],
        'folge25' => ['💥', 'Volltreffer', '25 richtige Antworten in Folge'],
        'folge50' => ['🚀', 'Unaufhaltsam', '50 richtige Antworten in Folge'],
        'ziel1' => ['✅', 'Ziel erreicht', 'Zum ersten Mal das Tagesziel geschafft'],
        'serie3' => ['🔥', 'Dranbleiben', '3 Tage Lernserie'],
        'serie7' => ['🔥', 'Eine Woche dabei', '7 Tage Lernserie'],
        'serie30' => ['🌟', 'Ein Monat dabei', '30 Tage Lernserie'],
        'level5' => ['⭐', 'Level 5', 'Level 5 erreicht'],
        'level10' => ['🌠', 'Level 10', 'Level 10 erreicht'],
        'vorschlag' => ['💡', 'Mitgestalter', 'Ein eigener Fragenvorschlag ist im Quiz'],
        'gefestigt50' => ['🧱', 'Gut gefestigt', '50 Fragen gefestigt (dreimal mit Abstand richtig)'],
        'gefestigt250' => ['🏛️', 'Solides Fundament', '250 Fragen gefestigt'],
        'gruppe1' => ['👥', 'Teamgeist', 'Ein Gruppenziel der Woche mit geschafft'],
    ];
}

// Alle Abzeichen, die für den Nutzer möglich sind (feste und je Fach)
function lq_abzeichen_alle(array $u): array
{
    $alle = [];
    foreach (lq_abzeichen_feste() as $code => [$icon, $name, $text]) {
        $alle[$code] = ['code' => $code, 'icon' => $icon, 'name' => $name, 'text' => $text];
    }
    $kataloge = lq_fragen_daten()['kataloge'] ?? [];
    foreach ($u['faecher'] as $f) {
        $alle['fach:' . $f] = ['code' => 'fach:' . $f, 'icon' => lq_symbol($f), 'name' => 'Gemeistert: ' . $f, 'text' => 'Alle Fragen des Fachs zuletzt richtig beantwortet'];
        if (isset($kataloge[$f])) {
            $alle['katalog:' . $f] = ['code' => 'katalog:' . $f, 'icon' => '📋', 'name' => 'Lernkatalog: ' . $f, 'text' => 'Alle Lernkatalog-Fragen des Fachs zuletzt richtig beantwortet'];
        }
    }
    return $alle;
}

function lq_abzeichen_info(string $code, array $u): array
{
    return lq_abzeichen_alle($u)[$code] ?? ['code' => $code, 'icon' => '🏆', 'name' => $code, 'text' => ''];
}

// Prüft, welche Abzeichen neu verdient sind, speichert sie und gibt die neuen zurück.
// Mit $fach wird zusätzlich „Fach gemeistert“ bzw. „Lernkatalog geschafft“ für dieses Fach geprüft.
function lq_abzeichen_pruefen(array $u, ?string $fach = null): array
{
    $nid = (int)$u['id'];
    $s = lq_spieler($nid);
    $akt = lq_abfrage('SELECT COALESCE(SUM(beantwortet), 0) AS n, COALESCE(MAX(ziel), 0) AS ziel FROM aktivitaet WHERE nutzer_id = ?', [$nid])->fetch();
    $level = lq_level(lq_xp($nid))['level'];
    $serie = lq_lernserie($nid);

    $verdient = [];
    foreach ([10 => 'fragen10', 100 => 'fragen100', 500 => 'fragen500', 1000 => 'fragen1000'] as $n => $c) {
        if ((int)$akt['n'] >= $n) {
            $verdient[] = $c;
        }
    }
    foreach ([10 => 'folge10', 25 => 'folge25', 50 => 'folge50'] as $n => $c) {
        if ((int)$s['folge_best'] >= $n) {
            $verdient[] = $c;
        }
    }
    if ((int)$akt['ziel']) {
        $verdient[] = 'ziel1';
    }
    foreach ([3 => 'serie3', 7 => 'serie7', 30 => 'serie30'] as $n => $c) {
        if ($serie >= $n) {
            $verdient[] = $c;
        }
    }
    foreach ([5 => 'level5', 10 => 'level10'] as $n => $c) {
        if ($level >= $n) {
            $verdient[] = $c;
        }
    }
    $gefestigt = (int)lq_abfrage('SELECT COUNT(*) FROM wiederholung WHERE nutzer_id = ? AND stufe >= ?', [$nid, LQ_GEFESTIGT])->fetchColumn();
    foreach ([50 => 'gefestigt50', 250 => 'gefestigt250'] as $n => $c) {
        if ($gefestigt >= $n) {
            $verdient[] = $c;
        }
    }
    if (lq_abfrage("SELECT 1 FROM punkte WHERE nutzer_id = ? AND frage_id = '#gruppe' LIMIT 1", [$nid])->fetchColumn()) {
        $verdient[] = 'gruppe1';
    }
    if ($fach !== null && in_array($fach, $u['faecher'], true)) {
        $qs = array_values(array_filter(lq_fragen_fuer($u), fn($q) => $q['teilbereich'] === $fach));
        $richtig = array_flip(lq_abfrage('SELECT frage_id FROM fortschritt WHERE nutzer_id = ? AND letzte = 1', [$nid])->fetchAll(PDO::FETCH_COLUMN));
        $alleRichtig = fn(array $liste) => array_reduce($liste, fn($ok, $q) => $ok && isset($richtig[$q['id']]), true);
        if (count($qs) >= 10 && $alleRichtig($qs)) {
            $verdient[] = 'fach:' . $fach;
        }
        $kq = array_values(array_filter($qs, fn($q) => !empty($q['katalog'])));
        if (isset((lq_fragen_daten()['kataloge'] ?? [])[$fach]) && count($kq) >= 5 && $alleRichtig($kq)) {
            $verdient[] = 'katalog:' . $fach;
        }
    }
    if ($fach === null) {
        $eigene = lq_abfrage('SELECT id FROM vorschlaege WHERE nutzer_id = ?', [$nid])->fetchAll(PDO::FETCH_COLUMN);
        $imQuiz = lq_vorschlag_fragen();
        foreach ($eigene as $vid) {
            if (isset($imQuiz[(int)$vid])) {
                $verdient[] = 'vorschlag';
                break;
            }
        }
    }

    $neu = [];
    foreach (array_unique($verdient) as $code) {
        if (lq_abfrage('INSERT IGNORE INTO abzeichen (nutzer_id, code, erhalten) VALUES (?, ?, ?)', [$nid, $code, lq_jetzt()])->rowCount() > 0) {
            $neu[] = lq_abzeichen_info($code, $u);
        }
    }
    return $neu;
}
