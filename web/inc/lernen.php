<?php
// Lernhilfen: verteiltes Wiederholen („Fällig heute“), Klausurtermine, Gruppenziel der Woche, Erinnerung per Mail.
//
// Verteiltes Wiederholen (nach dem Leitner-Prinzip):
// - Richtig und sicher: eine Stufe höher. Die Frage kommt nach 1, 3, 7, 14, 30 bzw. 60 Tagen wieder.
// - Richtig, aber geraten: Die Stufe bleibt, die Frage kommt morgen wieder.
// - Falsch: zurück auf Stufe 0, die Frage kommt morgen wieder.
// - Vor dem Fälligkeitstag sicher richtig beantwortet: Der Plan bleibt (früheres Wiederholen bringt wenig).
//
// Gruppenziel: Alle machen automatisch mit. Das Ziel wächst, sobald jemand in der Woche anfängt zu lernen:
// Diese Person bringt ihr Tagesziel an 4 Tagen ein (wer erst spät einsteigt, an so vielen Tagen, wie die Woche
// noch hat). Einmal geschafft, bleibt die Woche geschafft, auch wenn danach noch jemand dazukommt.
// Geschafft: Wer in der Woche mitgelernt hat, bekommt einmal Bonuspunkte.
//
// Erinnerung per Mail: nur wer sie einschaltet, höchstens eine Mail am Tag, nur wenn das Tagesziel offen ist.
// Nach 7 Tagen ohne Lernen pausiert sie. Abmelden geht mit einem Klick aus jeder Mail (abmelden.php).

const LQ_INTERVALLE = [1, 3, 7, 14, 30, 60]; // Tage bis zur nächsten Wiederholung auf Stufe 1–6
const LQ_GEFESTIGT = 3;                      // ab Stufe 3 (dreimal mit Abstand richtig) gilt eine Frage als gefestigt
const LQ_TEAM_TAGE = 4;
const LQ_TEAM_BONUS = 25;
const LQ_ERINNERUNG_PAUSE = 7;
const LQ_ERINNERUNG_STUNDEN = [7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22];
const LQ_ERINNERUNG_NACHHOLEN = 2;           // verpasste Läufe: höchstens 2 Stunden nach der gewählten Uhrzeit

function lq_tag_plus(int $tage, ?string $ab = null): string
{
    return (new DateTimeImmutable($ab ?? lq_heute()))->modify(sprintf('%+d day', $tage))->format('Y-m-d');
}

function lq_tage_bis(string $tag): int
{
    return (int)(new DateTimeImmutable(lq_heute()))->diff(new DateTimeImmutable($tag))->format('%r%a');
}

/* ---------- Verteiltes Wiederholen ---------- */

// Bisher beantwortete Fragen in den Plan übernehmen: am Tag nach der letzten Antwort fällig.
// Läuft bei jedem Start und ergänzt nur fehlende Einträge.
function lq_wiederholung_uebernehmen(int $nid): void
{
    lq_abfrage(
        'INSERT IGNORE INTO wiederholung (nutzer_id, frage_id, stufe, faellig, geaendert)
         SELECT nutzer_id, frage_id, letzte, DATE_ADD(DATE(geaendert), INTERVAL 1 DAY), geaendert FROM fortschritt WHERE nutzer_id = ?',
        [$nid]
    );
}

// Plan nach einer Antwort fortschreiben. $sicher: true = sicher, false = geraten, null = nicht angegeben (wie sicher).
function lq_wiederholung_planen(int $nid, string $frageId, bool $richtig, ?bool $sicher): array
{
    $heute = lq_heute();
    $alt = lq_abfrage('SELECT stufe, faellig FROM wiederholung WHERE nutzer_id = ? AND frage_id = ?', [$nid, $frageId])->fetch();
    $stufe = $alt ? (int)$alt['stufe'] : 0;
    $faellig = $alt ? (string)$alt['faellig'] : $heute;
    $grund = 'stufe';
    if (!$richtig) {
        $stufe = 0;
        $faellig = lq_tag_plus(1);
        $grund = 'falsch';
    } elseif ($sicher === false) {
        $faellig = lq_tag_plus(1);
        $grund = 'geraten';
    } elseif (!$alt || $faellig <= $heute) {
        $stufe = min($stufe + 1, count(LQ_INTERVALLE));
        $faellig = lq_tag_plus(LQ_INTERVALLE[$stufe - 1]);
    } else {
        $grund = 'frueh';
    }
    lq_abfrage(
        'INSERT INTO wiederholung (nutzer_id, frage_id, stufe, faellig, geaendert) VALUES (?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE stufe = VALUES(stufe), faellig = VALUES(faellig), geaendert = VALUES(geaendert)',
        [$nid, $frageId, $stufe, $faellig, lq_jetzt()]
    );
    return ['s' => $stufe, 'f' => $faellig, 'tage' => lq_tage_bis($faellig), 'grund' => $grund];
}

