<?php

namespace App\Http\Controllers\Api\Legacy;

use Illuminate\Http\JsonResponse;

/**
 * ApiController group D: pharm shipping (Ship_Step, Insert_Package_Deli_Data, Load_Order_Pharm),
 * decoc packages (Load_Package_Decoc[_List]), decoc stock via the djmedi API (Incoming_Do,
 * Load_DecocTotalStock). (Api/Update_Delicode is a CI4 404 -> ApiController::notFound.)
 *
 * Most of this is dead against the current dev schema (MIGRATION §6-28/29): the code is
 * still ported 1:1, so it fails at the same point as CI4.
 */
trait ShippingActions
{
    /**
     * Ship a package (pharm): goods -> ORDER_DELIVERING + delivery code, package -> PACKAGE_SHIP_START.
     * CI4 bug (§6-29): the last step calls Order_m::Update_Deli_info, which does not exist ->
     * 500 AFTER the goods were already updated and logged (half-shipped package). Here nothing
     * is written and an error response is returned at that point (§1-2, = a rolled-back
     * transaction). Response has only result + message (CI4).
     */
    public function Insert_Package_Deli_Data(): JsonResponse
    {
        $user = $this->sessionUser();
        if (! $user) {
            return $this->respond(['result' => 'NoLogin', 'message' => '로그인을 하셔야 합니다.']);
        }
        if ($user['mi_type'] != 'pharm') {
            return $this->respond(['result' => 'type111', 'message' => '권한이외의 접근입니다.']);
        }
        $deltype = $this->post('deltype');
        $delcode = $this->post('delcode');
        $pcode = $this->post('pcode');
        if ($deltype == '' || $delcode == '' || $pcode == '') {
            return $this->respond(['result' => 'type112', 'message' => '출하 정보를 확인하세요.']);
        }
        $Rs = $this->orders->Load_Order_Package_List($pcode);
        if (fn_ArrayCnt($Rs) <= 0) {
            return $this->respond(['result' => 'type113', 'message' => '존재하지 않는 출고 내역입니다.']);
        }
        // CI4 collects these first; the dev view has no oSN -> 500 there and here (§6-28)
        $t_arr = array_map(fn ($d) => $d['oSN'], $Rs);
        // CI4: Update_Order_Step2 + Update_Order_delicode + Log_Reg, then Update_Deli_info -> undefined method (§6-29)
        return $this->respond(['result' => 'error', 'message' => '출하 처리에 실패하였습니다.']);
    }

    /** Decoc's received packages. Response keys: result, info, page, message. */
    public function Load_Package_Decoc(): JsonResponse
    {
        $user = $this->sessionUser();
        if (! $user) {
            return $this->respond(['result' => 'NoLogin', 'info' => '', 'page' => '', 'message' => '로그인을 하셔야 합니다.']);
        }
        if ($user['mi_type'] != 'decoc') {
            return $this->respond(['result' => 'type111', 'info' => '', 'page' => '', 'message' => '권한이외의 접근입니다.']);
        }
        $page = $this->post('page', '1');
        // The package's receiver is the 탕전실's cf code (CI4 passed mi_code to a missing w_code column).
        $Rs = $this->orders->Load_Order_Package_Decoc($user['mi_cf']);
        if (fn_ArrayCnt($Rs) <= 0) {
            return $this->respond(['result' => 'ok', 'info' => '', 'page' => '', 'message' => '']);
        }
        $list = [];
        foreach ($Rs as $d) {
            $list[] = [
                'sn' => $d['sn'], 'pcode' => $d['pcode'], 'mi_code' => $d['mi_code'], 'mi_name' => $d['mi_name'],
                't_cnt' => $d['t_cnt'], 't_weight' => $d['t_weight'], 'delitype' => $d['delitype'], 'delicode' => $d['delicode'],
                'delidate' => $d['delidate'], 'p_type' => $d['p_type'], 'pa_regdate' => fn_Short_Date($d['pa_regdate']),
            ];
        }
        return $this->respond(['result' => 'ok', 'info' => $list, 'page' => ($page + 1), 'message' => '']);
    }

