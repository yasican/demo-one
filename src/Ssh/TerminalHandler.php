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
            'rid' => $conn->resourceId,
            'conn' => $conn,
            'authed' => false,
            'ssh' => null,
            'sessionId' => null,
            'uid' => null,
            'machineId' => null,
            'sudoMode' => false,
            'detached' => false,
            'detachedAt' => 0,
            'dead' => false,
            'forceClosed' => false,
            'replay' => '',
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

    private function endSessionState(array &$state): void
    {
        if (!empty($state['sessionId'])) {
            try {
                AuditLog::endSession((int)$state['sessionId']);
            } catch (\Throwable $e) {
            }
            $state['sessionId'] = null;
        }
        if (!empty($state['ssh'])) {
            try {
                $state['ssh']->disconnect();
            } catch (\Throwable $e) {
            }
            $state['ssh'] = null;
        }
        $this->recClose($state);
    }

    private function appendReplay(array &$state, string $out): void
    {
        $state['replay'] .= $out;
        if (strlen($state['replay']) > 65536) {
            $state['replay'] = substr($state['replay'], -65536);
        }
    }

    private function attachDetached(ConnectionInterface $conn, string $key, int $uid, int $machineId, bool $sudoMode, int $cols, int $rows): bool
    {
        foreach ($this->sessions as $rid => $old) {
            if (empty($old['authed']) || empty($old['ssh']) || !empty($old['dead']) || !empty($old['forceClosed'])) {
                continue;
            }
            if ((int)$old['uid'] !== $uid || (int)$old['machineId'] !== $machineId || (bool)$old['sudoMode'] !== $sudoMode) {
                continue;
            }
            if (!hash_equals($old['resumeKey'], $key)) {
                continue;
            }
            if (!$old['detached']) {
                // The old socket may not have timed out yet.
                $conn->send(json_encode(['type' => 'error', 'code' => 'resume_pending']));
                $conn->close();
                return true;
            }
            if (time() - (int)$old['detachedAt'] > 300) {
                continue;
            }
            $old['rid'] = $conn->resourceId;
            $old['conn'] = $conn;
            $old['detached'] = false;
            $old['detachedAt'] = 0;
            try {
                $old['ssh']->sendWindowChange($cols, $rows);
                $this->recWrite($old, 'r', $cols . 'x' . $rows);
            } catch (\Throwable $e) {
            }
            $this->sessions[$conn->resourceId] = $old;
            unset($this->sessions[$rid]);
            $conn->send(json_encode(['type' => 'ready', 'resume' => $key]));
            fwrite(STDERR, 'terminal attach session=' . (int)$old['sessionId'] . ' rid=' . $conn->resourceId . "\n");
            if ($old['replay'] !== '') {
                $conn->send(json_encode(['type' => 'data', 'data' => base64_encode($old['replay'])]));
                $this->sessions[$conn->resourceId]['replay'] = '';
            }
            return true;
        }
        return false;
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

        if (($data['type'] ?? '') === 'quit') {
            $state['dead'] = true;
            $from->close();
            return;
        }
        if (($data['type'] ?? '') === 'ping') {
            $from->send(json_encode(['type' => 'pong']));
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
                    $state['ssh']->setTimeout(0.005);
                    $this->trackInput($state, $input);
                } catch (\Throwable $e) {
                    $state['dead'] = true;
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

            $sudoMode = !empty($data['sudo']);
            $key = $data['resume'] ?? '';
            if ($key !== '') {
                if (!is_string($key) || !$this->attachDetached($conn, $key, (int)$user['id'], $machineId, $sudoMode, $cols, $rows)) {
                    $this->fail($conn, '原会话已结束，请重新连接');
                }
                return;
            }

            $ssh = SshService::connect($machine);
            $ssh->setWindowSize($cols, $rows);
            if (!$ssh->openShell()) {
                throw new \RuntimeException('Failed to open shell');
            }
            $ssh->setTimeout(0.005);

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
            $state['resumeKey'] = bin2hex(random_bytes(24));
            $state['uid'] = (int)$user['id'];
            $state['machineId'] = $machineId;
            $state['sudoMode'] = $sudoMode;
            $state['detached'] = false;
            $state['detachedAt'] = 0;
            $state['dead'] = false;
            $state['forceClosed'] = false;
            $state['replay'] = '';
            $this->recOpen($state, $sessionId, $cols, $rows);

            $conn->send(json_encode(['type' => 'ready', 'resume' => $state['resumeKey']]));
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
        try {
            $ids = AuditLog::forcedSessionIds();
        } catch (\Throwable $error) {
            error_log('Session status check: ' . $error->getMessage());
            return;
        }
        if (!$ids) return;
        foreach ($this->sessions as $id => &$state) {
            if (empty($state['authed']) || empty($state['sessionId'])) {
                continue;
            }
            if (!in_array((int)$state['sessionId'], $ids, true)) {
                continue;
            }
            $state['forceClosed'] = true;
            if (!empty($state['detached'])) {
                $this->endSessionState($state);
                unset($this->sessions[$id]);
                continue;
            }
            try {
                $state['conn']->send(json_encode(['type' => 'error', 'message' => '会话已被管理员关闭']));
            } catch (\Throwable $e) {
            }
            $state['conn']->close();
        }
    }

    public function syncSessions(): void
    {
        $live = $detached = [];
        foreach ($this->sessions as $state) {
            if (!$state['sessionId']) continue;
            $live[] = (int)$state['sessionId'];
            if ($state['detached']) $detached[] = (int)$state['sessionId'];
        }
        AuditLog::heartbeat($live, $detached);
    }

    public function reapDetached(int $ttl = 300): void
    {
        $now = time();
        foreach ($this->sessions as $id => &$state) {
            if (empty($state['detached'])) {
                continue;
            }
            if ($now - (int)$state['detachedAt'] <= $ttl) {
                continue;
            }
            fwrite(STDERR, 'terminal reap detached session=' . (int)($state['sessionId'] ?? 0) . "\n");
            $this->endSessionState($state);
            unset($this->sessions[$id]);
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
                $state['dead'] = true;
                if (!empty($state['detached'])) {
                    $this->endSessionState($state);
                    unset($this->sessions[$id]);
                } else {
                    $state['conn']->close();
                }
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
                if (!empty($state['detached'])) {
                    $this->appendReplay($state, $out);
                } else {
                    try {
                        $state['conn']->send(json_encode(['type' => 'data', 'data' => base64_encode($out)]));
                    } catch (\Throwable $e) {
                    }
                }
            }
        }
    }

    public function onClose(ConnectionInterface $conn): void
    {
        $state = $this->sessions[$conn->resourceId] ?? null;
        if ($state && !empty($state['authed']) && !empty($state['ssh']) && empty($state['dead']) && empty($state['forceClosed'])) {
            // A later WebSocket can reuse this resource ID.
            $state['detached'] = true;
            $state['detachedAt'] = time();
            $state['conn'] = null;
            $this->sessions['detached:' . $state['sessionId']] = $state;
            unset($this->sessions[$conn->resourceId]);
            fwrite(STDERR, 'terminal detach session=' . (int)($state['sessionId'] ?? 0) . ' rid=' . $conn->resourceId . "\n");
            return;
        }
        if ($state) {
            $this->endSessionState($this->sessions[$conn->resourceId]);
        }
        unset($this->sessions[$conn->resourceId]);
    }

    public function onError(ConnectionInterface $conn, \Exception $e): void
    {
        $conn->close();
    }
}
