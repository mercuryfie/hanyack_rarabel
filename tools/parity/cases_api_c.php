<?php
/**
 * Parity cases for ApiController group C (cart/order/addresses) — READ-ONLY endpoints only.
 * Old-style API: fields go in raw_post (no `params`). ['__status' => 500] = both sides crashed.
 */
require dirname(__DIR__, 2) . '/vendor/autoload.php';
$app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$addrMi = (string) DB::table('herb_company_address')->selectRaw('fk_micode k, COUNT(*) c')->groupBy('fk_micode')->orderByDesc('c')->value('k');
$orderMi = (string) DB::table('v_order_goods_info')->selectRaw('fk_micode k, COUNT(*) c')->groupBy('fk_micode')->orderByDesc('c')->value('k');

$user = function (string $micode, string $role) {
    $c = (array) DB::table('herb_company')->where('mi_code', $micode)->first(['mi_code', 'mi_name', 'mi_cfcode']);
    return ['uid' => '0', 'userid' => 'parity_test', 'grade' => '1', 'name' => 'parity', 'mi_code' => $micode, 'mi_name' => $c['mi_name'] ?? '', 'mi_type' => $role, 'mi_cfcode' => $c['mi_cfcode'] ?? '', 'token' => ''];
};

$requests = [
    ['as' => 'addr', 'ep' => 'Load_DelInfo', 'raw_post' => ['x' => '1']],
    ['as' => 'noaddr', 'ep' => 'Load_DelInfo', 'raw_post' => ['x' => '1']],          // type101
    ['as' => 'pharm', 'ep' => 'Load_DelInfo', 'raw_post' => ['x' => '1']],           // type111
    ['as' => 'master', 'ep' => 'Load_OrderList', 'raw_post' => ['page' => '1']],     // dev view has no `sn` -> 500 both
    ['as' => 'master', 'ep' => 'Load_OrderList', 'raw_post' => ['page' => '1', 'pharm' => $orderMi]],
    ['as' => 'master', 'ep' => 'Load_OrderList', 'raw_post' => ['page' => '2', 'decoc' => 'X']], // no od_wcode column -> 500
    ['as' => 'pharm', 'ep' => 'Load_OrderList', 'raw_post' => ['page' => '1']],      // AUTH_FAIL
];

file_put_contents(__DIR__ . '/cases.json', json_encode([
    'ci4_controller' => 'ApiController',
    'read_only_endpoints' => ['Load_DelInfo', 'Load_OrderList'],
    'shuffled_lists' => [],
    'users' => [
        'addr' => $user($addrMi, 'decoc'),
        'noaddr' => $user($orderMi, 'decoc'),
        'pharm' => $user($orderMi, 'pharm'),
        'master' => $user($orderMi, 'master'),
    ],
    'requests' => $requests,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

echo 'cases: ' . count($requests) . " (addr={$addrMi}, order={$orderMi})\n";
