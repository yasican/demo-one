<?php
namespace Bastion;

class FileVersions
{
    private static function args(string $scope, string $path): array
    {
        return [(int)Auth::user()['id'], $scope, hash('sha256', $path)];
    }

    // Keep the handle alive until the revision check, backup and write finish.
    public static function lock(string $scope, string $path)
    {
        $file = sys_get_temp_dir().'/ecu-save-'.substr(hash('sha256',$scope."\0".$path),0,3);
        $handle = fopen($file,'c');
        if (!$handle || !flock($handle,LOCK_EX)) throw new \RuntimeException('文件锁定失败');
        return $handle;
    }

    public static function save(string $scope, string $path, string|false $bytes, int $size): void
    {
        if ($bytes === false || strlen($bytes) !== $size || $size > 52428800) {
            throw new \RuntimeException('无法完整备份原文件，已停止保存');
        }
        $db = Database::pdo();
        $args = self::args($scope,$path);
        $db->prepare('INSERT INTO file_versions(user_id,scope,path,content_enc) VALUES (?,?,?,?)')
            ->execute([...$args,Crypto::encrypt($bytes)]);
        $db->prepare('DELETE FROM file_versions WHERE id IN (SELECT id FROM file_versions
            WHERE user_id=? AND scope=? AND path=? ORDER BY id DESC OFFSET 10)')->execute($args);
    }

    public static function read(string $scope, string $path, int $version): array
    {
        $args = self::args($scope,$path);
        $db = Database::pdo();
        if (!$version) {
            $stmt = $db->prepare('SELECT id,saved_at FROM file_versions WHERE user_id=? AND scope=? AND path=? ORDER BY id DESC LIMIT 10');
            $stmt->execute($args);
            return ['versions'=>$stmt->fetchAll()];
        }
        $stmt = $db->prepare('SELECT content_enc FROM file_versions WHERE user_id=? AND scope=? AND path=? AND id=?');
        $stmt->execute([...$args,$version]);
        $encoded = $stmt->fetchColumn();
        if (!$encoded) throw new \RuntimeException('版本已不存在');
        return ['content'=>base64_encode(Crypto::decrypt($encoded))];
    }
}