// Plan des Nutzers: Fragen-ID => ['s' => Stufe, 'f' => fällig am]
function lq_wiederholung_von(int $nid): array
{
    $m = [];
    foreach (lq_abfrage('SELECT frage_id, stufe, faellig FROM wiederholung WHERE nutzer_id = ?', [$nid]) as $r) {
        $m[$r['frage_id']] = ['s' => (int)$r['stufe'], 'f' => (string)$r['faellig']];
    }
    return $m;
}

// Heute fällige Fragen, nur unter denen, die der Nutzer sehen darf
function lq_faellig_anzahl(array $u): int
{
    $sichtbar = array_flip(array_column(lq_fragen_fuer($u), 'id'));
    $ids = lq_abfrage('SELECT frage_id FROM wiederholung WHERE nutzer_id = ? AND faellig <= ?', [$u['id'], lq_heute()])->fetchAll(PDO::FETCH_COLUMN);
    return count(array_filter($ids, fn($id) => isset($sichtbar[$id])));
}

/* ---------- Klausurtermine ---------- */

// Fach => Datum, nur heutige und künftige Termine
function lq_klausuren_von(array $u): array
{
    $m = [];
    foreach (lq_abfrage('SELECT fach, datum FROM klausuren WHERE nutzer_id = ? AND datum >= ? ORDER BY datum', [$u['id'], lq_heute()]) as $r) {
        if (in_array($r['fach'], $u['faecher'], true)) {
            $m[$r['fach']] = (string)$r['datum'];
        }
    }
    return $m;
}

// Datum prüfen: '' = löschen, sonst JJJJ-MM-TT zwischen heute und in zwei Jahren. Gibt null bei Fehler.
function lq_klausur_datum(string $d): ?string
{
    if ($d === '') {
        return '';
    }
    $t = DateTimeImmutable::createFromFormat('!Y-m-d', $d);
    if (!$t || $t->format('Y-m-d') !== $d || $d < lq_heute() || $d > lq_tag_plus(730)) {
        return null;
    }
    return $d;
}

/* ---------- Gruppenziel der Woche ---------- */

// Ziel und Stand für die Woche ab $start (Montag). Ohne $start: diese Woche.
function lq_gruppenziel(?string $start = null): array
{
    $start = $start ?? lq_zeitraum_start('woche');
    $ende = lq_tag_plus(7, $start);
    // Wer diese Woche gelernt hat, mit dem ersten Lerntag der Woche und dem eigenen Tagesziel
    $dabei = lq_abfrage(
        'SELECT a.nutzer_id, MIN(a.tag) AS erster, COALESCE(MAX(s.tagesziel), 10) AS ziel
         FROM aktivitaet a
         JOIN nutzer n ON n.id = a.nutzer_id AND n.gesperrt = 0
         LEFT JOIN spieler s ON s.nutzer_id = a.nutzer_id
         WHERE a.tag >= ? AND a.tag < ? AND a.beantwortet > 0
         GROUP BY a.nutzer_id',
        [$start, $ende]
    )->fetchAll();
    $ziel = 0;
    $montag = new DateTimeImmutable($start);
    foreach ($dabei as $r) {
        $restTage = 7 - (int)$montag->diff(new DateTimeImmutable($r['erster']))->days; // Montag: 7, Sonntag: 1
        $ziel += (int)$r['ziel'] * min(LQ_TEAM_TAGE, max(1, $restTage));
    }
    $ziel = (int)(ceil($ziel / 10) * 10);
    $stand = (int)lq_abfrage(
        'SELECT COALESCE(SUM(a.beantwortet), 0)
         FROM aktivitaet a JOIN nutzer n ON n.id = a.nutzer_id AND n.gesperrt = 0
         WHERE a.tag >= ? AND a.tag < ? AND a.beantwortet > 0',
        [$start, $ende]
    )->fetchColumn();
    // Einmal geschafft, bleibt geschafft: Das Ziel von dem Moment wird gemerkt.
    $schluessel = 'gruppe_geschafft_' . $start;
    $gemerkt = (int)lq_einstellung($schluessel, '0');
    if ($gemerkt > 0) {
        $ziel = $gemerkt;
    } elseif ($ziel > 0 && $stand >= $ziel) {
        lq_einstellung_setzen($schluessel, (string)$ziel);
        lq_abfrage("DELETE FROM einstellungen WHERE schluessel LIKE 'gruppe\\_geschafft\\_%' AND schluessel < ?", ['gruppe_geschafft_' . lq_tag_plus(-28, $start)]);
    }
    return [
        'ziel' => $ziel, 'stand' => $stand, 'dabei' => count($dabei),
        'geschafft' => $ziel > 0 && ($gemerkt > 0 || $stand >= $ziel), 'bonus' => LQ_TEAM_BONUS, 'tage' => LQ_TEAM_TAGE,
    ];
}

