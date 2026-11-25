<?php
/** Screen parity cases for CommonController (Product/*) + OrderController guest — GET only, READ-ONLY. */
require __DIR__ . '/screen_cases_common.php';

use Illuminate\Support\Facades\DB;

$m = (array) DB::table('herb_product_match')->whereNotNull('fk_cfcode')->where('fk_cfcode', '<>', '')
    ->whereIn('fk_hncode', DB::table('v_pharm_medicine')->select('hn_code'))->first(['fk_hncode', 'fk_cfcode']);
$hn = (string) ($m['fk_hncode'] ?? DB::table('v_pharm_medicine')->value('hn_code'));
$decocMi = (string) (DB::table('herb_company')->where('mi_cfcode', $m['fk_cfcode'] ?? '')->value('mi_code')
    ?? DB::table('herb_company')->where('mi_type', 'decoc')->value('mi_code'));

$requests = [];
$c = function ($url, $m, $get = [], $as = 'decoc', $ctl = 'CommonController') use (&$requests) {
    $requests[] = ['as' => $as, 'url' => $url, 'ci4' => "{$ctl}::{$m}", 'get' => $get];
};
$c('Product/itemDetail', 'itemDetail', ['hd' => $hn]);                   // decoc: like/match/unitInfo
$c('Product/itemDetail', 'itemDetail', ['hd' => $hn, 'pt' => '2'], 'pharm');
$c('Product/itemDetail', 'itemDetail', ['hd' => $hn, 'pt' => '3'], null); // public
$c('Product/itemDetail', 'itemDetail', [], null);                        // blank
$c('Product/itemDetail', 'itemDetail', ['hd' => 'NOPE']);                // blank
$c('Product/mainHerbList', 'mainHerbList', ['hd' => '감초']);
$c('Product/mainHerbList', 'mainHerbList', [], 'master');
$c('Product/mainHerbList', 'mainHerbList', [], null);                    // blank
$c('Product/itemDetail_m', 'itemDetail_m');
$c('Product/itemDetail_m', 'itemDetail_m', [], null);                    // redirect
$c('Order/Cart', 'Cart', [], null, 'OrderController');                   // redirect

write_screen_cases($requests, $decocMi, "hn={$hn} decoc={$decocMi}", null, $decocMi);
