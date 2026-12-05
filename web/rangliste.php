<?php
// Eigener Spielstand, Rangliste und Abzeichen. Die Teilnahme an der Rangliste ist freiwillig.
require __DIR__ . '/inc/app.php';

$u = lq_login_noetig();
$nid = (int)$u['id'];
$s = lq_spieler($nid);

$zeitraum = in_array($_GET['zeitraum'] ?? '', ['woche', 'monat', 'gesamt'], true) ? (string)$_GET['zeitraum'] : 'woche';
$fach = in_array($_GET['fach'] ?? '', $u['faecher'], true) ? (string)$_GET['fach'] : '';
$query = http_build_query(array_filter(['zeitraum' => $zeitraum, 'fach' => $fach], 'strlen'));

if (lq_ist_post()) {
    lq_csrf_pruefen();
    $aktion = (string)($_POST['aktion'] ?? '');
    if ($aktion === 'teilnehmen' || $aktion === 'name') {
        [$fehler, $name] = lq_spielname_pruefen((string)($_POST['spielname'] ?? ''), $nid);
        if ($fehler === '') {
            try {
                lq_abfrage('UPDATE spieler SET spielname = ?, rangliste = 1 WHERE nutzer_id = ?', [$name, $nid]);
                lq_meldung($aktion === 'teilnehmen' ? 'Du bist jetzt in der Rangliste als „' . $name . '“.' : 'Spielname geändert.');
            } catch (PDOException $e) {
                $fehler = 'Diesen Spielnamen hat schon jemand. Bitte einen anderen wählen.';
            }
        }
        if ($fehler !== '') {
            lq_meldung($fehler, 'fehler');
        }
    } elseif ($aktion === 'austreten') {
        lq_abfrage('UPDATE spieler SET rangliste = 0 WHERE nutzer_id = ?', [$nid]);
        lq_meldung('Du bist nicht mehr in der Rangliste. Punkte und Abzeichen bleiben erhalten.');
    } elseif ($aktion === 'tagesziel') {
        $ziel = (int)($_POST['tagesziel'] ?? 0);
        if (in_array($ziel, LQ_TAGESZIELE, true)) {
            lq_abfrage('UPDATE spieler SET tagesziel = ? WHERE nutzer_id = ?', [$ziel, $nid]);
            lq_meldung('Neues Tagesziel: ' . $ziel . ' Fragen pro Tag.');
        }
    }
    lq_weiter(lq_url('rangliste.php') . ($query !== '' ? '?' . $query : ''));
}

lq_gruppe_belohnen($u);
lq_abzeichen_pruefen($u);
$stand = lq_spielstand($u);
$gruppe = $stand['gruppe'];
$gruppeProzent = $gruppe['ziel'] > 0 ? min(100, (int)round(100 * $gruppe['stand'] / $gruppe['ziel'])) : 0;
$erinnerung = lq_erinnerung($nid);
$lv = $stand['level'];
$prozent = $lv['bis'] > $lv['von'] ? (int)round(100 * ($lv['xp'] - $lv['von']) / ($lv['bis'] - $lv['von'])) : 100;
$heute = $stand['heute'];

$liste = lq_rangliste($zeitraum, $fach);
$ids = array_map(fn($r) => (int)$r['nutzer_id'], $liste);
$xpAlle = [];
if ($ids) {
    $platzhalter = implode(',', array_fill(0, count($ids), '?'));
    foreach (lq_abfrage("SELECT nutzer_id, SUM(punkte) AS xp FROM punkte WHERE nutzer_id IN ($platzhalter) GROUP BY nutzer_id", $ids)->fetchAll() as $r) {
        $xpAlle[(int)$r['nutzer_id']] = (int)$r['xp'];
    }
}
$ichDabei = in_array($nid, $ids, true);

