<?php

namespace Bastion\Models;

use Bastion\Database;

class AuditLog
{
    public static function login(string $username, ?int $userId, string $ip, bool $success, string $message = ''): void
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO login_logs (username, user_id, ip, success, message) VALUES (:u, :uid, :ip, :s, :m)'
        );
        $stmt->bindValue('u', $username);
        $stmt->bindValue('uid', $userId, $userId === null ? \PDO::PARAM_NULL : \PDO::PARAM_INT);
        $stmt->bindValue('ip', $ip);
        $stmt->bindValue('s', $success, \PDO::PARAM_BOOL);
        $stmt->bindValue('m', $message);
        $stmt->execute();
    }

    public static function operation(int $userId, string $action, string $target = '', string $detail = ''): void
    {
        Database::pdo()->prepare(
            'INSERT INTO operation_logs (user_id, action, target, detail) VALUES (:uid, :a, :t, :d)'
        )->execute(['uid' => $userId, 'a' => $action, 't' => $target, 'd' => $detail]);
    }

    public static function loginLogs(int $limit = 100, ?int $userId = null): array
    {
        if ($userId !== null) {
            $stmt = Database::pdo()->prepare(
                'SELECT * FROM login_logs WHERE user_id = :uid ORDER BY id DESC LIMIT :lim'
            );
            $stmt->bindValue('uid', $userId, \PDO::PARAM_INT);
        } else {
            $stmt = Database::pdo()->prepare('SELECT * FROM login_logs ORDER BY id DESC LIMIT :lim');
        }
        $stmt->bindValue('lim', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function operationLogs(int $limit = 100, ?int $userId = null): array
    {
        if ($userId !== null) {
            $stmt = Database::pdo()->prepare(
                'SELECT l.*, u.username FROM operation_logs l LEFT JOIN users u ON u.id = l.user_id
                 WHERE l.user_id = :uid ORDER BY l.id DESC LIMIT :lim'
            );
            $stmt->bindValue('uid', $userId, \PDO::PARAM_INT);
        } else {
            $stmt = Database::pdo()->prepare(
                'SELECT l.*, u.username FROM operation_logs l LEFT JOIN users u ON u.id = l.user_id
                 ORDER BY l.id DESC LIMIT :lim'
            );
        }
        $stmt->bindValue('lim', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function sessions(int $limit = 100, ?int $userId = null): array
    {
        $sql = "SELECT s.*, u.username,
                       COALESCE(NULLIF(s.machine_name, ''), m.name, '(已删除)') AS machine_name,
                       COALESCE(m.host, '') AS host
                FROM ssh_sessions s
                JOIN users u ON u.id = s.user_id
                LEFT JOIN machines m ON m.id = s.machine_id";
        if ($userId !== null) {
            $sql .= ' WHERE s.user_id = :uid';
        }
        $sql .= ' ORDER BY s.id DESC LIMIT :lim';
        $stmt = Database::pdo()->prepare($sql);
        if ($userId !== null) {
            $stmt->bindValue('uid', $userId, \PDO::PARAM_INT);
        }
        $stmt->bindValue('lim', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function sessionCommands(int $sessionId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM commands WHERE session_id = :sid ORDER BY id'
        );
        $stmt->execute(['sid' => $sessionId]);
        return $stmt->fetchAll();
    }

    public static function startSession(int $userId, int $machineId, string $ip, string $machineName = ''): int
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO ssh_sessions (user_id, machine_id, machine_name, client_ip) VALUES (:uid, :mid, :mn, :ip) RETURNING id'
        );
        $stmt->execute(['uid' => $userId, 'mid' => $machineId, 'mn' => $machineName, 'ip' => $ip]);
        return (int)$stmt->fetchColumn();
    }

    public static function endSession(int $sessionId): void
    {
        Database::pdo()->prepare('UPDATE ssh_sessions SET ended_at = NOW() WHERE id = :id')
            ->execute(['id' => $sessionId]);
    }

    public static function recordCommand(int $sessionId, string $command): void
    {
        Database::pdo()->prepare('INSERT INTO commands (session_id, command) VALUES (:sid, :c)')
            ->execute(['sid' => $sessionId, 'c' => $command]);
    }

    public static function sessionBelongsTo(int $sessionId, int $userId): bool
    {
        $stmt = Database::pdo()->prepare('SELECT COUNT(*) FROM ssh_sessions WHERE id = :id AND user_id = :uid');
        $stmt->execute(['id' => $sessionId, 'uid' => $userId]);
        return (int)$stmt->fetchColumn() > 0;
    }
}
