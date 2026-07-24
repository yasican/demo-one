<?php

namespace Bastion\Controllers;

use Bastion\Auth;
use Bastion\Models\AuditLog;
use Bastion\Models\User;

class AuthController
{
    public static function loginForm(): void
    {
        if (Auth::check()) {
            redirect('/');
        }
        view('login', ['title' => '登录']);
    }

    public static function login(): void
    {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

        if (self::isLocked($username)) {
            AuditLog::login($username, null, $ip, false, 'locked');
            flash('error', '失败次数过多，账号已临时锁定，请 10 分钟后再试');
            redirect('/login');
        }

        $user = User::findByUsername($username);
        if (!$user || !password_verify($password, $user['password_hash'])) {
            AuditLog::login($username, $user['id'] ?? null, $ip, false, 'wrong credentials');
            flash('error', '用户名或密码错误');
            redirect('/login');
        }
        if ($user['status'] !== 'active') {
            AuditLog::login($username, $user['id'], $ip, false, 'user disabled');
            flash('error', '账号已被禁用');
            redirect('/login');
        }

        AuditLog::login($username, $user['id'], $ip, true);
        Auth::login($user);
        redirect(\Bastion\Perm::landingPath());
    }

    private static function isLocked(string $username): bool
    {
        if ($username === '') {
            return false;
        }
        $stmt = \Bastion\Database::pdo()->prepare(
            "SELECT COUNT(*) FROM login_logs
             WHERE username = :u AND success = false AND created_at > NOW() - INTERVAL '10 minutes'"
        );
        $stmt->execute(['u' => $username]);
        return (int)$stmt->fetchColumn() >= 5;
    }

    public static function logout(): void
    {
        Auth::logout();
        redirect('/login');
    }
}
