<?php

namespace Bastion\Controllers;

use Bastion\Auth;
use Bastion\Models\AuditLog;
use Bastion\Models\User;

class DocsController
{
    private static function targetUser(): array
    {
        $user = Auth::user();
        if ($user['role'] === 'admin') {
            $name = trim((string)($_REQUEST['user'] ?? ''));
            if ($name !== '') {
                $target = User::findByUsername($name);
                if ($target) {
                    return $target;
                }
            }
        }
        return $user;
    }

    private static function baseDir(string $username): string
    {
        if (in_array($username,['.','..'],true) || !preg_match('/^[A-Za-z0-9_.-]+$/', $username)) {
            throw new \RuntimeException('用户名不合法');
        }
        $base = '/opt/docs/' . $username;
        if (!is_dir($base)) {
            mkdir($base, 0775, true);
        }
        return $base;
    }

    private static function virtualPath(string $rel): string
    {
        $rel = str_replace("\0", '', $rel);
        $parts = [];
        foreach (explode('/', $rel) as $seg) {
            if ($seg === '' || $seg === '.') {
                continue;
            }
            if ($seg === '..') {
                array_pop($parts);
                continue;
            }
            $parts[] = $seg;
        }
        return '/' . implode('/', $parts);
    }

    private static function resolve(string $base, string $rel): string
    {
        $candidate = $base . self::virtualPath($rel);
        $real = realpath($candidate);
        if ($real !== false) {
            self::assertInBase($base, $real);
            return $real;
        }
        $parent = realpath(dirname($candidate));
        if ($parent === false) {
            throw new \RuntimeException('目录不存在');
        }
        self::assertInBase($base, $parent);
        return $candidate;
    }

    private static function assertInBase(string $base, string $path): void
    {
        if ($path !== $base && !str_starts_with($path, $base . '/')) {
            throw new \RuntimeException('非法路径');
        }
    }