    /** Lines of one package (decoc). No ownership check on pcode (CI4). */
    public function Load_Package_Decoc_List(): JsonResponse
    {
        $user = $this->sessionUser();
        if (! $user) {
            return $this->noLogin();
        }
        if ($user['mi_type'] != AUTH_DECOC) {
            return $this->out('type111', '', '권한이외의 접근입니다.');
        }
        $page = $this->post('page', '1');
        $pcode = $this->post('pcode', '1'); // CI4 default '1', so its "pcode == ''" check never fires
        $Rs = $this->orders->Load_Order_Package_List($pcode);
        if (fn_ArrayCnt($Rs) <= 0) {
            return $this->out('ok', '', '');
        }
        $list = [];
        foreach ($Rs as $d) {
            $list[] = [
                'sn' => $d['sn'], 'pa_code' => $d['pa_code'], 'fk_pcode' => $d['fk_pcode'], 'fk_hncode' => $d['fk_hncode'],
                'hn_name' => $d['hn_name'], 't1_value' => $d['t1_value'], 't2_value' => $d['t2_value'], 't_cnt' => $d['t_cnt'],
                't_weight' => $d['t_weight'], 'delidate' => fn_Short_Date($d['delidate']), 'pa_regdate' => fn_Short_Date($d['pa_regdate']),
            ];
        }
        return $this->out('ok', ['page' => ($page + 1), 'list' => $list], '');
    }

    /**
     * Put order lines into shipping packages (pharm). CI4 bug (§6-29): calls
     * Load_Package_Goods_Active(['w_code', 'p_type']) but that method reads mi_code/cfcode ->
     * undefined index -> 500 on the first line, before any write. Same point here, error
     * response instead (§1-2). Response: result + message.
     */
    public function Ship_Step(): JsonResponse
    {
        $user = $this->sessionUser();
        if (! $user) {
            return $this->respond(['result' => 'NoLogin', 'message' => '로그인을 하셔야 합니다.']);
        }
        if ($user['mi_type'] != AUTH_PHARM) {
            return $this->respond(['result' => 'type111', 'message' => '권한이외의 접근입니다.']);
        }
        $key = $this->post('key');
        if ($key == '') {
            return $this->respond(['result' => 'type112', 'message' => '출하처리 할 목록을 확인하세요.']);
        }
        $Rs = $this->orders->Load_Order_Goods_IN(explode(',', $key));
        if (fn_ArrayCnt($Rs) <= 0) {
            return $this->respond(['result' => 'type113', 'message' => '출하 항목 정보 로드에 실패하였습니다.']);
        }
        // CI4: Load_Package_Goods_Active(['w_code' => .., 'p_type' => 0]) -> undefined 'mi_code' -> 500 (§6-29)
        return $this->respond(['result' => 'error', 'message' => '출하 처리에 실패하였습니다.']);
    }

    /** Pharm order lines, 50 per page (step is read but not used — commented out in Order_m). */
    public function Load_Order_Pharm(): JsonResponse
    {
        $user = $this->sessionUser();
        if (! $user) {
            return $this->noLogin();
        }
        if ($user['mi_type'] != AUTH_PHARM) {
            return $this->out('type111', '', '권한이외의 접근입니다.');
        }
        $page = $this->post('page', 1);
        $limit = 50;
        $Rs = $this->orders->Load_Order_Goods_Pharm_Page([
            'step' => $this->post('step', 2),
            'micode' => $user['mi_code'],
            'offset' => $limit * ($page - 1),
            'limit' => $limit,
        ]);
        if (fn_ArrayCnt($Rs) <= 0) {
            return $this->out('ok', '', '주문정보 없습니다.');
        }
        $list = [];
        foreach ($Rs as $f) {
            $list[] = [
                'sn' => $f['sn'], 'gd_code' => $f['gd_code'], 'od_code' => $f['fk_odcode'], 'hncode' => $f['fk_hncode'],
                'gd_price' => $f['gd_price'], 'gd_pType' => $f['gd_pType'], 'gd_period' => $f['gd_period'], 'gd_cnt' => $f['gd_cnt'],
                'gd_status' => $f['gd_status'], 'gd_rPrice' => $f['gd_rPrice'], 'gd_delidate' => $f['gd_delidate'],
                'hn_name' => $f['hn_name'], 'mi_name' => $f['mi_name'], 'n_key' => $f['n_key'], 'n_value' => $f['n_value'],
                't1code' => $f['fk_t1code'], 't1_value' => $f['t1_value'], 't2code' => $f['fk_t2code'], 't2_value' => $f['t2_value'],
                'w_name' => $f['w_name'], 'w_value' => $f['w_value'], 'fname' => $this->Product_FileInfo($f['fk_hncode']),
                'od_wname' => $f['od_wname'], 'oddate' => fn_Short_Date($f['od_regdate']),
            ];
        }
        return $this->out('ok', ['page' => ($page + 1), 'list' => $list], 'success');
    }

