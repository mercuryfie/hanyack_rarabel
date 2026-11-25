<?php
/**
 * Parity cases for ApiPharmController. READ-ONLY: only SELECTs here, and only read
 * endpoints in "requests". (Format: see cases_decoc.php.)
 *
 * Not covered here: View_Pharm_Image (file stream, JSON body) -> SQLite test.
 */
require dirname(__DIR__, 2) . '/vendor/autoload.php';
$app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

/** The micode with the most rows in $table.$col (so the cases return real rows). */
$top = fn (string $table, string $col, ?callable $where = null) => (string) tap(DB::table($table), fn ($q) => $where && $where($q))
    ->selectRaw("{$col} k, COUNT(*) c")->groupBy($col)->orderByDesc('c')->value('k');

$miMed = $top('v_pharm_medicine', 'fk_micode');
$med = (array) DB::table('v_pharm_medicine')->where('fk_micode', $miMed)->whereNotNull('hp_code')->orderByDesc('sn')->first();
$prodHn = (string) DB::table('v_Pharm_medicine_product')->selectRaw('fk_hncode k, COUNT(*) c')->groupBy('fk_hncode')->orderByDesc('c')->value('k');
$priceHp = (string) DB::table('herb_medicine_pharm_price')->selectRaw('fk_hpcode k, COUNT(*) c')->groupBy('fk_hpcode')->orderByDesc('c')->value('k');
$mdcode = (string) DB::table('v_pharm_medicine')->where('fk_micode', $miMed)->whereNotNull('fk_mdcode')->value('fk_mdcode');
$gpriceMi = (string) DB::table('herb_pharm_medicine_price_group')->where('is_del', 0)->value('fk_micode');

$miTradeMed = $top('herb_pharm_medicine_trade_log', 'fk_micode');
$miTradeMat = $top('herb_pharm_material_trade_log', 'fk_micode');
$miVendor = $top('herb_vendor', 'fk_micode', fn ($q) => $q->where('ve_isdel', 0));
$vendor = (array) DB::table('herb_vendor')->where('fk_micode', $miVendor)->where('ve_isdel', 0)->orderByDesc('ve_code')->first();
$miMat = $top('v_Pharm_Material', 'fk_micode', fn ($q) => $q->where('is_del', 0));
$mat = (array) DB::table('v_Pharm_Material')->where('fk_micode', $miMat)->where('is_del', 0)->orderByDesc('seq')->first();
$matLog = (array) DB::table('herb_Pharm_Material_StockLog')->selectRaw('fk_mtcode, fk_micode, COUNT(*) c')->groupBy('fk_mtcode', 'fk_micode')->orderByDesc('c')->first();
$medLog = (array) DB::table('herb_pharm_medicine_stocklog')->selectRaw('fk_hpcode, fk_micode, COUNT(*) c')->groupBy('fk_hpcode', 'fk_micode')->orderByDesc('c')->first();
$miPkg = $top('V_ORDER_PACKAGE', 'mi_code');
$pkgRange = (array) DB::table('V_ORDER_PACKAGE')->where('mi_code', $miPkg)->selectRaw('MIN(pa_regdate) mn, MAX(pa_regdate) mx')->first();
$pcode = (string) DB::table('V_ORDER_PACKAGE_LIST')->where('p_isDel', 0)->selectRaw('fk_pcode k, COUNT(*) c')->groupBy('fk_pcode')->orderByDesc('c')->value('k');
$miOrder = $top('v_order_goods_info', 'fk_micode');
$odRange = (array) DB::table('v_order_goods_info')->where('fk_micode', $miOrder)->selectRaw('MIN(od_regdate) mn, MAX(od_regdate) mx')->first();
$odName = mb_substr((string) DB::table('v_order_goods_info')->where('fk_micode', $miOrder)->value('hn_name'), 0, 2);
$searchName = mb_substr((string) DB::table('v_pharm_medicine')->where('is_del', 0)->value('hn_name'), 0, 2);

$user = function (string $micode, string $role = 'pharm') {
    $c = (array) DB::table('herb_company')->where('mi_code', $micode)->first(['mi_code', 'mi_name', 'mi_cfcode']);
    return ['uid' => '0', 'userid' => 'parity_test', 'grade' => '1', 'name' => 'parity', 'mi_code' => $micode, 'mi_name' => $c['mi_name'] ?? '', 'mi_type' => $role, 'mi_cfcode' => $c['mi_cfcode'] ?? '', 'token' => ''];
};
$d = fn ($v) => substr((string) $v, 0, 10);

