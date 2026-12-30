<?php

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/src/helpers.php';

use Bastion\Auth;

Auth::start();

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];

$routes = [
    'POST /docs/api/tools' => ['DocsController','tools'],
    'POST /sftp/api/tools' => ['SftpController','tools'],
    'GET /resources/api/search' => ['ResourceController','search'],
    'POST /resources/api/toggle' => ['ResourceController','toggle'],
    'POST /resources/api/sample' => ['ResourceController','sample'],
    'GET /login' => ['AuthController', 'loginForm'],
    'POST /login' => ['AuthController', 'login'],
    'GET /logout' => ['AuthController', 'logout'],
    'GET /' => ['DashboardController', 'index'],
    'POST /dashboard/sessions/close' => ['DashboardController', 'closeSession'],
    'GET /users' => ['UserController', 'index'],
    'GET /users/create' => ['UserController', 'createForm'],
    'POST /users/create' => ['UserController', 'create'],
    'GET /users/edit' => ['UserController', 'editForm'],
    'POST /users/edit' => ['UserController', 'update'],
    'POST /users/delete' => ['UserController', 'delete'],
    'GET /machines' => ['MachineController', 'index'],
    'GET /machines/create' => ['MachineController', 'createForm'],
    'POST /machines/create' => ['MachineController', 'create'],
    'GET /machines/edit' => ['MachineController', 'editForm'],
    'POST /machines/edit' => ['MachineController', 'update'],
    'POST /machines/delete' => ['MachineController', 'delete'],
    'POST /machines/test' => ['MachineController', 'test'],
    'GET /grants' => ['GrantController', 'index'],
    'POST /grants' => ['GrantController', 'save'],
    'POST /terminal/api/token' => ['TerminalController', 'token'],
    'GET /terminal' => ['TerminalController', 'list'],
    'GET /terminal/open' => ['TerminalController', 'open'],
    'POST /terminal/open' => ['TerminalController', 'open'],
    'GET /workspace' => ['WorkspaceController', 'open'],
    'POST /workspace' => ['WorkspaceController', 'open'],
    'GET /sftp' => ['SftpController', 'index'],
    'GET /sftp/explorer' => ['SftpController', 'explorer'],
    'POST /sftp/explorer' => ['SftpController', 'explorer'],
    'GET /sftp/editor' => ['SftpController', 'editor'],
    'GET /sftp/api/list' => ['SftpController', 'apiList'],
    'GET /sftp/api/read' => ['SftpController', 'apiRead'],
    'GET /sftp/api/search' => ['SftpController', 'apiSearch'],
    'POST /sftp/api/write' => ['SftpController', 'apiWrite'],
    'POST /sftp/api/mkdir' => ['SftpController', 'apiMkdir'],
    'POST /sftp/api/create' => ['SftpController', 'apiCreate'],
    'POST /sftp/api/rename' => ['SftpController', 'apiRename'],
    'POST /sftp/api/move' => ['SftpController', 'apiMove'],
    'POST /sftp/api/delete' => ['SftpController', 'apiDelete'],
    'POST /sftp/api/upload' => ['SftpController', 'apiUpload'],
    'GET /sftp/download' => ['SftpController', 'download'],
    'GET /audit/logins' => ['AuditController', 'logins'],
    'GET /audit/operations' => ['AuditController', 'operations'],
    'GET /audit/sessions' => ['AuditController', 'sessions'],
    'GET /audit/commands' => ['AuditController', 'commands'],
    'GET /audit/replay' => ['AuditController', 'replay'],
    'GET /audit/replay/cast' => ['AuditController', 'replayCast'],
    'GET /perms' => ['PermController', 'index'],
    'POST /perms/save' => ['PermController', 'save'],
    'POST /perms/delete' => ['PermController', 'delete'],
    'POST /groups/create' => ['GroupController', 'create'],
    'POST /groups/rename' => ['GroupController', 'rename'],
    'POST /groups/move' => ['GroupController', 'move'],
    'POST /groups/delete' => ['GroupController', 'delete'],
    'GET /db' => ['DbController', 'index'],
    'POST /db/open' => ['DbController', 'open'],
    'GET /db/instances/create' => ['DbController', 'createForm'],
    'POST /db/instances/create' => ['DbController', 'create'],
    'GET /db/instances/edit' => ['DbController', 'editForm'],
    'POST /db/instances/edit' => ['DbController', 'update'],
    'POST /db/instances/delete' => ['DbController', 'delete'],
    'POST /db/instances/test' => ['DbController', 'test'],
    'GET /services' => ['ServiceController', 'index'],
    'GET /services/create' => ['ServiceController', 'createForm'],
    'POST /services/create' => ['ServiceController', 'create'],
    'GET /services/edit' => ['ServiceController', 'editForm'],
    'POST /services/edit' => ['ServiceController', 'update'],
    'POST /services/delete' => ['ServiceController', 'delete'],
    'GET /docs' => ['DocsController', 'index'],
    'GET /docs/editor' => ['DocsController', 'editor'],
    'GET /docs/api/list' => ['DocsController', 'apiList'],
    'GET /docs/api/read' => ['DocsController', 'apiRead'],
    'GET /docs/api/search' => ['DocsController', 'apiSearch'],
    'POST /docs/api/write' => ['DocsController', 'apiWrite'],
    'POST /docs/api/mkdir' => ['DocsController', 'apiMkdir'],
    'POST /docs/api/rename' => ['DocsController', 'apiRename'],
    'POST /docs/api/move' => ['DocsController', 'apiMove'],
    'POST /docs/api/delete' => ['DocsController', 'apiDelete'],
    'POST /docs/api/upload' => ['DocsController', 'apiUpload'],
    'GET /docs/download' => ['DocsController', 'download'],
    'GET /quickdirs' => ['QuickDirController', 'index'],
    'GET /quickdirs/api/list' => ['QuickDirController', 'apiList'],
    'POST /quickdirs/api/create' => ['QuickDirController', 'apiCreate'],
    'POST /quickdirs/api/delete' => ['QuickDirController', 'apiDelete'],
];