// Bonus fürs Gruppenziel (diese und letzte Woche), wenn der Nutzer mitgelernt hat. Gibt die neuen Punkte zurück.
// Der Bonus steht in „punkte“ mit frage_id '#gruppe' und dem Montag der Woche als Tag.
function lq_gruppe_belohnen(array $u): int
{
    $nid = (int)$u['id'];
    $diese = lq_zeitraum_start('woche');
    $neu = 0;
    foreach ([$diese, lq_tag_plus(-7, $diese)] as $start) {
        $hat = lq_abfrage("SELECT 1 FROM punkte WHERE nutzer_id = ? AND frage_id = '#gruppe' AND tag = ?", [$nid, $start])->fetchColumn();
        $mit = lq_abfrage('SELECT 1 FROM aktivitaet WHERE nutzer_id = ? AND tag >= ? AND tag < ? AND beantwortet > 0 LIMIT 1', [$nid, $start, lq_tag_plus(7, $start)])->fetchColumn();
        if ($hat || !$mit || !lq_gruppenziel($start)['geschafft']) {
            continue;
        }
        if (lq_abfrage("INSERT IGNORE INTO punkte (nutzer_id, frage_id, tag, fach, punkte, zeit) VALUES (?, '#gruppe', ?, '', ?, ?)", [$nid, $start, LQ_TEAM_BONUS, lq_jetzt()])->rowCount() > 0) {
            $neu += LQ_TEAM_BONUS;
        }
    }
    return $neu;
}

/* ---------- Erinnerung per Mail ---------- */

// Geheimer Schlüssel der Installation (für Abmeldelinks und den Aufruf von cron.php). Wird einmal erzeugt.
function lq_geheimnis(): string
{
    $g = lq_einstellung('geheimnis');
    if (strlen($g) < 32) {
        lq_abfrage("INSERT IGNORE INTO einstellungen (schluessel, wert) VALUES ('geheimnis', ?)", [bin2hex(random_bytes(32))]);
        $g = lq_einstellung('geheimnis');
    }
    return $g;
}

function lq_cron_schluessel(): string
{
    return substr(hash_hmac('sha256', 'cron', lq_geheimnis()), 0, 32);
}

function lq_abmelde_token(int $nid): string
{
    return substr(hash_hmac('sha256', 'erinnerung|' . $nid, lq_geheimnis()), 0, 32);
}

function lq_abmelde_link(int $nid): string
{
    return lq_absolut('abmelden.php?n=' . $nid . '&t=' . lq_abmelde_token($nid));
}

function lq_erinnerung(int $nid): array
{
    $e = lq_abfrage('SELECT aktiv, stunde FROM erinnerung WHERE nutzer_id = ?', [$nid])->fetch();
    return ['aktiv' => $e ? (bool)$e['aktiv'] : false, 'stunde' => $e ? (int)$e['stunde'] : 19];
}

function lq_erinnerung_setzen(int $nid, bool $aktiv, int $stunde): void
{
    $stunde = in_array($stunde, LQ_ERINNERUNG_STUNDEN, true) ? $stunde : 19;
    lq_abfrage(
        'INSERT INTO erinnerung (nutzer_id, aktiv, stunde, seit) VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE stunde = VALUES(stunde), seit = IF(VALUES(aktiv) = 1 AND aktiv = 0, VALUES(seit), seit), aktiv = VALUES(aktiv)',
        [$nid, $aktiv ? 1 : 0, $stunde, lq_heute()]
    );
}

