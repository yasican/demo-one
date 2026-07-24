<?php

namespace Bastion\Models;

use Bastion\Database;

class Role
{
    public static function all(): array
    {
        return Database::pdo()->query(
            'SELECT r.*, (SELECT COUNT(*) FROM users u WHERE u.role_id = r.id) AS member_count
             FROM roles r ORDER BY r.id'
        )->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM roles WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public static function create(string $name, string $description): int
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO roles (name, description) VALUES (:n, :d) RETURNING id'
        );
        $stmt->execute(['n' => $name, 'd' => $description]);
        return (int)$stmt->fetchColumn();
    }

    public static function update(int $id, string $name, string $description): void
    {
        Database::pdo()->prepare('UPDATE roles SET name = :n, description = :d WHERE id = :id')
            ->execute(['n' => $name, 'd' => $description, 'id' => $id]);
    }

    public static function delete(int $id): void
    {
        Database::pdo()->prepare('DELETE FROM roles WHERE id = :id')->execute(['id' => $id]);
    }

    public static function memberCount(int $id): int
    {
        $stmt = Database::pdo()->prepare('SELECT COUNT(*) FROM users WHERE role_id = :id');
        $stmt->execute(['id' => $id]);
        return (int)$stmt->fetchColumn();
    }

    public static function members(int $id): array
    {
        $stmt = Database::pdo()->prepare('SELECT id, username FROM users WHERE role_id = :id ORDER BY id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetchAll();
    }

    public static function permCodes(int $roleId): array
    {
        $stmt = Database::pdo()->prepare('SELECT perm_code FROM role_permissions WHERE role_id = :r');
        $stmt->execute(['r' => $roleId]);
        return array_column($stmt->fetchAll(), 'perm_code');
    }

    public static function setPerms(int $roleId, array $codes): void
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('DELETE FROM role_permissions WHERE role_id = :r')->execute(['r' => $roleId]);
            $stmt = $pdo->prepare('INSERT INTO role_permissions (role_id, perm_code) VALUES (:r, :c)');
            foreach ($codes as $code) {
                $stmt->execute(['r' => $roleId, 'c' => $code]);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function permCodesForUser(int $userId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT rp.perm_code FROM role_permissions rp
             JOIN users u ON u.role_id = rp.role_id WHERE u.id = :id'
        );
        $stmt->execute(['id' => $userId]);
        return array_column($stmt->fetchAll(), 'perm_code');
    }
}
