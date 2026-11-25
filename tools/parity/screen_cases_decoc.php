<?php
/** Screen parity cases for HerbDecocController (Mydecoc/*, pop/popMaching) + OrderController — GET only, READ-ONLY. */
require __DIR__ . '/screen_cases_common.php';

use Illuminate\Support\Facades\DB;

$withAddr = (string) DB::table('herb_company as c')->join('herb_company_address as a', 'a.fk_micode', '=', 'c.mi_code')
    ->where('c.mi_type', 'decoc')->where('a.isDefault', 1)->value('c.mi_code');
$decocMi = $withAddr ?: (string) DB::table('herb_company')->where('mi_type', 'decoc')->value('mi_code');
$noAddr = (string) DB::table('herb_company as c')->where('mi_type', 'decoc')
    ->whereNotExists(fn ($q) => $q->from('herb_company_address as a')->whereColumn('a.fk_micode', 'c.mi_code')->where('a.isDefault', 1))
    ->where('mi_busiaddr', 'like', '%|||%')->value('mi_code');
$gd = (string) DB::table('v_order_goods_info')->value('primarysn');

$requests = [];
$c = function ($url, $ci4, $as = 'decoc', $get = []) use (&$requests) {
    $requests[] = ['as' => $as, 'url' => $url, 'ci4' => $ci4, 'get' => $get];
};
foreach ([
    ['Mydecoc', 'dashBoard'], ['Mydecoc/dashBoard', 'dashBoard'], ['Mydecoc/herbList', 'herbList'], ['Mydecoc/orderList', 'orderList'],
    ['Mydecoc/orderDetail', 'orderDetail'], ['Mydecoc/putList', 'putList'], ['Mydecoc/stockListDecoc', 'stockListDecoc'],
    ['Mydecoc/deliveryList', 'deliveryList'], ['Mydecoc/deliveryStatus', 'deliveryStatus'], ['Mydecoc/deliveryInfo', 'deliveryInfo'],
    ['Mydecoc/confirmOrder', 'confirmOrder'], ['Mydecoc/claimList', 'claimList'], ['pop/popMaching', 'popMaching'],
    ['Mydecoc/cancelOrder', 'cancelOrder'], ['Mydecoc/claim/exchange', 'claimExchange'],
] as [$url, $m]) {
    $c($url, "HerbDecocController::{$m}");
}
$c('Mydecoc/orderList', 'HerbDecocController::orderList', 'master');
$c('Mydecoc/return', 'HerbDecocController::claim');                         // no gd -> blank
$c('Mydecoc/return', 'HerbDecocController::claim', 'decoc', ['gd' => 'NOPE']);
$c('Mydecoc/return', 'HerbDecocController::claim', 'decoc', ['gd' => $gd]);  // found row
$c('Mydecoc/SmartOrder', 'OrderController::NewSmartOrder');
$c('Order/Cart', 'OrderController::Cart');                                   // default address
$c('Order/Cart', 'OrderController::Cart', 'master');                         // business address fallback (master = $noAddr)
$c('Mydecoc/dashBoard', 'HerbDecocController::dashBoard', null);

write_screen_cases($requests, $decocMi, "decoc mi={$decocMi} noAddr={$noAddr} gd={$gd}", $noAddr ?: $decocMi, $decocMi);
