<?php

error_reporting(E_ALL & ~E_DEPRECATED);

require __DIR__ . '/../vendor/autoload.php';

use Bastion\Ssh\TerminalHandler;
use Ratchet\Http\HttpServer;
use Ratchet\Server\IoServer;
use Ratchet\WebSocket\WsServer;

$config = require __DIR__ . '/../config/config.php';
$port = (int)$config['ws_port'];

$handler = new TerminalHandler();

$server = IoServer::factory(
    new HttpServer(new WsServer($handler)),
    $port,
    '0.0.0.0'
);

$server->loop->addPeriodicTimer(0.1, function () use ($handler) {
    $handler->pumpAll();
});

$server->loop->addPeriodicTimer(2, function () use ($handler) {
    $handler->closeFlaggedSessions();
});

echo "WebSocket terminal server listening on 0.0.0.0:{$port}\n";
$server->run();
