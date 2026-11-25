<?php

namespace App\Services;

use App\Repositories\OrderRepository;
use Illuminate\Support\Facades\DB;

/**
 * Port of CI4 BaseController::CancelorReturn() — cancel / return / exchange one order line.
 *
 * Writes a herb_order_return row and updates (or soft-deletes) the herb_order_goods row.
 * In CI4 these were two separate transactions; here both run in one, so a failure
 * can no longer leave a return record without the matching goods update.
 *
 * process: 5 = 취소, 6 = 반품, 8 = 교환 (compared with ==, as in CI4).
 * These are NOT the ORDER_* status constants (ORDER_CANCEL is '6' = the return branch).
 */
class OrderReturnService
{
    public const PROCESS_CANCEL = 5;
    public const PROCESS_RETURN = 6;
    public const PROCESS_EXCHANGE = 8;

    public function __construct(private OrderRepository $orders)
    {
    }

    public function CancelorReturn(array $param): bool
    {
        $process = $param['process'];
        $nowCnt = $param['nowCnt'];

        $order = $this->orders->Load_Order_Goods($param['sn']);
        if (fn_ArrayCnt($order) <= 0) {
            return false;
        }
        $d = $order[0];

        $rCnt = 0;
        $rprice = 0;
        $rtype = 0;
        $info = [];
        $maxCnt = $d['gd_cnt'];

        if ($process == self::PROCESS_CANCEL) {
            $rCnt = $d['gd_cnt'];
            // Fix (MIGRATION §6-1): CI4 recorded only the unit price for a cancel;
            // the whole line (cnt x unit price) is refunded, as in a full return.
            $rprice = $d['gd_cnt'] * $d['gd_rPrice'];
            $rtype = 1;
            $info = ['gd_isdel' => 1];
        } elseif ($process == self::PROCESS_RETURN || $process == self::PROCESS_EXCHANGE) {
            $isReturn = $process == self::PROCESS_RETURN;
            if ($maxCnt <= $nowCnt) {
                $rCnt = $d['gd_cnt'];
                $rprice = $d['gd_cnt'] * $d['gd_rPrice'];
                $rtype = $isReturn ? 2 : 4;
                $info = ['gd_isdel' => 1];
            } else {
                $rCnt = $nowCnt;
                $rprice = $nowCnt * $d['gd_rPrice'];
                $rtype = $isReturn ? 3 : 5;
                $info = [
                    'gd_price' => ((int) $d['gd_cnt'] - (int) $nowCnt) * $d['gd_rPrice'],
                    'gd_cnt' => ((int) $d['gd_cnt'] - (int) $nowCnt),
                    'gd_status' => $isReturn ? ORDER_RETURNING : ORDER_EXCHANGING,
                ];
            }
        }

        $return = [
            'rtyp' => $rtype,
            'cfcode' => $param['cfcode'] ?? null,
            'wicode' => $param['wicodde'] ?? null, // sic: CI4 key name
            'rsn' => $d['primarysn'],
            'gd_code' => $d['gd_code'],
            'fk_odcode' => $d['fk_odcode'],
            'fk_hncode' => $d['hn_code'],
            'gd_pType' => $d['gd_pType'],
            'gd_price' => $rprice,
            'gd_period' => $d['gd_period'],
            'gd_cnt' => $rCnt,
            'gd_rPrice' => $d['gd_rPrice'],
            'gd_status' => $d['gd_status'],
            'gd_isdel' => $d['gd_isdel'],
            'gd_delidate' => $d['gd_delidate'],
            'gd_delicomplete' => $d['gd_delicomplete'],
            'od_regdate' => $d['od_regdate'],
            'rmsg' => $param['msg'] ?? '',
        ];

        return DB::transaction(function () use ($return, $info, $param) {
            if ($this->orders->Insert_order_return($return) <= 0) {
                return false;
            }
            // CI4 passed an empty $info for unknown process codes; skip the no-op update.
            if (! empty($info)) {
                $this->orders->Update_Order_Goods($param['sn'], $info);
            }
            return true;
        });
    }
}
