<?php

namespace Bastion\Controllers;

use Bastion\Auth;
use Bastion\Database;
use Bastion\Models\AuditLog;
use Bastion\Models\DbGrant;
use Bastion\Models\Grant;

class DashboardController
{
    public static function index(): void
    {
        Auth::requireLogin();
        $user = Auth::user();
        $isAdmin = $user['role'] === 'admin';
        $pdo = Database::pdo();

        $uid = (int)$user['id'];
        $scope = $isAdmin ? '' : " AND user_id=$uid";
        $stats = [
            'machines' => $isAdmin
                ? (int)$pdo->query('SELECT COUNT(*) FROM machines')->fetchColumn()
                : count(Grant::machinesForUser($user['id'])),
            'dbs' => $isAdmin
                ? (int)$pdo->query('SELECT COUNT(*) FROM db_instances')->fetchColumn()
                : count(DbGrant::instancesForUser($user['id'])),
            'services' => (int)$pdo->query('SELECT COUNT(*) FROM services')->fetchColumn(),
            'todayLogins' => (int)$pdo->query(
                "SELECT COUNT(*) FROM login_logs WHERE success AND created_at >= CURRENT_DATE $scope"
            )->fetchColumn(),
            'todayFailed' => (int)$pdo->query(
                "SELECT COUNT(*) FROM login_logs WHERE NOT success AND created_at >= CURRENT_DATE $scope"
            )->fetchColumn(),
        ];
        if ($isAdmin) {
            $stats['users'] = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        }

        $failedLogins = $isAdmin
            ? $pdo->query(
                "SELECT username, ip, message, created_at FROM login_logs
                 WHERE NOT success AND created_at > NOW() - INTERVAL '24 hours'
                 ORDER BY id DESC LIMIT 10"
            )->fetchAll()
            : [];

        $access = \Bastion\Perm::has('page.sftp') || \Bastion\Perm::has('page.terminal');
        $trend = $pdo->query("SELECT created_at::date AS day, COUNT(*) FILTER(WHERE success) AS ok, COUNT(*) FILTER(WHERE NOT success) AS failed
            FROM login_logs WHERE created_at>=CURRENT_DATE-6 $scope GROUP BY 1 ORDER BY 1")->fetchAll();
        $recordingBytes = 0;
        if ($isAdmin) {
            foreach (glob('/opt/recordings/*.cast') ?: [] as $file) $recordingBytes += (int)@filesize($file);
        }
        view('dashboard', [
            'trend'=>$trend,
            'today'=>$pdo->query('SELECT CURRENT_DATE')->fetchColumn(),
            'recordingBytes'=>$recordingBytes,
            'favorite'=>$access ? \Bastion\Models\ResourcePage::machines('favorite') : [],
            'recent'=>$access ? \Bastion\Models\ResourcePage::machines('recent') : [],
            'alerts'=>\Bastion\Perm::has('page.terminal') && \Bastion\Perm::has('action.terminal.open') ? \Bastion\Models\ResourcePage::machines('alerts') : [],
            'title' => '控制台',
            'user' => $user,
            'isAdmin' => $isAdmin,
            'stats' => $stats,
            'failedLogins' => $failedLogins,
            'sessions' => AuditLog::sessions(100, $isAdmin ? null : $user['id'], true),
            'operations' => AuditLog::operationLogs(10, $isAdmin ? null : $user['id']),
        ]);
    }

    public static function closeSession(): void
    {
        Auth::requireLogin();
        $user = Auth::user();
        $id = (int)($_POST['id'] ?? 0);
        $stmt = Database::pdo()->prepare('SELECT * FROM ssh_sessions WHERE id = :id AND ended_at IS NULL');
        $stmt->execute(['id' => $id]);
        $sess = $stmt->fetch();
        if ($sess && ($user['role'] === 'admin' || (int)$sess['user_id'] === (int)$user['id'])) {
            Database::pdo()->prepare('UPDATE ssh_sessions SET force_close = TRUE WHERE id = :id')
                ->execute(['id' => $id]);
            AuditLog::operation($user['id'], 'session.close', $sess['machine_name'], 'session #' . $id);
            flash('success', '会话已标记关闭，将在数秒内断开');
        } else {
            flash('error', '会话不存在或无权操作');
        }
        redirect('/');
    }
}
