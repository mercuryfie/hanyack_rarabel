<?php
/** Screen parity cases for HerbPharmController (Mypharm/*) — GET screens only, READ-ONLY queries. */
require __DIR__ . '/screen_cases_common.php';

use Illuminate\Support\Facades\DB;

// A pharm company that owns a production row (prdBarcodePreview checks ownership).
$prd = (array) DB::table('herb_medicine_pharm_product as a')->join('v_pharm_medicine as b', 'a.fk_hncode', '=', 'b.hn_code')
    ->orderByDesc('a.hp_code')->first(['a.hp_code', 'a.fk_hncode', 'b.fk_micode']);
$pharmMi = (string) ($prd['fk_micode'] ?? '');
$otherPrd = (string) DB::table('herb_medicine_pharm_product as a')->join('v_pharm_medicine as b', 'a.fk_hncode', '=', 'b.hn_code')
    ->where('b.fk_micode', '<>', $pharmMi)->value('a.hp_code');
$pacode = (string) DB::table('V_ORDER_PACKAGE_LIST')->where('p_isDel', 0)->value('pa_code');
$pcode = (string) DB::table('V_ORDER_PACKAGE_LIST')->where('p_isDel', 0)->value('fk_pcode');
$hn = (string) DB::table('v_pharm_medicine')->where('fk_micode', $pharmMi)->value('hn_code');

$requests = [];
$c = function ($url, $method, $as = 'pharm', $get = []) use (&$requests) {
    $requests[] = ['as' => $as, 'url' => $url, 'ci4' => "HerbPharmController::{$method}", 'get' => $get];
};

foreach ([
    ['Mypharm', 'herbList'], ['Mypharm/dashBoard', 'dashBoard'], ['Mypharm/materialList', 'materialList'],
    ['Mypharm/tradeMaterialList', 'tradeMaterialList'], ['Mypharm/tradeMedicineList', 'tradeMedicineList'],
    ['Mypharm/vendorList', 'vendorList'], ['Mypharm/customerList', 'customerList'], ['Mypharm/herbList', 'herbList'],
    ['Mypharm/herbReg', 'register'], ['Mypharm/herbRegAll', 'registerAll'], ['Mypharm/orderList', 'orderList'],
    ['Mypharm/deliveryList', 'deliveryList'], ['Mypharm/shipList', 'shipList'], ['Mypharm/herbstatement', 'HerbStatement'],
    ['Mypharm/burkOrder', 'burkOrder'], ['Mypharm/settings/prdBarcode', 'prdBarcode'], ['Mypharm/claimList', 'claimList'],
    ['Mypharm/deliveryInfo', 'deliveryInfo'], ['Mypharm/setprice', 'SetPrice'], ['Mypharm/memberlist', 'MemberList'],
] as [$url, $m]) {
    $c($url, $m);
}
$c('Mypharm/dashBoard', 'dashBoard', 'master');
$c('Mypharm/materialLog', 'materialLog', 'pharm', ['mc' => 'MT1', 'mn' => '부자재<b>']);
$c('Mypharm/medicineLog', 'medicineLog', 'pharm', ['hn' => $hn, 'hp' => 'HP1', 'nm' => '약재']);
$c('Mypharm/tradeMaterialList', 'tradeMaterialList', 'pharm', ['cd' => 'VE1']);
$c('Mypharm/prodList', 'prodList', 'pharm', ['cd' => $hn]);
$c('Mypharm/prodList', 'prodList', 'pharm', ['cd' => 'NOPE']);          // blank (alert lost)
$c('Mypharm/prodList', 'prodList');                                       // blank
$c('Mypharm/herbReg', 'register', 'pharm', ['rc' => 'NOPE']);            // v_product_info_all missing in dev -> 500 both
$c('Mypharm/herb_Edit', 'herb_Edit', 'pharm', ['hd' => 'NOPE']);
$c('Mypharm/herb_Edit2', 'herb_Edit2', 'pharm', ['hd' => 'NOPE']);
$c('Mypharm/statement', 'Statement', 'pharm', ['cd' => $pcode]);
$c('Mypharm/statement', 'Statement', 'pharm', ['cd' => 'NOPE']);
$c('Mypharm/statementBox', 'statementBox', 'pharm', ['cd' => $pacode]);
$c('Mypharm/statementPallet', 'statementPallet', 'pharm', ['cd' => $pacode]);
$c('Mypharm/statementBox', 'statementBox');
$c('Mypharm/PrnInfo', 'PrnInfo', 'pharm', ['hn' => $prd['fk_hncode'] ?? '', 'hp' => $prd['hp_code'] ?? '']);
$c('Mypharm/PrnInfo', 'PrnInfo', 'pharm', ['hn' => 'X']);
$c('Mypharm/settings/prdBarcodePreview', 'prdBarcodePreview', 'pharm', ['cd' => $prd['hp_code'] ?? '']);
$c('Mypharm/settings/prdBarcodePreview', 'prdBarcodePreview', 'pharm', ['cd' => $otherPrd]);   // not mine -> blank
$c('Mypharm/prodLog', 'prodLog');                                         // 404 both
$c('Mypharm/herbList', 'herbList', null);                                 // not logged in -> /Member/Login

write_screen_cases($requests, $pharmMi, "pharm mi={$pharmMi} pa={$pacode} pcode={$pcode} hn={$hn}");
