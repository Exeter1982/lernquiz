<?php
// Nutzerverwaltung: Einladen, Fächer zuweisen, Prüfer bestimmen, Links erzeugen, sperren, entfernen
require __DIR__ . '/../inc/app.php';

$admin = lq_admin_noetig();
$faecher = lq_faecher();
$mailAktiv = !empty(lq_config()['mail_aktiv']);

function lq_faecher_aus_post(array $erlaubt, string $feld = 'faecher'): array
{
    $gew = $_POST[$feld] ?? [];
    return is_array($gew) ? array_values(array_intersect($erlaubt, array_map('strval', $gew))) : [];
}

function lq_faecher_speichern(int $id, array $liste): void
{
    lq_abfrage('DELETE FROM nutzer_faecher WHERE nutzer_id = ?', [$id]);
    foreach ($liste as $f) {
        lq_abfrage('INSERT INTO nutzer_faecher (nutzer_id, fach) VALUES (?, ?)', [$id, $f]);
    }
}

// Link erzeugen, optional mailen, und einmalig auf der Seite anzeigen
function lq_link_ausgeben(array $n, bool $mailen): void
{
    $zweck = $n['passwort'] === null ? 'einladung' : 'reset';
    $url = lq_link_erzeugen((int)$n['id'], $zweck);
    $gemailt = $mailen && lq_link_mailen($n, $url, $zweck);
    $_SESSION['neuer_link'] = ['email' => $n['email'], 'url' => $url, 'zweck' => $zweck, 'gemailt' => $gemailt, 'mail_versucht' => $mailen];
}

if (lq_ist_post()) {
    lq_csrf_pruefen();
    $aktion = (string)($_POST['aktion'] ?? '');

    if ($aktion === 'anlegen') {
        $email = lq_email_normal((string)($_POST['email'] ?? ''));
        $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 100);
        if (!lq_email_gueltig($email)) {
            lq_meldung('Bitte eine gültige Mailadresse eingeben.', 'fehler');
        } elseif (lq_abfrage('SELECT id FROM nutzer WHERE email = ?', [$email])->fetchColumn()) {
            lq_meldung('Diese Adresse ist schon eingetragen.', 'fehler');
        } else {
            lq_abfrage('INSERT INTO nutzer (email, name, erstellt) VALUES (?, ?, ?)', [$email, $name, lq_jetzt()]);
            $id = (int)lq_db()->lastInsertId();
            lq_faecher_speichern($id, lq_faecher_aus_post($faecher));
            lq_link_ausgeben(lq_abfrage('SELECT * FROM nutzer WHERE id = ?', [$id])->fetch(), $mailAktiv && !empty($_POST['mailen']));
            lq_meldung($email . ' ist eingetragen.');
        }
        lq_weiter(lq_url('admin/nutzer.php'));
    }

    $id = (int)($_POST['id'] ?? 0);
    $n = lq_abfrage("SELECT * FROM nutzer WHERE id = ? AND rolle = 'nutzer'", [$id])->fetch();
    if (!$n) {
        lq_meldung('Nutzer nicht gefunden.', 'fehler');
        lq_weiter(lq_url('admin/nutzer.php'));
    }
    $anker = '#n' . $id;
    switch ($aktion) {
        case 'faecher':
            lq_faecher_speichern($id, lq_faecher_aus_post($faecher));
            lq_meldung('Fächer für ' . $n['email'] . ' gespeichert.');
            break;
        case 'pruefen':
            // Prüfer (Co-Admin): darf in diesen Fächern Fragen freigeben. Wer prüft, lernt das Fach auch.
            $pf = lq_faecher_aus_post($faecher, 'pruefen');
            lq_abfrage('DELETE FROM pruefer_faecher WHERE nutzer_id = ?', [$id]);
            foreach ($pf as $f) {
                lq_abfrage('INSERT INTO pruefer_faecher (nutzer_id, fach) VALUES (?, ?)', [$id, $f]);
                lq_abfrage('INSERT IGNORE INTO nutzer_faecher (nutzer_id, fach) VALUES (?, ?)', [$id, $f]);
            }
            lq_meldung($pf ? $n['email'] . ' prüft jetzt: ' . implode(', ', $pf) . '.' : $n['email'] . ' ist kein Prüfer mehr.');
            break;
        case 'link':
            lq_link_ausgeben($n, false);
            break;
        case 'mail':
            lq_link_ausgeben($n, true);
            break;
        case 'sperren':
            lq_abfrage('UPDATE nutzer SET gesperrt = 1, sitzung_version = sitzung_version + 1 WHERE id = ?', [$id]);
            lq_abfrage('DELETE FROM tokens WHERE nutzer_id = ?', [$id]);
            lq_meldung($n['email'] . ' ist gesperrt und sofort abgemeldet.');
            break;
        case 'entsperren':
            lq_abfrage('UPDATE nutzer SET gesperrt = 0 WHERE id = ?', [$id]);
            lq_meldung($n['email'] . ' ist wieder freigeschaltet.');
            break;
        case 'rangliste_raus':
            lq_abfrage('UPDATE spieler SET rangliste = 0, spielname = NULL WHERE nutzer_id = ?', [$id]);
            lq_meldung($n['email'] . ' ist nicht mehr in der Rangliste. Der Spielname ist gelöscht.');
            break;
        case 'punkte_null':
            lq_abfrage('DELETE FROM punkte WHERE nutzer_id = ?', [$id]);
            lq_abfrage('DELETE FROM aktivitaet WHERE nutzer_id = ?', [$id]);
            lq_abfrage('DELETE FROM abzeichen WHERE nutzer_id = ?', [$id]);
            lq_abfrage('UPDATE spieler SET folge = 0, folge_best = 0 WHERE nutzer_id = ?', [$id]);
            lq_meldung('Punkte, Lernserie und Abzeichen von ' . $n['email'] . ' sind zurückgesetzt.');
            break;
        case 'entfernen':
            lq_abfrage('DELETE FROM nutzer WHERE id = ?', [$id]);
            lq_meldung($n['email'] . ' ist entfernt. Der Zugang ist beendet.');
            $anker = '';
            break;
    }
    lq_weiter(lq_url('admin/nutzer.php') . $anker);
}

