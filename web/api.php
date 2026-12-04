<?php
// JSON-Schnittstelle für das Quiz (assets/quiz.js).
// GET  api.php?aktion=start          Fragen und Lernkataloge der eigenen Fächer, eigener Fortschritt
// POST api.php?aktion=ergebnis       {id, gewaehlt: [Index …], sicher: true|false}  Antwort auswerten, speichern,
//                                    Punkte verbuchen, nächste Wiederholung planen
// POST api.php?aktion=klausur        {fach, datum: "JJJJ-MM-TT" oder ""}  eigenen Klausurtermin setzen oder löschen
// POST api.php?aktion=tagesziel      {ziel}         Tagesziel ändern
// POST api.php?aktion=melden         {id, text}     Fehler an einer Frage melden
// POST api.php?aktion=zuruecksetzen                 eigenen Fortschritt löschen
// GET  api.php?aktion=vorschlaege    eigene Fragenvorschläge mit Status
// POST api.php?aktion=vorschlagen    {fach, einheit, frage, antwort, quelle, anmerkung}
// POST braucht den Header X-CSRF.
require __DIR__ . '/inc/app.php';

header('Content-Type: application/json; charset=utf-8');

function lq_antwort($daten, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($daten, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$u = lq_nutzer();
if (!$u) {
    lq_antwort(['fehler' => 'Bitte neu anmelden.'], 401);
}
$csrf = lq_csrf();
session_write_close();

$aktion = (string)($_GET['aktion'] ?? '');

if (!lq_ist_post() && $aktion === 'vorschlaege') {
    $imQuiz = lq_vorschlag_fragen();
    $liste = [];
    foreach (lq_abfrage('SELECT id, fach, einheit, frage, antwort, status, begruendung, erstellt FROM vorschlaege WHERE nutzer_id = ? ORDER BY erstellt DESC', [$u['id']]) as $v) {
        $liste[] = [
            'nr' => (int)$v['id'], 'fach' => $v['fach'], 'einheit' => $v['einheit'], 'frage' => $v['frage'], 'antwort' => $v['antwort'],
            'status' => isset($imQuiz[(int)$v['id']]) ? 'im_quiz' : $v['status'],
            'begruendung' => $v['begruendung'], 'datum' => lq_datum($v['erstellt'], false),
        ];
    }
    lq_antwort(['vorschlaege' => $liste]);
}

if (!lq_ist_post()) {
    if ($aktion !== 'start') {
        lq_antwort(['fehler' => 'Unbekannte Aktion.'], 400);
    }
    lq_wiederholung_uebernehmen((int)$u['id']);
    $teamBonus = lq_gruppe_belohnen($u);
    $neueAbzeichen = lq_abzeichen_pruefen($u);
    $fortschritt = [];
    foreach (lq_abfrage('SELECT frage_id, richtig, falsch, letzte, version FROM fortschritt WHERE nutzer_id = ?', [$u['id']]) as $r) {
        $fortschritt[$r['frage_id']] = ['r' => (int)$r['richtig'], 'f' => (int)$r['falsch'], 'letzte' => (bool)$r['letzte'], 'v' => (int)$r['version']];
    }
    lq_antwort([
        'nutzer' => ['email' => $u['email'], 'name' => $u['name'], 'admin' => $u['admin']],
        'faecher' => $u['faecher'],
        'fragen' => lq_fragen_fuer($u),
        'kataloge' => (object)lq_kataloge_fuer($u),
        'symbole' => (object)array_intersect_key(LQ_SYMBOLE, array_flip($u['faecher'])),
        'spiel' => lq_spielstand($u),
        'neueAbzeichen' => $neueAbzeichen,
        'teamBonus' => $teamBonus,
        'fortschritt' => (object)$fortschritt,
        'wiederholung' => (object)lq_wiederholung_von((int)$u['id']),
        'intervalle' => LQ_INTERVALLE,
        'gefestigt' => LQ_GEFESTIGT,
        'klausuren' => (object)lq_klausuren_von($u),
        'heute' => lq_heute(),
        'csrf' => $csrf,
    ]);
}

if (!hash_equals($csrf, (string)($_SERVER['HTTP_X_CSRF'] ?? ''))) {
    lq_antwort(['fehler' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 400);
}
$e = json_decode((string)file_get_contents('php://input'), true);
$e = is_array($e) ? $e : [];

// Nur Fragen, die der Nutzer auch sehen darf
function lq_sichtbare_frage(array $u, $id): ?array
{
    if (!is_string($id) || strlen($id) > 80) {
        return null;
    }
    foreach (lq_fragen_fuer($u) as $q) {
        if ($q['id'] === $id) {
            return $q;
        }
    }
    return null;
}

switch ($aktion) {
    case 'ergebnis':
        $q = lq_sichtbare_frage($u, $e['id'] ?? null);
        if (!$q) {
            lq_antwort(['fehler' => 'Frage nicht gefunden.'], 404);
        }
        // Der Server wertet selbst aus: gewählte Optionen (Indizes in der Reihenfolge der Fragendatei)
        $gew = $e['gewaehlt'] ?? null;
        $gewertet = is_array($gew);
        if ($gewertet) {
            $n = count($q['optionen']);
            $wahl = [];
            foreach ($gew as $k) {
                if (!is_int($k) || $k < 0 || $k >= $n) {
                    lq_antwort(['fehler' => 'Ungültige Auswahl.'], 400);
                }
                $wahl[$k] = true;
            }
            if (!$wahl || ($q['typ'] === 'single' && count($wahl) !== 1)) {
                lq_antwort(['fehler' => 'Ungültige Auswahl.'], 400);
            }
            $richtig = true;
            foreach ($q['optionen'] as $k => $o) {
                if ((bool)$o['korrekt'] !== isset($wahl[$k])) {
                    $richtig = false;
                    break;
                }
            }
        } else {
            // Alte, noch offene Seite: Fortschritt speichern, aber keine Punkte
            $richtig = !empty($e['richtig']);
        }
        $vorher = lq_abfrage('SELECT letzte FROM fortschritt WHERE nutzer_id = ? AND frage_id = ?', [$u['id'], $q['id']])->fetchColumn();
        lq_abfrage(
            'INSERT INTO fortschritt (nutzer_id, frage_id, richtig, falsch, letzte, version, geaendert) VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE richtig = richtig + VALUES(richtig), falsch = falsch + VALUES(falsch),
             letzte = VALUES(letzte), version = VALUES(version), geaendert = VALUES(geaendert)',
            [$u['id'], $q['id'], $richtig ? 1 : 0, $richtig ? 0 : 1, $richtig ? 1 : 0, (int)$q['version'], lq_jetzt()]
        );
        $sicher = isset($e['sicher']) && is_bool($e['sicher']) ? $e['sicher'] : null;
        $plan = lq_wiederholung_planen((int)$u['id'], $q['id'], $richtig, $sicher);
        $spiel = $gewertet ? lq_spiel_ergebnis($u, $q, $richtig, $vorher !== false && (int)$vorher === 0) : null;
        lq_antwort(['ok' => true, 'richtig' => $richtig, 'spiel' => $spiel, 'wiederholung' => $plan]);

    case 'klausur':
        $fach = (string)($e['fach'] ?? '');
        $datum = lq_klausur_datum((string)($e['datum'] ?? ''));
        if (!in_array($fach, $u['faecher'], true)) {
            lq_antwort(['fehler' => 'Fach nicht gefunden.'], 404);
        }
        if ($datum === null) {
            lq_antwort(['fehler' => 'Bitte ein Datum zwischen heute und in zwei Jahren wählen.'], 400);
        }
        if ($datum === '') {
            lq_abfrage('DELETE FROM klausuren WHERE nutzer_id = ? AND fach = ?', [$u['id'], $fach]);
        } else {
            lq_abfrage('INSERT INTO klausuren (nutzer_id, fach, datum) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE datum = VALUES(datum)', [$u['id'], $fach, $datum]);
        }
        lq_antwort(['ok' => true, 'klausuren' => (object)lq_klausuren_von($u)]);

    case 'tagesziel':
        $ziel = $e['ziel'] ?? null;
        if (!is_int($ziel) || !in_array($ziel, LQ_TAGESZIELE, true)) {
            lq_antwort(['fehler' => 'Ungültiges Tagesziel.'], 400);
        }
        lq_spieler((int)$u['id']);
        lq_abfrage('UPDATE spieler SET tagesziel = ? WHERE nutzer_id = ?', [$ziel, $u['id']]);
        lq_antwort(['ok' => true, 'spiel' => lq_spielstand($u)]);

    case 'melden':
        $q = lq_sichtbare_frage($u, $e['id'] ?? null);
        $text = trim((string)($e['text'] ?? ''));
        if (!$q) {
            lq_antwort(['fehler' => 'Frage nicht gefunden.'], 404);
        }
        if ($text === '' || mb_strlen($text) > 2000) {
            lq_antwort(['fehler' => 'Bitte einen Text mit höchstens 2000 Zeichen eingeben.'], 400);
        }
        $n = (int)lq_abfrage('SELECT COUNT(*) FROM meldungen WHERE nutzer_id = ? AND erstellt > ?', [$u['id'], lq_jetzt(-3600)])->fetchColumn();
        if ($n >= 30) {
            lq_antwort(['fehler' => 'Zu viele Meldungen in kurzer Zeit. Bitte später weitermachen.'], 429);
        }
        lq_abfrage(
            'INSERT INTO meldungen (nutzer_id, frage_id, version, text, erstellt) VALUES (?, ?, ?, ?, ?)',
            [$u['id'], $q['id'], (int)$q['version'], $text, lq_jetzt()]
        );
        lq_antwort(['ok' => true]);

    case 'vorschlagen':
        [$fehler, $d] = lq_vorschlag_pruefen($e, $u['faecher']);
        if ($fehler !== '') {
            lq_antwort(['fehler' => $fehler], 400);
        }
        $n = (int)lq_abfrage('SELECT COUNT(*) FROM vorschlaege WHERE nutzer_id = ? AND erstellt > ?', [$u['id'], lq_jetzt(-86400)])->fetchColumn();
        if ($n >= 30) {
            lq_antwort(['fehler' => 'Heute sind schon viele Vorschläge eingegangen. Bitte morgen weitermachen.'], 429);
        }
        lq_abfrage(
            'INSERT INTO vorschlaege (nutzer_id, fach, einheit, frage, antwort, quelle, anmerkung, erstellt) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$u['id'], $d['fach'], $d['einheit'], $d['frage'], $d['antwort'], $d['quelle'], $d['anmerkung'], lq_jetzt()]
        );
        lq_antwort(['ok' => true]);

    case 'zuruecksetzen':
        lq_abfrage('DELETE FROM fortschritt WHERE nutzer_id = ?', [$u['id']]);
        lq_abfrage('DELETE FROM wiederholung WHERE nutzer_id = ?', [$u['id']]);
        lq_antwort(['ok' => true]);

    default:
        lq_antwort(['fehler' => 'Unbekannte Aktion.'], 400);
}
