<?php

namespace Bastion\Controllers;

use Bastion\Auth;
use Bastion\Models\AuditLog;
use Bastion\Models\Grant;
use Bastion\Models\Machine;
use Bastion\Ssh\SftpService;
use phpseclib3\Net\SFTP;

class SftpController
{
    private static function authorizedMachine(): ?array
    {
        $user = Auth::user();
        $machineId = (int)($_REQUEST['machine_id'] ?? 0);
        $machine = Machine::find($machineId);
        if (!$machine || $machine['status'] !== 'active') {
            return null;
        }
        if ($user['role'] !== 'admin' && !Grant::hasAccess($user['id'], $machineId)) {
            return null;
        }
        return $machine;
    }

    private static function connectOrFail(array $machine): SFTP
    {
        return SftpService::connect($machine);
    }

    private static function sftpError(SFTP $sftp, string $fallback): string
    {
        $errors = $sftp->getSFTPErrors();
        $last = $errors ? end($errors) : '';
        return $last ? $fallback . ': ' . $last : $fallback;
    }

    private static function sessionSudoPassword(int $machineId): ?string
    {
        $enc = $_SESSION['sftp_sudo'][$machineId] ?? null;
        if (!$enc) {
            return null;
        }
        try {
            return \Bastion\Crypto::decrypt($enc);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private static function sudoPasswordFor(array $machine): ?string
    {
        if (($_REQUEST['sudo'] ?? '') !== '1') {
            return null;
        }
        return self::sessionSudoPassword((int)$machine['id']);
    }

    public static function index(): void
    {
        Auth::requireLogin();
        $user = Auth::user();
        $page = \Bastion\Models\ResourcePage::query('machines');
        view('sftp/index', [
            'title' => '文件传输',
            'machines' => $page['rows'],
            'resourcePage' => $page,
            'groups' => $page['groups'],
        ]);
    }

    public static function explorer(): void
    {
        Auth::requireLogin();
        $machine = self::authorizedMachine();
        if (!$machine) {
            flash('error', '机器不存在或无权访问');
            redirect('/sftp');
        }
        $sudoMode = false;
        $sudoPassword = (string)($_POST['sudo_password'] ?? '');
        if ($sudoPassword !== '') {
            try {
                $sftp = self::connectOrFail($machine);
                SftpService::sudoExec($sftp, 'true', $sudoPassword);
                $_SESSION['sftp_sudo'][(int)$machine['id']] = \Bastion\Crypto::encrypt($sudoPassword);
                $sudoMode = true;
                AuditLog::operation(Auth::user()['id'], 'sftp.sudo.enter', $machine['name'], 'sudo 模式进入文件管理');
            } catch (\Throwable $e) {
                flash('error', 'sudo 验证失败: ' . $e->getMessage());
                redirect('/sftp');
            }
        } elseif (($_GET['sudo'] ?? '') === '1') {
            $sudoMode = isset($_SESSION['sftp_sudo'][(int)$machine['id']]);
        }
        $startPath = trim((string)($_GET['path'] ?? ''));
        view_raw('sftp/explorer', ['machine' => $machine, 'sudoMode' => $sudoMode, 'startPath' => $startPath]);
    }

    public static function editor(): void
    {
        Auth::requireLogin();
        $machine = self::authorizedMachine();
        if (!$machine) {
            flash('error', '机器不存在或无权访问');
            redirect('/sftp');
        }
        $path = (string)($_GET['path'] ?? '');
        if ($path === '') {
            flash('error', '缺少文件路径');
            redirect('/sftp');
        }
        $sudoMode = ($_GET['sudo'] ?? '') === '1' && isset($_SESSION['sftp_sudo'][(int)$machine['id']]);
        view_raw('sftp/editor', ['machine' => $machine, 'path' => $path, 'sudoMode' => $sudoMode]);
    }

    public static function tools(): void
    {
        $op = (string)($_POST['op'] ?? '');
        $path = (string)($_POST['path'] ?? '');
        if ($path === '' || str_contains($path, "\0")) json_out(['ok'=>false,'message'=>'无效路径'],400);
        $machine = self::authorizedMachine();
        if (!$machine) json_out(['ok'=>false,'message'=>'无权访问该机器'],403);
        if (in_array($op, ['pack','extract'], true)) {
            \Bastion\Perm::require('action.sftp.upload');
            \Bastion\Perm::require('action.sftp.download');
            if ($op === 'extract') \Bastion\Perm::require('action.sftp.mkdir');
        }
        if ($op === 'versions') \Bastion\Perm::require('action.sftp.write');
        try {
            $sftp = self::connectOrFail($machine);
            $tools = new \Bastion\FileTools($sftp);
            $scope = 'sftp:'.$machine['id'];
            $file = $path;
            $targetName = $machine['name'];
            if ($op === 'versions' && $sftp->get($file,false,0,1) === false) throw new \RuntimeException('文件不可读');
            $data = match ($op) {
                'versions' => \Bastion\FileVersions::read($scope,$path,(int)($_POST['version'] ?? 0)),
                'tail' => $tools->tail($file),
                'content' => $tools->search($file,(string)($_POST['q'] ?? '')),
                'pack','extract' => $tools->archive($file,(array)($_POST['names'] ?? []),$op==='extract'),
                default => throw new \RuntimeException('无效操作'),
            };
            if ($op !== 'tail' || !empty($_POST['initial'])) {
                AuditLog::operation(Auth::user()['id'],'sftp.'.$op,$targetName,$path);
            }
            json_out(['ok'=>true]+$data);
        } catch (\Throwable $e) {
            json_out(['ok'=>false,'message'=>$e->getMessage()],400);
        }
    }

    public static function apiRead(): void
    {
        Auth::requireLogin();
        $machine = self::authorizedMachine();
        if (!$machine) {
            json_out(['ok' => false, 'message' => '无权访问该机器'], 403);
        }
        $path = (string)($_GET['path'] ?? '');
        if ($path === '') {
            json_out(['ok' => false, 'message' => '缺少路径'], 400);
        }
        try {
            $sftp = self::connectOrFail($machine);
            $stat = $sftp->stat($path);
            if (!$stat) {
                throw new \RuntimeException('文件不存在');
            }
            if (($stat['type'] ?? 0) === NET_SFTP_TYPE_DIRECTORY) {
                throw new \RuntimeException('这是一个目录');
            }
            $size = (int)$stat['size'];
            if ($size > 50 * 1024 * 1024) {
                json_out(['ok' => false, 'message' => '文件超过 50MB，不支持在线编辑，请下载查看', 'too_large' => true], 400);
            }
            $content = $size === 0 ? '' : $sftp->get($path);
            if ($content === false) {
                throw new \RuntimeException('读取失败');
            }
            $sample = substr($content, 0, 8192);
            if (str_contains($sample, "\0") || !mb_check_encoding($content, 'UTF-8')) {
                json_out(['ok' => false, 'message' => '二进制文件，不支持在线编辑，请下载查看', 'binary' => true], 400);
            }
            json_out([
                'ok' => true,
                'name' => basename($path),
                'path' => $path,
                'size' => $size,
                'mtime' => (int)$stat['mtime'],
                'revision' => hash('sha256',$content),
                'content' => base64_encode($content),
            ]);
        } catch (\Throwable $e) {
            json_out(['ok' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public static function apiWrite(): void
    {
        Auth::requireLogin();
        $machine = self::authorizedMachine();
        if (!$machine) {
            json_out(['ok' => false, 'message' => '无权访问该机器'], 403);
        }
        $path = (string)($_POST['path'] ?? '');
        $expectedMtime = (int)($_POST['mtime'] ?? 0);
        $force = ($_POST['force'] ?? '') === '1';
        $content = base64_decode((string)($_POST['content'] ?? ''), true);
        if ($path === '') {
            json_out(['ok' => false, 'message' => '缺少路径'], 400);
        }
        if ($content === false) {
            json_out(['ok' => false, 'message' => '内容编码错误'], 400);
        }
        if (strlen($content) > 50 * 1024 * 1024) {
            json_out(['ok' => false, 'message' => '内容超过 50MB'], 400);
        }
        try {
            $sftp = self::connectOrFail($machine);
            $lock = \Bastion\FileVersions::lock('sftp:'.$machine['id'],$path);
            $stat = $sftp->stat($path);
            if (!$stat) {
                throw new \RuntimeException('文件不存在');
            }
            if (($stat['type'] ?? 0) === NET_SFTP_TYPE_DIRECTORY) {
                throw new \RuntimeException('这是一个目录');
            }
            if ((int)$stat['size'] > 52428800) throw new \RuntimeException('原文件超过 50 MB');
            $previous = $sftp->get($path,false,0,52428801);
            if ($previous === false) throw new \RuntimeException('备份读取失败');
            $currentMtime = (int)$stat['mtime'];
            if (!$force && (($expectedMtime > 0 && $currentMtime !== $expectedMtime) || (!empty($_POST['revision']) && $_POST['revision'] !== hash('sha256',$previous)))) {
                json_out(['ok' => false, 'conflict' => true, 'message' => '文件在远程已被修改', 'mtime' => $currentMtime], 409);
            }
            \Bastion\FileVersions::save('sftp:'.$machine['id'],$path,$previous,(int)$stat['size']);
            unset($previous);
            $sudoPassword = self::sudoPasswordFor($machine);
            if ($sudoPassword !== null) {
                SftpService::sudoPut($sftp, $path, $content, $sudoPassword);
            } elseif (!$sftp->put($path, $content)) {
                throw new \RuntimeException(self::sftpError($sftp, '写入失败'));
            }
            $sftp->clearStatCache();
            $newStat = $sftp->stat($path);
            AuditLog::operation(Auth::user()['id'], $sudoPassword !== null ? 'sftp.write.sudo' : 'sftp.write', $machine['name'], $path . ' (' . strlen($content) . ' bytes)');
            json_out(['ok' => true, 'revision'=>hash('sha256',$content), 'mtime' => (int)($newStat['mtime'] ?? time()), 'size' => strlen($content)]);
        } catch (\Throwable $e) {
            json_out(['ok' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public static function apiList(): void
    {
        Auth::requireLogin();
        $machine = self::authorizedMachine();
        if (!$machine) {
            json_out(['ok' => false, 'message' => '无权访问该机器'], 403);
        }
        $path = (string)($_GET['path'] ?? '.');
        try {
            $sftp = self::connectOrFail($machine);
            $realpath = $sftp->realpath($path) ?: $path;
            $raw = $sftp->rawlist($realpath);
            if ($raw === false) {
                throw new \RuntimeException('无法读取目录: ' . $realpath);
            }
            $items = [];
            foreach ($raw as $name => $attrs) {
                if ($name === '.' || $name === '..') {
                    continue;
                }
                $type = $attrs['type'] ?? 0;
                $isDir = $type === NET_SFTP_TYPE_DIRECTORY;
                $size = (int)($attrs['size'] ?? 0);
                $mtime = (int)($attrs['mtime'] ?? 0);
                if ($type === NET_SFTP_TYPE_SYMLINK) {
                    $targetStat = $sftp->stat(rtrim($realpath, '/') . '/' . $name);
                    if ($targetStat !== false) {
                        $isDir = ($targetStat['type'] ?? 0) === NET_SFTP_TYPE_DIRECTORY;
                        if (!$isDir) {
                            $size = (int)($targetStat['size'] ?? $size);
                            $mtime = (int)($targetStat['mtime'] ?? $mtime);
                        }
                    }
                }
                $items[] = [
                    'name' => $name,
                    'is_dir' => $isDir,
                    'size' => $size,
                    'mtime' => $mtime,
                ];
            }
            usort($items, fn($a, $b) => ($b['is_dir'] <=> $a['is_dir']) ?: strnatcasecmp($a['name'], $b['name']));
            json_out(['ok' => true, 'path' => $realpath, 'items' => $items]);
        } catch (\Throwable $e) {
            json_out(['ok' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public static function apiMkdir(): void
    {
        Auth::requireLogin();
        $machine = self::authorizedMachine();
        if (!$machine) {
            json_out(['ok' => false, 'message' => '无权访问该机器'], 403);
        }
        $path = (string)($_POST['path'] ?? '.');
        $name = trim((string)($_POST['name'] ?? ''));
        if ($name === '' || str_contains($name, '/') || str_contains($name, "\0")) {
            json_out(['ok' => false, 'message' => '目录名不合法'], 400);
        }
        try {
            $sftp = self::connectOrFail($machine);
            $target = rtrim($path, '/') . '/' . $name;
            $sudoPassword = self::sudoPasswordFor($machine);
            if ($sudoPassword !== null) {
                SftpService::sudoExec($sftp, 'mkdir -p -- ' . escapeshellarg($target), $sudoPassword);
            } elseif (!$sftp->mkdir($target) && !$sftp->is_dir($target)) {
                throw new \RuntimeException('创建失败');
            }
            AuditLog::operation(Auth::user()['id'], $sudoPassword !== null ? 'sftp.mkdir.sudo' : 'sftp.mkdir', $machine['name'], $target);
            json_out(['ok' => true]);
        } catch (\Throwable $e) {
            json_out(['ok' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public static function apiCreate(): void
    {
        Auth::requireLogin();
        $machine = self::authorizedMachine();
        if (!$machine) {
            json_out(['ok' => false, 'message' => '无权访问该机器'], 403);
        }
        $path = (string)($_POST['path'] ?? '.');
        $name = trim((string)($_POST['name'] ?? ''));
        if ($name === '' || str_contains($name, '/') || str_contains($name, "\0")) {
            json_out(['ok' => false, 'message' => '文件名不合法'], 400);
        }
        try {
            $sftp = self::connectOrFail($machine);
            $target = rtrim($path, '/') . '/' . $name;
            if ($sftp->stat($target) !== false) {
                json_out(['ok' => false, 'message' => '文件已存在'], 409);
            }
            $sudoPassword = self::sudoPasswordFor($machine);
            if ($sudoPassword !== null) {
                SftpService::sudoExec($sftp, 'touch -- ' . escapeshellarg($target), $sudoPassword);
            } elseif (!$sftp->put($target, '')) {
                throw new \RuntimeException(self::sftpError($sftp, '创建失败'));
            }
            AuditLog::operation(Auth::user()['id'], $sudoPassword !== null ? 'sftp.create.sudo' : 'sftp.create', $machine['name'], $target);
            json_out(['ok' => true]);
        } catch (\Throwable $e) {
            json_out(['ok' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public static function apiRename(): void
    {
        Auth::requireLogin();
        $machine = self::authorizedMachine();
        if (!$machine) {
            json_out(['ok' => false, 'message' => '无权访问该机器'], 403);
        }
        $path = (string)($_POST['path'] ?? '');
        $newName = trim((string)($_POST['new_name'] ?? ''));
        if ($path === '' || $newName === '' || str_contains($newName, '/') || str_contains($newName, "\0")) {
            json_out(['ok' => false, 'message' => '参数不合法'], 400);
        }
        try {
            $sftp = self::connectOrFail($machine);
            $dir = dirname($path);
            $newPath = ($dir === '/' ? '' : $dir) . '/' . $newName;
            $sudoPassword = self::sudoPasswordFor($machine);
            if ($sudoPassword !== null) {
                SftpService::sudoExec($sftp, 'mv -- ' . escapeshellarg($path) . ' ' . escapeshellarg($newPath), $sudoPassword);
            } elseif (!$sftp->rename($path, $newPath)) {
                throw new \RuntimeException('重命名失败');
            }
            AuditLog::operation(Auth::user()['id'], $sudoPassword !== null ? 'sftp.rename.sudo' : 'sftp.rename', $machine['name'], $path . ' -> ' . $newPath);
            json_out(['ok' => true]);
        } catch (\Throwable $e) {
            json_out(['ok' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public static function apiDelete(): void
    {
        Auth::requireLogin();
        $machine = self::authorizedMachine();
        if (!$machine) {
            json_out(['ok' => false, 'message' => '无权访问该机器'], 403);
        }
        $paths = $_POST['paths'] ?? [];
        if (!is_array($paths) || empty($paths)) {
            json_out(['ok' => false, 'message' => '未选择文件'], 400);
        }
        try {
            $sftp = self::connectOrFail($machine);
            $sudoPassword = self::sudoPasswordFor($machine);
            $errors = [];
            foreach ($paths as $p) {
                $p = (string)$p;
                if ($p === '' || $p === '/') {
                    $errors[] = "$p: 非法路径";
                    continue;
                }
                if ($sudoPassword !== null) {
                    try {
                        SftpService::sudoExec($sftp, 'rm -rf -- ' . escapeshellarg($p), $sudoPassword);
                    } catch (\Throwable $e) {
                        $errors[] = "$p: " . $e->getMessage();
                    }
                } else {
                    $lst = $sftp->lstat($p);
                    $isLink = $lst !== false && ($lst['type'] ?? 0) === NET_SFTP_TYPE_SYMLINK;
                    if (!$sftp->delete($p, !$isLink)) {
                        $errors[] = "$p: 删除失败";
                    }
                }
            }
            AuditLog::operation(Auth::user()['id'], $sudoPassword !== null ? 'sftp.delete.sudo' : 'sftp.delete', $machine['name'], implode(', ', array_map('strval', $paths)));
            if ($errors) {
                json_out(['ok' => false, 'message' => implode('; ', $errors)], 500);
            }
            json_out(['ok' => true]);
        } catch (\Throwable $e) {
            json_out(['ok' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public static function apiUpload(): void
    {
        Auth::requireLogin();
        $machine = self::authorizedMachine();
        if (!$machine) {
            json_out(['ok' => false, 'message' => '无权访问该机器'], 403);
        }
        $path = (string)($_POST['path'] ?? '.');
        if (!isset($_FILES['files'])) {
            json_out(['ok' => false, 'message' => '未选择文件'], 400);
        }

        $files = self::normalizeFiles($_FILES['files']);
        try {
            $sftp = self::connectOrFail($machine);
            $sudoPassword = self::sudoPasswordFor($machine);
            $done = 0;
            $errors = [];
            foreach ($files as $f) {
                if ($f['error'] !== UPLOAD_ERR_OK) {
                    $errors[] = $f['name'] . ': 上传错误(' . $f['error'] . ')';
                    continue;
                }
                $remote = rtrim($path, '/') . '/' . basename($f['name']);
                if ($sudoPassword !== null) {
                    $tmp = '/tmp/.bastion_up_' . bin2hex(random_bytes(8));
                    if (!$sftp->put($tmp, $f['tmp_name'], SFTP::SOURCE_LOCAL_FILE)) {
                        $errors[] = $f['name'] . ': 无法写入远程 /tmp';
                        continue;
                    }
                    try {
                        SftpService::sudoExec($sftp, 'mv -f -- ' . escapeshellarg($tmp) . ' ' . escapeshellarg($remote), $sudoPassword);
                    } catch (\Throwable $e) {
                        $sftp->delete($tmp);
                        $errors[] = $f['name'] . ': ' . $e->getMessage();
                        continue;
                    }
                } elseif (!$sftp->put($remote, $f['tmp_name'], SFTP::SOURCE_LOCAL_FILE)) {
                    $errors[] = $f['name'] . ': ' . self::sftpError($sftp, '写入失败');
                    continue;
                }
                $done++;
                AuditLog::operation(Auth::user()['id'], $sudoPassword !== null ? 'sftp.upload.sudo' : 'sftp.upload', $machine['name'], $remote);
            }
            if ($errors && $done === 0) {
                json_out(['ok' => false, 'message' => implode('; ', $errors)], 500);
            }
            json_out(['ok' => true, 'uploaded' => $done, 'errors' => $errors]);
        } catch (\Throwable $e) {
            json_out(['ok' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public static function apiSearch(): void
    {
        Auth::requireLogin();
        $machine = self::authorizedMachine();
        if (!$machine) {
            json_out(['ok' => false, 'message' => '无权访问该机器'], 403);
        }
        $path = (string)($_GET['path'] ?? '.');
        $q = trim((string)($_GET['q'] ?? ''));
        if ($q === '' || strlen($q) > 100) {
            json_out(['ok' => false, 'message' => '关键字不合法'], 400);
        }
        try {
            $sftp = self::connectOrFail($machine);
            $realpath = $sftp->realpath($path) ?: $path;
            $keyword = str_replace(['*', '?', '[', ']', '\\'], '', $q);
            $pattern = '*' . $keyword . '*';
            $cmd = '{ find ' . escapeshellarg($realpath) . ' -maxdepth 5 -type d -iname ' . escapeshellarg($pattern)
                . ' -exec printf \'d %s\n\' {} + ; find ' . escapeshellarg($realpath)
                . ' -maxdepth 5 ! -type d -iname ' . escapeshellarg($pattern)
                . ' -exec printf \'f %s\n\' {} + ; } 2>/dev/null | head -100';
            $sudoPassword = self::sudoPasswordFor($machine);
            $out = $sudoPassword !== null
                ? SftpService::sudoExecCapture($sftp, $cmd, $sudoPassword)
                : (string)$sftp->exec($cmd);
            $basePrefix = rtrim($realpath, '/') . '/';
            $results = [];
            foreach (preg_split('/\r?\n/', trim($out)) as $line) {
                if (strlen($line) < 3 || ($line[0] !== 'd' && $line[0] !== 'f')) {
                    continue;
                }
                $full = substr($line, 2);
                $rel = str_starts_with($full, $basePrefix) ? substr($full, strlen($basePrefix)) : $full;
                $results[] = [
                    'path' => $rel,
                    'name' => basename($rel),
                    'is_dir' => $line[0] === 'd',
                ];
            }
            AuditLog::operation(Auth::user()['id'], 'sftp.search', $machine['name'], $realpath . ' <- ' . $q);
            json_out(['ok' => true, 'path' => $realpath, 'results' => $results]);
        } catch (\Throwable $e) {
            json_out(['ok' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public static function apiMove(): void
    {
        Auth::requireLogin();
        $machine = self::authorizedMachine();
        if (!$machine) {
            json_out(['ok' => false, 'message' => '无权访问该机器'], 403);
        }
        $paths = $_POST['paths'] ?? [];
        $targetDir = (string)($_POST['target'] ?? '');
        if (!is_array($paths) || empty($paths) || $targetDir === '') {
            json_out(['ok' => false, 'message' => '参数不合法'], 400);
        }
        $targetDir = '/' . trim($targetDir, '/');
        if ($targetDir !== '/') {
            $targetDir = rtrim($targetDir, '/');
        }
        try {
            $sftp = self::connectOrFail($machine);
            $sudoPassword = self::sudoPasswordFor($machine);
            $moved = 0;
            $errors = [];
            foreach ($paths as $p) {
                $p = (string)$p;
                if ($p === '' || $p === '/') {
                    $errors[] = "$p: 非法路径";
                    continue;
                }
                $name = basename($p);
                $dest = ($targetDir === '/' ? '' : $targetDir) . '/' . $name;
                if (dirname($p) === $targetDir) {
                    continue;
                }
                if ($dest === $p || str_starts_with($dest, $p . '/')) {
                    $errors[] = "$name: 不能移动到自身内部";
                    continue;
                }
                if ($sftp->stat($dest) !== false) {
                    $errors[] = "$name: 目标已存在同名项";
                    continue;
                }
                if ($sudoPassword !== null) {
                    try {
                        SftpService::sudoExec($sftp, 'mv -- ' . escapeshellarg($p) . ' ' . escapeshellarg($dest), $sudoPassword);
                    } catch (\Throwable $e) {
                        $errors[] = "$name: " . $e->getMessage();
                        continue;
                    }
                } elseif (!$sftp->rename($p, $dest)) {
                    $errors[] = "$name: 移动失败";
                    continue;
                }
                $moved++;
            }
            AuditLog::operation(Auth::user()['id'], $sudoPassword !== null ? 'sftp.move.sudo' : 'sftp.move', $machine['name'], implode(',', array_map('strval', $paths)) . ' -> ' . $targetDir);
            if ($errors && $moved === 0) {
                json_out(['ok' => false, 'message' => implode('; ', $errors)], 500);
            }
            json_out(['ok' => true, 'moved' => $moved, 'errors' => $errors]);
        } catch (\Throwable $e) {
            json_out(['ok' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public static function download(): void
    {
        Auth::requireLogin();
        $machine = self::authorizedMachine();
        if (!$machine) {
            http_response_code(403);
            exit('Forbidden');
        }
        $path = (string)($_GET['path'] ?? '');
        if ($path === '') {
            redirect('/sftp');
        }
        try {
            $sftp = self::connectOrFail($machine);
            $stat = $sftp->stat($path);
            if (!$stat || ($stat['type'] ?? 0) === NET_SFTP_TYPE_DIRECTORY) {
                throw new \RuntimeException('文件不存在');
            }
            AuditLog::operation(Auth::user()['id'], 'sftp.download', $machine['name'], $path);
            $sftp->setTimeout(60);
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . basename($path) . '"');
            header('Content-Length: ' . (int)$stat['size']);
            while (ob_get_level()) {
                ob_end_clean();
            }
            $out = fopen('php://output', 'wb');
            if ($out === false || !$sftp->get($path, $out)) {
                throw new \RuntimeException('读取失败');
            }
            fclose($out);
            exit;
        } catch (\Throwable $e) {
            http_response_code(500);
            exit('下载失败: ' . $e->getMessage());
        }
    }

    private static function normalizeFiles(array $files): array
    {
        $out = [];
        if (is_array($files['name'])) {
            foreach ($files['name'] as $i => $name) {
                $out[] = [
                    'name' => $name,
                    'tmp_name' => $files['tmp_name'][$i],
                    'error' => $files['error'][$i],
                ];
            }
        } else {
            $out[] = [
                'name' => $files['name'],
                'tmp_name' => $files['tmp_name'],
                'error' => $files['error'],
            ];
        }
        return $out;
    }
}
