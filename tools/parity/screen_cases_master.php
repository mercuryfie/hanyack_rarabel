<?php
/** Screen parity cases for HerbController (Mypage/*, master) — GET only, READ-ONLY. */
require __DIR__ . '/screen_cases_common.php';

use Illuminate\Support\Facades\DB;

$masterMi = (string) (DB::table('herb_company')->where('mi_type', 'master')->value('mi_code') ?? DB::table('herb_company')->value('mi_code'));

$requests = [];
foreach ([
    ['Mypage', 'dashBoard'], ['Mypage/dashBoard', 'dashBoard'], ['Mypage/herbList', 'herbList'], ['Mypage/herbMatch', 'herbMatch'],
    ['Mypage/orderList', 'orderList'], ['Mypage/deliveryList', 'deliveryList'], ['Mypage/popReject', 'popReject'],
    ['Mypage/popThum', 'popThum'], ['Mypage/burkOrderForm', 'burkOrderForm'], ['Mypage/regularOrder', 'regularOrder'],
    ['Mypage/claim', 'claim'], ['Mypage/claimList', 'claimList'], ['Mypage/reOrder', 'reOrder'],
] as [$url, $m]) {
    $requests[] = ['as' => 'master', 'url' => $url, 'ci4' => "HerbController::{$m}", 'get' => []];
}
$requests[] = ['as' => null, 'url' => 'Mypage/orderList', 'ci4' => 'HerbController::orderList', 'get' => []];

write_screen_cases($requests, $masterMi, "master mi={$masterMi}", $masterMi);
