<?php

require __DIR__ . '/../vendor/autoload.php';

use Bastion\Database;
use Bastion\Permissions;

$pdo = Database::pdo();

$schema = <<<SQL
CREATE TABLE IF NOT EXISTS users (
    id SERIAL PRIMARY KEY,
    username VARCHAR(64) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(16) NOT NULL DEFAULT 'user',
    status VARCHAR(16) NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMP NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS machines (
    id SERIAL PRIMARY KEY,
    name VARCHAR(128) NOT NULL,
    host VARCHAR(255) NOT NULL,
    port INT NOT NULL DEFAULT 22,
    ssh_user VARCHAR(64) NOT NULL,
    auth_type VARCHAR(16) NOT NULL DEFAULT 'password',
    credential_enc TEXT NOT NULL,
    description TEXT DEFAULT '',
    status VARCHAR(16) NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMP NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS user_machine (
    user_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    machine_id INT NOT NULL REFERENCES machines(id) ON DELETE CASCADE,
    granted_by INT REFERENCES users(id),
    created_at TIMESTAMP NOT NULL DEFAULT NOW(),
    PRIMARY KEY (user_id, machine_id)
);

CREATE TABLE IF NOT EXISTS ssh_sessions (
    id SERIAL PRIMARY KEY,
    user_id INT NOT NULL REFERENCES users(id),
    machine_id INT REFERENCES machines(id) ON DELETE SET NULL,
    machine_name VARCHAR(128) DEFAULT '',
    client_ip VARCHAR(64),
    started_at TIMESTAMP NOT NULL DEFAULT NOW(),
    ended_at TIMESTAMP
);

CREATE TABLE IF NOT EXISTS commands (
    id SERIAL PRIMARY KEY,
    session_id INT NOT NULL REFERENCES ssh_sessions(id) ON DELETE CASCADE,
    command TEXT NOT NULL,
    executed_at TIMESTAMP NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS login_logs (
    id SERIAL PRIMARY KEY,
    username VARCHAR(64) NOT NULL,
    user_id INT,
    ip VARCHAR(64),
    success BOOLEAN NOT NULL,
    message VARCHAR(255) DEFAULT '',
    created_at TIMESTAMP NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS operation_logs (
    id SERIAL PRIMARY KEY,
    user_id INT NOT NULL,
    action VARCHAR(64) NOT NULL,
    target VARCHAR(255) DEFAULT '',
    detail TEXT DEFAULT '',
    created_at TIMESTAMP NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_commands_session ON commands(session_id);
CREATE INDEX IF NOT EXISTS idx_ssh_sessions_user ON ssh_sessions(user_id);
CREATE INDEX IF NOT EXISTS idx_login_logs_created ON login_logs(created_at);
CREATE INDEX IF NOT EXISTS idx_operation_logs_created ON operation_logs(created_at);
SQL;

$pdo->exec($schema);

$migration = <<<SQL
ALTER TABLE ssh_sessions ADD COLUMN IF NOT EXISTS machine_name VARCHAR(128) DEFAULT '';
ALTER TABLE ssh_sessions ALTER COLUMN machine_id DROP NOT NULL;
ALTER TABLE ssh_sessions DROP CONSTRAINT IF EXISTS ssh_sessions_machine_id_fkey;
ALTER TABLE ssh_sessions ADD CONSTRAINT ssh_sessions_machine_id_fkey
    FOREIGN KEY (machine_id) REFERENCES machines(id) ON DELETE SET NULL;
UPDATE ssh_sessions s SET machine_name = m.name FROM machines m
    WHERE s.machine_id = m.id AND (s.machine_name IS NULL OR s.machine_name = '');

CREATE TABLE IF NOT EXISTS roles (
    id SERIAL PRIMARY KEY,
    name VARCHAR(64) UNIQUE NOT NULL,
    description VARCHAR(255) DEFAULT '',
    builtin SMALLINT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS role_permissions (
    role_id INT NOT NULL REFERENCES roles(id) ON DELETE CASCADE,
    perm_code VARCHAR(64) NOT NULL,
    PRIMARY KEY (role_id, perm_code)
);

ALTER TABLE users ADD COLUMN IF NOT EXISTS role_id INT REFERENCES roles(id) ON DELETE SET NULL;

CREATE TABLE IF NOT EXISTS machine_groups (
    id SERIAL PRIMARY KEY,
    name VARCHAR(64) NOT NULL,
    parent_id INT REFERENCES machine_groups(id) ON DELETE RESTRICT,
    sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT NOW()
);

ALTER TABLE machines ADD COLUMN IF NOT EXISTS group_id INT REFERENCES machine_groups(id) ON DELETE SET NULL;

CREATE TABLE IF NOT EXISTS db_instances (
    id SERIAL PRIMARY KEY,
    name VARCHAR(128) NOT NULL,
    driver VARCHAR(16) NOT NULL DEFAULT 'pgsql',
    host VARCHAR(255) NOT NULL,
    port INT NOT NULL DEFAULT 5432,
    db_name VARCHAR(128) NOT NULL,
    db_user VARCHAR(64) NOT NULL,
    credential_enc TEXT NOT NULL,
    description TEXT DEFAULT '',
    status VARCHAR(16) NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMP NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS user_dbinstance (
    user_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    instance_id INT NOT NULL REFERENCES db_instances(id) ON DELETE CASCADE,
    granted_by INT REFERENCES users(id),
    created_at TIMESTAMP NOT NULL DEFAULT NOW(),
    PRIMARY KEY (user_id, instance_id)
);
SQL;

$pdo->exec($migration);

// Allow empty db_name so users can select a database after connecting.
$pdo->exec("ALTER TABLE db_instances ALTER COLUMN db_name SET DEFAULT ''");

// Associate database instances with machine groups.
$pdo->exec("ALTER TABLE db_instances ADD COLUMN IF NOT EXISTS group_id INT REFERENCES machine_groups(id) ON DELETE SET NULL");

// Web services directory.
$pdo->exec("CREATE TABLE IF NOT EXISTS services (
    id SERIAL PRIMARY KEY,
    name VARCHAR(128) NOT NULL,
    url VARCHAR(512) NOT NULL,
    group_id INT REFERENCES machine_groups(id) ON DELETE SET NULL,
    description TEXT DEFAULT '',
    created_at TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMP NOT NULL DEFAULT NOW()
)");

// Per-user quick directories for the file manager.
$pdo->exec("CREATE TABLE IF NOT EXISTS quick_dirs (
    id SERIAL PRIMARY KEY,
    user_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    machine_id INT NOT NULL REFERENCES machines(id) ON DELETE CASCADE,
    name VARCHAR(128) NOT NULL DEFAULT '',
    path VARCHAR(512) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT NOW(),
    UNIQUE (user_id, machine_id, path)
)");

// Grant the services page permission to every role that already has page permissions.
$roleIds = $pdo->query("SELECT DISTINCT role_id FROM role_permissions WHERE perm_code LIKE 'page.%'")->fetchAll(\PDO::FETCH_COLUMN);
$insPerm = $pdo->prepare('INSERT INTO role_permissions (role_id, perm_code) VALUES (:r, :c) ON CONFLICT DO NOTHING');
foreach ($roleIds as $rid) {
    $insPerm->execute(['r' => $rid, 'c' => 'page.services']);
    $insPerm->execute(['r' => $rid, 'c' => 'page.docs']);
    $insPerm->execute(['r' => $rid, 'c' => 'page.quickdirs']);
}

$sftpWriteRoleIds = $pdo->query("SELECT DISTINCT role_id FROM role_permissions WHERE perm_code IN ('action.sftp.upload', 'action.sftp.mkdir')")->fetchAll(\PDO::FETCH_COLUMN);
foreach ($sftpWriteRoleIds as $rid) {
    $insPerm->execute(['r' => $rid, 'c' => 'action.sftp.create']);
}

// Allow admin/user to force-close active SSH sessions from the dashboard.
$pdo->exec("ALTER TABLE ssh_sessions ADD COLUMN IF NOT EXISTS force_close BOOLEAN NOT NULL DEFAULT FALSE");

// Seed a resource group and a placeholder machine representing the bastion host itself.
$groupStmt = $pdo->prepare("SELECT id FROM machine_groups WHERE name = :n");
$groupStmt->execute(['n' => '资源组']);
$bastionGroupId = (int)$groupStmt->fetchColumn();
if ($bastionGroupId === 0) {
    $insGroup = $pdo->prepare("INSERT INTO machine_groups (name, parent_id) VALUES (:n, NULL) RETURNING id");
    $insGroup->execute(['n' => '资源组']);
    $bastionGroupId = (int)$insGroup->fetchColumn();
}

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM machines WHERE name = :n");
$countStmt->execute(['n' => '堡垒机自身']);
if ((int)$countStmt->fetchColumn() === 0 && $bastionGroupId > 0) {
    require_once __DIR__ . '/../src/Crypto.php';
    $pdo->prepare(
        "INSERT INTO machines (name, host, port, ssh_user, auth_type, credential_enc, description, group_id)
         VALUES (:name, :host, :port, :ssh_user, :auth_type, :cred, :descr, :grp)"
    )->execute([
        'name' => '堡垒机自身',
        'host' => 'host.docker.internal',
        'port' => 22,
        'ssh_user' => 'root',
        'auth_type' => 'password',
        'cred' => \Bastion\Crypto::encrypt('CHANGEME'),
        'descr' => '堡垒机本机（请编辑为实际地址和凭据）',
        'grp' => $bastionGroupId,
    ]);
}

$hasOldGroupCol = (int)$pdo->query(
    "SELECT count(*) FROM information_schema.columns WHERE table_name = 'machines' AND column_name = 'group_name'"
)->fetchColumn();
if ($hasOldGroupCol > 0) {
    $names = $pdo->query("SELECT DISTINCT group_name FROM machines WHERE group_name <> ''")->fetchAll(\PDO::FETCH_COLUMN);
    $find = $pdo->prepare('SELECT id FROM machine_groups WHERE name = :n AND parent_id IS NULL');
    $ins = $pdo->prepare('INSERT INTO machine_groups (name, parent_id) VALUES (:n, NULL) RETURNING id');
    foreach ($names as $name) {
        $find->execute(['n' => $name]);
        $gid = (int)$find->fetchColumn();
        if ($gid === 0) {
            $ins->execute(['n' => $name]);
            $gid = (int)$ins->fetchColumn();
        }
        $pdo->prepare('UPDATE machines SET group_id = :g WHERE group_name = :n')->execute(['g' => $gid, 'n' => $name]);
    }
    $pdo->exec('ALTER TABLE machines DROP COLUMN group_name');
}

$roleSeeds = [
    ['name' => '运维工程师', 'desc' => '全部页面与按钮权限', 'perms' => array_keys(Permissions::flat())],
    ['name' => '只读用户', 'desc' => '查看页面、打开终端、下载文件', 'perms' => [
        'page.dashboard', 'page.terminal', 'page.sftp', 'page.audit',
        'action.terminal.open', 'action.sftp.download',
    ]],
];
foreach ($roleSeeds as $seed) {
    $pdo->prepare('INSERT INTO roles (name, description, builtin) VALUES (:n, :d, 1) ON CONFLICT (name) DO NOTHING')
        ->execute(['n' => $seed['name'], 'd' => $seed['desc']]);
    $stmt = $pdo->prepare('SELECT id FROM roles WHERE name = :n');
    $stmt->execute(['n' => $seed['name']]);
    $rid = (int)$stmt->fetchColumn();
    $ins = $pdo->prepare('INSERT INTO role_permissions (role_id, perm_code) VALUES (:r, :c) ON CONFLICT DO NOTHING');
    foreach ($seed['perms'] as $code) {
        $ins->execute(['r' => $rid, 'c' => $code]);
    }
}

$pdo->exec("UPDATE users SET role_id = (SELECT id FROM roles WHERE name = '运维工程师')
            WHERE role = 'user' AND role_id IS NULL");

$pdo->exec(<<<'SQL'
ALTER TABLE ssh_sessions ADD COLUMN IF NOT EXISTS detached BOOLEAN NOT NULL DEFAULT FALSE;
ALTER TABLE ssh_sessions ADD COLUMN IF NOT EXISTS heartbeat TIMESTAMP;
CREATE INDEX IF NOT EXISTS idx_live_ssh ON ssh_sessions (heartbeat) WHERE ended_at IS NULL;
CREATE TABLE IF NOT EXISTS machine_activity (
    user_id INT REFERENCES users(id) ON DELETE CASCADE,
    machine_id INT REFERENCES machines(id) ON DELETE CASCADE,
    favorite BOOLEAN NOT NULL DEFAULT FALSE,
    pinned BOOLEAN NOT NULL DEFAULT FALSE,
    visited TIMESTAMP,
    PRIMARY KEY(user_id, machine_id)
);
CREATE TABLE IF NOT EXISTS machine_samples (
    machine_id INT PRIMARY KEY REFERENCES machines(id) ON DELETE CASCADE,
    sampled TIMESTAMP NOT NULL DEFAULT NOW(),
    metrics JSONB NOT NULL
);
CREATE TABLE IF NOT EXISTS file_versions (
    id BIGSERIAL PRIMARY KEY,
    user_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    scope TEXT NOT NULL,
    path TEXT NOT NULL,
    saved_at TIMESTAMP NOT NULL DEFAULT NOW(),
    content_enc TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_file_versions ON file_versions(user_id,scope,path,id DESC);
SQL);
require __DIR__ . '/retention.php';

$config = require __DIR__ . '/../config/config.php';
$stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = :u');
$stmt->execute(['u' => 'admin']);
if ((int)$stmt->fetchColumn() === 0) {
    $hash = password_hash($config['admin_password'], PASSWORD_BCRYPT);
    $pdo->prepare('INSERT INTO users (username, password_hash, role) VALUES (:u, :p, :r)')
        ->execute(['u' => 'admin', 'p' => $hash, 'r' => 'admin']);
    echo "Default admin created (username: admin)\n";
}

echo "Migration done\n";
