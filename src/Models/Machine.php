<?php

namespace Bastion\Models;

use Bastion\Database;
use Bastion\Crypto;

class Machine
{
    public static function all(): array
    {
        return Database::pdo()->query(
            'SELECT id, name, host, port, ssh_user, auth_type, description, status, group_id, created_at
             FROM machines ORDER BY name, id'
        )->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM machines WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public static function create(array $data): int
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO machines (name, host, port, ssh_user, auth_type, credential_enc, description, group_id)
             VALUES (:name, :host, :port, :ssh_user, :auth_type, :cred, :descr, :grp) RETURNING id'
        );
        $stmt->bindValue('name', $data['name']);
        $stmt->bindValue('host', $data['host']);
        $stmt->bindValue('port', (int)$data['port'], \PDO::PARAM_INT);
        $stmt->bindValue('ssh_user', $data['ssh_user']);
        $stmt->bindValue('auth_type', $data['auth_type']);
        $stmt->bindValue('cred', Crypto::encrypt($data['credential']));
        $stmt->bindValue('descr', $data['description'] ?? '');
        $stmt->bindValue('grp', $data['group_id'] ?? null, empty($data['group_id']) ? \PDO::PARAM_NULL : \PDO::PARAM_INT);
        $stmt->execute();
        return (int)$stmt->fetchColumn();
    }

    public static function update(int $id, array $data): void
    {
        $fields = 'name = :name, host = :host, port = :port, ssh_user = :ssh_user,
                   auth_type = :auth_type, description = :descr, status = :status, group_id = :grp, updated_at = NOW()';
        $params = [
            'name' => $data['name'],
            'host' => $data['host'],
            'port' => (int)$data['port'],
            'ssh_user' => $data['ssh_user'],
            'auth_type' => $data['auth_type'],
            'descr' => $data['description'] ?? '',
            'status' => $data['status'],
            'id' => $id,
        ];
        $stmt = Database::pdo()->prepare("UPDATE machines SET $fields WHERE id = :id");
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue('grp', $data['group_id'] ?? null, empty($data['group_id']) ? \PDO::PARAM_NULL : \PDO::PARAM_INT);
        $stmt->execute();
        if (!empty($data['credential'])) {
            Database::pdo()->prepare('UPDATE machines SET credential_enc = :cred WHERE id = :id')
                ->execute(['cred' => Crypto::encrypt($data['credential']), 'id' => $id]);
        }
    }

    public static function delete(int $id): void
    {
        Database::pdo()->prepare('DELETE FROM machines WHERE id = :id')->execute(['id' => $id]);
    }

    public static function decryptedCredential(array $machine): string
    {
        return Crypto::decrypt($machine['credential_enc']);
    }
}
