<?php

namespace Bastion\Models;

use Bastion\Database;
use PDO;

class User
{
    public static function all(): array
    {
        return Database::pdo()->query(
            'SELECT u.id, u.username, u.role, u.status, u.created_at, u.role_id, r.name AS role_name
             FROM users u LEFT JOIN roles r ON r.id = u.role_id ORDER BY u.id'
        )->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM users WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public static function findByUsername(string $username): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM users WHERE username = :u');
        $stmt->execute(['u' => $username]);
        return $stmt->fetch() ?: null;
    }

    public static function create(string $username, string $password, string $role, ?int $roleId = null): int
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO users (username, password_hash, role, role_id) VALUES (:u, :p, :r, :rid) RETURNING id'
        );
        $stmt->bindValue('u', $username);
        $stmt->bindValue('p', password_hash($password, PASSWORD_BCRYPT));
        $stmt->bindValue('r', $role);
        $stmt->bindValue('rid', $roleId, $roleId === null ? \PDO::PARAM_NULL : \PDO::PARAM_INT);
        $stmt->execute();
        return (int)$stmt->fetchColumn();
    }

    public static function update(int $id, string $role, string $status, ?int $roleId = null): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE users SET role = :r, status = :s, role_id = :rid, updated_at = NOW() WHERE id = :id'
        );
        $stmt->bindValue('r', $role);
        $stmt->bindValue('s', $status);
        $stmt->bindValue('rid', $roleId, $roleId === null ? \PDO::PARAM_NULL : \PDO::PARAM_INT);
        $stmt->bindValue('id', $id, \PDO::PARAM_INT);
        $stmt->execute();
    }

    public static function updatePassword(int $id, string $password): void
    {
        Database::pdo()->prepare('UPDATE users SET password_hash = :p, updated_at = NOW() WHERE id = :id')
            ->execute(['p' => password_hash($password, PASSWORD_BCRYPT), 'id' => $id]);
    }

    public static function delete(int $id): void
    {
        Database::pdo()->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $id]);
    }
}
