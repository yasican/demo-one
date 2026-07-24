<?php

namespace Bastion\Ssh;

use Bastion\Models\AuditLog;
use Bastion\Models\Grant;
use Bastion\Models\Machine;
use Bastion\Models\User;
use phpseclib3\Net\SSH2;
use Ratchet\ConnectionInterface;
use Ratchet\MessageComponentInterface;

class TerminalHandler implements MessageComponentInterface
{
    private array $sessions = [];

    public function onOpen(ConnectionInterface $conn): void
    {
        $this->sessions[$conn->resourceId] = [
            'conn' => $conn,
            'authed' => false,
            'ssh' => null,
            'sessionId' => null,
            'inputBuffer' => '',
            'escPending' => '',
            'altScreen' => false,
            'rec' => null,
            'recStart' => 0.0,
        ];
    }

    private function recOpen(array &$state, int $sessionId, int $cols, int $rows): void
    {
        $dir = '/opt/recordings';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $fp = @fopen($dir . '/' . $sessionId . '.cast', 'ab');
        if ($fp === false) {
            return;
        }
        $state['rec'] = $fp;
        $state['recStart'] = microtime(true);
        $header = json_encode([
            'version' => 2,
            'width' => $cols,
            'height' => $rows,
            'timestamp' => time(),
            'env' => ['TERM' => 'xterm-256color'],
        ], JSON_UNESCAPED_SLASHES);
        fwrite($fp, $header . "\n");
    }

