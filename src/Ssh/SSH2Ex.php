<?php

namespace Bastion\Ssh;

use phpseclib3\Common\Functions\Strings;
use phpseclib3\Net\SSH2;

class SSH2Ex extends SSH2
{
    public function sendWindowChange(int $cols, int $rows): void
    {
        if (empty($this->server_channels[self::CHANNEL_SHELL])) {
            return;
        }
        $packet = Strings::packSSH2(
            'CNsbN4',
            \NET_SSH2_MSG_CHANNEL_REQUEST,
            $this->server_channels[self::CHANNEL_SHELL],
            'window-change',
            false,
            $cols,
            $rows,
            0,
            0
        );
        $this->send_binary_packet($packet);
    }
}
