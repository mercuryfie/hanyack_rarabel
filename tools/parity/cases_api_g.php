<?php
/** Parity cases for ApiController group G (smart order lists) — READ-ONLY, no djmedi API calls. */
require dirname(__DIR__, 2) . '/vendor/autoload.php';
$app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$anyMi = (string) DB::table('herb_company')->where('mi_type', 'decoc')->value('mi_code');
$user = function (string $micode, string $role) {
    $c = (array) DB::table('herb_company')->where('mi_code', $micode)->first(['mi_code', 'mi_name', 'mi_cfcode']);
    return ['uid' => '0', 'userid' => 'parity_test', 'grade' => '1', 'name' => 'parity', 'mi_code' => $micode, 'mi_name' => $c['mi_name'] ?? '', 'mi_type' => $role, 'mi_cfcode' => $c['mi_cfcode'] ?? '', 'token' => ''];
};

$requests = [
    ['as' => 'pharm', 'ep' => 'Load_Sale_Herb', 'raw_post' => ['page' => '1']],                       // AUTH_FAIL
    ['as' => 'decoc', 'ep' => 'Load_Sale_Herb', 'raw_post' => ['page' => '1']],                       // v_product_info_all missing -> 500 both
    ['as' => 'master', 'ep' => 'Load_Sale_Herb', 'raw_post' => ['skey' => '감', 'ptyp' => '1']],       // 500 both
    ['as' => 'pharm', 'ep' => 'Load_SmartOrderHerb', 'raw_post' => ['page' => '1']],                  // type101
    ['as' => 'master', 'ep' => 'Load_SmartOrderHerb', 'raw_post' => ['page' => '1']],                 // type101 (decoc only)
    ['as' => 'pharm', 'ep' => 'Load_PharmHerbList', 'params' => ['page' => 1]],                       // AUTH_FAIL
    ['as' => 'decoc', 'ep' => 'Load_PharmHerbList', 'params' => ['page' => 1, 'title' => '감']],       // 500 both
];

file_put_contents(__DIR__ . '/cases.json', json_encode([
    'ci4_controller' => 'ApiController',
    'read_only_endpoints' => ['Load_Sale_Herb', 'Load_SmartOrderHerb', 'Load_PharmHerbList'],
    'shuffled_lists' => [],
    'users' => ['master' => $user($anyMi, 'master'), 'decoc' => $user($anyMi, 'decoc'), 'pharm' => $user($anyMi, 'pharm')],
    'requests' => $requests,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

echo 'cases: ' . count($requests) . "\n";
