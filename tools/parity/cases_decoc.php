<?php
/**
 * Parity cases for ApiDecocController (template for other controllers).
 * READ-ONLY: only SELECTs here, and only read endpoints in "requests".
 *
 * cases.json format:
 *   ci4_controller        CI4 class name in app/Controllers
 *   read_only_endpoints   whitelist; both harnesses refuse any other ep
 *   shuffled_lists        { ep: ["info.hot", ...] } lists sorted before comparing (shuffle())
 *   users                 { alias: member fields } fake users (uid 0 does not exist)
 *   requests              [{ as, ep, params } | { as, ep, raw_post } , method? (CI4 method if != ep)]
 */
require dirname(__DIR__, 2) . '/vendor/autoload.php';
$app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$cf = DB::table('herb_medicine_decoc')->selectRaw('cfcode, COUNT(*) c')->groupBy('cfcode')->orderByDesc('c')->value('cfcode');
$mm = (array) DB::table('herb_medicine_decoc_match as a')
    ->join('herb_medicine_decoc as b', fn ($j) => $j->on('a.mm_medicine', '=', 'b.mm_medicine')->on('a.cfcode', '=', 'b.cfcode'))
    ->where('a.cfcode', $cf)->where('a.is_del', 0)->where('a.is_use', 1)
    ->selectRaw('a.mm_medicine, b.md_Medi, COUNT(*) c')->groupBy('a.mm_medicine', 'b.md_Medi')->orderByDesc('c')->first();
$krTitle = DB::table('herb_medicine_decoc')->where('cfcode', $cf)->whereRaw("mm_title REGEXP '^[가-힣]'")->value('mm_title');
$orderCf = DB::table('v_order_info')->selectRaw('od_cfcode, COUNT(*) c')->groupBy('od_cfcode')->orderByDesc('c')->value('od_cfcode');
$range = (array) DB::table('v_order_info')->where('od_cfcode', $orderCf)->selectRaw('MIN(od_regdate) mn, MAX(od_regdate) mx')->first();
$sdate = substr($range['mn'] ?? '', 0, 10);
$edate = substr($range['mx'] ?? '', 0, 10);
$goodsName = mb_substr((string) DB::table('v_order_goods_info')->where('fk_cfcode', $orderCf)->value('hn_name'), 0, 2);
$cartCf = DB::table('V_CART_INFO')->where('is_del', 0)->selectRaw('cfcode, COUNT(*) c')->groupBy('cfcode')->orderByDesc('c')->value('cfcode');

$userFor = function (string $cfcode, string $role) {
    $c = (array) DB::table('herb_company')->where('mi_cfcode', $cfcode)->first(['mi_code', 'mi_name']);
    return ['uid' => '0', 'userid' => 'parity_test', 'grade' => '1', 'name' => 'parity', 'mi_code' => $c['mi_code'] ?? '', 'mi_name' => $c['mi_name'] ?? '', 'mi_type' => $role, 'mi_cfcode' => $cfcode, 'token' => ''];
};

$requests = [];
foreach (range(1, 8) as $opt) {
    $requests[] = ['as' => 'stock', 'ep' => 'Load_Medicine_decoc', 'params' => ['cfcode' => $cf, 'page' => 1, 'pCnt' => 30, 'opt' => $opt]];
}
$requests[] = ['as' => 'stock', 'ep' => 'Load_Medicine_decoc', 'params' => ['cfcode' => $cf, 'page' => 1, 'pCnt' => 20, 'opt' => 2, 'sStr' => mb_substr((string) $krTitle, 0, 1)]];
$requests[] = ['as' => 'stock', 'ep' => 'Load_Medicine_Decoc_Match', 'params' => ['cfcode' => $cf, 'code' => $mm['mm_medicine'] ?? '', 'medicode' => $mm['md_Medi'] ?? '']];
$requests[] = ['as' => 'stock', 'ep' => 'Load_Decoc_Match_Product', 'params' => ['cfcode' => $cf, 'mm_medicine' => $mm['mm_medicine'] ?? '']];
$requests[] = ['as' => 'cart', 'ep' => 'Load_Decoc_Cart', 'params' => []];
$requests[] = ['as' => 'order', 'ep' => 'Load_Decoc_OrderList', 'params' => ['page' => 1, 'pcnt' => 10]];
$requests[] = ['as' => 'order', 'ep' => 'Load_Decoc_OrderList', 'params' => ['page' => 1, 'pcnt' => 10, 'sdate' => $sdate, 'edate' => $edate]];
$requests[] = ['as' => 'order', 'ep' => 'Load_Decoc_OrderList', 'params' => ['page' => 1, 'pcnt' => 10, 'sdate' => $sdate, 'edate' => $edate, 'name' => $goodsName]];
$requests[] = ['as' => 'pharm', 'ep' => 'Load_Decoc_Cart', 'params' => []];                 // Error002
$requests[] = ['as' => 'stock', 'ep' => 'Load_Medicine_decoc', 'params' => []];             // Error003
$requests[] = ['as' => 'stock', 'ep' => 'Load_Medicine_Decoc_Match', 'params' => ['cfcode' => $cf]]; // Error004

file_put_contents(__DIR__ . '/cases.json', json_encode([
    'ci4_controller' => 'ApiDecocController',
    'read_only_endpoints' => ['Load_Medicine_decoc', 'Load_Medicine_Decoc_Match', 'Load_Decoc_Match_Product', 'Load_Decoc_Cart', 'Load_Decoc_OrderList'],
    'shuffled_lists' => [],
    'users' => [
        'stock' => $userFor($cf, 'decoc'),
        'order' => $userFor($orderCf, 'decoc'),
        'cart' => $userFor($cartCf, 'decoc'),
        'pharm' => $userFor($cf, 'pharm'),
    ],
    'requests' => $requests,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

echo 'cases: ' . count($requests) . " (stock={$cf}, order={$orderCf}, cart={$cartCf})\n";
