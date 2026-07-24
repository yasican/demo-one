<?php

namespace Bastion\Models;

use Bastion\Database;

class Grant
{
    public static function machinesForUser(int $userId): array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT m.id, m.name, m.host, m.port, m.ssh_user, m.auth_type, m.description, m.group_id
             FROM machines m
             JOIN user_machine um ON um.machine_id = m.id
             WHERE um.user_id = :uid AND m.status = 'active'
             ORDER BY m.name, m.id"
        );
        $stmt->execute(['uid' => $userId]);
        return $stmt->fetchAll();
    }

    public static function machineIdsForUser(int $userId): array
    {
        $stmt = Database::pdo()->prepare('SELECT machine_id FROM user_machine WHERE user_id = :uid');
        $stmt->execute(['uid' => $userId]);
        return array_map('intval', array_column($stmt->fetchAll(), 'machine_id'));
    }

    public static function userIdsForMachine(int $machineId): array
    {
        $stmt = Database::pdo()->prepare('SELECT user_id FROM user_machine WHERE machine_id = :mid');
        $stmt->execute(['mid' => $machineId]);
        return array_map('intval', array_column($stmt->fetchAll(), 'user_id'));
    }

    public static function setForUser(int $userId, array $machineIds, int $grantedBy): void
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('DELETE FROM user_machine WHERE user_id = :uid')->execute(['uid' => $userId]);
            $stmt = $pdo->prepare(
                'INSERT INTO user_machine (user_id, machine_id, granted_by) VALUES (:uid, :mid, :by)'
            );
            foreach ($machineIds as $mid) {
                $stmt->execute(['uid' => $userId, 'mid' => (int)$mid, 'by' => $grantedBy]);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function hasAccess(int $userId, int $machineId): bool
    {
        $stmt = Database::pdo()->prepare(
            'SELECT COUNT(*) FROM user_machine WHERE user_id = :uid AND machine_id = :mid'
        );
        $stmt->execute(['uid' => $userId, 'mid' => $machineId]);
        return (int)$stmt->fetchColumn() > 0;
    }
}
