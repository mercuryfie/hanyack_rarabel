<?php
/**
 * Parity cases for ApiController group E (matching) — READ-ONLY, and only paths that do NOT
 * reach the real djmedi API (those are covered by Http::fake tests).
 */
require dirname(__DIR__, 2) . '/vendor/autoload.php';
$app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$m = (array) DB::table('herb_product_match')->first(['fk_cfcode', 'mm_medicine', 'fk_mdMedi', 'fk_hncode']);
$anyMi = (string) DB::table('herb_company')->where('mi_type', 'master')->value('mi_code');

$user = function (string $micode, string $role) {
    $c = (array) DB::table('herb_company')->where('mi_code', $micode)->first(['mi_code', 'mi_name', 'mi_cfcode']);
    return ['uid' => '0', 'userid' => 'parity_test', 'grade' => '1', 'name' => 'parity', 'mi_code' => $micode, 'mi_name' => $c['mi_name'] ?? '', 'mi_type' => $role, 'mi_cfcode' => $c['mi_cfcode'] ?? '', 'token' => ''];
};

$requests = [
    ['as' => 'master', 'ep' => 'Load_OrginHerb', 'raw_post' => ['cfcode' => 'x']],                         // type101 (no API call)
    ['as' => 'master', 'ep' => 'Load_Match_Data', 'raw_post' => ['hncode' => 'NOPE']],                     // type2
    ['as' => 'master', 'ep' => 'Load_Decoc_Herb_List', 'raw_post' => ['medicode' => 'a']],                 // type101
    ['as' => 'decoc', 'ep' => 'Load_Decoc_Herb_List', 'raw_post' => ['medicode' => 'a', 'cfcode' => 'b', 'orgin' => 'c']], // type111
    ['as' => 'master', 'ep' => 'Load_Decoc_Match_Info', 'raw_post' => ['x' => '1']],                       // type101
    ['as' => 'master', 'ep' => 'Load_Decoc_Match_Info', 'raw_post' => ['cf' => $m['fk_cfcode'] ?? '', 'mdMedi' => $m['fk_mdMedi'] ?? '', 'mmcode' => $m['mm_medicine'] ?? '', 'nation' => 'KR']], // v_product_info_all missing -> 500 both
    ['as' => 'decoc', 'ep' => 'Load_Decoc_Match_Info', 'raw_post' => ['cf' => 'x']],                       // type111
    ['as' => 'decoc', 'ep' => 'Load_Decoc_Match_Info2', 'raw_post' => ['x' => '1']],                       // error (no code)
    ['as' => 'decoc', 'ep' => 'Load_Decoc_Match_Info2', 'raw_post' => ['code' => $m['fk_hncode'] ?? '']],  // 500 both (view)
    ['as' => 'pharm', 'ep' => 'Load_Decoc_Match_Info2', 'raw_post' => ['code' => 'x']],                    // error (role)
    ['as' => 'pharm', 'ep' => 'Load_herb_Decoc', 'raw_post' => ['page' => '1']],                           // type101
];

file_put_contents(__DIR__ . '/cases.json', json_encode([
    'ci4_controller' => 'ApiController',
    'read_only_endpoints' => ['Load_OrginHerb', 'Load_Match_Data', 'Load_Decoc_Herb_List', 'Load_Decoc_Match_Info', 'Load_Decoc_Match_Info2', 'Load_herb_Decoc'],
    'shuffled_lists' => [],
    'users' => ['master' => $user($anyMi, 'master'), 'decoc' => $user($anyMi, 'decoc'), 'pharm' => $user($anyMi, 'pharm')],
    'requests' => $requests,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

echo 'cases: ' . count($requests) . "\n";
