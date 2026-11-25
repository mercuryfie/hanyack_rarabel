<?php
/**
 * Parity cases for ApiController group D (shipping/packages) — READ-ONLY endpoints only.
 * Not here: Ship_Step / Insert_Package_Deli_Data (writes in CI4 if they get far enough),
 * Incoming_Do / Load_DecocTotalStock (call the real djmedi API) -> SQLite + Http::fake tests.
 */
require dirname(__DIR__, 2) . '/vendor/autoload.php';
$app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$orderMi = (string) DB::table('v_order_goods_info')->selectRaw('fk_micode k, COUNT(*) c')->groupBy('fk_micode')->orderByDesc('c')->value('k');
$pcode = (string) DB::table('V_ORDER_PACKAGE_LIST')->where('p_isDel', 0)->selectRaw('fk_pcode k, COUNT(*) c')->groupBy('fk_pcode')->orderByDesc('c')->value('k');
$pkgMi = (string) DB::table('V_ORDER_PACKAGE')->value('mi_code');

$user = function (string $micode, string $role) {
    $c = (array) DB::table('herb_company')->where('mi_code', $micode)->first(['mi_code', 'mi_name', 'mi_cfcode']);
    return ['uid' => '0', 'userid' => 'parity_test', 'grade' => '1', 'name' => 'parity', 'mi_code' => $micode, 'mi_name' => $c['mi_name'] ?? '', 'mi_type' => $role, 'mi_cfcode' => $c['mi_cfcode'] ?? '', 'token' => ''];
};

$requests = [
    ['as' => 'pharm', 'ep' => 'Load_Order_Pharm', 'raw_post' => ['page' => '1']],          // no `sn` in view -> 500 both
    ['as' => 'decoc', 'ep' => 'Load_Order_Pharm', 'raw_post' => ['page' => '1']],          // type111
    ['as' => 'decoc', 'ep' => 'Load_Package_Decoc', 'raw_post' => ['page' => '1']],        // no `w_code` -> 500 both
    ['as' => 'pharm', 'ep' => 'Load_Package_Decoc', 'raw_post' => ['page' => '1']],        // type111
    ['as' => 'decoc', 'ep' => 'Load_Package_Decoc_List', 'raw_post' => ['pcode' => $pcode]], // no fk_hncode -> 500 both
    ['as' => 'decoc', 'ep' => 'Load_Package_Decoc_List', 'raw_post' => ['pcode' => 'NOPE']],  // ok ''
    ['as' => 'decoc', 'ep' => 'Load_Package_Decoc_List', 'raw_post' => ['page' => '2']],      // pcode defaults to '1'
    ['as' => 'pharm', 'ep' => 'Load_Package_Decoc_List', 'raw_post' => ['pcode' => $pcode]], // type111
];

file_put_contents(__DIR__ . '/cases.json', json_encode([
    'ci4_controller' => 'ApiController',
    'read_only_endpoints' => ['Load_Order_Pharm', 'Load_Package_Decoc', 'Load_Package_Decoc_List'],
    'shuffled_lists' => [],
    'users' => [
        'pharm' => $user($orderMi, 'pharm'),
        'decoc' => $user($pkgMi, 'decoc'),
    ],
    'requests' => $requests,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

echo 'cases: ' . count($requests) . " (order={$orderMi}, pcode={$pcode}, pkgMi={$pkgMi})\n";
