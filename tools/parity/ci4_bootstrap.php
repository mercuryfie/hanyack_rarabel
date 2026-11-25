<?php
/**
 * PHPUnit bootstrap for running the ORIGINAL CI4 app in-process (see README in MIGRATION.md).
 *
 * CI4's test bootstrap runs with ENVIRONMENT=testing, whose Boot file does not define the DB
 * constants the app's Database config needs. Define them from the CI4 .env (dev DB), point the
 * 'tests' DB group at the same MySQL (CodeIgniter\Model connects it on construct), then hand
 * over to the normal CI4 test bootstrap.
 */
const CI4_ROOT = 'D:/Workspace/hanyack';

$env = [];
foreach (file(CI4_ROOT . '/.env', FILE_IGNORE_NEW_LINES) as $line) {
    if (preg_match('/^\s*([A-Za-z0-9_.]+)\s*=\s*(.*?)\s*$/', $line, $m)) {
        $env[$m[1]] = trim($m[2], '"');
    }
}
define('CK_DBIP', $env['database.Dev.HostName']);
define('CK_DBNAME', $env['database.Dev.DBName']);
define('CK_DBUSER', $env['database.Dev.DBUser']);
define('CK_DBPWD', $env['database.Dev.DBPwd']);
define('CK_DOMAIN', $env['domain.Dev.main']);
define('API_DJMEDI', $env['api.djmedi.Dev']);

foreach ([
    'database.tests.DBDriver' => 'MySQLi',
    'database.tests.hostname' => CK_DBIP,
    'database.tests.database' => CK_DBNAME,
    'database.tests.username' => CK_DBUSER,
    'database.tests.password' => CK_DBPWD,
    'database.tests.DBPrefix' => '',
    'database.tests.port' => '3306',
] as $k => $v) {
    putenv("{$k}={$v}");
    $_ENV[$k] = $_SERVER[$k] = $v;
}

chdir(CI4_ROOT);
require CI4_ROOT . '/vendor/codeigniter4/framework/system/Test/bootstrap.php';
