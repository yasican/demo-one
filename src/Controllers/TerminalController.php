<?php

namespace Bastion\Controllers;

use Bastion\Auth;
use Bastion\Models\Grant;
use Bastion\Models\Machine;
use Bastion\WsToken;

class TerminalController
{
    public static function list(): void
    {
        Auth::requireLogin();
        $user = Auth::user();
        $machines = $user['role'] === 'admin'
            ? Machine::all()
            : Grant::machinesForUser($user['id']);
        view('terminal/list', [
            'title' => 'Web 终端',
            'machines' => $machines,
            'groups' => \Bastion\Models\MachineGroup::all(),
        ]);
    }

    public static function open(): void
    {
        Auth::requireLogin();
        $user = Auth::user();
        $machineId = (int)($_REQUEST['machine_id'] ?? 0);
        $sudoPassword = (string)($_REQUEST['sudo_password'] ?? '');
        $machine = Machine::find($machineId);

        if (!$machine || $machine['status'] !== 'active') {
            flash('error', '机器不存在或已禁用');
            redirect('/terminal');
        }
        if ($user['role'] !== 'admin' && !Grant::hasAccess($user['id'], $machineId)) {
            flash('error', '无权访问该机器');
            redirect('/terminal');
        }

        view_raw('terminal/open', [
            'machine' => $machine,
            'token' => WsToken::generate($user['id']),
            'sudoMode' => $sudoPassword !== '',
            'sudoPassword' => $sudoPassword,
        ]);
    }
}