$neuerLink = $_SESSION['neuer_link'] ?? null;
unset($_SESSION['neuer_link']);

$liste = lq_abfrage("SELECT n.*, t.zweck, t.ablauf, s.spielname, s.rangliste,
    (SELECT COALESCE(SUM(p.punkte), 0) FROM punkte p WHERE p.nutzer_id = n.id) AS xp
    FROM nutzer n LEFT JOIN tokens t ON t.nutzer_id = n.id LEFT JOIN spieler s ON s.nutzer_id = n.id
    WHERE n.rolle = 'nutzer' ORDER BY n.gesperrt, n.email")->fetchAll();
$zuordnung = [];
foreach (lq_abfrage('SELECT nutzer_id, fach FROM nutzer_faecher')->fetchAll() as $r) {
    $zuordnung[(int)$r['nutzer_id']][] = $r['fach'];
}
$prueft = [];
foreach (lq_abfrage('SELECT nutzer_id, fach FROM pruefer_faecher')->fetchAll() as $r) {
    $prueft[(int)$r['nutzer_id']][] = $r['fach'];
}
// Freigaben je Prüfer, die noch gelten (letzte Änderung dieser Person, Frage weiter freigegeben)
$freigabenVon = [];
$freigaben = lq_freigaben();
foreach (lq_letzte_pruefungen() as $schl => $p) {
    if ($p['nutzer_id'] !== null && $p['status'] === 'geprueft' && ($freigaben[$schl] ?? '') === 'geprueft') {
        $freigabenVon[(int)$p['nutzer_id']] = ($freigabenVon[(int)$p['nutzer_id']] ?? 0) + 1;
    }
}

function lq_faecher_felder(array $faecher, array $gewaehlt, string $feld = 'faecher'): string
{
    $h = '<div class="faecherwahl">';
    foreach ($faecher as $f) {
        $h .= '<label class="wahl"><input type="checkbox" name="' . h($feld) . '[]" value="' . h($f) . '"' . (in_array($f, $gewaehlt, true) ? ' checked' : '') . '><span>' . h($f) . '</span></label>';
    }
    return $h . '</div>';
}

function lq_knopf(int $id, string $aktion, string $text, string $klasse = 'zweit', string $frage = ''): string
{
    return '<form method="post" class="inline"' . ($frage !== '' ? ' data-bestaetigen="' . h($frage) . '"' : '') . '>' . lq_csrf_feld()
        . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="aktion" value="' . h($aktion) . '">'
        . '<button class="btn klein ' . h($klasse) . '" type="submit">' . h($text) . '</button></form>';
}

lq_kopf('Nutzer', $admin, 'admin/nutzer.php', ['breit' => true]);
?>
<h1>Nutzer</h1>

<?php if ($neuerLink): ?>
  <div class="linkbox" role="status">
    <b><?= $neuerLink['zweck'] === 'einladung' ? 'Einladungslink' : 'Link für ein neues Passwort' ?> für <?= h($neuerLink['email']) ?></b>
    <?php if ($neuerLink['mail_versucht']): ?>
      <p class="kleintext" style="margin:4px 0 0"><?= $neuerLink['gemailt'] ? 'Die Mail ist verschickt. Du kannst den Link auch selbst weitergeben.' : 'Die Mail konnte nicht verschickt werden. Bitte den Link selbst weitergeben.' ?></p>
    <?php endif; ?>
    <input type="text" readonly value="<?= h($neuerLink['url']) ?>" id="neuerLink" aria-label="Link">
    <div class="zeile"><button class="btn klein" type="button" data-kopieren="neuerLink">Link kopieren</button>
      <span class="kleintext">Wird nur jetzt angezeigt. Gültig <?= h(lq_dauer((int)lq_config()[$neuerLink['zweck'] === 'einladung' ? 'einladung_stunden' : 'reset_stunden'])) ?>, nur einmal benutzbar.</span></div>
  </div>
<?php endif; ?>

<section class="card">
  <h2>Person einladen</h2>
  <form method="post" class="formular">
    <?= lq_csrf_feld() ?>
    <input type="hidden" name="aktion" value="anlegen">
    <div class="felder">
      <label>Mailadresse<input type="email" name="email" required maxlength="190"></label>
      <label>Name <small>(optional, nur für dich)</small><input type="text" name="name" maxlength="100"></label>
    </div>
    <fieldset><legend>Fächer</legend><?= lq_faecher_felder($faecher, []) ?></fieldset>
    <?php if ($mailAktiv): ?>
      <label class="wahl" style="font-weight:400"><input type="checkbox" name="mailen" value="1" checked><span>Einladung direkt per Mail schicken</span></label>
    <?php endif; ?>
    <button class="btn" type="submit">Eintragen und Link erzeugen</button>
  </form>
</section>

<section class="card">
  <div class="nutzer-kopf"><h2>Eingetragene Adressen (<?= count($liste) ?>)</h2>
    <?php if (count($liste) > 5): ?><input type="search" id="nutzerSuche" placeholder="Suchen …" aria-label="Nutzer suchen" style="max-width:240px"><?php endif; ?></div>
  <?php if (!$liste): ?><p class="kleintext">Noch niemand eingeladen.</p><?php endif; ?>
  <?php foreach ($liste as $n):
      $id = (int)$n['id'];
      $gew = $zuordnung[$id] ?? [];
      $pf = array_values(array_intersect($faecher, $prueft[$id] ?? []));
      if ((int)$n['gesperrt']) {
          $status = '<span class="badge bad">gesperrt</span>';
      } elseif ($n['passwort'] === null) {
          $gueltig = $n['ablauf'] && strtotime($n['ablauf']) > time();
          $status = $gueltig ? '<span class="badge warn">eingeladen, Link gültig bis ' . h(lq_datum($n['ablauf'], false)) . '</span>' : '<span class="badge warn">eingeladen, Link abgelaufen</span>';
      } else {
          $status = '<span class="badge ok">aktiv</span>';
      }
  ?>
    <div class="nutzer" id="n<?= $id ?>" data-suche="<?= h(mb_strtolower($n['email'] . ' ' . $n['name'] . ' ' . implode(' ', $gew) . ($pf ? ' prüfer' : ''))) ?>">
      <div class="nutzer-kopf">
        <span><strong><?= h($n['email']) ?></strong><?= $n['name'] !== '' ? ' <span class="kleintext">· ' . h($n['name']) . '</span>' : '' ?></span>
        <span class="meta" style="margin:0"><?= $pf ? '<span class="badge kat">Prüfer</span> ' : '' ?><?= $status ?></span>
      </div>
      <p class="kleintext" style="margin:2px 0 0">
        Fächer: <?= $gew ? h(implode(', ', array_values(array_intersect($faecher, $gew)))) : '<b>keine</b>' ?>
        · zuletzt angemeldet: <?= h(lq_datum($n['letzter_login'])) ?>
        · <?= (int)$n['xp'] ?> Punkte<?= $n['spielname'] !== null && (int)$n['rangliste'] ? ' · Rangliste als „' . h($n['spielname']) . '“' : '' ?>
        <?php if ($pf): ?><br>Prüft: <b><?= h(implode(', ', $pf)) ?></b> · <?php $fz = $freigabenVon[$id] ?? 0; ?><?= $fz ?> <?= $fz === 1 ? 'Frage' : 'Fragen' ?> freigegeben<?php endif; ?>
      </p>
      <details>
        <summary class="kleintext">Fächer ändern</summary>
        <form method="post">
          <?= lq_csrf_feld() ?>
          <input type="hidden" name="aktion" value="faecher"><input type="hidden" name="id" value="<?= $id ?>">
          <?= lq_faecher_felder($faecher, $gew) ?>
          <button class="btn klein" type="submit">Fächer speichern</button>
        </form>
      </details>
      <details>
        <summary class="kleintext"><?= $pf ? 'Prüfer-Fächer ändern' : 'Als Prüfer einsetzen' ?></summary>
        <form method="post">
          <?= lq_csrf_feld() ?>
          <input type="hidden" name="aktion" value="pruefen"><input type="hidden" name="id" value="<?= $id ?>">
          <p class="kleintext" style="margin:6px 0">Prüfer sehen unter „Prüfen“ alle Fragen ihrer Fächer mit Lösungen, können sie freigeben und Fehler melden. Verwerfen kannst nur du.</p>
          <?= lq_faecher_felder($faecher, $pf, 'pruefen') ?>
          <button class="btn klein" type="submit">Prüfer-Fächer speichern</button>
        </form>
      </details>
      <div class="zeile">
        <?php if (!(int)$n['gesperrt']): ?>
          <?= lq_knopf($id, 'link', $n['passwort'] === null ? 'Einladungslink erzeugen' : 'Link für neues Passwort') ?>
          <?php if ($mailAktiv): ?><?= lq_knopf($id, 'mail', 'Link per Mail') ?><?php endif; ?>
          <?= lq_knopf($id, 'sperren', 'Sperren', 'gefahr', $n['email'] . ' sperren? Die Person wird sofort abgemeldet.') ?>
        <?php else: ?>
          <?= lq_knopf($id, 'entsperren', 'Entsperren') ?>
        <?php endif; ?>
        <?php if ($n['spielname'] !== null && (int)$n['rangliste']): ?><?= lq_knopf($id, 'rangliste_raus', 'Aus Rangliste nehmen', 'zweit', $n['email'] . ' aus der Rangliste nehmen? Der Spielname wird gelöscht, die Punkte bleiben.') ?><?php endif; ?>
        <?php if ((int)$n['xp'] > 0): ?><?= lq_knopf($id, 'punkte_null', 'Punkte zurücksetzen', 'gefahr', 'Punkte, Lernserie und Abzeichen von ' . $n['email'] . ' löschen? Der Lernfortschritt bleibt.') ?><?php endif; ?>
        <?= lq_knopf($id, 'entfernen', 'Entfernen', 'gefahr', $n['email'] . ' endgültig entfernen? Lernfortschritt wird gelöscht, Meldungen bleiben erhalten.') ?>
      </div>
    </div>
  <?php endforeach; ?>
</section>
<p class="kleintext">Dein Admin-Konto: <?= h($admin['email']) ?>. Als Admin siehst du alle Fächer.</p>
<?php lq_fuss(['assets/admin.js?v=1']);
