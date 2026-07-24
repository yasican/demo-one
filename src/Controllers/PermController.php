<?php

namespace Bastion\Controllers;

use Bastion\Auth;
use Bastion\Models\AuditLog;
use Bastion\Models\Role;
use Bastion\Permissions;

class PermController
{
    public static function index(): void
    {
        Auth::requireAdmin();
        $roles = Role::all();
        $selectedId = (int)($_GET['role_id'] ?? ($roles[0]['id'] ?? 0));
        $role = $selectedId ? Role::find($selectedId) : null;
        view('perms/index', [
            'title' => '权限管理',
            'roles' => $roles,
            'role' => $role,
            'granted' => $role ? Role::permCodes((int)$role['id']) : [],
            'members' => $role ? Role::members((int)$role['id']) : [],
            'catalog' => Permissions::catalog(),
        ]);
    }

    public static function save(): void
    {
        Auth::requireAdmin();
        $id = (int)($_POST['id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        $desc = trim((string)($_POST['description'] ?? ''));
        $valid = array_keys(Permissions::flat());
        $codes = array_values(array_intersect(array_map('strval', $_POST['perms'] ?? []), $valid));

        if ($name === '') {
            flash('error', '角色名不能为空');
            redirect('/perms' . ($id ? '?role_id=' . $id : ''));
        }

        if ($id > 0) {
            $role = Role::find($id);
            if (!$role) {
                flash('error', '角色不存在');
                redirect('/perms');
            }
            Role::update($id, $name, $desc);
            Role::setPerms($id, $codes);
            AuditLog::operation(Auth::user()['id'], 'perm.role.update', $name, count($codes) . ' perms');
            flash('success', '角色已更新');
        } else {
            $id = Role::create($name, $desc);
            Role::setPerms($id, $codes);
            AuditLog::operation(Auth::user()['id'], 'perm.role.create', $name, count($codes) . ' perms');
            flash('success', '角色已创建');
        }
        redirect('/perms?role_id=' . $id);
    }

    public static function delete(): void
    {
        Auth::requireAdmin();
        $id = (int)($_POST['id'] ?? 0);
        $role = Role::find($id);
        if (!$role) {
            redirect('/perms');
        }
        if ((int)$role['builtin'] === 1) {
            flash('error', '内置角色不能删除（可修改其权限）');
            redirect('/perms?role_id=' . $id);
        }
        if (Role::memberCount($id) > 0) {
            flash('error', '仍有用户使用该角色，不能删除');
            redirect('/perms?role_id=' . $id);
        }
        Role::delete($id);
        AuditLog::operation(Auth::user()['id'], 'perm.role.delete', $role['name']);
        flash('success', '角色已删除');
        redirect('/perms');
    }
}
