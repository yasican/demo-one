<?php

namespace Bastion\Models;

use Bastion\Database;

class QuickDir
{
    public static function forMachine(int $userId, int $machineId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT id, name, path FROM quick_dirs
             WHERE user_id = :uid AND machine_id = :mid
             ORDER BY sort_order, id'
        );
        $stmt->execute(['uid' => $userId, 'mid' => $machineId]);
        return $stmt->fetchAll();
    }

    public static function create(int $userId, int $machineId, string $name, string $path): int
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO quick_dirs (user_id, machine_id, name, path)
             VALUES (:uid, :mid, :n, :p)
             ON CONFLICT (user_id, machine_id, path) DO UPDATE SET name = EXCLUDED.name
             RETURNING id'
        );
        $stmt->execute(['uid' => $userId, 'mid' => $machineId, 'n' => $name, 'p' => $path]);
        return (int)$stmt->fetchColumn();
    }

    public static function delete(int $userId, int $id): void
    {
        Database::pdo()->prepare('DELETE FROM quick_dirs WHERE id = :id AND user_id = :uid')
            ->execute(['id' => $id, 'uid' => $userId]);
    }

    public static function normalizePath(string $path): ?string
    {
        $path = str_replace("\0", '', trim($path));
        if ($path === '' || strlen($path) > 500 || !str_starts_with($path, '/')) {
            return null;
        }
        $parts = [];
        foreach (explode('/', $path) as $seg) {
            if ($seg === '' || $seg === '.') {
                continue;
            }
            if ($seg === '..') {
                array_pop($parts);
                continue;
            }
            $parts[] = $seg;
        }
        return '/' . implode('/', $parts);
    }
}
