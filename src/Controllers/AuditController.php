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
        view('audit/logins', [
            'title' => '登录日志',
            'logs' => AuditLog::loginLogs(200, self::scopeUserId()),
        ]);
    }

    public static function operations(): void
    {
        Auth::requireLogin();
        view('audit/operations', [
            'title' => '操作日志',
            'logs' => AuditLog::operationLogs(200, self::scopeUserId()),
        ]);
    }

    public static function sessions(): void
    {
        Auth::requireLogin();
        view('audit/sessions', [
            'title' => 'SSH 会话',
            'sessions' => AuditLog::sessions(200, self::scopeUserId()),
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
        view('audit/commands', [
            'title' => '命令记录',
            'commands' => AuditLog::sessionCommands($sessionId),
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
