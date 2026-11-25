<?php
/** Screen parity cases for BoardController (Board/*) — GET only, READ-ONLY. */
require __DIR__ . '/screen_cases_common.php';

use Illuminate\Support\Facades\DB;

$mi = (string) DB::table('herb_company')->where('mi_type', 'decoc')->value('mi_code');
$replied = (string) DB::table('han_board_reply')->value('fk_bcode');
$repliedBid = (string) DB::table('han_board')->where('bcode', $replied)->value('bid');
$filed = (string) DB::table('han_board_file')->where('isDel', 0)->value('fk_bcode');
$filedBid = (string) DB::table('han_board')->where('bcode', $filed)->value('bid');
$plain = (string) DB::table('han_board')->value('bcode');

$requests = [];
$c = function ($url, $m, $get = [], $as = 'decoc') use (&$requests) {
    $requests[] = ['as' => $as, 'url' => $url, 'ci4' => "BoardController::{$m}", 'get' => $get];
};
$c('Board/bList', 'bList');
$c('Board/bList', 'bList', ['bid' => '2', 'page' => '2'], 'pharm');
$c('Board/bList', 'bList', ['bid' => '3'], 'master');
$c('Board/bList', 'bList', ['bid' => '9']);                       // no env -> console echo only
$c('Board/boardForm', 'boardForm', ['bid' => '3']);
$c('Board/boardForm', 'boardForm', ['bid' => '9']);
$c('Board/editForm', 'editForm', ['bid' => $repliedBid, 'bcode' => $replied]);
$c('Board/editForm', 'editForm', ['bid' => $filedBid, 'bcode' => $filed]);
$c('Board/editForm', 'editForm', ['bid' => '1', 'bcode' => 'NOPE']);   // 500 both
$c('Board/replyForm', 'replyForm', ['bid' => $repliedBid, 'bcode' => $replied]);
$c('Board/replyForm', 'replyForm', ['bid' => '1', 'bcode' => $plain]);
$c('Board/InqForm', 'InqForm', ['bid' => $repliedBid, 'fk_bcode' => $replied]);
$c('Board/InqForm', 'InqForm', ['bid' => '1', 'fk_bcode' => 'NOPE']);  // 500 both
$c('Board/board_InqForm', 'board_InqForm');                           // 404 both
$c('Board/burkOrder', 'burkOrder');                                   // 404 both
$c('Board/bList', 'bList', [], null);
$requests[count($requests) - 1]['expect_diff'] = 'guest: CI4 500 (undefined $uid), Laravel role middleware -> /Member/Login';

write_screen_cases($requests, $mi, "replied={$replied}/{$repliedBid} filed={$filed}/{$filedBid}");
