<?php

namespace Bastion;

class WsToken
{
    public static function generate(int $userId): string
    {
        $config = require __DIR__ . '/../config/config.php';
        $exp = time() + 60;
        $sig = hash_hmac('sha256', $userId . '|' . $exp, $config['secret']);
        $payload = json_encode(['uid' => $userId, 'exp' => $exp, 'sig' => $sig]);
        return strtr(base64_encode($payload), '+/', '-_');
    }
}