$requests = [
    ['as' => 'med', 'ep' => 'Load_Pharm_Medicine_Info', 'params' => ['hncode' => $med['hn_code'] ?? '']],
    ['as' => 'med', 'ep' => 'Load_Pharm_Medicine_Product_Price', 'params' => ['hpcode' => $priceHp]],
    ['as' => 'med', 'ep' => 'Load_Pharm_Medicine_Product', 'params' => ['hncode' => $prodHn]],
    ['as' => 'med', 'ep' => 'Load_Pharm_Medicine_SearchByMdcode', 'params' => ['mdcode' => $mdcode]],
    ['as' => 'med', 'ep' => 'Load_Pharm_Medicine_All', 'params' => ['page' => 1, 'pcnt' => 30]],
    ['as' => 'med', 'ep' => 'Load_Pharm_Medicine_All', 'params' => ['page' => 1, 'pcnt' => 5, 'skey' => mb_substr((string) ($med['hn_name'] ?? ''), 0, 1)]],
    ['as' => 'med', 'ep' => 'Load_Pharm_Medicine_GPrice', 'params' => []],
    ['as' => 'gprice', 'ep' => 'Load_Pharm_Medicine_GPrice', 'params' => []],
    ['as' => 'medlog', 'ep' => 'Load_Pharm_MedicineLog', 'params' => ['prdcode' => $medLog['fk_hpcode'] ?? '', 'page' => 1]],
    ['as' => 'tmed', 'ep' => 'Load_Pharm_Medicine_TradeList', 'params' => ['page' => 1, 'pCnt' => 10]],
    ['as' => 'tmed', 'ep' => 'Load_Pharm_Medicine_TradeList', 'params' => ['page' => 1, 'pCnt' => 10, 'stype' => 1]],
    ['as' => 'tmat', 'ep' => 'Load_Pharm_Material_TradeList', 'params' => ['page' => 1, 'pCnt' => 10]],
    ['as' => 'vendor', 'ep' => 'Load_Pharm_Vendor_All', 'params' => ['page' => 1, 'pcnt' => 30]],
    ['as' => 'vendor', 'ep' => 'Load_Pharm_VendorForSearch', 'params' => ['skey' => mb_substr((string) ($vendor['ve_name'] ?? ''), 0, 1)]],
    ['as' => 'vendor', 'ep' => 'Load_Pharm_VendorForSearch', 'params' => ['ve_code' => $vendor['ve_code'] ?? '']],
    ['as' => 'vendor', 'ep' => 'Load_Pharm_VendorForSearch', 'params' => ['page' => 1]],           // CI4 returns nothing
    ['as' => 'mat', 'ep' => 'Load_Pharm_Material_All', 'params' => ['page' => 1, 'pcnt' => 30]],
    ['as' => 'mat', 'ep' => 'Load_Pharm_Material_All', 'params' => ['page' => 1, 'skey' => mb_substr((string) ($mat['mtname'] ?? ''), 0, 1)]],
    ['as' => 'matlog', 'ep' => 'Load_Pharm_Material_Log', 'params' => ['mtcode' => $matLog['fk_mtcode'] ?? '', 'page' => 1]],
    ['as' => 'pkg', 'ep' => 'Load_Pharm_Package', 'params' => ['page' => 1, 'pCnt' => 10]],
    ['as' => 'pkg', 'ep' => 'Load_Pharm_Package', 'params' => ['page' => 1, 'pCnt' => 10, 'sdate' => $d($pkgRange['mn'] ?? ''), 'edate' => $d($pkgRange['mx'] ?? ''), 'deliStatus' => 1]],
    ['as' => 'pkg', 'ep' => 'Load_Pharm_PackageDetail', 'params' => ['pcode' => $pcode]],
    ['as' => 'order', 'ep' => 'Load_Pharm_Order', 'params' => ['page' => 1, 'pCnt' => 10]],
    ['as' => 'order', 'ep' => 'Load_Pharm_Order', 'params' => ['page' => 1, 'pCnt' => 10, 'sdate' => $d($odRange['mn'] ?? ''), 'edate' => $d($odRange['mx'] ?? '')]],
    ['as' => 'order', 'ep' => 'Load_Pharm_Order', 'params' => ['page' => 1, 'pCnt' => 10, 'sdate' => $d($odRange['mn'] ?? ''), 'edate' => $d($odRange['mx'] ?? ''), 'skey' => $odName]],
    ['as' => 'med', 'ep' => 'Search_Medicine_Pharm', 'params' => ['skey' => $searchName]],
    ['as' => 'decoc', 'ep' => 'Search_Medicine_Pharm', 'params' => ['skey' => $searchName]],     // decoc allowed
    ['as' => 'decoc', 'ep' => 'Load_Pharm_Vendor_All', 'params' => ['page' => 1]],             // Error002
    ['as' => 'med', 'ep' => 'Load_Pharm_Medicine_All', 'params' => []],                        // Error003
    ['as' => 'med', 'ep' => 'Load_Pharm_Medicine_Product', 'params' => ['page' => 1]],         // Error004
    ['as' => 'med', 'ep' => 'Search_Medicine_Pharm', 'params' => ['skey' => '']],              // Error004
];

file_put_contents(__DIR__ . '/cases.json', json_encode([
    'ci4_controller' => 'ApiPharmController',
    'read_only_endpoints' => [
        'Load_Pharm_Medicine_Info', 'Load_Pharm_Medicine_Product_Price', 'Load_Pharm_Medicine_Product',
        'Load_Pharm_Medicine_SearchByMdcode', 'Load_Pharm_Medicine_All', 'Load_Pharm_Medicine_GPrice',
        'Load_Pharm_MedicineLog', 'Load_Pharm_Medicine_TradeList', 'Load_Pharm_Material_TradeList',
        'Load_Pharm_Vendor_All', 'Load_Pharm_VendorForSearch', 'Load_Pharm_Material_All', 'Load_Pharm_Material_Log',
        'Load_Pharm_Package', 'Load_Pharm_PackageDetail', 'Load_Pharm_Order', 'Search_Medicine_Pharm',
    ],
    'shuffled_lists' => [],
    'users' => [
        'med' => $user($miMed),
        'gprice' => $user($gpriceMi),
        'medlog' => $user((string) ($medLog['fk_micode'] ?? '')),
        'tmed' => $user($miTradeMed),
        'tmat' => $user($miTradeMat),
        'vendor' => $user($miVendor),
        'mat' => $user($miMat),
        'matlog' => $user((string) ($matLog['fk_micode'] ?? '')),
        'pkg' => $user($miPkg),
        'order' => $user($miOrder),
        'decoc' => $user($miMed, 'decoc'),
    ],
    'requests' => $requests,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

echo 'cases: ' . count($requests) . " (med={$miMed}, vendor={$miVendor}, mat={$miMat}, pkg={$miPkg}, order={$miOrder}, pcode={$pcode})\n";
