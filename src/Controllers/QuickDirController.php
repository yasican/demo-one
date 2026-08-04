<?php

namespace Bastion\Controllers;

use Bastion\Auth;
use Bastion\Models\AuditLog;
use Bastion\Models\Grant;
use Bastion\Models\Machine;
use Bastion\Models\MachineGroup;
use Bastion\Models\QuickDir;

class QuickDirController
{
    public static function index(): void
    {
        Auth::requireLogin();
        $user = Auth::user();
        $machines = $user['role'] === 'admin'
            ? Machine::all()
            : Grant::machinesForUser($user['id']);
        view('quickdirs/index', [
            'title' => '快捷目录',
            'machines' => $machines,
            'groups' => MachineGroup::all(),
        ]);
    }

    private static function authorizedMachine(int $userId, int $machineId): ?array
    {
        $user = Auth::user();
        $machine = Machine::find($machineId);
        if (!$machine || $machine['status'] !== 'active') {
            return null;
        }
        if ($user['role'] !== 'admin' && !Grant::hasAccess($userId, $machineId)) {
            return null;
        }
        return $machine;
    }

    public static function apiList(): void
    {
        Auth::requireLogin();
        $user = Auth::user();
        $machineId = (int)($_GET['machine_id'] ?? 0);
        if (!self::authorizedMachine($user['id'], $machineId)) {
            json_out(['ok' => false, 'message' => '机器不存在或无权访问'], 403);
        }
        json_out(['ok' => true, 'dirs' => QuickDir::forMachine($user['id'], $machineId)]);
    }

    public static function apiCreate(): void
    {
        Auth::requireLogin();
        $user = Auth::user();
        $machineId = (int)($_POST['machine_id'] ?? 0);
        $machine = self::authorizedMachine($user['id'], $machineId);
        if (!$machine) {
            json_out(['ok' => false, 'message' => '机器不存在或无权访问'], 403);
        }
        $path = QuickDir::normalizePath((string)($_POST['path'] ?? ''));
        if ($path === null) {
            json_out(['ok' => false, 'message' => '路径不合法（需以 / 开头的绝对路径）'], 400);
        }
        $name = trim((string)($_POST['name'] ?? ''));
        if ($name === '') {
            $name = basename($path) ?: '/';
        }
        if (mb_strlen($name) > 64) {
            $name = mb_substr($name, 0, 64);
        }
        $id = QuickDir::create($user['id'], $machineId, $name, $path);
        AuditLog::operation($user['id'], 'quickdir.create', $machine['name'], $path);
        json_out(['ok' => true, 'id' => $id]);
    }

    public static function apiDelete(): void
    {
        Auth::requireLogin();
        $user = Auth::user();
        $id = (int)($_POST['id'] ?? 0);
        QuickDir::delete($user['id'], $id);
        AuditLog::operation($user['id'], 'quickdir.delete', '', 'id=' . $id);
        json_out(['ok' => true]);
    }
}
