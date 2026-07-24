<?php

namespace Bastion;

use Bastion\Models\Role;

class Perm
{
    private static ?array $cache = null;

    public static function all(): array
    {
        if (self::$cache === null) {
            $user = Auth::user();
            if (!$user) {
                self::$cache = [];
            } elseif ($user['role'] === 'admin') {
                self::$cache = ['*'];
            } else {
                self::$cache = Role::permCodesForUser((int)$user['id']);
            }
        }
        return self::$cache;
    }

    public static function has(string $code): bool
    {
        $perms = self::all();
        return in_array('*', $perms, true) || in_array($code, $perms, true);
    }

    public static function require(string $code): void
    {
        if (!Auth::check()) {
            header('Location: /login');
            exit;
        }
        if (self::has($code)) {
            return;
        }
        if (str_contains($_SERVER['REQUEST_URI'] ?? '', '/api/')) {
            json_out(['ok' => false, 'message' => '无权限执行该操作'], 403);
        }
        http_response_code(403);
        echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8"><title>403</title>'
            . '<link rel="stylesheet" href="/css/app.css"></head><body><main class="main">'
            . '<h1>403 无权限</h1><p class="text-muted">你没有访问该页面或执行该操作的权限，请联系管理员。</p>'
            . '<p><a href="/">返回首页</a></p></main></body></html>';
        exit;
    }

    public static function landingPath(): string
    {
        foreach ([
            'page.dashboard' => '/',
            'page.terminal' => '/terminal',
            'page.sftp' => '/sftp',
            'page.batch' => '/batch',
            'page.audit' => '/audit/logins',
        ] as $code => $path) {
            if (self::has($code)) {
                return $path;
            }
        }
        return '/denied';
    }
}
