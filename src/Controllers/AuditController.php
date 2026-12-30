<?php

namespace Bastion\Controllers;

use Bastion\Auth;
use Bastion\Models\AuditLog;

class AuditController
{
    private static function scopeUserId(): ?int
    {
        $user = Auth::user();
        return $user['role'] === 'admin' ? null : $user['id'];
    }

    public static function logins(): void
    {
        Auth::requireLogin();
        $uid = self::scopeUserId();
        $page = \Bastion\Page::fetch("SELECT l.* FROM login_logs l" . ($uid === null ? '' : ' WHERE l.user_id=?'), 'l.id DESC', $uid === null ? [] : [$uid]);
        view('audit/logins', [
            'page'=>$page,
            'title' => '登录日志',
            'logs' => $page['rows'],
        ]);
    }

    public static function operations(): void
    {
        Auth::requireLogin();
        $uid = self::scopeUserId();
        $page = \Bastion\Page::fetch("SELECT l.*,u.username FROM operation_logs l LEFT JOIN users u ON u.id=l.user_id" . ($uid === null ? '' : ' WHERE l.user_id=?'), 'l.id DESC', $uid === null ? [] : [$uid]);
        view('audit/operations', [
            'page'=>$page,
            'title' => '操作日志',
            'logs' => $page['rows'],
        ]);
    }

    public static function sessions(): void
    {
        Auth::requireLogin();
        $uid = self::scopeUserId();
        $page = \Bastion\Page::fetch("SELECT l.*,u.username,COALESCE(NULLIF(l.machine_name,''),m.name,'(已删除)') AS machine_name,m.host FROM ssh_sessions l JOIN users u ON u.id=l.user_id LEFT JOIN machines m ON m.id=l.machine_id" . ($uid === null ? '' : ' WHERE l.user_id=?'), 'l.id DESC', $uid === null ? [] : [$uid]);
        view('audit/sessions', [
            'page'=>$page,
            'title' => 'SSH 会话',
            'sessions' => $page['rows'],
        ]);
    }

    public static function commands(): void
    {
        Auth::requireLogin();
        $sessionId = (int)($_GET['session_id'] ?? 0);
        $user = Auth::user();
        if ($user['role'] !== 'admin' && !AuditLog::sessionBelongsTo($sessionId, $user['id'])) {
            http_response_code(403);
            exit('Forbidden');
        }
        $page = \Bastion\Page::fetch('SELECT * FROM commands WHERE session_id=?','id',[$sessionId]);
        view('audit/commands', [
            'page'=>$page,
            'title' => '命令记录',
            'commands' => $page['rows'],
            'sessionId' => $sessionId,
        ]);
    }

    private static function castPath(int $sessionId): ?string
    {
        $path = '/opt/recordings/' . $sessionId . '.cast';
        return is_file($path) ? $path : null;
    }

    private static function guardSession(int $sessionId): void
    {
        $user = Auth::user();
        if ($user['role'] !== 'admin' && !AuditLog::sessionBelongsTo($sessionId, $user['id'])) {
            http_response_code(403);
            exit('Forbidden');
        }
    }

    public static function replay(): void
    {
        Auth::requireLogin();
        $sessionId = (int)($_GET['session_id'] ?? 0);
        self::guardSession($sessionId);
        if (!self::castPath($sessionId)) {
            flash('error', '该会话没有录制文件（可能已过保留期）');
            redirect('/audit/sessions');
        }
        view_raw('audit/replay', ['sessionId' => $sessionId]);
    }

    public static function replayCast(): void
    {
        Auth::requireLogin();
        $sessionId = (int)($_GET['session_id'] ?? 0);
        self::guardSession($sessionId);
        $path = self::castPath($sessionId);
        if (!$path) {
            http_response_code(404);
            exit('Not found');
        }
        header('Content-Type: application/x-asciicast');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }
}
