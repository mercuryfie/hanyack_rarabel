<?php
/** Shared bootstrap for screen_cases_*.php: boots Laravel (dev DB, read-only queries) and writes screen_cases.json. */
require dirname(__DIR__, 2) . '/vendor/autoload.php';
$app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

/** Fake session user (same shape as the API parity cases); uid 0 = no real member. */
function screen_user(string $micode, string $role): array
{
    $c = (array) DB::table('herb_company')->where('mi_code', $micode)->first(['mi_code', 'mi_name', 'mi_cfcode']);
    return ['uid' => '0', 'userid' => 'parity_test', 'grade' => '1', 'name' => 'parity', 'mi_code' => $micode, 'mi_name' => $c['mi_name'] ?? '', 'mi_type' => $role, 'mi_cfcode' => $c['mi_cfcode'] ?? '', 'token' => ''];
}

/** $requests: [{as: role|null, url, ci4: 'Controller::method', get: [...]}] */
function write_screen_cases(array $requests, string $micode, string $note, ?string $masterMi = null, ?string $decocMi = null): void
{
    $users = [
        'master' => screen_user($masterMi ?? $micode, 'master'),
        'pharm' => screen_user($micode, 'pharm'),
        'decoc' => screen_user($decocMi ?? $micode, 'decoc'),
    ];
    file_put_contents(__DIR__ . '/screen_cases.json', json_encode(['users' => $users, 'requests' => $requests], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    echo 'screen cases: ' . count($requests) . " ({$note})\n";
}
