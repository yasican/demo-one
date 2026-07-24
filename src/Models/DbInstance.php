<?php

namespace Bastion\Models;

use Bastion\Database;
use Bastion\Crypto;

class DbInstance
{
    public static function all(): array
    {
        return Database::pdo()->query(
            'SELECT id, name, driver, host, port, db_name, db_user, description, status, group_id, created_at
             FROM db_instances ORDER BY name, id'
        )->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM db_instances WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public static function create(array $data): int
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO db_instances (name, driver, host, port, db_name, db_user, credential_enc, description, group_id)
             VALUES (:name, :driver, :host, :port, :db, :user, :cred, :descr, :grp) RETURNING id'
        );
        $stmt->execute([
            'name' => $data['name'],
            'driver' => $data['driver'],
            'host' => $data['host'],
            'port' => (int)$data['port'],
            'db' => $data['db_name'],
            'user' => $data['db_user'],
            'cred' => Crypto::encrypt($data['credential']),
            'descr' => $data['description'] ?? '',
            'grp' => !empty($data['group_id']) ? (int)$data['group_id'] : null,
        ]);
        return (int)$stmt->fetchColumn();
    }

    public static function update(int $id, array $data): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE db_instances SET name = :name, driver = :driver, host = :host, port = :port,
                db_name = :db, db_user = :user, description = :descr, status = :status, group_id = :grp, updated_at = NOW()
             WHERE id = :id'
        );
        $stmt->execute([
            'name' => $data['name'],
            'driver' => $data['driver'],
            'host' => $data['host'],
            'port' => (int)$data['port'],
            'db' => $data['db_name'],
            'user' => $data['db_user'],
            'descr' => $data['description'] ?? '',
            'status' => $data['status'],
            'grp' => !empty($data['group_id']) ? (int)$data['group_id'] : null,
            'id' => $id,
        ]);
        if (!empty($data['credential'])) {
            Database::pdo()->prepare('UPDATE db_instances SET credential_enc = :cred WHERE id = :id')
                ->execute(['cred' => Crypto::encrypt($data['credential']), 'id' => $id]);
        }
    }

    public static function delete(int $id): void
    {
        Database::pdo()->prepare('DELETE FROM db_instances WHERE id = :id')->execute(['id' => $id]);
    }

    public static function decryptedCredential(array $inst): string
    {
        return Crypto::decrypt($inst['credential_enc']);
    }

    public static function test(array $inst): array
    {
        try {
            $dbName = trim((string)($inst['db_name'] ?? ''));
            if ($inst['driver'] === 'pgsql') {
                $dsn = sprintf(
                    'pgsql:host=%s;port=%d;dbname=%s;connect_timeout=5',
                    $inst['host'],
                    (int)$inst['port'],
                    $dbName === '' ? 'postgres' : $dbName
                );
            } else {
                $parts = [
                    'host=' . $inst['host'],
                    'port=' . (int)$inst['port'],
                ];
                if ($dbName !== '') {
                    $parts[] = 'dbname=' . $dbName;
                }
                $parts[] = 'charset=utf8mb4';
                $dsn = 'mysql:' . implode(';', $parts);
            }
            new \PDO($dsn, $inst['db_user'], self::decryptedCredential($inst), [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_TIMEOUT => 5,
            ]);
            return ['ok' => true, 'message' => '连接成功'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => '连接失败: ' . $e->getMessage()];
        }
    }
}