// Verschickt fällige Erinnerungen. Wird von cron.php jede Stunde aufgerufen.
function lq_erinnerungen_senden(): array
{
    $heute = lq_heute();
    $stunde = (int)date('G');
    $kandidaten = lq_abfrage(
        "SELECT n.*, e.seit FROM erinnerung e JOIN nutzer n ON n.id = e.nutzer_id
         WHERE e.aktiv = 1 AND e.stunde <= ? AND e.stunde >= ? AND (e.letzte IS NULL OR e.letzte < ?)
           AND n.gesperrt = 0 AND n.passwort IS NOT NULL",
        [$stunde, $stunde - LQ_ERINNERUNG_NACHHOLEN, $heute]
    )->fetchAll();
    $ergebnis = ['geprueft' => count($kandidaten), 'gesendet' => 0, 'ziel_erreicht' => 0, 'pausiert' => 0, 'fehler' => 0];
    foreach ($kandidaten as $n) {
        $nid = (int)$n['id'];
        $s = lq_spieler($nid);
        $beantwortet = (int)lq_abfrage('SELECT beantwortet FROM aktivitaet WHERE nutzer_id = ? AND tag = ?', [$nid, $heute])->fetchColumn();
        if ($beantwortet >= (int)$s['tagesziel']) {
            $ergebnis['ziel_erreicht']++;
            continue;
        }
        $zuletzt = (string)lq_abfrage('SELECT MAX(tag) FROM aktivitaet WHERE nutzer_id = ? AND beantwortet > 0', [$nid])->fetchColumn();
        $basis = max($zuletzt, (string)$n['seit']);
        if ($basis === '' || $basis < lq_tag_plus(-LQ_ERINNERUNG_PAUSE)) {
            $ergebnis['pausiert']++;
            continue;
        }
        // Erst den Tag vormerken, dann senden: So geht auch bei zwei gleichzeitigen Läufen nur eine Mail raus.
        $frei = lq_abfrage('UPDATE erinnerung SET letzte = ? WHERE nutzer_id = ? AND (letzte IS NULL OR letzte < ?)', [$heute, $nid, $heute])->rowCount() > 0;
        if (!$frei) {
            continue;
        }
        $u = $n + ['admin' => $n['rolle'] === 'admin'];
        $u['faecher'] = $u['admin'] ? lq_faecher() : lq_faecher_von($nid);
        if (lq_erinnerung_mailen($u, $beantwortet, (int)$s['tagesziel'])) {
            $ergebnis['gesendet']++;
        } else {
            $ergebnis['fehler']++;
            lq_abfrage('UPDATE erinnerung SET letzte = NULL WHERE nutzer_id = ? AND letzte = ?', [$nid, $heute]);
        }
    }
    return $ergebnis;
}

function lq_erinnerung_mailen(array $u, int $beantwortet, int $ziel): bool
{
    $nid = (int)$u['id'];
    $rest = max(1, $ziel - $beantwortet);
    $serie = lq_lernserie($nid);
    $faellig = lq_faellig_anzahl($u);
    $abmelden = lq_abmelde_link($nid);
    $hallo = trim((string)$u['name']) !== '' ? 'Hallo ' . trim((string)$u['name']) . ',' : 'Hallo,';

    $zeilen = [$hallo, ''];
    $zeilen[] = $beantwortet > 0
        ? "heute hast du schon $beantwortet von $ziel Fragen geschafft. Noch $rest bis zu deinem Tagesziel."
        : "dein Tagesziel von $ziel Fragen ist heute noch offen.";
    if ($serie > 0) {
        $zeilen[] = 'Deine Lernserie: ' . ($serie === 1 ? '1 Tag' : "$serie Tage") . '. Mit dem Tagesziel heute geht sie weiter.';
    }
    if ($faellig > 0) {
        $zeilen[] = 'Zur Wiederholung fällig: ' . ($faellig === 1 ? '1 Frage' : "$faellig Fragen") . '.';
    }
    foreach (lq_klausuren_von($u) as $fach => $datum) {
        $tage = lq_tage_bis($datum);
        $zeilen[] = 'Klausur ' . $fach . ': ' . ($tage === 0 ? 'heute' : ($tage === 1 ? 'morgen' : "in $tage Tagen")) . '.';
        break;
    }
    $zeilen[] = '';
    $zeilen[] = 'Weiterlernen: ' . lq_absolut('');
    $zeilen[] = '';
    $zeilen[] = '--';
    $zeilen[] = 'Du bekommst diese Mail, weil du im Lernquiz die Erinnerung eingeschaltet hast.';
    $zeilen[] = 'Höchstens eine Mail am Tag. Nach ' . LQ_ERINNERUNG_PAUSE . ' Tagen ohne Lernen pausiert die Erinnerung.';
    $zeilen[] = 'Abmelden mit einem Klick: ' . $abmelden;
    $zeilen[] = 'Uhrzeit ändern: ' . lq_absolut('konto.php');

    $betreff = $beantwortet > 0 ? "Noch $rest Fragen bis zu deinem Tagesziel" : 'Dein Tagesziel im Lernquiz ist noch offen';
    return lq_mail((string)$u['email'], $betreff, implode("\n", $zeilen) . "\n", [
        'List-Unsubscribe' => '<' . $abmelden . '>',
        'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        'Auto-Submitted' => 'auto-generated',
    ]);
}
