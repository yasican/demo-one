<?php

namespace Bastion\Controllers;

use Bastion\Auth;
use Bastion\Models\AuditLog;
use Bastion\Models\Grant;
use Bastion\Models\Machine;
use Bastion\Models\User;

class GrantController
{
    public static function index(): void
    {
        Auth::requireAdmin();
        $users = User::all();
        $machines = Machine::all();
        $selectedUserId = (int)($_GET['user_id'] ?? ($users[0]['id'] ?? 0));
        $granted = $selectedUserId ? Grant::machineIdsForUser($selectedUserId) : [];
        $grantedDb = $selectedUserId ? \Bastion\Models\DbGrant::instanceIdsForUser($selectedUserId) : [];
        view('grants/index', [
            'title' => '授权管理',
            'users' => $users,
            'machines' => $machines,
            'selectedUserId' => $selectedUserId,
            'granted' => $granted,
            'dbInstances' => \Bastion\Models\DbInstance::all(),
            'grantedDb' => $grantedDb,
            'groups' => \Bastion\Models\MachineGroup::all(),
        ]);
    }

    public static function save(): void
    {
        Auth::requireAdmin();
        $userId = (int)($_POST['user_id'] ?? 0);
        $machineIds = array_map('intval', $_POST['machine_ids'] ?? []);
        $instanceIds = array_map('intval', $_POST['instance_ids'] ?? []);
        $target = User::find($userId);
        if (!$target) {
            flash('error', '用户不存在');
            redirect('/grants');
        }
        Grant::setForUser($userId, $machineIds, Auth::user()['id']);
        \Bastion\Models\DbGrant::setForUser($userId, $instanceIds, Auth::user()['id']);
        AuditLog::operation(Auth::user()['id'], 'grant.update', $target['username'],
            count($machineIds) . ' machines, ' . count($instanceIds) . ' db');
        flash('success', '授权已更新');
        redirect('/grants?user_id=' . $userId);
    }
}
