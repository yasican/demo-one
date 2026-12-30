<?php

namespace Bastion\Controllers;

use Bastion\Auth;
use Bastion\Models\AuditLog;
use Bastion\Models\MachineGroup;
use Bastion\Models\Service;

class ServiceController
{
    public static function index(): void
    {
        Auth::requireLogin();
        $user = Auth::user();
        $page = \Bastion\Models\ResourcePage::query('services');
        view('services/index', [
            'title' => '服务',
            'services' => $page['rows'],
            'resourcePage' => $page,
            'groups' => $page['groups'],
            'isAdmin' => $user['role'] === 'admin',
        ]);
    }

    public static function createForm(): void
    {
        Auth::requireAdmin();
        view('services/form', ['title' => '新建服务', 'svc' => null, 'groups' => MachineGroup::all()]);
    }

    public static function create(): void
    {
        Auth::requireAdmin();
        $data = self::validateInput();
        if ($data === null) {
            redirect('/services/create');
        }
        Service::create($data);
        AuditLog::operation(Auth::user()['id'], 'service.create', $data['name'], $data['url']);
        flash('success', '服务已创建');
        redirect('/services');
    }

    public static function editForm(): void
    {
        Auth::requireAdmin();
        $svc = Service::find((int)($_GET['id'] ?? 0));
        if (!$svc) {
            flash('error', '服务不存在');
            redirect('/services');
        }
        view('services/form', ['title' => '编辑服务', 'svc' => $svc, 'groups' => MachineGroup::all()]);
    }

    public static function update(): void
    {
        Auth::requireAdmin();
        $id = (int)($_POST['id'] ?? 0);
        $data = self::validateInput();
        if ($data === null) {
            redirect('/services/edit?id=' . $id);
        }
        Service::update($id, $data);
        AuditLog::operation(Auth::user()['id'], 'service.update', $data['name'], $data['url']);
        flash('success', '服务已更新');
        redirect('/services');
    }

    public static function delete(): void
    {
        Auth::requireAdmin();
        $id = (int)($_POST['id'] ?? 0);
        $svc = Service::find($id);
        if ($svc) {
            Service::delete($id);
            AuditLog::operation(Auth::user()['id'], 'service.delete', $svc['name'], $svc['url']);
            flash('success', '服务已删除');
        }
        redirect('/services');
    }

    private static function validateInput(): ?array
    {
        $name = trim((string)($_POST['name'] ?? ''));
        $url = trim((string)($_POST['url'] ?? ''));
        if ($name === '' || $url === '') {
            flash('error', '请完整填写名称和地址');
            return null;
        }
        if (!preg_match('~^https?://~i', $url)) {
            $url = 'http://' . $url;
        }
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            flash('error', '地址格式不正确');
            return null;
        }
        return [
            'name' => $name,
            'url' => $url,
            'group_id' => !empty($_POST['group_id']) ? (int)$_POST['group_id'] : null,
            'description' => trim((string)($_POST['description'] ?? '')),
        ];
    }
}