$routePerms = [
    'POST /docs/api/tools' => 'page.docs',
    'POST /sftp/api/tools' => 'page.sftp',
    'GET /' => 'page.dashboard',
    'POST /terminal/api/token' => 'action.terminal.open',
    'GET /terminal' => 'page.terminal',
    'GET /terminal/open' => 'page.terminal',
    'POST /terminal/open' => 'page.terminal',
    'GET /sftp' => 'page.sftp',
    'GET /sftp/explorer' => 'page.sftp',
    'POST /sftp/explorer' => 'page.sftp',
    'GET /sftp/editor' => 'page.sftp',
    'GET /sftp/api/list' => 'page.sftp',
    'GET /sftp/api/read' => 'page.sftp',
    'GET /sftp/api/search' => 'page.sftp',
    'GET /sftp/download' => 'action.sftp.download',
    'POST /sftp/api/upload' => 'action.sftp.upload',
    'POST /sftp/api/write' => 'action.sftp.write',
    'POST /sftp/api/delete' => 'action.sftp.delete',
    'POST /sftp/api/rename' => 'action.sftp.rename',
    'POST /sftp/api/move' => 'action.sftp.rename',
    'POST /sftp/api/mkdir' => 'action.sftp.mkdir',
    'POST /sftp/api/create' => 'action.sftp.create',
    'GET /db' => 'page.dbadmin',
    'POST /db/open' => 'page.dbadmin',
    'GET /services' => 'page.services',
    'GET /quickdirs' => 'page.quickdirs',
    'GET /docs' => 'page.docs',
    'GET /docs/editor' => 'page.docs',
    'GET /docs/api/list' => 'page.docs',
    'GET /docs/api/read' => 'page.docs',
    'GET /docs/api/search' => 'page.docs',
    'POST /docs/api/write' => 'page.docs',
    'POST /docs/api/mkdir' => 'page.docs',
    'POST /docs/api/rename' => 'page.docs',
    'POST /docs/api/move' => 'page.docs',
    'POST /docs/api/delete' => 'page.docs',
    'POST /docs/api/upload' => 'page.docs',
    'GET /docs/download' => 'page.docs',
    'GET /audit/logins' => 'page.audit',
    'GET /audit/operations' => 'page.audit',
    'GET /audit/sessions' => 'page.audit',
    'GET /audit/commands' => 'page.audit',
    'GET /audit/replay' => 'page.audit',
    'GET /audit/replay/cast' => 'page.audit',
];

$key = "$method $path";
if ($path === '/denied') {
    \Bastion\Auth::requireLogin();
    http_response_code(403);
    echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8"><title>无权限</title>'
        . '<script src="/js/theme.js"></script><link rel="stylesheet" href="/css/app.css"></head><body><main class="main">'
        . '<h1>无任何页面权限</h1><p class="text-muted">你的账号未被分配权限角色，所有页面均不可访问，请联系管理员。</p>'
        . '<p><a href="/logout">退出登录</a></p></main></body></html>';
    exit;
}
if (!isset($routes[$key])) {
    http_response_code(404);
    echo '404 Not Found';
    exit;
}

if ($key === 'POST /terminal/api/token' && !Auth::check()) {
    json_out(['ok' => false, 'message' => '登录已失效，请重新登录'], 401);
}

if ($method === 'POST' && !csrf_validate()) {
    if (str_contains($path, '/api/')) {
        json_out(['ok' => false, 'message' => '页面已过期，请刷新后重试'], 403);
    }
    http_response_code(403);
    exit('CSRF token mismatch');
}

if (isset($routePerms[$key])) {
    \Bastion\Perm::require($routePerms[$key]);
}

// Long transfers and SSH calls must not hold the same browser's session lock.
if (preg_match('~^/(docs|sftp)/(api/|download$)|^/resources/api/|^/audit/replay/cast$~', $path)) {
    session_write_close();
}

[$class, $action] = $routes[$key];
$file = __DIR__ . '/src/Controllers/' . $class . '.php';
require_once $file;
$fqcn = 'Bastion\\Controllers\\' . $class;
$fqcn::$action();
