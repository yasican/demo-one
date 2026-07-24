<?php

namespace Bastion\Models;

use Bastion\Database;

class DbGrant
{
    public static function instancesForUser(int $userId): array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT i.id, i.name, i.driver, i.host, i.port, i.db_name, i.db_user, i.description, i.group_id
             FROM db_instances i
             JOIN user_dbinstance udi ON udi.instance_id = i.id
             WHERE udi.user_id = :uid AND i.status = 'active'
             ORDER BY i.name, i.id"
        );
        $stmt->execute(['uid' => $userId]);
        return $stmt->fetchAll();
    }

    public static function instanceIdsForUser(int $userId): array
    {
        $stmt = Database::pdo()->prepare('SELECT instance_id FROM user_dbinstance WHERE user_id = :uid');
        $stmt->execute(['uid' => $userId]);
        return array_map('intval', array_column($stmt->fetchAll(), 'instance_id'));
    }

    public static function setForUser(int $userId, array $instanceIds, int $grantedBy): void
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('DELETE FROM user_dbinstance WHERE user_id = :uid')->execute(['uid' => $userId]);
            $stmt = $pdo->prepare(
                'INSERT INTO user_dbinstance (user_id, instance_id, granted_by) VALUES (:uid, :iid, :by)'
            );
            foreach ($instanceIds as $iid) {
                $stmt->execute(['uid' => $userId, 'iid' => (int)$iid, 'by' => $grantedBy]);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function hasAccess(int $userId, int $instanceId): bool
    {
        $stmt = Database::pdo()->prepare(
            'SELECT COUNT(*) FROM user_dbinstance WHERE user_id = :uid AND instance_id = :iid'
        );
        $stmt->execute(['uid' => $userId, 'iid' => $instanceId]);
        return (int)$stmt->fetchColumn() > 0;
    }
}