    /** Decoc receives an order line: djmedi "medicineinstock", then the line -> ORDER_DELIVERED. sn defaults to 1 (CI4). */
    public function Incoming_Do(): JsonResponse
    {
        $sn = $this->post('sn', 1);
        $user = $this->sessionUser();
        if (! $user) {
            return $this->noLogin();
        }
        if ($user['mi_type'] != AUTH_MASTER && $user['mi_type'] != AUTH_DECOC) {
            return $this->authFail();
        }
        $Rs = $this->orders->Load_Order_Goods($sn);
        if (fn_ArrayCnt($Rs) <= 0) {
            return $this->out('error', '', '존재하지 않는 주문입니다.');
        }
        $r = $Rs[0];
        $retVal = $this->djherb([
            'apiCode' => 'medicineinstock',
            'language' => 'kor',
            'cfcode' => $user['mi_cf'],
            'data' => [
                'wh_code' => $r['fk_hncode'],
                'wh_prcode' => $r['hn_number'],
                'wh_stock' => $r['mm_medicine'],
                'wh_nhisherb' => $r['fk_medicode'],
                'wh_nhiscode' => '',
                'wh_qty' => $r['gd_cnt'],
                'wh_price' => $r['gd_price'],
                'wh_expired' => fn_Short_Date($r['hn_sellEDate']),
                'wh_staff' => '',
                'wh_origin' => $r['n_value'],
                'wh_maker' => '디제이허브',
                'wh_memo' => '',
                'wh_mmorigin' => $r['n_key'],
                'wh_mmmaker' => $r['memaker'],
                'wh_notice' => '',
                'wh_date' => date('Y-m-d'),
            ],
        ]);
        if (empty($retVal)) {
            return $this->out('type102', '', '통신장애로 데이터로드에 실패하였습니다.<br>다시 시도 하여주세요.[Error101]');
        }
        if (($retVal['resultCode'] ?? null) != '200') {
            return $this->out('type103', '', '통신장애로 데이터로드에 실패하였습니다. <br>다시 시도 하여주세요.[Error102]');
        }
        $this->herbs->Update_Order_Step3($sn, ORDER_DELIVERED);

        return $this->out('ok', ['remain' => $retVal['data']['wh_remain']], '');
    }

    /** Decoc stock list from the djmedi API ("medicinelist"), 100 per page. */
    public function Load_DecocTotalStock(): JsonResponse
    {
        $page = $this->post('page', 1);
        $user = $this->sessionUser();
        if (! $user) {
            return $this->noLogin();
        }
        if ($user['mi_type'] != AUTH_MASTER && $user['mi_type'] != AUTH_DECOC) {
            return $this->authFail();
        }
        $limit = 100;
        $retVal = $this->djherb([
            'apiCode' => 'medicinelist',
            'language' => 'kor',
            'cfcode' => $user['mi_cf'],
            'pgnum' => ($page == 1) ? 0 : $limit * ($page - 1),
            'pgsize' => $limit,
            'data' => [
                'searchTxt' => $this->post('skey'),
                'searchType' => $this->post('stype', 0),
                'searchType1' => $this->post('snation', 0),
            ],
        ]);
        if (empty($retVal)) {
            return $this->out('type102', '', '통신장애로 데이터로드에 실패하였습니다.<br>다시 시도 하여주세요.[Error101]');
        }
        if (($retVal['resultCode'] ?? null) != '200') {
            return $this->out('type102', '', '통신장애로 데이터로드에 실패하였습니다. <br>다시 시도 하여주세요.[Error102]');
        }
        $list = [];
        if (fn_ArrayCnt($retVal['data']['list']) > 0) {
            foreach ($retVal['data']['list'] as $d) {
                $list[] = [
                    'mmCnt' => $d['mmCnt'],
                    'mmMedicine' => $d['mmMedicine'],
                    'mdCode' => $d['mdCode'],
                    'mdMedi' => $d['mdMedi'],
                    'mmTitle' => $d['mmTitle'],
                    'mmCapa' => $d['mmCapa'],
                    'mmStable' => $d['mmStable'],
                    'stock' => ($d['mmCapa'] > $d['mmStable']) ? 1 : 0,
                    'mmdelCnt' => 0,
                ];
            }
        }
        return $this->out('ok', ['list' => $list, 'page' => ($page + 1)], '');
    }
}
