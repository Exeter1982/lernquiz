<?php
// Ersteinrichtung: legt die Tabellen und das Admin-Konto an.
// Gesperrt, sobald ein Admin existiert oder install_schluessel in config.php leer ist.
require __DIR__ . '/inc/app.php';

$c = lq_config();
$schluessel = (string)$c['install_schluessel'];
if ($schluessel === '') {
    lq_fehlerseite('Einrichtung gesperrt', 'install.php ist gesperrt. Zum Einrichten in inc/config.php einen langen install_schluessel eintragen.', 403);
}

$db = lq_db();
try {
    $hatAdmin = (int)$db->query("SELECT COUNT(*) FROM nutzer WHERE rolle = 'admin'")->fetchColumn() > 0;
} catch (PDOException $e) {
    $hatAdmin = false;
}
if ($hatAdmin) {
    lq_fehlerseite('Schon eingerichtet', "Es gibt bereits einen Admin. Setze install_schluessel in inc/config.php wieder auf ''.", 403);
}

$fehler = [];
$email = '';
$name = '';
if (lq_ist_post()) {
    lq_csrf_pruefen();
    $email = lq_email_normal((string)($_POST['email'] ?? ''));
    $name = trim((string)($_POST['name'] ?? ''));
    if (!hash_equals($schluessel, (string)($_POST['schluessel'] ?? ''))) {
        $fehler[] = 'Der Einrichtungsschlüssel stimmt nicht.';
    }
    if (!lq_email_gueltig($email)) {
        $fehler[] = 'Bitte eine gültige Mailadresse eingeben.';
    }
    $pwFehler = lq_passwort_pruefen((string)($_POST['passwort'] ?? ''), (string)($_POST['wdh'] ?? ''));
    if ($pwFehler) {
        $fehler[] = $pwFehler;
    }
    if (!$fehler) {
        foreach (require __DIR__ . '/inc/schema.php' as $sql) {
            $db->exec($sql);
        }
        $vorhanden = lq_abfrage('SELECT id FROM nutzer WHERE email = ?', [$email])->fetchColumn();
        $hash = password_hash((string)$_POST['passwort'], PASSWORD_DEFAULT);
        if ($vorhanden) {
            lq_abfrage("UPDATE nutzer SET rolle = 'admin', passwort = ?, gesperrt = 0, name = ? WHERE id = ?", [$hash, mb_substr($name, 0, 100), $vorhanden]);
            $id = (int)$vorhanden;
        } else {
            lq_abfrage(
                "INSERT INTO nutzer (email, name, passwort, rolle, erstellt) VALUES (?, ?, ?, 'admin', ?)",
                [$email, mb_substr($name, 0, 100), $hash, lq_jetzt()]
            );
            $id = (int)$db->lastInsertId();
        }
        lq_einstellung_setzen('entwuerfe_sichtbar', '1');
        lq_einstellung_setzen('schema_version', (string)LQ_SCHEMA_VERSION);
        lq_anmelden(lq_abfrage('SELECT * FROM nutzer WHERE id = ?', [$id])->fetch());
        lq_meldung("Eingerichtet. Setze jetzt install_schluessel in inc/config.php wieder auf ''.");
        lq_weiter(lq_url('admin/'));
    }
}

lq_kopf('Einrichtung');
?>
<section class="card schmal">
  <h1>Lernquiz einrichten</h1>
  <p class="kleintext">Legt die Datenbanktabellen und dein Admin-Konto an. Das geht nur einmal.</p>
  <?php if ($fehler): ?><ul class="fehlerliste"><?php foreach ($fehler as $f): ?><li><?= h($f) ?></li><?php endforeach; ?></ul><?php endif; ?>
  <form method="post" class="formular">
    <?= lq_csrf_feld() ?>
    <label>Einrichtungsschlüssel <small>(install_schluessel aus inc/config.php)</small>
      <input type="password" name="schluessel" required autocomplete="off"></label>
    <label>Deine Mailadresse
      <input type="email" name="email" value="<?= h($email) ?>" required autocomplete="username"></label>
    <label>Name <small>(optional)</small>
      <input type="text" name="name" value="<?= h($name) ?>" maxlength="100"></label>
    <label>Passwort <small>(mindestens <?= LQ_MIN_PASSWORT ?> Zeichen)</small>
      <input type="password" name="passwort" required minlength="<?= LQ_MIN_PASSWORT ?>" autocomplete="new-password"></label>
    <label>Passwort wiederholen
      <input type="password" name="wdh" required minlength="<?= LQ_MIN_PASSWORT ?>" autocomplete="new-password"></label>
    <button class="btn" type="submit">Einrichten</button>
  </form>
</section>
<?php lq_fuss();
