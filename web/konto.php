<?php
require __DIR__ . '/inc/app.php';

$u = lq_login_noetig();
$fehler = '';
$mailMoeglich = lq_mail_moeglich();

if (lq_ist_post() && ($_POST['aktion'] ?? '') === 'erinnerung') {
    lq_csrf_pruefen();
    $an = !empty($_POST['aktiv']) && $mailMoeglich;
    lq_erinnerung_setzen((int)$u['id'], $an, (int)($_POST['stunde'] ?? 19));
    lq_meldung($an ? 'Erinnerung eingeschaltet.' : 'Erinnerung ausgeschaltet.');
    lq_weiter(lq_url('konto.php') . '#erinnerung');
}

if (lq_ist_post()) {
    lq_csrf_pruefen();
    $alt = (string)($_POST['alt'] ?? '');
    $neu = (string)($_POST['passwort'] ?? '');
    if (!password_verify($alt, (string)$u['passwort'])) {
        $fehler = 'Das bisherige Passwort stimmt nicht.';
    } else {
        $fehler = lq_passwort_pruefen($neu, (string)($_POST['wdh'] ?? '')) ?? '';
    }
    if ($fehler === '') {
        // Neue Sitzungsversion: Alle anderen Geräte werden abgemeldet
        lq_abfrage('UPDATE nutzer SET passwort = ?, sitzung_version = sitzung_version + 1 WHERE id = ?', [password_hash($neu, PASSWORD_DEFAULT), $u['id']]);
        lq_anmelden(lq_abfrage('SELECT * FROM nutzer WHERE id = ?', [$u['id']])->fetch());
        lq_meldung('Passwort geändert. Andere Geräte sind jetzt abgemeldet.');
        lq_weiter(lq_url('konto.php'));
    }
}

$erinnerung = lq_erinnerung((int)$u['id']);
$tagesziel = (int)lq_spieler((int)$u['id'])['tagesziel'];

lq_kopf('Konto', $u, 'konto');
?>
<section class="card schmal">
  <h1>Dein Konto</h1>
  <p>Angemeldet als <b><?= h($u['email']) ?></b></p>
  <p class="kleintext">Deine Fächer: <?= $u['faecher'] ? h(implode(', ', $u['faecher'])) : 'noch keine' ?></p>
</section>
<section class="card schmal" id="erinnerung">
  <h2>Erinnerung per Mail</h2>
  <?php if (!$mailMoeglich): ?>
    <p class="kleintext">Erinnerungsmails sind auf diesem Server noch nicht eingerichtet.<?= $u['admin'] ? ' Dafür in <code>inc/config.php</code> <code>mail_aktiv</code> auf <code>true</code> setzen und <code>mail_absender</code> eintragen (siehe Admin-Übersicht).' : '' ?></p>
  <?php else: ?>
  <form method="post" class="formular">
    <?= lq_csrf_feld() ?><input type="hidden" name="aktion" value="erinnerung">
    <label class="wahl"><input type="checkbox" name="aktiv" value="1"<?= $erinnerung['aktiv'] ? ' checked' : '' ?>>
      <span>Erinnere mich, wenn mein Tagesziel (<?= $tagesziel ?> Fragen) noch offen ist</span></label>
    <label>Uhrzeit
      <select name="stunde" style="width:auto">
        <?php foreach (LQ_ERINNERUNG_STUNDEN as $st): ?><option value="<?= $st ?>"<?= $st === $erinnerung['stunde'] ? ' selected' : '' ?>><?= $st ?> Uhr</option><?php endforeach; ?>
      </select></label>
    <button class="btn" type="submit">Speichern</button>
  </form>
  <ul class="kleintext regeln" style="margin-top:12px">
    <li>Höchstens eine Mail am Tag, an <?= h($u['email']) ?>.</li>
    <li>Nur wenn dein Tagesziel noch offen ist. Schon geschafft: keine Mail.</li>
    <li>Lernst du <?= LQ_ERINNERUNG_PAUSE ?> Tage nicht, pausiert die Erinnerung, bis du wieder lernst.</li>
    <li>Abmelden geht jederzeit hier oder mit einem Klick unten in jeder Mail.</li>
  </ul>
  <?php endif; ?>
</section>
<section class="card schmal">
  <h2>Passwort ändern</h2>
  <?php if ($fehler): ?><div class="banner bad" role="alert"><?= h($fehler) ?></div><?php endif; ?>
  <form method="post" class="formular">
    <?= lq_csrf_feld() ?><input type="hidden" name="aktion" value="passwort">
    <input type="email" name="email" value="<?= h($u['email']) ?>" autocomplete="username" hidden>
    <label>Bisheriges Passwort
      <input type="password" name="alt" required autocomplete="current-password"></label>
    <label>Neues Passwort <small>(mindestens <?= LQ_MIN_PASSWORT ?> Zeichen)</small>
      <input type="password" name="passwort" required minlength="<?= LQ_MIN_PASSWORT ?>" autocomplete="new-password"></label>
    <label>Neues Passwort wiederholen
      <input type="password" name="wdh" required minlength="<?= LQ_MIN_PASSWORT ?>" autocomplete="new-password"></label>
    <button class="btn" type="submit">Passwort ändern</button>
  </form>
</section>
<?php lq_fuss();
