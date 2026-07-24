<?php

namespace Bastion\Ssh;

use Bastion\Models\Machine;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;

class SshService
{
    public static function connect(array $machine): SSH2Ex
    {
        $ssh = new SSH2Ex($machine['host'], (int)$machine['port'], 10);
        $credential = Machine::decryptedCredential($machine);

        if ($machine['auth_type'] === 'key') {
            $key = PublicKeyLoader::load($credential);
            $ok = $ssh->login($machine['ssh_user'], $key);
        } else {
            $ok = $ssh->login($machine['ssh_user'], $credential);
        }

        if (!$ok) {
            throw new \RuntimeException('SSH authentication failed for ' . $machine['ssh_user'] . '@' . $machine['host']);
        }
        return $ssh;
    }

    public static function test(array $machine): array
    {
        $start = microtime(true);
        try {
            $ssh = self::connect($machine);
            $whoami = trim((string)$ssh->exec('whoami'));
            $ms = (int)((microtime(true) - $start) * 1000);
            return ['ok' => true, 'message' => "连接成功 ({$ms}ms)，登录用户: {$whoami}"];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => '连接失败: ' . $e->getMessage()];
        }
    }
}