$alleAbzeichen = lq_abzeichen_alle($u);
$erhalten = [];
foreach (lq_abfrage('SELECT code, erhalten FROM abzeichen WHERE nutzer_id = ?', [$nid])->fetchAll() as $r) {
    $erhalten[$r['code']] = $r['erhalten'];
}
$zeitraumText = ['woche' => 'Diese Woche', 'monat' => 'Dieser Monat', 'gesamt' => 'Gesamt'];

lq_kopf('Rangliste', $u, 'rangliste');
?>
<h1>Erfolge und Rangliste</h1>

<section class="card stand">
  <div class="stand-kopf">
    <span class="level">Level <?= (int)$lv['level'] ?></span>
    <span class="kleintext"><?= number_format($lv['xp'], 0, ',', '.') ?> Punkte · noch <?= number_format($lv['bis'] - $lv['xp'], 0, ',', '.') ?> bis Level <?= (int)$lv['level'] + 1 ?></span>
  </div>
  <div class="fortschritt" role="progressbar" aria-label="Fortschritt zum nächsten Level" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $prozent ?>"><i style="width:<?= $prozent ?>%"></i></div>
  <div class="stand-werte">
    <div><b>🔥 <?= (int)$stand['serie'] ?></b><span><?= $stand['serie'] === 1 ? 'Tag' : 'Tage' ?> Lernserie</span></div>
    <div><b><?= $heute['geschafft'] ? '✅ ' : '' ?><?= (int)$heute['beantwortet'] ?> / <?= (int)$heute['ziel'] ?></b><span>Tagesziel heute</span></div>
    <div><b><?= number_format($stand['woche'], 0, ',', '.') ?></b><span>Punkte diese Woche</span></div>
    <div><b><?= (int)$stand['folgeBest'] ?></b><span>beste Folge richtiger Antworten</span></div>
  </div>
  <form method="post" class="zeile" style="margin-top:12px">
    <?= lq_csrf_feld() ?><input type="hidden" name="aktion" value="tagesziel">
    <label for="tagesziel" class="kleintext">Tagesziel</label>
    <select id="tagesziel" name="tagesziel" style="width:auto">
      <?php foreach (LQ_TAGESZIELE as $z): ?><option value="<?= $z ?>"<?= $z === (int)$s['tagesziel'] ? ' selected' : '' ?>><?= $z ?> Fragen pro Tag</option><?php endforeach; ?>
    </select>
    <button class="btn klein zweit" type="submit">Speichern</button>
  </form>
  <p class="kleintext" style="margin-bottom:0">Die Lernserie zählt Tage in Folge, an denen du dein Tagesziel schaffst. Ein kleines Ziel, das du jeden Tag erreichst, bringt mehr als ein großes, das du oft verpasst.
    <?php if (lq_mail_moeglich()): ?><a href="<?= h(lq_url('konto.php')) ?>#erinnerung"><?= $erinnerung['aktiv'] ? 'Erinnerung per Mail: an, um ' . (int)$erinnerung['stunde'] . ' Uhr' : 'Erinnerung per Mail einschalten' ?></a><?php endif; ?></p>
</section>

<section class="card">
  <h2>👥 Gruppenziel der Woche</h2>
  <?php if ($gruppe['ziel'] > 0): ?>
    <div class="stand-kopf"><b><?= number_format($gruppe['stand'], 0, ',', '.') ?> von <?= number_format($gruppe['ziel'], 0, ',', '.') ?> Fragen</b>
      <span class="kleintext"><?= $gruppe['geschafft'] ? '✅ geschafft' : 'noch ' . number_format($gruppe['ziel'] - $gruppe['stand'], 0, ',', '.') . ' Fragen' ?></span></div>
    <div class="fortschritt gruppe-balken" role="progressbar" aria-label="Gruppenziel der Woche" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $gruppeProzent ?>"><i style="width:<?= $gruppeProzent ?>%"></i></div>
  <?php else: ?>
    <p>Diese Woche hat noch niemand gelernt. Mit der ersten Antwort entsteht das Ziel.</p>
  <?php endif; ?>
  <p class="kleintext" style="margin-bottom:0">Alle machen automatisch mit, Namen werden hier nicht gezeigt. Das Ziel wächst mit: Wer diese Woche anfängt zu lernen, bringt sein Tagesziel an <?= LQ_TEAM_TAGE ?> Tagen ein, wer erst ab Freitag einsteigt, an weniger.<?= $gruppe['dabei'] ? ' Diese Woche ' . ((int)$gruppe['dabei'] === 1 ? 'ist 1 Person' : 'sind ' . (int)$gruppe['dabei'] . ' Personen') . ' dabei.' : '' ?>
    Einmal geschafft, bleibt es geschafft. Dann gibt es +<?= LQ_TEAM_BONUS ?> Punkte für alle, die in der Woche mitlernen, auch für alle, die danach noch dazukommen.</p>
