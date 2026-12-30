<?php

namespace Bastion\Controllers;

use Bastion\Auth;
use Bastion\Models\AuditLog;
use Bastion\Models\User;

class UserController
{
    public static function index(): void
    {
        Auth::requireAdmin();
        $page = \Bastion\Page::fetch('SELECT u.id,u.username,u.role,u.status,u.created_at,r.name AS role_name FROM users u LEFT JOIN roles r ON r.id=u.role_id','u.id');
        view('users/index', ['title'=>'用户管理','users'=>$page['rows'],'page'=>$page]);
    }

    public static function createForm(): void
    {
        Auth::requireAdmin();
        view('users/form', ['title' => '新建用户', 'editUser' => null, 'roles' => \Bastion\Models\Role::all()]);
    }

    public static function create(): void
    {
        Auth::requireAdmin();
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $role = ($_POST['role'] ?? 'user') === 'admin' ? 'admin' : 'user';
        $roleId = $role === 'user' && !empty($_POST['role_id']) ? (int)$_POST['role_id'] : null;

        if ($username === '' || strlen($password) < 6) {
            flash('error', '用户名不能为空，密码至少 6 位');
            redirect('/users/create');
        }
        if (User::findByUsername($username)) {
            flash('error', '用户名已存在');
            redirect('/users/create');
        }

        $id = User::create($username, $password, $role, $roleId);
        AuditLog::operation(Auth::user()['id'], 'user.create', $username, "role=$role role_id=" . ($roleId ?? '-'));
        flash('success', '用户创建成功');
        redirect('/users');
    }

    public static function editForm(): void
    {
        Auth::requireAdmin();
        $editUser = User::find((int)($_GET['id'] ?? 0));
        if (!$editUser) {
            flash('error', '用户不存在');
            redirect('/users');
        }
        view('users/form', ['title' => '编辑用户', 'editUser' => $editUser, 'roles' => \Bastion\Models\Role::all()]);
    }

    public static function update(): void
    {
        Auth::requireAdmin();
        $id = (int)($_POST['id'] ?? 0);
        $role = ($_POST['role'] ?? 'user') === 'admin' ? 'admin' : 'user';
        $status = ($_POST['status'] ?? 'active') === 'disabled' ? 'disabled' : 'active';
        $roleId = $role === 'user' && !empty($_POST['role_id']) ? (int)$_POST['role_id'] : null;

        $target = User::find($id);
        if (!$target) {
            flash('error', '用户不存在');
            redirect('/users');
        }
        if ($target['username'] === 'admin' && ($status === 'disabled' || $role !== 'admin')) {
            flash('error', '不能禁用或降级 admin');
            redirect('/users');
        }

        User::update($id, $role, $status, $roleId);
        if (!empty($_POST['password'])) {
            if (strlen($_POST['password']) < 6) {
                flash('error', '密码至少 6 位');
                redirect('/users/edit?id=' . $id);
            }
            User::updatePassword($id, $_POST['password']);
        }

        AuditLog::operation(Auth::user()['id'], 'user.update', $target['username'], "role=$role status=$status");
        flash('success', '用户已更新');
        redirect('/users');
    }

    public static function delete(): void
    {
        Auth::requireAdmin();
        $id = (int)($_POST['id'] ?? 0);
        $target = User::find($id);
        if ($target && $target['username'] !== 'admin') {
            try {
                User::delete($id);
                AuditLog::operation(Auth::user()['id'], 'user.delete', $target['username']);
                flash('success', '用户已删除');
            } catch (\Throwable $e) {
                flash('error', '删除失败：该用户存在关联的会话或任务记录，建议改为禁用');
            }
        } else {
            flash('error', '不能删除 admin');
        }
        redirect('/users');
    }
}
