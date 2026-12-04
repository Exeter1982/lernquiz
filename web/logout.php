<?php
require __DIR__ . '/inc/app.php';

if (lq_ist_post() && lq_csrf_ok()) {
    lq_abmelden();
    lq_meldung('Du bist abgemeldet.');
}
lq_weiter(lq_url('login.php'));
