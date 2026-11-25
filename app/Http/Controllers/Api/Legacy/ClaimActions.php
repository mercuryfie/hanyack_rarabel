<?php

namespace App\Http\Controllers\Api\Legacy;

use Illuminate\Http\JsonResponse;

/**
 * ApiController group B: claims (return/exchange list), Return_Do, Like_Do.
 * (Api/Cancel_Order is a CI4 404 -> ApiController::notFound.)
 */
trait ClaimActions
{
    /** Return/exchange list. decoc: own, pharm: as maker, master: all. (dev DB view broken — §6-23) */
    public function Load_Claim_Info(): JsonResponse
    {
        $user = $this->sessionUser();
        if (! $user) {
            return $this->noLogin();
        }
        $oRs = $this->orders->Load_Order_Return($user['mi_type'], $user['mi_code']);
        if (fn_ArrayCnt($oRs) <= 0) {
            return $this->out('ok', '', '');
        }
        $list = [];
        foreach ($oRs as $d) {
            $list[] = [
                'rtyp' => $d['rtyp'],
                'gd_code' => $d['gd_code'],
                'fk_odcode' => $d['fk_odcode'],
                'mi_name' => $d['mi_name'],
                'hn_name' => $d['hn_name'],
                'option_str' => $this->Product_Option_str($d['t1_value'], $d['t2_value']),
                'gd_pType' => $d['gd_pType'],
                'gd_rPrice' => $d['gd_rPrice'],
                'gd_price' => $d['gd_price'],
                'gd_cnt' => $d['gd_cnt'],
                'od_wname' => $d['od_wname'],
                'od_regdate' => fn_Short_Date($d['od_regdate']),
            ];
        }
        return $this->out('ok', ['list' => $list], '');
    }

    /**
     * Cancel (process 5) / return (6) / exchange (8) one order line: tells the djmedi API to
     * put the stock back, then records it (OrderReturnService::CancelorReturn).
     *
     * CI4 bug (§6-24): the CancelorReturn() params had no 'cfcode' -> undefined index -> 500
     * AFTER the API call succeeded, so nothing was ever recorded. Kept: same point, but an
     * error response instead of the 500 (§1-2). No ownership check on sn (also CI4).
     */
    public function Return_Do(): JsonResponse
    {
        $sn = $this->post('sn');
        $process = $this->post('process');
        $rCnt = $this->post('cnt');
        if ($sn == '' || $process == '') {
            return $this->out('error', '', '잘못된 접근입니다.');
        }
        $user = $this->sessionUser();
        if (! $user) {
            return $this->noLogin();
        }
        $Rs = $this->orders->Load_Order_Goods($sn);
        if (fn_ArrayCnt($Rs) <= 0) {
            return $this->out('error', '', '존재하지 않는 주문입니다.');
        }
        $maxCnt = $Rs[0]['gd_cnt'];
        $mestr = null;
        $Tcnt = null;
        if ($process == 5) {
            $mestr = '약재 취소';
            $Tcnt = 0;
        } elseif ($process == 6) {
            [$mestr, $Tcnt] = $maxCnt <= $rCnt ? ['약재 전체 반품', $Rs[0]['gd_cnt']] : ['약재 부분 반품', $rCnt];
        } elseif ($process == 8) {
            [$mestr, $Tcnt] = $maxCnt <= $rCnt ? ['약재 전체 교환', $Rs[0]['gd_cnt']] : ['약재 부분 교환', $rCnt];
        }
        if ($mestr === null) {
            // CI4: undefined $mestr/$Tcnt -> 500 (§1-2)
            return $this->out('error', '', '잘못된 접근입니다.');
        }

        $retVal = $this->djherb([
            'apiCode' => 'medicinereturn',
            'language' => 'kor',
            'cfcode' => $user['mi_cf'],
            'data' => [
                'wh_code' => $Rs[0]['fk_hncode'],
                'wh_stock' => $Rs[0]['mm_medicine'],
                'wh_cnt' => $Tcnt,
                'wh_memo' => $mestr,
            ],
        ]);
        if (empty($retVal)) {
            return $this->out('type102', '', '통신장애로 데이터로드에 실패하였습니다.<br>다시 시도 하여주세요.[Error101]');
        }
        if (($retVal['resultCode'] ?? null) != '200') {
            return $this->out('error', '', $retVal['resultMessage'] ?? '');
        }

        // CI4 passed [micode, wicodde, process, nowCnt, msg, sn] — no 'cfcode' -> 500 here (§6-24).
        return $this->out('error', '', '반품처리에 실패 하였습니다.');
    }

    /**
     * Like / unlike a product (mainList_Do.js). CI4 bug (§6-25): always a 500 —
     * insert uses a non-existent column `mi_code` (herb_medicine_like has cfcode), delete reads
     * an undefined $param['cfcode']. Kept 1:1 (both still fail with a 500). The working
     * replacement is ApiDecoc Process_Herb_Like.
     */
    public function Like_Do(): JsonResponse
    {
        $hncode = $this->post('code');
        $ptype = $this->post('ptype');
        $act = $this->post('act', 1);
        if ($hncode == '' || $ptype == '') {
            return $this->authFail();
        }
        $user = $this->sessionUser();
        if (! $user) {
            return $this->noLogin();
        }
        if ($user['mi_type'] != AUTH_MASTER && $user['mi_type'] != AUTH_DECOC) {
            return $this->authFail();
        }
        $param = ['fk_hncode' => $hncode, 'mi_code' => $user['mi_code'], 'ptype' => $ptype];
        if ($act == 1) {
            $this->herbs->Insert_Product_Like($param);
        } else {
            $this->herbs->Delete_Product_Like($param);
        }
        return $this->out('ok', '', 'success');
    }
}