    private static function validName(string $name): bool
    {
        return $name !== '' && $name !== '.' && $name !== '..'
            && !str_contains($name, '/') && !str_contains($name, "\0");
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

    public static function index(): void
    {
        Auth::requireLogin();
        $current = Auth::user();
        $target = self::targetUser();
        self::baseDir($target['username']);
        view_raw('docs/index', [
            'target' => $target,
            'currentUser' => $current,
            'users' => $current['role'] === 'admin' ? User::all() : [],
            'isAdmin' => $current['role'] === 'admin',
        ]);
    }

    public static function editor(): void
    {
        Auth::requireLogin();
        $current = Auth::user();
        $target = self::targetUser();
        $path = (string)($_GET['path'] ?? '');
        if ($path === '') {
            redirect('/docs');
        }
        view_raw('docs/editor', [
            'target' => $target,
            'currentUser' => $current,
            'path' => self::virtualPath($path),
        ]);
    }

    public static function apiList(): void
    {
        Auth::requireLogin();
        try {
            $target = self::targetUser();
            $base = self::baseDir($target['username']);
            $vpath = self::virtualPath((string)($_GET['path'] ?? '.'));
            $dir = self::resolve($base, $vpath);
            if (!is_dir($dir)) {
                throw new \RuntimeException('这不是一个目录');
            }
            $items = [];
            foreach (scandir($dir) ?: [] as $name) {
                if ($name === '.' || $name === '..') {
                    continue;
                }
                $full = $dir . '/' . $name;
                $st = @stat($full);
                if ($st === false) {
                    $st = @lstat($full);
                }
                if ($st === false) {
                    continue;
                }
                $items[] = [
                    'name' => $name,
                    'is_dir' => is_dir($full),
                    'size' => (int)$st['size'],
                    'mtime' => (int)$st['mtime'],
                ];
            }
            usort($items, fn($a, $b) => ($b['is_dir'] <=> $a['is_dir']) ?: strnatcasecmp($a['name'], $b['name']));
            json_out(['ok' => true, 'path' => $vpath, 'items' => $items]);
        } catch (\Throwable $e) {
            json_out(['ok' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public static function apiUpload(): void
    {
        Auth::requireLogin();
        if (!isset($_FILES['files'])) {
            json_out(['ok' => false, 'message' => '未选择文件'], 400);
        }
        try {
            $target = self::targetUser();
            $base = self::baseDir($target['username']);
            $dir = self::resolve($base, (string)($_POST['path'] ?? '.'));
            if (!is_dir($dir)) {
                throw new \RuntimeException('目标不是目录');
            }
            $files = self::normalizeFiles($_FILES['files']);
            $done = 0;
            $errors = [];
            foreach ($files as $f) {
                if ($f['error'] !== UPLOAD_ERR_OK) {
                    $errors[] = $f['name'] . ': 上传错误(' . $f['error'] . ')';
                    continue;
                }
                $name = basename((string)$f['name']);
                if (!self::validName($name)) {
                    $errors[] = $f['name'] . ': 文件名不合法';
                    continue;
                }
                if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) {
                    $errors[] = $f['name'] . ': 写入失败';
                    continue;
                }
                $done++;
                AuditLog::operation(Auth::user()['id'], 'docs.upload', $target['username'], self::virtualPath((string)$_POST['path']) . '/' . $name);
            }
            if ($errors && $done === 0) {
                json_out(['ok' => false, 'message' => implode('; ', $errors)], 500);
            }
            json_out(['ok' => true, 'uploaded' => $done, 'errors' => $errors]);
        } catch (\Throwable $e) {
            json_out(['ok' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public static function apiMkdir(): void
    {
        Auth::requireLogin();
        $name = trim((string)($_POST['name'] ?? ''));
        if (!self::validName($name)) {
            json_out(['ok' => false, 'message' => '目录名不合法'], 400);
        }
        try {
            $target = self::targetUser();
            $base = self::baseDir($target['username']);
            $dir = self::resolve($base, (string)($_POST['path'] ?? '.'));
            if (!is_dir($dir)) {
                throw new \RuntimeException('目标不是目录');
            }
            if (!@mkdir($dir . '/' . $name) && !is_dir($dir . '/' . $name)) {
                throw new \RuntimeException('创建失败');
            }
            AuditLog::operation(Auth::user()['id'], 'docs.mkdir', $target['username'], self::virtualPath((string)$_POST['path']) . '/' . $name);
            json_out(['ok' => true]);
        } catch (\Throwable $e) {
            json_out(['ok' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public static function apiRename(): void
    {
        Auth::requireLogin();
        $newName = trim((string)($_POST['new_name'] ?? ''));
        if (!self::validName($newName)) {
            json_out(['ok' => false, 'message' => '名称不合法'], 400);
        }
        try {
            $target = self::targetUser();
            $base = self::baseDir($target['username']);
            $old = self::resolve($base, (string)($_POST['path'] ?? ''));
            if ($old === $base) {
                throw new \RuntimeException('不能重命名根目录');
            }
            $new = dirname($old) . '/' . $newName;
            if (!@rename($old, $new)) {
                throw new \RuntimeException('重命名失败');
            }
            AuditLog::operation(Auth::user()['id'], 'docs.rename', $target['username'], self::virtualPath((string)$_POST['path']) . ' -> ' . $newName);
            json_out(['ok' => true]);
        } catch (\Throwable $e) {
            json_out(['ok' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public static function apiDelete(): void
    {
        Auth::requireLogin();
        $paths = $_POST['paths'] ?? [];
        if (!is_array($paths) || empty($paths)) {
            json_out(['ok' => false, 'message' => '未选择文件'], 400);
        }
        try {
            $target = self::targetUser();
            $base = self::baseDir($target['username']);
            $errors = [];
            foreach ($paths as $p) {
                $p = (string)$p;
                try {
                    $real = self::resolve($base, $p);
                    if ($real === $base) {
                        throw new \RuntimeException('不能删除根目录');
                    }
                    self::removeRecursive($real);
                } catch (\Throwable $e) {
                    $errors[] = "$p: " . $e->getMessage();
                }
            }
            AuditLog::operation(Auth::user()['id'], 'docs.delete', $target['username'], implode(', ', array_map('strval', $paths)));
            if ($errors) {
                json_out(['ok' => false, 'message' => implode('; ', $errors)], 500);
            }
            json_out(['ok' => true]);
        } catch (\Throwable $e) {
            json_out(['ok' => false, 'message' => $e->getMessage()], 500);
        }
    }

    private static function removeRecursive(string $path): void
    {
        if (is_link($path) || !is_dir($path)) {
            if (!@unlink($path)) {
                throw new \RuntimeException('删除失败');
            }
            return;
        }
        foreach (scandir($path) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            self::removeRecursive($path . '/' . $item);
        }
        if (!@rmdir($path)) {
            throw new \RuntimeException('删除失败');
        }
    }

    public static function apiSearch(): void
    {
        Auth::requireLogin();
        $q = trim((string)($_GET['q'] ?? ''));
        if ($q === '' || strlen($q) > 100) {
            json_out(['ok' => false, 'message' => '关键字不合法'], 400);
        }
        try {
            $target = self::targetUser();
            $base = self::baseDir($target['username']);
            $vpath = self::virtualPath((string)($_GET['path'] ?? '.'));
            $dir = self::resolve($base, $vpath);
            if (!is_dir($dir)) {
                throw new \RuntimeException('这不是一个目录');
            }
            $iter = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::UNIX_PATHS)
            );
            $iter->setMaxDepth(4);
            $results = [];
            foreach ($iter as $file) {
                if (mb_stripos($file->getFilename(), $q) === false) {
                    continue;
                }
                $rel = ltrim(substr($file->getPathname(), strlen($base)), '/');
                $results[] = [
                    'path' => $rel,
                    'name' => $file->getFilename(),
                    'is_dir' => $file->isDir(),
                ];
                if (count($results) >= 100) {
                    break;
                }
            }
            AuditLog::operation(Auth::user()['id'], 'docs.search', $target['username'], $vpath . ' <- ' . $q);
            json_out(['ok' => true, 'path' => $vpath, 'results' => $results]);
        } catch (\Throwable $e) {
            json_out(['ok' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public static function apiMove(): void
    {
        Auth::requireLogin();
        $paths = $_POST['paths'] ?? [];
        $targetDir = (string)($_POST['target'] ?? '');
        if (!is_array($paths) || empty($paths) || $targetDir === '') {
            json_out(['ok' => false, 'message' => '参数不合法'], 400);
        }
        try {
            $target = self::targetUser();
            $base = self::baseDir($target['username']);
            $destDir = self::resolve($base, $targetDir);
            if (!is_dir($destDir)) {
                throw new \RuntimeException('目标不是目录');
            }
            $moved = 0;
            $errors = [];
            foreach ($paths as $p) {
                $p = (string)$p;
                try {
                    $src = self::resolve($base, $p);
                    if ($src === $base) {
                        throw new \RuntimeException('非法路径');
                    }
                    $name = basename($src);
                    if (dirname($src) === $destDir) {
                        continue;
                    }
                    if (str_starts_with($destDir . '/', $src . '/')) {
                        throw new \RuntimeException('不能移动到自身内部');
                    }
                    $dest = $destDir . '/' . $name;
                    if (file_exists($dest)) {
                        throw new \RuntimeException('目标已存在同名项');
                    }
                    if (!@rename($src, $dest)) {
                        throw new \RuntimeException('移动失败');
                    }
                    $moved++;
                } catch (\Throwable $e) {
                    $errors[] = "$p: " . $e->getMessage();
                }
            }
            AuditLog::operation(Auth::user()['id'], 'docs.move', $target['username'], implode(',', array_map('strval', $paths)) . ' -> ' . self::virtualPath($targetDir));
            if ($errors && $moved === 0) {
                json_out(['ok' => false, 'message' => implode('; ', $errors)], 500);
            }
            json_out(['ok' => true, 'moved' => $moved, 'errors' => $errors]);
        } catch (\Throwable $e) {
            json_out(['ok' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public static function tools(): void
    {
        $op = (string)($_POST['op'] ?? '');
        $path = (string)($_POST['path'] ?? '');
        if ($path === '' || str_contains($path, "\0")) json_out(['ok'=>false,'message'=>'无效路径'],400);
        $target = self::targetUser();
        try {
            $base = self::baseDir($target['username']);
            $file = self::resolve($base,$path);
            if (!file_exists($file)) throw new \RuntimeException('路径不存在');
            $path = self::virtualPath($path);
            $scope = 'docs:'.$target['id'];
            $targetName = $target['username'];
            $tools = new \Bastion\FileTools();
            if ($op === 'versions' && !is_readable($file)) throw new \RuntimeException('文件不可读');
            $data = match ($op) {
                'versions' => \Bastion\FileVersions::read($scope,$path,(int)($_POST['version'] ?? 0)),
                'tail' => $tools->tail($file),
                'content' => $tools->search($file,(string)($_POST['q'] ?? '')),
                'pack','extract' => $tools->archive($file,(array)($_POST['names'] ?? []),$op==='extract'),
                default => throw new \RuntimeException('无效操作'),
            };
            if ($op !== 'tail' || !empty($_POST['initial'])) {
                AuditLog::operation(Auth::user()['id'],'docs.'.$op,$targetName,$path);
            }
            json_out(['ok'=>true]+$data);
        } catch (\Throwable $e) {
            json_out(['ok'=>false,'message'=>$e->getMessage()],400);
        }
    }

    public static function apiRead(): void
    {
        Auth::requireLogin();
        try {
            $target = self::targetUser();
            $base = self::baseDir($target['username']);
            $vpath = self::virtualPath((string)($_GET['path'] ?? ''));
            $file = self::resolve($base, $vpath);
            if (!is_file($file)) {
                throw new \RuntimeException('文件不存在');
            }
            $size = (int)filesize($file);
            if ($size > 50 * 1024 * 1024) {
                json_out(['ok' => false, 'message' => '文件超过 50MB，不支持在线编辑，请下载查看', 'too_large' => true], 400);
            }
            $content = $size === 0 ? '' : (string)file_get_contents($file);
            $sample = substr($content, 0, 8192);
            if (str_contains($sample, "\0") || !mb_check_encoding($content, 'UTF-8')) {
                json_out(['ok' => false, 'message' => '二进制文件，不支持在线编辑，请下载查看', 'binary' => true], 400);
            }
            json_out([
                'ok' => true,
                'name' => basename($file),
                'path' => $vpath,
                'size' => $size,
                'mtime' => (int)filemtime($file),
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
        $expectedMtime = (int)($_POST['mtime'] ?? 0);
        $force = ($_POST['force'] ?? '') === '1';
        $content = base64_decode((string)($_POST['content'] ?? ''), true);
        if ($content === false) {
            json_out(['ok' => false, 'message' => '内容编码错误'], 400);
        }
        if (strlen($content) > 50 * 1024 * 1024) {
            json_out(['ok' => false, 'message' => '内容超过 50MB'], 400);
        }
        try {
            $target = self::targetUser();
            $base = self::baseDir($target['username']);
            $vpath = self::virtualPath((string)($_POST['path'] ?? ''));
            $file = self::resolve($base, $vpath);
            if (!is_file($file)) {
                throw new \RuntimeException('文件不存在');
            }
            $lock = \Bastion\FileVersions::lock('docs:'.$target['id'],$vpath);
            clearstatcache(true,$file);
            if (filesize($file)>52428800) throw new \RuntimeException('原文件超过 50 MB');
            $previous = file_get_contents($file,false,null,0,52428801);
            if ($previous === false) throw new \RuntimeException('备份读取失败');
            $currentMtime = (int)filemtime($file);
            if (!$force && (($expectedMtime > 0 && $currentMtime !== $expectedMtime) || (!empty($_POST['revision']) && $_POST['revision'] !== hash('sha256',$previous)))) {
                json_out(['ok' => false, 'conflict' => true, 'message' => '文件已被修改', 'mtime' => $currentMtime], 409);
            }
            \Bastion\FileVersions::save('docs:'.$target['id'],$vpath,$previous,(int)filesize($file));
            unset($previous);
            if (@file_put_contents($file, $content, LOCK_EX) !== strlen($content)) {
                throw new \RuntimeException('写入失败');
            }
            clearstatcache(true, $file);
            AuditLog::operation(Auth::user()['id'], 'docs.write', $target['username'], $vpath . ' (' . strlen($content) . ' bytes)');
            json_out(['ok' => true, 'revision'=>hash('sha256',$content), 'mtime' => (int)filemtime($file), 'size' => strlen($content)]);
        } catch (\Throwable $e) {
            json_out(['ok' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public static function download(): void
    {
        Auth::requireLogin();
        try {
            $target = self::targetUser();
            $base = self::baseDir($target['username']);
            $file = self::resolve($base, (string)($_GET['path'] ?? ''));
            if (!is_file($file)) {
                throw new \RuntimeException('文件不存在');
            }
            AuditLog::operation(Auth::user()['id'], 'docs.download', $target['username'], self::virtualPath((string)$_GET['path']));
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . basename($file) . '"');
            header('Content-Length: ' . filesize($file));
            readfile($file);
            exit;
        } catch (\Throwable $e) {
            http_response_code(500);
            exit('下载失败: ' . $e->getMessage());
        }
    }
}
