<?php

namespace Bastion\Controllers;

use Bastion\Auth;
use Bastion\Models\AuditLog;
use Bastion\Models\Grant;
use Bastion\Models\Machine;
use Bastion\Perm;
use Bastion\Ssh\SftpService;
use Bastion\WsToken;

class WorkspaceController
{
    public static function open(): void
    {
        Auth::requireLogin();
        $user = Auth::user();
        $machineId = (int)($_REQUEST['machine_id'] ?? 0);
        $machine = Machine::find($machineId);
        if (!$machine || $machine['status'] !== 'active') {
            flash('error', '机器不存在或已禁用');
            redirect('/terminal');
        }
        if ($user['role'] !== 'admin' && !Grant::hasAccess($user['id'], $machineId)) {
            flash('error', '无权访问该机器');
            redirect('/terminal');
        }

        $canTerminal = Perm::has('page.terminal');
        $canFiles = Perm::has('page.sftp');
        if (!$canTerminal && !$canFiles) {
            http_response_code(403);
            exit('Forbidden');
        }

        $sudoMode = false;
        $sudoPassword = (string)($_REQUEST['sudo_password'] ?? '');
        if ($sudoPassword !== '') {
            try {
                $sftp = SftpService::connect($machine);
                SftpService::sudoExec($sftp, 'true', $sudoPassword);
                $_SESSION['sftp_sudo'][(int)$machine['id']] = \Bastion\Crypto::encrypt($sudoPassword);
                $sudoMode = true;
                AuditLog::operation($user['id'], 'workspace.sudo.enter', $machine['name'], 'sudo 模式进入工作区');
            } catch (\Throwable $e) {
                flash('error', 'sudo 验证失败: ' . $e->getMessage());
                redirect('/terminal');
            }
        } elseif (($_GET['sudo'] ?? '') === '1') {
            $sudoMode = isset($_SESSION['sftp_sudo'][(int)$machine['id']]);
            $sudoPassword = '';
        }

        $view = (string)($_REQUEST['view'] ?? '');
        if ($view !== 'files' && $view !== 'terminal') {
            $view = $canTerminal ? 'terminal' : 'files';
        }
        if ($view === 'terminal' && !$canTerminal) {
            $view = 'files';
        }
        if ($view === 'files' && !$canFiles) {
            $view = 'terminal';
        }

        view_raw('workspace', [
            'machine' => $machine,
            'token' => WsToken::generate($user['id']),
            'sudoMode' => $sudoMode,
            'sudoPassword' => $sudoPassword,
            'initialView' => $view,
            'startPath' => trim((string)($_GET['path'] ?? '')),
            'canTerminal' => $canTerminal,
            'canFiles' => $canFiles,
        ]);
    }
}
