<?php

namespace Bastion\Models;

use Bastion\Database;

class MachineGroup
{
    public static function all(): array
    {
        return Database::pdo()->query(
            'SELECT g.*, (SELECT COUNT(*) FROM machines m WHERE m.group_id = g.id) AS machine_count
             FROM machine_groups g ORDER BY g.sort_order, g.name, g.id'
        )->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM machine_groups WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public static function create(string $name, ?int $parentId): int
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO machine_groups (name, parent_id) VALUES (:n, :p) RETURNING id'
        );
        $stmt->bindValue('n', $name);
        $stmt->bindValue('p', $parentId, $parentId === null ? \PDO::PARAM_NULL : \PDO::PARAM_INT);
        $stmt->execute();
        return (int)$stmt->fetchColumn();
    }

    public static function rename(int $id, string $name): void
    {
        Database::pdo()->prepare('UPDATE machine_groups SET name = :n WHERE id = :id')
            ->execute(['n' => $name, 'id' => $id]);
    }

    public static function move(int $id, ?int $parentId): void
    {
        Database::pdo()->prepare('UPDATE machine_groups SET parent_id = :p WHERE id = :id')
            ->execute(['p' => $parentId, 'id' => $id]);
    }

    public static function delete(int $id): void
    {
        Database::pdo()->prepare('DELETE FROM machine_groups WHERE id = :id')->execute(['id' => $id]);
    }

    public static function childCount(int $id): int
    {
        $stmt = Database::pdo()->prepare('SELECT COUNT(*) FROM machine_groups WHERE parent_id = :id');
        $stmt->execute(['id' => $id]);
        return (int)$stmt->fetchColumn();
    }

    public static function machineCount(int $id): int
    {
        $stmt = Database::pdo()->prepare('SELECT COUNT(*) FROM machines WHERE group_id = :id');
        $stmt->execute(['id' => $id]);
        return (int)$stmt->fetchColumn();
    }

    public static function isDescendantOf(int $id, int $ancestorId): bool
    {
        $stmt = Database::pdo()->prepare('SELECT parent_id FROM machine_groups WHERE id = :id');
        $current = $id;
        $guard = 0;
        while ($current && $guard++ < 100) {
            if ($current === $ancestorId) {
                return true;
            }
            $stmt->execute(['id' => $current]);
            $parent = $stmt->fetchColumn();
            $current = $parent === false || $parent === null ? null : (int)$parent;
        }
        return false;
    }
}
