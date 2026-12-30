<?php

// One-off tool: re-encrypt all stored credentials with a new BASTION_SECRET.
// Usage: php bin/rekey.php <old_secret> <new_secret>

$old = $argv[1] ?? '';
$new = $argv[2] ?? '';
if ($old === '' || $new === '') {
    fwrite(STDERR, "Usage: php bin/rekey.php <old_secret> <new_secret>\n");
    exit(1);
}

function rekey_key(string $secret): string
{
    return hash('sha256', $secret, true);
}

function rekey_decrypt(string $secret, string $encoded): string
{
    $raw = base64_decode($encoded);
    $iv = substr($raw, 0, 12);
    $tag = substr($raw, 12, 16);
    $cipher = substr($raw, 28);
    $plain = openssl_decrypt($cipher, 'aes-256-gcm', rekey_key($secret), OPENSSL_RAW_DATA, $iv, $tag);
    if ($plain === false) {
        throw new RuntimeException('decrypt failed (wrong old secret?)');
    }
    return $plain;
}

function rekey_encrypt(string $secret, string $plain): string
{
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', rekey_key($secret), OPENSSL_RAW_DATA, $iv, $tag);
    return base64_encode($iv . $tag . $cipher);
}

require __DIR__ . '/../vendor/autoload.php';

$pdo = Bastion\Database::pdo();
$pdo->beginTransaction();
$count = 0;
foreach (['machines', 'db_instances'] as $table) {
    $rows = $pdo->query("SELECT id, credential_enc FROM $table")->fetchAll();
    $upd = $pdo->prepare("UPDATE $table SET credential_enc = :e WHERE id = :id");
    foreach ($rows as $row) {
        $plain = rekey_decrypt($old, (string)$row['credential_enc']);
        $upd->execute(['e' => rekey_encrypt($new, $plain), 'id' => $row['id']]);
        $count++;
    }
}
$upd = $pdo->prepare('UPDATE file_versions SET content_enc = :e WHERE id = :id');
$last = 0;
while ($row = $pdo->query("SELECT id,content_enc FROM file_versions WHERE id > $last ORDER BY id LIMIT 1")->fetch()) {
    $last = (int)$row['id'];
    $upd->execute(['e' => rekey_encrypt($new, rekey_decrypt($old, $row['content_enc'])), 'id' => $last]);
}
$pdo->commit();
echo "Re-encrypted $count credentials\n";
