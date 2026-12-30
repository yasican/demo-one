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

$webSocket = new WsServer($handler);
$server = IoServer::factory(
    new HttpServer($webSocket),
    $port,
    '0.0.0.0'
);

$webSocket->enableKeepAlive($server->loop, 30);

$server->loop->addPeriodicTimer(0.05, function () use ($handler) {
    $handler->pumpAll();
});

$server->loop->addPeriodicTimer(2, function () use ($handler) {
    $handler->closeFlaggedSessions();
});

$server->loop->addPeriodicTimer(30, function () use ($handler) {
    $handler->reapDetached();
});

echo "WebSocket terminal server listening on 0.0.0.0:{$port}\n";
$handler->syncSessions();
$server->loop->addPeriodicTimer(15, function () use ($handler) {
    $handler->syncSessions();
});
$server->run();
