<?php

namespace Bastion\Ssh;

use Bastion\Models\Machine;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SFTP;
use phpseclib3\Net\SSH2;

class SftpService
{
    public static function connect(array $machine): SFTP
    {
        $sftp = new SFTP($machine['host'], (int)$machine['port'], 10);
        $credential = Machine::decryptedCredential($machine);

        if ($machine['auth_type'] === 'key') {
            $key = PublicKeyLoader::load($credential);
            $ok = $sftp->login($machine['ssh_user'], $key);
        } else {
            $ok = $sftp->login($machine['ssh_user'], $credential);
        }

        if (!$ok) {
            throw new \RuntimeException('SFTP authentication failed');
        }
        return $sftp;
    }

    public static function sudoPut(SFTP $sftp, string $path, string $content, string $sudoPassword): void
    {
        $tmp = '/tmp/.bastion_sudo_' . bin2hex(random_bytes(8));
        try {
            if (!$sftp->put($tmp, $content)) {
                throw new \RuntimeException('无法写入远程临时目录 /tmp');
            }
            $stat = $sftp->stat($path);
            self::sudoExec($sftp, 'cp -- ' . escapeshellarg($tmp) . ' ' . escapeshellarg($path), $sudoPassword);
            if ($stat && isset($stat['uid'], $stat['gid'])) {
                self::sudoExec($sftp, sprintf('chown %d:%d -- %s', (int)$stat['uid'], (int)$stat['gid'], escapeshellarg($path)), $sudoPassword);
            }
        } finally {
            $sftp->delete($tmp);
        }
    }

    public static function sudoExec(SFTP $sftp, string $command, string $password): void
    {
        $started = $sftp->exec('sudo -S -p "" ' . $command . ' 2>&1; echo __EXIT__$?', false);
        if ($started === false) {
            throw new \RuntimeException('无法执行远程命令');
        }
        $sftp->write($password . "\n", SSH2::CHANNEL_EXEC);
        $output = (string)$sftp->read('', SSH2::READ_SIMPLE, SSH2::CHANNEL_EXEC);
        if (preg_match('/__EXIT__(\d+)/', $output, $m) && $m[1] === '0') {
            return;
        }
        $clean = trim((string)preg_replace('/__EXIT__\d+/', '', $output));
        if (preg_match('/incorrect password|Sorry, try again|authentication failure/i', $output)) {
            throw new \RuntimeException('sudo 密码错误');
        }
        throw new \RuntimeException('sudo 执行失败' . ($clean !== '' ? ': ' . $clean : ''));
    }

    public static function sudoExecCapture(SFTP $sftp, string $command, string $password): string
    {
        $started = $sftp->exec('sudo -S -p "" ' . $command, false);
        if ($started === false) {
            throw new \RuntimeException('无法执行远程命令');
        }
        $sftp->write($password . "\n", SSH2::CHANNEL_EXEC);
        $output = (string)$sftp->read('', SSH2::READ_SIMPLE, SSH2::CHANNEL_EXEC);
        if (preg_match('/incorrect password|Sorry, try again|authentication failure/i', $output)) {
            throw new \RuntimeException('sudo 密码错误');
        }
        return $output;
    }

    public static function isPermissionError(SFTP $sftp): bool
    {
        $errors = $sftp->getSFTPErrors();
        $last = $errors ? (string)end($errors) : '';
        return stripos($last, 'permission') !== false || stripos($last, 'denied') !== false;
    }
}
