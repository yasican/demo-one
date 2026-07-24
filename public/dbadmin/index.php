<?php

require __DIR__ . '/../../vendor/autoload.php';
require __DIR__ . '/../../src/helpers.php';

use Bastion\Auth;
use Bastion\Models\DbGrant;
use Bastion\Models\DbInstance;
use Bastion\Perm;

Auth::start();
$user = Auth::user();
if (!$user) {
    header('Location: /login');
    exit;
}
if (!Perm::has('page.dbadmin')) {
    http_response_code(403);
    exit('Forbidden');
}

$instanceId = (int)($_SESSION['dbadmin_instance'] ?? 0);
if ($instanceId === 0) {
    header('Location: /db');
    exit;
}
$inst = DbInstance::find($instanceId);
if (!$inst || $inst['status'] !== 'active') {
    unset($_SESSION['dbadmin_instance']);
    header('Location: /db');
    exit;
}
if ($user['role'] !== 'admin' && !DbGrant::hasAccess((int)$user['id'], $instanceId)) {
    http_response_code(403);
    exit('Forbidden');
}

$GLOBALS['dbhost'] = $inst['host'] . ':' . (int)$inst['port'];
$GLOBALS['dbuser'] = $inst['db_user'];
$GLOBALS['dbcred'] = DbInstance::decryptedCredential($inst);
$GLOBALS['dbname'] = trim((string)($inst['db_name'] ?? ''));

$driverKey = $inst['driver'] === 'pgsql' ? 'pgsql' : 'server';
$_GET[$driverKey] = $GLOBALS['dbhost'];
$_GET['username'] = $inst['db_user'];
if ($GLOBALS['dbname'] !== '') {
    $_GET['db'] = $GLOBALS['dbname'];
}
$_SESSION['pwds'][$driverKey][$GLOBALS['dbhost']][$inst['db_user']] = $GLOBALS['dbcred'];

ini_set('display_errors', '0');

function adminer_object()
{
    return new class extends \Adminer\Adminer {
        function credentials()
        {
            return [$GLOBALS['dbhost'], $GLOBALS['dbuser'], $GLOBALS['dbcred']];
        }
        function database()
        {
            return $GLOBALS['dbname'];
        }
        function login($login, $password)
        {
            return true;
        }
        function permanentLogin($i = false)
        {
            return '';
        }
    };
}

include __DIR__ . '/adminer.php';
