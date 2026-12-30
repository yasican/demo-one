<?php

namespace Bastion\Controllers;

use Bastion\Auth;
use Bastion\Models\AuditLog;
use Bastion\Models\Machine;
use Bastion\Ssh\SshService;

class MachineController
{
    public static function index(): void
    {
        Auth::requireAdmin();
        $page = \Bastion\Models\ResourcePage::query('machines');
        view('machines/index', [
            'title' => '机器管理',
            'machines' => $page['rows'],
            'resourcePage' => $page,
            'groups' => $page['groups'],
        ]);
    }

    public static function createForm(): void
    {
        Auth::requireAdmin();
        view('machines/form', ['title' => '新建机器', 'machine' => null, 'groups' => \Bastion\Models\MachineGroup::all()]);
    }

    public static function create(): void
    {
        Auth::requireAdmin();
        $data = self::validateInput();
        if ($data === null) {
            redirect('/machines/create');
        }
        $id = Machine::create($data);
        AuditLog::operation(Auth::user()['id'], 'machine.create', $data['name'], $data['ssh_user'] . '@' . $data['host']);
        flash('success', '机器创建成功');
        redirect('/machines');
    }

    public static function editForm(): void
    {
        Auth::requireAdmin();
        $machine = Machine::find((int)($_GET['id'] ?? 0));
        if (!$machine) {
            flash('error', '机器不存在');
            redirect('/machines');
        }
        view('machines/form', ['title' => '编辑机器', 'machine' => $machine, 'groups' => \Bastion\Models\MachineGroup::all()]);
    }

    public static function update(): void
    {
        Auth::requireAdmin();
        $id = (int)($_POST['id'] ?? 0);
        $data = self::validateInput(true);
        if ($data === null) {
            redirect('/machines/edit?id=' . $id);
        }
        $data['status'] = ($_POST['status'] ?? 'active') === 'disabled' ? 'disabled' : 'active';
        Machine::update($id, $data);
        AuditLog::operation(Auth::user()['id'], 'machine.update', $data['name'], $data['ssh_user'] . '@' . $data['host']);
        flash('success', '机器已更新');
        redirect('/machines');
    }

    public static function delete(): void
    {
        Auth::requireAdmin();
        $id = (int)($_POST['id'] ?? 0);
        $machine = Machine::find($id);
        if ($machine) {
            try {
                Machine::delete($id);
                AuditLog::operation(Auth::user()['id'], 'machine.delete', $machine['name'], $machine['host']);
                flash('success', '机器已删除');
            } catch (\Throwable $e) {
                flash('error', '删除失败: ' . $e->getMessage());
            }
        }
        redirect('/machines');
    }

    public static function test(): void
    {
        Auth::requireAdmin();
        header('Content-Type: application/json');
        $machine = Machine::find((int)($_POST['id'] ?? 0));
        if (!$machine) {
            echo json_encode(['ok' => false, 'message' => '机器不存在']);
            return;
        }
        $result = SshService::test($machine);
        AuditLog::operation(Auth::user()['id'], 'machine.test', $machine['name'], $result['message']);
        echo json_encode($result);
    }

    private static function validateInput(bool $isUpdate = false): ?array
    {
        $name = trim($_POST['name'] ?? '');
        $host = trim($_POST['host'] ?? '');
        $port = (int)($_POST['port'] ?? 22);
        $sshUser = trim($_POST['ssh_user'] ?? '');
        $authType = ($_POST['auth_type'] ?? 'password') === 'key' ? 'key' : 'password';
        $credential = $_POST['credential'] ?? '';

        if ($name === '' || $host === '' || $sshUser === '' || $port < 1 || $port > 65535) {
            flash('error', '请完整填写名称、地址、端口、SSH 用户');
            return null;
        }
        if (!$isUpdate && $credential === '') {
            flash('error', '请填写密码或私钥');
            return null;
        }

        return [
            'name' => $name,
            'host' => $host,
            'port' => $port,
            'ssh_user' => $sshUser,
            'auth_type' => $authType,
            'credential' => $credential,
            'description' => trim($_POST['description'] ?? ''),
            'group_id' => !empty($_POST['group_id']) ? (int)$_POST['group_id'] : null,
        ];
    }
}
