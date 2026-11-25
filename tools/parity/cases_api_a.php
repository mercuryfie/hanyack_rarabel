<?php
/** Parity cases for ApiController group A (board) — READ-ONLY: Load_Board_List only. */
require dirname(__DIR__, 2) . '/vendor/autoload.php';
$app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$anyMi = (string) DB::table('herb_company')->where('mi_type', 'decoc')->value('mi_code');
$replied = (string) DB::table('han_board_reply')->value('fk_bcode');
$repliedBid = (string) DB::table('han_board')->where('bcode', $replied)->value('bid');
$filed = (string) DB::table('han_board_file')->where('isDel', 0)->value('fk_bcode');
$filedBid = (string) DB::table('han_board')->where('bcode', $filed)->value('bid');
$user = function (string $micode, string $role) {
    $c = (array) DB::table('herb_company')->where('mi_code', $micode)->first(['mi_code', 'mi_name', 'mi_cfcode']);
    return ['uid' => '0', 'userid' => 'parity_test', 'grade' => '1', 'name' => 'parity', 'mi_code' => $micode, 'mi_name' => $c['mi_name'] ?? '', 'mi_type' => $role, 'mi_cfcode' => $c['mi_cfcode'] ?? '', 'token' => ''];
};

$requests = [
    ['as' => 'decoc', 'ep' => 'Load_Board_List', 'raw_post' => ['page' => '1']],                    // bid 1 default
    ['as' => 'master', 'ep' => 'Load_Board_List', 'raw_post' => ['bid' => '1', 'page' => '3']],
    ['as' => 'decoc', 'ep' => 'Load_Board_List', 'raw_post' => ['bid' => '2']],
    ['as' => 'pharm', 'ep' => 'Load_Board_List', 'raw_post' => ['bid' => '3']],
    ['as' => 'decoc', 'ep' => 'Load_Board_List', 'raw_post' => ['bid' => '9']],                     // empty -> ok []
    ['as' => 'decoc', 'ep' => 'Load_Board_List', 'raw_post' => ['bid' => $repliedBid]],             // has replies
    ['as' => 'decoc', 'ep' => 'Load_Board_List', 'raw_post' => ['bid' => $filedBid]],               // has attachments
];

file_put_contents(__DIR__ . '/cases.json', json_encode([
    'ci4_controller' => 'ApiController',
    'read_only_endpoints' => ['Load_Board_List'],
    'shuffled_lists' => [],
    'users' => ['master' => $user($anyMi, 'master'), 'decoc' => $user($anyMi, 'decoc'), 'pharm' => $user($anyMi, 'pharm')],
    'requests' => $requests,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

echo 'cases: ' . count($requests) . " (replied bid={$repliedBid}, file bid={$filedBid})\n";