</section>

<section class="card">
  <h2>Rangliste</h2>
  <nav class="reiter" aria-label="Zeitraum">
    <?php foreach ($zeitraumText as $wert => $text): ?>
      <a href="?<?= h(http_build_query(array_filter(['zeitraum' => $wert, 'fach' => $fach], 'strlen'))) ?>"<?= $wert === $zeitraum ? ' aria-current="page"' : '' ?>><?= $text ?></a>
    <?php endforeach; ?>
  </nav>
  <?php if (count($u['faecher']) > 1): ?>
  <form method="get" class="zeile" style="margin:10px 0">
    <input type="hidden" name="zeitraum" value="<?= h($zeitraum) ?>">
    <label for="fachwahl" class="kleintext">Fach</label>
    <select id="fachwahl" name="fach" style="width:auto">
      <option value="">Alle Fächer</option>
      <?php foreach ($u['faecher'] as $f): ?><option value="<?= h($f) ?>"<?= $f === $fach ? ' selected' : '' ?>><?= h(lq_symbol($f) . ' ' . $f) ?></option><?php endforeach; ?>
    </select>
    <button class="btn klein zweit" type="submit">Anzeigen</button>
  </form>
  <?php endif; ?>

  <?php if (!$liste): ?>
    <p class="kleintext"><?= $zeitraum === 'woche' ? 'Diese Woche hat noch niemand aus der Rangliste Punkte gesammelt. Die Woche beginnt montags neu.' : 'Noch keine Punkte in diesem Zeitraum.' ?></p>
  <?php else: ?>
  <div class="tabellenrahmen"><table class="tabelle rangtabelle">
    <thead><tr><th class="zahl">Platz</th><th>Spielname</th><th class="zahl">Level</th><th class="zahl">Punkte</th></tr></thead>
    <tbody>
    <?php foreach ($liste as $r): $ich = (int)$r['nutzer_id'] === $nid; ?>
      <tr<?= $ich ? ' class="ich"' : '' ?>>
        <td class="zahl"><?= $r['platz'] <= 3 ? ['🥇', '🥈', '🥉'][$r['platz'] - 1] : (int)$r['platz'] ?></td>
        <td><?= h($r['spielname']) ?><?= $ich ? ' <span class="kleintext">(du)</span>' : '' ?></td>
        <td class="zahl"><?= lq_level($xpAlle[(int)$r['nutzer_id']] ?? 0)['level'] ?></td>
        <td class="zahl"><?= number_format($r['punkte'], 0, ',', '.') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
  <p class="kleintext"><?= $fach !== '' ? 'Punkte aus Fragen in ' . h($fach) . '.' : 'Punkte aus allen Fächern, einschließlich Tagesziel-Bonus.' ?>
    <?= $stand['rangliste'] && !$ichDabei ? ' Du bist dabei, hast in diesem Zeitraum aber noch keine Punkte.' : '' ?></p>

  <?php if ($stand['rangliste']): ?>
    <details>
      <summary class="kleintext">Du bist dabei als „<?= h($stand['spielname']) ?>“. Spielname ändern oder austreten</summary>
      <form method="post" class="zeile" style="margin-top:8px">
        <?= lq_csrf_feld() ?><input type="hidden" name="aktion" value="name">
        <input type="text" name="spielname" value="<?= h($stand['spielname']) ?>" maxlength="20" required aria-label="Spielname" style="max-width:240px">
        <button class="btn klein zweit" type="submit">Ändern</button>
      </form>
      <form method="post" style="margin-top:8px"><?= lq_csrf_feld() ?><input type="hidden" name="aktion" value="austreten">
        <button class="btn klein gefahr" type="submit">Nicht mehr in der Rangliste erscheinen</button></form>
    </details>
  <?php else: ?>
    <div class="linkbox">
      <p style="margin:0 0 6px"><b>Mitmachen?</b> Die Rangliste ist freiwillig. Andere sehen nur deinen Spielnamen, dein Level und deine Punkte, nicht deine Mailadresse und nicht, welche Fragen du falsch hattest. Du kannst jederzeit wieder austreten.</p>
      <form method="post" class="zeile">
        <?= lq_csrf_feld() ?><input type="hidden" name="aktion" value="teilnehmen">
        <input type="text" name="spielname" maxlength="20" minlength="3" required placeholder="Spielname, z. B. Lernfuchs" aria-label="Spielname" style="max-width:240px">
        <button class="btn klein" type="submit">Teilnehmen</button>
      </form>
    </div>
  <?php endif; ?>
