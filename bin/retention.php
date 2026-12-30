<?php
require_once __DIR__ . '/../vendor/autoload.php';

$active = Bastion\Database::pdo()->query('SELECT id FROM ssh_sessions WHERE ended_at IS NULL')->fetchAll(PDO::FETCH_COLUMN);
$skip = array_fill_keys($active, true);
foreach (glob('/opt/recordings/*.cast') ?: [] as $path) {
    $mtime = filemtime($path);
    if ($mtime && $mtime < time() - 30 * 86400 && !isset($skip[basename($path, '.cast')])) {
        unlink($path);
    }
}
