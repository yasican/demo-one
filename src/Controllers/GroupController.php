<?php

namespace Bastion\Controllers;

use Bastion\Auth;
use Bastion\Models\AuditLog;
use Bastion\Models\MachineGroup;

class GroupController
{
    public static function create(): void
    {
        Auth::requireAdmin();
        $name = trim((string)($_POST['name'] ?? ''));
        $parentId = !empty($_POST['parent_id']) ? (int)$_POST['parent_id'] : null;
        if ($name === '' || mb_strlen($name) > 64) {
            json_out(['ok' => false, 'message' => '分组名不能为空且不超过 64 字'], 400);
        }
        if ($parentId !== null && !MachineGroup::find($parentId)) {
            json_out(['ok' => false, 'message' => '父分组不存在'], 400);
        }
        $id = MachineGroup::create($name, $parentId);
        AuditLog::operation(Auth::user()['id'], 'group.create', $name, 'id=' . $id);
        json_out(['ok' => true, 'id' => $id]);
    }

    public static function rename(): void
    {
        Auth::requireAdmin();
        $id = (int)($_POST['id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        $group = MachineGroup::find($id);
        if (!$group) {
            json_out(['ok' => false, 'message' => '分组不存在'], 404);
        }
        if ($name === '' || mb_strlen($name) > 64) {
            json_out(['ok' => false, 'message' => '分组名不能为空且不超过 64 字'], 400);
        }
        MachineGroup::rename($id, $name);
        AuditLog::operation(Auth::user()['id'], 'group.rename', $group['name'] . ' -> ' . $name);
        json_out(['ok' => true]);
    }

    public static function move(): void
    {
        Auth::requireAdmin();
        $id = (int)($_POST['id'] ?? 0);
        $parentId = !empty($_POST['parent_id']) ? (int)$_POST['parent_id'] : null;
        $group = MachineGroup::find($id);
        if (!$group) {
            json_out(['ok' => false, 'message' => '分组不存在'], 404);
        }
        if ($parentId !== null) {
            if ($parentId === $id) {
                json_out(['ok' => false, 'message' => '不能移动到自己下面'], 400);
            }
            if (!MachineGroup::find($parentId)) {
                json_out(['ok' => false, 'message' => '目标分组不存在'], 400);
            }
            if (MachineGroup::isDescendantOf($parentId, $id)) {
                json_out(['ok' => false, 'message' => '不能移动到自己的子分组下面'], 400);
            }
        }
        MachineGroup::move($id, $parentId);
        AuditLog::operation(Auth::user()['id'], 'group.move', $group['name'], 'parent=' . ($parentId ?? '顶级'));
        json_out(['ok' => true]);
    }

    public static function delete(): void
    {
        Auth::requireAdmin();
        $id = (int)($_POST['id'] ?? 0);
        $group = MachineGroup::find($id);
        if (!$group) {
            json_out(['ok' => false, 'message' => '分组不存在'], 404);
        }
        if (MachineGroup::childCount($id) > 0) {
            json_out(['ok' => false, 'message' => '该分组下还有子分组，不能删除'], 400);
        }
        if (MachineGroup::machineCount($id) > 0) {
            json_out(['ok' => false, 'message' => '该分组下还有机器，不能删除'], 400);
        }
        MachineGroup::delete($id);
        AuditLog::operation(Auth::user()['id'], 'group.delete', $group['name']);
        json_out(['ok' => true]);
    }
}