    private function recWrite(array &$state, string $type, string $data): void
    {
        if (!$state['rec']) {
            return;
        }
        $dt = microtime(true) - $state['recStart'];
        $line = json_encode([round($dt, 6), $type, $data], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($line !== false) {
            fwrite($state['rec'], $line . "\n");
        }
    }

    private function recClose(array &$state): void
    {
        if ($state['rec']) {
            fclose($state['rec']);
            $state['rec'] = null;
        }
    }

    public function onMessage(ConnectionInterface $from, $msg): void
    {
        $state = &$this->sessions[$from->resourceId];

        if (!$state['authed']) {
            $this->handleAuth($from, $msg);
            return;
        }

        $data = json_decode($msg, true);
        if (!is_array($data)) {
            return;
        }

        if (($data['type'] ?? '') === 'resize' && $state['ssh']) {
            $cols = max(1, min(500, (int)($data['cols'] ?? 80)));
            $rows = max(1, min(200, (int)($data['rows'] ?? 24)));
            try {
                $state['ssh']->sendWindowChange($cols, $rows);
                $this->recWrite($state, 'r', $cols . 'x' . $rows);
            } catch (\Throwable $e) {
            }
            return;
        }

        if (($data['type'] ?? '') === 'input' && $state['ssh']) {
            $input = base64_decode($data['data'] ?? '', true);
            if ($input !== false && $input !== '') {
                try {
                    $state['ssh']->setTimeout(5);
                    $state['ssh']->write($input, SSH2::CHANNEL_SHELL);
                    $state['ssh']->setTimeout(0.05);
                    $this->trackInput($state, $input);
                } catch (\Throwable $e) {
                    $from->close();
                }
            }
        }
    }

    private function handleAuth(ConnectionInterface $conn, string $msg): void
    {
        $state = &$this->sessions[$conn->resourceId];
        $data = json_decode($msg, true);

        $token = $data['token'] ?? '';
        $machineId = (int)($data['machine_id'] ?? 0);
        $cols = max(1, min(500, (int)($data['cols'] ?? 80)));
        $rows = max(1, min(200, (int)($data['rows'] ?? 24)));

        $payload = json_decode(base64_decode(strtr($token, '-_', '+/')), true);
        if (!$payload || !isset($payload['uid'], $payload['exp'], $payload['sig'])) {
            $this->fail($conn, 'Invalid token');
            return;
        }
        if ($payload['exp'] < time()) {
            $this->fail($conn, 'Token expired');
            return;
        }

        $config = require __DIR__ . '/../../config/config.php';
        $expected = hash_hmac('sha256', $payload['uid'] . '|' . $payload['exp'], $config['secret']);
        if (!hash_equals($expected, $payload['sig'])) {
            $this->fail($conn, 'Bad signature');
            return;
        }

        try {
        $user = User::find((int)$payload['uid']);
        if (!$user || $user['status'] !== 'active') {
            $this->fail($conn, 'User disabled');
            return;
        }
        if ($user['role'] !== 'admin') {
            $perms = \Bastion\Models\Role::permCodesForUser((int)$user['id']);
            if (!in_array('page.terminal', $perms, true) || !in_array('action.terminal.open', $perms, true)) {
                $this->fail($conn, 'No permission');
                return;
            }
            if (!Grant::hasAccess((int)$user['id'], $machineId)) {
                $this->fail($conn, 'No access to this machine');
                return;
            }
        }

            $machine = Machine::find($machineId);
            if (!$machine || $machine['status'] !== 'active') {
                $this->fail($conn, 'Machine not found');
                return;
            }

            $ssh = SshService::connect($machine);
            $ssh->setWindowSize($cols, $rows);
            if (!$ssh->openShell()) {
                throw new \RuntimeException('Failed to open shell');
            }
            $ssh->setTimeout(0.05);

            $sudoMode = !empty($data['sudo']);
            if ($sudoMode) {
                $ssh->write("sudo -s\n", SSH2::CHANNEL_SHELL);
                $state['sudoPhase'] = 1;
                $state['sudoPassword'] = (string)($data['sudo_password'] ?? '');
                $state['sudoDeadline'] = microtime(true) + 4.0;
                $state['sudoBanner'] = '';
            }

            $sessionId = AuditLog::startSession((int)$user['id'], $machineId, $conn->remoteAddress ?? 'unknown', $machine['name'] . ($sudoMode ? ' (sudo)' : ''));

            $state['authed'] = true;
            $state['ssh'] = $ssh;
            $state['sessionId'] = $sessionId;
            $this->recOpen($state, $sessionId, $cols, $rows);

            $conn->send(json_encode(['type' => 'ready']));
        } catch (\Throwable $e) {
            $this->fail($conn, 'SSH: ' . $e->getMessage());
        }
    }

    private function fail(ConnectionInterface $conn, string $message): void
    {
        $conn->send(json_encode(['type' => 'error', 'message' => $message]));
        $conn->close();
    }

    private function trackInput(array &$state, string $msg): void
    {
        if (!empty($state['altScreen'])) {
            return;
        }
        $buf = $state['escPending'] . $msg;
        $state['escPending'] = '';
        $len = strlen($buf);
        for ($i = 0; $i < $len; $i++) {
            $ch = $buf[$i];
            if ($ch === "\x1b") {
                $next = $buf[$i + 1] ?? '';
                if ($next === '') {
                    $state['escPending'] = substr($buf, $i);
                    break;
                }
                if ($next === '[') {
                    $j = $i + 2;
                    while ($j < $len && !(ord($buf[$j]) >= 0x40 && ord($buf[$j]) <= 0x7E)) {
                        $j++;
                    }
                    if ($j >= $len) {
                        $state['escPending'] = substr($buf, $i);
                        break;
                    }
                    $i = $j;
                    continue;
                }
                if ($next === 'O') {
                    if ($i + 2 >= $len) {
                        $state['escPending'] = substr($buf, $i);
                        break;
                    }
                    $i += 2;
                    continue;
                }
                if ($next === ']') {
                    $j = $i + 2;
                    $terminated = false;
                    while ($j < $len) {
                        if ($buf[$j] === "\x07") {
                            $terminated = true;
                            break;
                        }
                        if ($buf[$j] === "\x1b" && ($buf[$j + 1] ?? '') === '\\') {
                            $j++;
                            $terminated = true;
                            break;
                        }
                        $j++;
                    }
                    if (!$terminated) {
                        $state['escPending'] = substr($buf, $i);
                        break;
                    }
                    $i = $j;
                    continue;
                }
                $i += 1;
                continue;
            }
            if ($ch === "\r" || $ch === "\n") {
                $cmd = trim((string)preg_replace('/[\x00-\x1F\x7F]/', '', $state['inputBuffer']));
                if ($cmd !== '' && $state['sessionId']) {
                    try {
                        AuditLog::recordCommand($state['sessionId'], mb_substr($cmd, 0, 2000));
                    } catch (\Throwable $e) {
                    }
                }
                $state['inputBuffer'] = '';
            } elseif ($ch === "\x7f" || $ch === "\x08") {
                $b = $state['inputBuffer'];
                $j = strlen($b) - 1;
                while ($j > 0 && (ord($b[$j]) & 0xC0) === 0x80) {
                    $j--;
                }
                $state['inputBuffer'] = $j > 0 ? substr($b, 0, $j) : '';
            } elseif ($ch === "\x03" || $ch === "\x15") {
                $state['inputBuffer'] = '';
            } elseif (ord($ch) >= 32 || $ch === "\t") {
                $state['inputBuffer'] .= $ch;
            }
        }
    }

    public function closeFlaggedSessions(): void
    {
        $flagFile = '/tmp/ws_force_close.json';
        if (!is_file($flagFile)) {
            return;
        }
        $ids = json_decode((string)@file_get_contents($flagFile), true);
        @unlink($flagFile);
        if (!is_array($ids) || !$ids) {
            return;
        }
        $ids = array_map('intval', $ids);
        foreach ($this->sessions as $state) {
            if (empty($state['authed']) || empty($state['sessionId'])) {
                continue;
            }
            if (!in_array((int)$state['sessionId'], $ids, true)) {
                continue;
            }
            try {
                $state['conn']->send(json_encode(['type' => 'error', 'message' => '会话已被管理员关闭']));
            } catch (\Throwable $e) {
            }
            $state['conn']->close();
        }
    }

    public function pumpAll(): void
    {
        foreach ($this->sessions as $id => &$state) {
            if (!$state['authed'] || !$state['ssh']) {
                continue;
            }
            try {
                $out = $state['ssh']->read('', SSH2::READ_SIMPLE, SSH2::CHANNEL_SHELL);
            } catch (\Throwable $e) {
                $state['conn']->close();
                continue;
            }
            if (($state['sudoPhase'] ?? 0) === 1) {
                if (is_string($out) && $out !== '') {
                    $state['sudoBanner'] .= $out;
                    if (strlen($state['sudoBanner']) > 65536) {
                        $state['sudoBanner'] = substr($state['sudoBanner'], -65536);
                    }
                }
                if (preg_match('/password|密码/i', $state['sudoBanner'])) {
                    try {
                        $state['ssh']->write($state['sudoPassword'] . "\n", SSH2::CHANNEL_SHELL);
                    } catch (\Throwable $e) {
                    }
                    $state['sudoPhase'] = 2;
                    if ($state['sessionId']) {
                        try {
                            AuditLog::recordCommand($state['sessionId'], 'sudo -s');
                        } catch (\Throwable $e) {
                        }
                    }
                } elseif (microtime(true) > $state['sudoDeadline']) {
                    $state['sudoPhase'] = 2;
                    if ($state['sessionId']) {
                        try {
                            AuditLog::recordCommand($state['sessionId'], 'sudo -s');
                        } catch (\Throwable $e) {
                        }
                    }
                }
            }
            if (is_string($out) && $out !== '') {
                if (str_contains($out, "\x1b[?1049h") || str_contains($out, "\x1b[?1047h") || str_contains($out, "\x1b[?47h")) {
                    $state['altScreen'] = true;
                    $state['inputBuffer'] = '';
                    $state['escPending'] = '';
                }
                if (str_contains($out, "\x1b[?1049l") || str_contains($out, "\x1b[?1047l") || str_contains($out, "\x1b[?47l")) {
                    $state['altScreen'] = false;
                    $state['inputBuffer'] = '';
                    $state['escPending'] = '';
                }
                $this->recWrite($state, 'o', $out);
                try {
                    $state['conn']->send(json_encode(['type' => 'data', 'data' => base64_encode($out)]));
                } catch (\Throwable $e) {
                }
            }
        }
    }

    public function onClose(ConnectionInterface $conn): void
    {
        $state = $this->sessions[$conn->resourceId] ?? null;
        if ($state && $state['sessionId']) {
            try {
                AuditLog::endSession($state['sessionId']);
            } catch (\Throwable $e) {
            }
        }
        if ($state && $state['ssh']) {
            try {
                $state['ssh']->disconnect();
            } catch (\Throwable $e) {
            }
        }
        if ($state) {
            $this->recClose($state);
        }
        unset($this->sessions[$conn->resourceId]);
    }

    public function onError(ConnectionInterface $conn, \Exception $e): void
    {
        $conn->close();
    }
}
