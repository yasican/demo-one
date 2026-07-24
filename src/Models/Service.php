<?php

namespace Bastion\Models;

use Bastion\Database;

class Service
{
    public static function all(): array
    {
        return Database::pdo()->query(
            'SELECT id, name, url, group_id, description, created_at
             FROM services ORDER BY name, id'
        )->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM services WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public static function create(array $data): int
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO services (name, url, group_id, description)
             VALUES (:name, :url, :grp, :descr) RETURNING id'
        );
        $stmt->execute([
            'name' => $data['name'],
            'url' => $data['url'],
            'grp' => !empty($data['group_id']) ? (int)$data['group_id'] : null,
            'descr' => $data['description'] ?? '',
        ]);
        return (int)$stmt->fetchColumn();
    }

    public static function update(int $id, array $data): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE services SET name = :name, url = :url, group_id = :grp,
                description = :descr, updated_at = NOW()
             WHERE id = :id'
        );
        $stmt->execute([
            'name' => $data['name'],
            'url' => $data['url'],
            'grp' => !empty($data['group_id']) ? (int)$data['group_id'] : null,
            'descr' => $data['description'] ?? '',
            'id' => $id,
        ]);
    }

    public static function delete(int $id): void
    {
        Database::pdo()->prepare('DELETE FROM services WHERE id = :id')->execute(['id' => $id]);
    }
}
