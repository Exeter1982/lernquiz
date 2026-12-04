<?php
// Alle Freigaben als JSON herunterladen (zum Übernehmen ins Repository)
require __DIR__ . '/../inc/app.php';

lq_admin_noetig();
$liste = lq_abfrage('SELECT frage_id AS id, version, status, geaendert FROM freigaben ORDER BY frage_id, version')->fetchAll();
foreach ($liste as &$r) {
    $r['version'] = (int)$r['version'];
}
unset($r);
header('Content-Type: application/json; charset=utf-8');
header('Content-Disposition: attachment; filename="lernquiz-freigaben-' . date('Y-m-d') . '.json"');
echo json_encode(['format' => 'lernquiz-freigaben', 'stand' => date('c'), 'freigaben' => $liste], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
