<?php

namespace Bastion\Models;

use Bastion\Database;

class BatchTask
{
    public static function create(int $userId, string $command): int
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO batch_tasks (user_id, command) VALUES (:uid, :c) RETURNING id'
        );
        $stmt->execute(['uid' => $userId, 'c' => $command]);
        return (int)$stmt->fetchColumn();
    }

    public static function addResult(int $batchId, ?int $machineId, string $output, ?int $exitStatus, int $durationMs, string $machineName = ''): void
    {
        Database::pdo()->prepare(
            'INSERT INTO batch_results (batch_id, machine_id, machine_name, output, exit_status, duration_ms)
             VALUES (:b, :m, :mn, :o, :s, :d)'
        )->execute(['b' => $batchId, 'm' => $machineId, 'mn' => $machineName, 'o' => $output, 's' => $exitStatus, 'd' => $durationMs]);
    }

    public static function recent(int $limit = 50, ?int $userId = null): array
    {
        $sql = 'SELECT t.*, u.username FROM batch_tasks t JOIN users u ON u.id = t.user_id';
        if ($userId !== null) {
            $sql .= ' WHERE t.user_id = :uid';
        }
        $sql .= ' ORDER BY t.id DESC LIMIT :lim';
        $stmt = Database::pdo()->prepare($sql);
        if ($userId !== null) {
            $stmt->bindValue('uid', $userId, \PDO::PARAM_INT);
        }
        $stmt->bindValue('lim', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function results(int $batchId): array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT r.*, COALESCE(NULLIF(r.machine_name, ''), m.name, '(已删除)') AS machine_name,
                    COALESCE(m.host, '') AS host
             FROM batch_results r
             LEFT JOIN machines m ON m.id = r.machine_id WHERE r.batch_id = :b ORDER BY r.id"
        );
        $stmt->execute(['b' => $batchId]);
        return $stmt->fetchAll();
    }
}
