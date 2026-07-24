<?php

namespace Bastion\Controllers;

use Bastion\Auth;
use Bastion\Models\AuditLog;
use Bastion\Models\DbGrant;
use Bastion\Models\DbInstance;

class DbController
{
    public static function index(): void
    {
        Auth::requireLogin();
        $user = Auth::user();
        $instances = $user['role'] === 'admin'
            ? DbInstance::all()
            : DbGrant::instancesForUser($user['id']);
        view('db/index', [
            'title' => '数据库',
            'instances' => $instances,
            'groups' => \Bastion\Models\MachineGroup::all(),
            'isAdmin' => $user['role'] === 'admin',
        ]);
    }

    public static function open(): void
    {
        Auth::requireLogin();
        \Bastion\Perm::require('page.dbadmin');
        $user = Auth::user();
        $id = (int)($_POST['instance_id'] ?? 0);
        $inst = DbInstance::find($id);
        if (!$inst || $inst['status'] !== 'active') {
            flash('error', '实例不存在或已禁用');
            redirect('/db');
        }
        if ($user['role'] !== 'admin' && !DbGrant::hasAccess($user['id'], $id)) {
            flash('error', '无权访问该实例');
            redirect('/db');
        }
        $_SESSION['dbadmin_instance'] = $id;
        AuditLog::operation($user['id'], 'db.open', $inst['name'], $inst['db_user'] . '@' . $inst['host'] . '/' . $inst['db_name']);
        header('Location: /dbadmin/');
        exit;
    }

    public static function createForm(): void
    {
        Auth::requireAdmin();
        view('db/form', ['title' => '新建数据库实例', 'inst' => null, 'groups' => \Bastion\Models\MachineGroup::all()]);
    }

    public static function create(): void
    {
        Auth::requireAdmin();
        $data = self::validateInput();
        if ($data === null) {
            redirect('/db/instances/create');
        }
        DbInstance::create($data);
        AuditLog::operation(Auth::user()['id'], 'db.instance.create', $data['name'], $data['db_user'] . '@' . $data['host']);
        flash('success', '实例创建成功');
        redirect('/db');
    }

    public static function editForm(): void
    {
        Auth::requireAdmin();
        $inst = DbInstance::find((int)($_GET['id'] ?? 0));
        if (!$inst) {
            flash('error', '实例不存在');
            redirect('/db');
        }
        view('db/form', ['title' => '编辑数据库实例', 'inst' => $inst, 'groups' => \Bastion\Models\MachineGroup::all()]);
    }

    public static function update(): void
    {
        Auth::requireAdmin();
        $id = (int)($_POST['id'] ?? 0);
        $data = self::validateInput(true);
        if ($data === null) {
            redirect('/db/instances/edit?id=' . $id);
        }
        $data['status'] = ($_POST['status'] ?? 'active') === 'disabled' ? 'disabled' : 'active';
        DbInstance::update($id, $data);
        AuditLog::operation(Auth::user()['id'], 'db.instance.update', $data['name']);
        flash('success', '实例已更新');
        redirect('/db');
    }

    public static function delete(): void
    {
        Auth::requireAdmin();
        $id = (int)($_POST['id'] ?? 0);
        $inst = DbInstance::find($id);
        if ($inst) {
            DbInstance::delete($id);
            AuditLog::operation(Auth::user()['id'], 'db.instance.delete', $inst['name']);
            flash('success', '实例已删除');
        }
        redirect('/db');
    }

    public static function test(): void
    {
        Auth::requireAdmin();
        header('Content-Type: application/json');
        $inst = DbInstance::find((int)($_POST['id'] ?? 0));
        if (!$inst) {
            echo json_encode(['ok' => false, 'message' => '实例不存在']);
            return;
        }
        $result = DbInstance::test($inst);
        AuditLog::operation(Auth::user()['id'], 'db.instance.test', $inst['name'], $result['message']);
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
    }

    private static function validateInput(bool $isUpdate = false): ?array
    {
        $name = trim((string)($_POST['name'] ?? ''));
        $driver = ($_POST['driver'] ?? 'pgsql') === 'mysql' ? 'mysql' : 'pgsql';
        $host = trim((string)($_POST['host'] ?? ''));
        $port = (int)($_POST['port'] ?? ($driver === 'pgsql' ? 5432 : 3306));
        $dbName = trim((string)($_POST['db_name'] ?? ''));
        $dbUser = trim((string)($_POST['db_user'] ?? ''));
        $credential = (string)($_POST['credential'] ?? '');

        if ($name === '' || $host === '' || $dbUser === '' || $port < 1 || $port > 65535) {
            flash('error', '请完整填写名称、主机、端口、账号');
            return null;
        }
        if (!$isUpdate && $credential === '') {
            flash('error', '请填写密码');
            return null;
        }
        return [
            'name' => $name,
            'driver' => $driver,
            'host' => $host,
            'port' => $port,
            'db_name' => $dbName,
            'db_user' => $dbUser,
            'credential' => $credential,
            'description' => trim((string)($_POST['description'] ?? '')),
            'group_id' => !empty($_POST['group_id']) ? (int)$_POST['group_id'] : null,
        ];
    }
}