</section>

<section class="card">
  <h2>Abzeichen <span class="kleintext">(<?= count(array_intersect_key($erhalten, $alleAbzeichen)) ?> von <?= count($alleAbzeichen) ?>)</span></h2>
  <ul class="abzeichen">
    <?php foreach ($alleAbzeichen as $code => $a): $hat = isset($erhalten[$code]); ?>
      <li class="<?= $hat ? 'hat' : 'offen' ?>">
        <span class="symbol" aria-hidden="true"><?= h($a['icon']) ?></span>
        <span><b><?= h($a['name']) ?></b><small><?= h($a['text']) ?><?= $hat ? ' · ' . h(lq_datum($erhalten[$code], false)) : '' ?></small></span>
      </li>
    <?php endforeach; ?>
  </ul>
</section>

<section class="card">
  <h2>So funktionieren Punkte und Wiederholung</h2>
  <ul class="kleintext regeln">
    <li>Richtige Antwort: 10 Punkte (leicht), 15 (mittel), 20 (schwer).</li>
    <li>Pro Frage und Tag zählt die erste richtige Antwort. Wiederholen an einem anderen Tag zählt wieder: Verteiltes Wiederholen festigt das Wissen am besten.</li>
    <li>Fehler ausgebügelt: War deine letzte Antwort auf eine Frage falsch und ist sie jetzt richtig, gibt es 5 Punkte extra.</li>
    <li>Tagesziel geschafft: einmal am Tag <?= LQ_ZIEL_BONUS ?> Punkte extra.</li>
    <li>Gruppenziel der Woche geschafft: <?= LQ_TEAM_BONUS ?> Punkte für alle, die in der Woche mitlernen.</li>
    <li>Level: Level 2 ab 100 Punkten, Level 3 ab 300, Level 4 ab 600, Level 5 ab 1.000 und so weiter.</li>
    <li>Die Wochenwertung beginnt jeden Montag neu. So hat jede Woche jeder eine Chance.</li>
    <li>Wiederholung: Eine sicher richtig beantwortete Frage kommt nach <?= implode(', ', array_slice(LQ_INTERVALLE, 0, -1)) ?> und <?= LQ_INTERVALLE[count(LQ_INTERVALLE) - 1] ?> Tagen wieder. Falsch oder geraten: am nächsten Tag. Nach drei richtigen Antworten mit Abstand gilt eine Frage als gefestigt.</li>
    <li>„Sicher“ oder „Geraten“: Ehrlich wählen lohnt sich. Punkte gibt es für beides gleich, aber geratene Fragen kommen früher wieder.</li>
  </ul>
</section>
<?php lq_fuss();
