<?php

namespace Bastion\Controllers;

use Bastion\Auth;
use Bastion\Models\AuditLog;
use Bastion\Models\BatchTask;
use Bastion\Models\Grant;
use Bastion\Models\Machine;
use Bastion\Ssh\SshService;

class BatchController
{
    public static function index(): void
    {
        Auth::requireLogin();
        $user = Auth::user();
        $machines = $user['role'] === 'admin'
            ? Machine::all()
            : Grant::machinesForUser($user['id']);
        $tasks = BatchTask::recent(50, $user['role'] === 'admin' ? null : $user['id']);
        view('batch/index', [
            'title' => '批量命令',
            'machines' => $machines,
            'tasks' => $tasks,
            'groups' => \Bastion\Models\MachineGroup::all(),
        ]);
    }

    public static function run(): void
    {
        Auth::requireLogin();
        $user = Auth::user();
        $command = trim($_POST['command'] ?? '');
        $machineIds = array_map('intval', $_POST['machine_ids'] ?? []);

        if ($command === '' || empty($machineIds)) {
            flash('error', '请填写命令并选择机器');
            redirect('/batch');
        }

        $batchId = BatchTask::create($user['id'], $command);
        AuditLog::operation($user['id'], 'batch.run', '', $command);

        foreach ($machineIds as $mid) {
            $machine = Machine::find($mid);
            if (!$machine || $machine['status'] !== 'active') {
                continue;
            }
            if ($user['role'] !== 'admin' && !Grant::hasAccess($user['id'], $mid)) {
                BatchTask::addResult($batchId, $mid, '无权限', null, 0, $machine['name']);
                continue;
            }

            $start = microtime(true);
            try {
                $ssh = SshService::connect($machine);
                $ssh->setTimeout(30);
                $output = (string)$ssh->exec($command);
                $exitStatus = $ssh->getExitStatus();
                if ($exitStatus === false) {
                    $exitStatus = null;
                }
                $ms = (int)((microtime(true) - $start) * 1000);
                BatchTask::addResult($batchId, $mid, $output, $exitStatus, $ms, $machine['name']);
            } catch (\Throwable $e) {
                $ms = (int)((microtime(true) - $start) * 1000);
                BatchTask::addResult($batchId, $mid, 'ERROR: ' . $e->getMessage(), null, $ms, $machine['name']);
            }
        }

        redirect('/batch/view?id=' . $batchId);
    }

    public static function view(): void
    {
        Auth::requireLogin();
        $batchId = (int)($_GET['id'] ?? 0);
        $results = BatchTask::results($batchId);
        view('batch/view', ['title' => '执行结果', 'results' => $results, 'batchId' => $batchId]);
    }
}
