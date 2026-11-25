<?php
/** Parity cases for ApiController group F (product info/events) — READ-ONLY endpoints only. */
require dirname(__DIR__, 2) . '/vendor/autoload.php';
$app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$anyMi = (string) DB::table('herb_company')->where('mi_type', 'master')->value('mi_code');
$hn = (string) DB::table('herb_product')->value('hn_code');
$user = function (string $micode, string $role) {
    $c = (array) DB::table('herb_company')->where('mi_code', $micode)->first(['mi_code', 'mi_name', 'mi_cfcode']);
    return ['uid' => '0', 'userid' => 'parity_test', 'grade' => '1', 'name' => 'parity', 'mi_code' => $micode, 'mi_name' => $c['mi_name'] ?? '', 'mi_type' => $role, 'mi_cfcode' => $c['mi_cfcode'] ?? '', 'token' => ''];
};

$requests = [
    ['as' => 'master', 'ep' => 'Load_Product_Info', 'raw_post' => ['x' => '1']],          // type101
    ['as' => 'master', 'ep' => 'Load_Product_Info', 'raw_post' => ['hncode' => $hn]],     // v_product_info_all missing -> 500 both
    ['as' => 'master', 'ep' => 'Load_Medicine2', 'raw_post' => ['x' => '1']],             // type101
    ['as' => 'master', 'ep' => 'Load_Medicine2', 'raw_post' => ['name' => '감']],          // 500 both
    ['as' => 'master', 'ep' => 'Load_ProductEvent', 'raw_post' => ['x' => '1']],          // error
    ['as' => 'decoc', 'ep' => 'Load_ProductEvent', 'raw_post' => ['code' => $hn]],        // AUTH_FAIL
    ['as' => 'master', 'ep' => 'Load_ProductEvent', 'raw_post' => ['code' => $hn]],       // herb_product_event missing -> 500 both
];

file_put_contents(__DIR__ . '/cases.json', json_encode([
    'ci4_controller' => 'ApiController',
    'read_only_endpoints' => ['Load_Product_Info', 'Load_Medicine2', 'Load_ProductEvent'],
    'shuffled_lists' => [],
    'users' => ['master' => $user($anyMi, 'master'), 'decoc' => $user($anyMi, 'decoc')],
    'requests' => $requests,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

echo 'cases: ' . count($requests) . " (hn={$hn})\n";
