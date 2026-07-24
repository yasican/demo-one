<?php

// Health probe for the WebSocket terminal server.
// Exit 0 when the server answers an HTTP request, 1 otherwise.

$fp = @fsockopen('127.0.0.1', 8081, $errno, $errstr, 3);
if (!$fp) {
    exit(1);
}
fwrite($fp, "GET /terminal HTTP/1.1\r\nHost: localhost\r\n\r\n");
stream_set_timeout($fp, 4);
$line = fgets($fp);
fclose($fp);
exit(is_string($line) && strpos($line, '426') !== false ? 0 : 1);
