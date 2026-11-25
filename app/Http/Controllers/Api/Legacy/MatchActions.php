<?php

namespace App\Http\Controllers\Api\Legacy;

use Illuminate\Http\JsonResponse;

/**
 * ApiController group E: matching products (herb_product) to decoc-room medicines
 * (djmedi mm_medicine) — herb_product_match. Several actions read the djmedi
 * "/manager/medicine/" list API (GET).
 *
 * Dev DB: v_product_info_all does not exist (§6-30), so everything that calls
 * Load_Product_Code / Load_Product_Match1 / Load_Product_mdMedi2 is a 500 there (both sides).
 */
trait MatchActions
{
    /** GET the djmedi manager API; null on connection/HTTP errors (CI4: 500) — §1-2. */
    protected function djmediGet(string $query): ?array
    {
        try {
            $ret = fn_CURL(fn_ENV_URL() . '/manager/medicine/?' . $query, 'get');
        } catch (\Throwable $e) {
            report($e);
            return null;
        }
        return is_array($ret) ? $ret : null;
    }

    /** Decoc medicines for one herb (no login check in CI4). Response key is 'list', not 'info'. */
    public function Load_OrginHerb(): JsonResponse
    {
        $cfcode = $this->post('cfcode');
        $medicode = $this->post('medicode');
        if ($medicode == '' || $cfcode == '') {
            return $this->respond(['result' => 'type101', 'list' => '', 'message' => '잘못된 접근입니다.']);
        }
        $retVal = $this->djmediGet("apiCode=medicinelist&reData=admmedilist2&language=kor&ckCfcode={$cfcode}&mediherb={$medicode}");
        if (empty($retVal)) {
            return $this->respond(['result' => 'type102', 'list' => '', 'message' => '통신장애로 데이터로드에 실패하였습니다. 다시 시도 하여주세요.[Error101]']);
        }
        if ($retVal['resultCode'] == '200') {
            return $this->respond(['result' => 'ok', 'list' => $retVal['list'], 'message' => '']);
        }
        return $this->respond(['result' => 'type103', 'list' => '', 'message' => '통신장애로 데이터로드에 실패하였습니다. 다시 시도 하여주세요.[Error102]']);
    }

    /** Product name + decoc medicines for its herb (any logged-in role). */
    public function Load_Match_Data(): JsonResponse
    {
        $user = $this->sessionUser();
        if (! $user) {
            return $this->noLogin();
        }
        $Rs = $this->herbs->Load_Medicine_info($this->post('hncode'));
        if (fn_ArrayCnt($Rs) <= 0) {
            return $this->out('type2', '', '검색되지 않는 약재정보입니다.');
        }
        $retVal = $this->djmediGet("apiCode=medicinelist&reData=admmedilist2&language=kor&ckCfcode={$user['mi_cf']}&mediherb={$Rs[0]['fk_medicode']}");
        $data = [
            'mi_name' => $Rs[0]['mi_name'],
            'hn_name' => $Rs[0]['hn_name'],
            'list' => (! empty($retVal) && $retVal['resultCode'] == '200') ? $retVal['list'] : [],
        ];
        return $this->out('ok', $data, '');
    }

    /**
     * Master: match (typ 2) / unmatch a product. Response: result + message.
     * Dev schema (§6-30): herb_product_match has no hd_code/mm_title_kor/mm_origin_kor and
     * herb_product no fk_mmsn -> both branches 500 in CI4 and here (kept 1:1).
     */
    public function Match_Proc(): JsonResponse
    {
        $post = request()->post();
        if (empty($post)) {
            return $this->respond(['result' => 'type101', 'message' => '필수 입력값을 확인하여주세요.']);
        }
        $user = $this->sessionUser();
        if (! $user) {
            return $this->respond(['result' => 'NoLogin', 'message' => '로그인을 하셔야 합니다.']);
        }
        if ($user['mi_type'] != AUTH_MASTER) {
            return $this->respond(['result' => 'type101', 'message' => '권한이외의 접근입니다.']);
        }
        $hn_code = $post['hn_code'];
        $mi_code = $user['mi_code'];

        if ($post['typ'] == 2) {
            $fk_mmsn = $this->herbs->Insert_Product_Match([
                'hd_code' => $this->Make_Code(2),
                'fk_hncode' => $hn_code,
                'fk_micode' => $mi_code,
                'mm_medicine' => $this->blank($post['mm_medicine']),
                'mm_title_kor' => $this->blank($post['mm_title_kor']),
                'mm_origin_kor' => $this->blank($post['mm_origin_kor']),
                'mm_origin' => $this->blank($post['mm_origin']),
            ]);
            if ($fk_mmsn <= 0) {
                return $this->respond(['result' => 'type103', 'message' => '매칭 약재 등록에 실패 하였습니다.']);
            }
            if ($this->herbs->Update_Product_Info($hn_code, ['fk_mmsn' => $fk_mmsn]) <= 0) {
                return $this->respond(['result' => 'type104', 'message' => '매칭 약재 정보 업데이트에 실패 하였습니다.']);
            }
            $this->Log_Reg($mi_code, 'HerbMatch', '약재Matching|' . $hn_code . '|' . $post['mm_medicine']);
            return $this->respond(['result' => 'ok', 'message' => 'success']);
        }

        $Rs = $this->herbs->Load_Medicine_info($hn_code);
        if (fn_ArrayCnt($Rs) <= 0) {
            return $this->respond(['result' => 'type105', 'message' => '매칭 약재 정보 로드에 실패 하였습니다.']);
        }
        $fk_mmsn = $Rs[0]['fk_mmsn'];
        $mm_medicine = $Rs[0]['mm_medicine'];
        $this->herbs->Update_Product_Info($hn_code, ['fk_mmsn' => 0]);
        $this->herbs->Update_Product_Match($fk_mmsn, ['isDel' => 1]);
        $this->Log_Reg($mi_code, 'HerbUnMatch', '약재UnMatching|' . $hn_code . '|' . $mm_medicine);
        return $this->respond(['result' => 'ok', 'message' => 'success']);
    }

    /** Decoc's djmedi medicines (smart order list) + the match row of each. */
    public function Load_herb_Decoc(): JsonResponse
    {
        $user = $this->sessionUser();
        if (! $user) {
            // CI4: sets $info but returns $data -> undefined -> 500 (§1-2)
            return $this->noLogin();
        }
        if ($user['mi_type'] != AUTH_DECOC && $user['mi_type'] != AUTH_MASTER) {
            return $this->out('type101', '', '권한이외의 접근입니다.');
        }
        $page = $this->post('page', 1);
        $maxcnt = $this->post('maxcnt', 100);
        $retVal = $this->djmediGet("apiCode=medicineclientlist&language=kor&ckCfcode={$user['mi_cf']}&ckStaffid=afsafd&v=1747622142118&page={$page}&psize={$maxcnt}&searchTxt=&searchStatus=undefined&searchmedicinetype=undefined&reData=smartorder");
        $list = [];
        if (! empty($retVal)) {
            foreach ($retVal['list'] as $d) {
                $info1 = $this->herbs->Decoc_Match_Load($user['mi_code'], $d['mm_medicine']);
                $list[] = [
                    'mdMediName' => $d['mdMediName'],
                    'md_maker' => $d['md_maker'],
                    'md_code' => $d['md_code'],
                    'md_medi' => $d['md_medi'],
                    'boxcnt' => $d['boxcnt'],
                    'mm_stable' => $d['mm_stable'],
                    'md_title_kor' => $d['md_title_kor'],
                    'mm_title_kor' => $d['mm_title_kor'],
                    'mm_medicine' => $d['mm_medicine'],
                    'mm_origin' => $d['mm_origin'],
                    'match_sn' => (fn_ArrayCnt($info1) > 0) ? $info1[0]['sn'] : '',
                ];
            }
        }
        return $this->out('ok', ['page' => ($page + 1), 'list' => $list], 'success');
    }

    /** Master: djmedi medicines of a decoc room for one herb/origin + match count each. */
    public function Load_Decoc_Herb_List(): JsonResponse
    {
        $medicode = $this->post('medicode');
        $cfcode = $this->post('cfcode');
        $orgin = $this->post('orgin');
        if ($medicode == '' || $cfcode == '' || $orgin == '') {
            return $this->out('type101', '', '잘못된 접근입니다.');
        }
        $user = $this->sessionUser();
        if (! $user) {
            return $this->noLogin();
        }
        if ($user['mi_type'] != AUTH_MASTER) {
            return $this->out('type111', '', '권한이외의 접근입니다.');
        }
        $retVal = $this->djmediGet("apiCode=medicineclientlist&language=kor&ckCfcode={$cfcode}&medicode={$medicode}&mmorigin={$orgin}&reData=smartorder");
        if (empty($retVal)) {
            return $this->out('type102', '', '통신장애로 데이터로드에 실패하였습니다.<br>다시 시도 하여주세요.[Error101]');
        }
        if ($retVal['resultCode'] != '200') {
            // CI4: no branch -> undefined $result -> 500 (§1-2)
            return $this->out('type103', '', '통신장애로 데이터로드에 실패하였습니다.<br>다시 시도 하여주세요.[Error102]');
        }
        $list = [];
        foreach ($retVal['list'] as $d) {
            $list[] = [
                'mm_seq' => $d['mm_seq'],
                'mdMedi' => $d['mdMedi'],
                'md_code' => $d['md_code'],
                'mdMediName' => $d['mdMediName'],
                'mm_medicine' => $d['mm_medicine'],
                'md_title_kor' => $d['md_title_kor'],
                'md_maker' => $d['md_maker'],
                'mm_origin' => $d['mm_origin'],
                'm_cnt' => $this->herbs->Cnt_Product_Match($d['mdMedi'], $cfcode, $d['mm_medicine']),
            ];
        }
        return $this->out('ok', ['list' => $list], '');
    }

    /** Master: products matched to a decoc medicine (list1) and candidates (list2). */
    public function Load_Decoc_Match_Info(): JsonResponse
    {
        $user = $this->sessionUser();
        if (! $user) {
            return $this->noLogin();
        }
        if ($user['mi_type'] != AUTH_MASTER) {
            return $this->out('type111', '', '권한이외의 접근입니다.');
        }
        $cfcode = $this->post('cf');
        $mdMedi = $this->post('mdMedi');
        $mm_medicine = $this->post('mmcode');
        if ($cfcode == '' && $mdMedi == '' && $mm_medicine == '') {
            return $this->out('type101', '', '잘못된 접근입니다.');
        }
        $list1 = [];
        $not_in = [];
        $dRs = $this->herbs->Load_Product_Match1($mm_medicine, $cfcode, ['a.sn', 'b.hn_code', 'b.mi_name', 'b.hn_name', 'b.n_value', 'b.w_name', 'b.t1_value', 'b.t2_value']);
        foreach ($dRs as $d) {
            $list1[] = [
                'sn' => $d['sn'], 'hn_code' => $d['hn_code'], 'mi_name' => $d['mi_name'], 'hn_name' => $d['hn_name'],
                'n_value' => $d['n_value'], 'w_name' => $d['w_name'], 't1_value' => $d['t1_value'], 't2_value' => $d['t2_value'],
            ];
            $not_in[] = $d['hn_code'];
        }
        $list2 = [];
        foreach ($this->herbs->Load_Product_mdMedi2($mdMedi, $this->post('nation'), $not_in) as $c) {
            $list2[] = [
                'sn' => $c['sn'], 'hn_code' => $c['hn_code'], 'hn_name' => $c['hn_name'], 'fk_micode' => $c['fk_micode'],
                'fk_medicode' => $c['fk_medicode'], 'fk_mdcode' => $c['fk_mdcode'], 'n_value' => $c['n_value'],
                'mi_name' => $c['mi_name'], 'w_name' => $c['w_name'], 't1_value' => $c['t1_value'], 't2_value' => $c['t2_value'],
            ];
        }
        return $this->out('ok', ['list1' => $list1, 'list2' => $list2], '');
    }

    /** Decoc/master: own matches of a product (list1) + unmatched djmedi medicines (list2). */
    public function Load_Decoc_Match_Info2(): JsonResponse
    {
        $user = $this->sessionUser();
        $empty = fn ($result, $message) => $this->out($result, ['list1' => [], 'list2' => []], $message);
        if (! $user) {
            return $empty('NoLogin', '로그인을 하셔야 합니다.');
        }
        if ($user['mi_type'] == AUTH_PHARM) {
            return $empty('error', '권한이외의 접근입니다.');
        }
        $hncode = $this->post('code');
        if ($hncode == '') {
            return $empty('error', '잘못된 접근입니다.');
        }
        $Rs = $this->herbs->Load_Product_Code($hncode);
        if (fn_ArrayCnt($Rs) <= 0) {
            return $empty('error', '존재하지 않는 약재입니다.');
        }
        $medicode = $Rs[0]['fk_medicode'];
        $mediorgin = $Rs[0]['fk_ncode'];
        $cf = $user['mi_cf'];

        $list1 = [];
        $mmMedicineList = [];
        foreach ($this->herbs->Load_Product_MatchedForPharm($hncode, $cf) as $d) {
            $list1[] = [
                'sn' => $d['sn'], 'mm_medicine' => $d['mm_medicine'], 'fk_mdMedi' => $d['fk_mdMedi'],
                'md_title_kor' => $d['md_title_kor'], 'mm_origin' => $d['mm_origin'], 'md_maker' => $d['md_maker'],
            ];
            $mmMedicineList[] = $d['mm_medicine'];
        }

        $retVal = $this->djmediGet("apiCode=medicineclientlist&language=kor&ckCfcode={$cf}&medicode={$medicode}&mmorigin={$mediorgin}&reData=smartorder");
        if (empty($retVal)) {
            return $empty('type102', '통신장애로 데이터로드에 실패하였습니다.<br>다시 시도 하여주세요.[Error101]');
        }
        if ($retVal['resultCode'] != '200') {
            // CI4: undefined $result/$list2 -> 500 (§1-2)
            return $empty('type103', '통신장애로 데이터로드에 실패하였습니다.<br>다시 시도 하여주세요.[Error102]');
        }
        $list2 = [];
        foreach ($retVal['list'] as $d) {
            if (! in_array($d['mm_medicine'], $mmMedicineList)) {
                $list2[] = [
                    'mm_seq' => $d['mm_seq'], 'mdMedi' => $d['mdMedi'], 'md_code' => $d['md_code'], 'mdMediName' => $d['mdMediName'],
                    'mm_medicine' => $d['mm_medicine'], 'md_title_kor' => $d['md_title_kor'], 'md_maker' => $d['md_maker'],
                    'mm_origin' => $d['mm_origin'],
                ];
            }
        }
        return $this->out('ok', ['list1' => $list1, 'list2' => $list2], '');
    }

    /** Master: match products (data1 = hn_code[]) to one decoc medicine. Returns the new match count. */
    public function Insert_Match_Data(): JsonResponse
    {
        $user = $this->sessionUser();
        if (! $user) {
            return $this->noLogin();
        }
        if ($user['mi_type'] != AUTH_MASTER) {
            return $this->out('type111', '', '권한이외의 접근입니다.');
        }
        $d_arr = fn_IsEmpty(request()->post('data1')) ? [] : request()->post('data1');
        $cfcode = $this->post('cfcode');
        $mdMedi = $this->post('mdMedi');
        $f = [];
        foreach (['mm_medicine', 'mm_origin', 'md_title_kor', 'md_maker', 'mm_stock'] as $k) {
            $f[$k] = $this->post($k);
        }
        if (fn_ArrayCnt($d_arr) <= 0 || $mdMedi == '' || $cfcode == '' || $f['mm_medicine'] == '' || $f['mm_origin'] == '' || $f['md_title_kor'] == '' || $f['md_maker'] == '') {
            return $this->out('type113', '', '잘못된 접근입니다.');
        }
        $param = [];
        foreach (array_values($d_arr) as $hncode) {
            $cRs = $this->herbs->Load_Product_Code($hncode);
            if (fn_ArrayCnt($cRs) > 0) {
                $param[] = [
                    'fk_hncode' => $hncode,
                    'fk_cfcode' => $cfcode,
                    'fk_micode' => $cRs[0]['fk_micode'],
                    'fk_mdMedi' => $mdMedi,
                    'fk_mdcode' => $cRs[0]['fk_mdcode'],
                ] + $f;
            }
        }
        if (fn_ArrayCnt($param) > 0) {
            $this->herbs->Insert_Product_Matches($param);
        }
        return $this->out('ok', ['Match' => $this->herbs->Cnt_Product_Match($mdMedi, $cfcode, $f['mm_medicine'])], '');
    }

    /** Decoc/master: match one product (code) to djmedi medicines (str = JSON list) for the own cfcode. */
    public function Insert_Match_Data2(): JsonResponse
    {
        $user = $this->sessionUser();
        if (! $user) {
            return $this->noLogin();
        }
        if ($user['mi_type'] == AUTH_PHARM) {
            return $this->out('type111', '', '권한이외의 접근입니다.');
        }
        $hncode = $this->post('code');
        $stock = $this->post('stock');
        $str = $this->post('str');
        if ($str == '') {
            return $this->out('error', '', '잘못된 접근입니다.');
        }
        $d_arr = json_decode($str, true);
        $cRs = $this->herbs->Load_Product_Code($hncode);
        if (fn_ArrayCnt($cRs) <= 0) {
            return $this->out('error', '', '존재하지 않는 약재입니다.');
        }
        $param = [];
        foreach ($d_arr as $d) {
            $param[] = [
                'fk_hncode' => $hncode,
                'fk_cfcode' => $user['mi_cf'],
                'fk_micode' => $cRs[0]['fk_micode'],
                'fk_mdMedi' => $d['mdMedi'],
                'fk_mdcode' => $d['md_code'],
                'mm_medicine' => $d['mm_medicine'],
                'mm_origin' => $d['mm_origin'],
                'md_title_kor' => $d['md_title_kor'],
                'md_maker' => $d['md_maker'],
                'mm_stock' => $stock,
            ];
        }
        if (fn_ArrayCnt($param) > 0) {
            $this->herbs->Insert_Product_Matches($param);
        }
        return $this->out('ok', ['Match' => $this->herbs->Cnt_Product_Match2($hncode, $user['mi_cf'])], '');
    }

    /** Master: delete matches (data1 = sn[]) of one decoc medicine. */
    public function Del_Match_Data(): JsonResponse
    {
        $user = $this->sessionUser();
        if (! $user) {
            return $this->noLogin();
        }
        if ($user['mi_type'] != AUTH_MASTER) {
            return $this->out('type111', '', '권한이외의 접근입니다.');
        }
        $sn_arr = fn_IsEmpty(request()->post('data1')) ? [] : request()->post('data1');
        $cfcode = $this->post('cfcode');
        $mdMedi = $this->post('mdMedi');
        if (fn_ArrayCnt($sn_arr) <= 0 || $mdMedi == '' || $cfcode == '') {
            return $this->out('type113', '', '잘못된 접근입니다.');
        }
        $this->herbs->Delete_Product_Matches($cfcode, $mdMedi, $sn_arr);
        return $this->out('ok', ['Match' => $this->herbs->Cnt_Product_Match($mdMedi, $cfcode, $this->post('mmMedi'))], '');
    }

    /** Decoc/master: delete own matches (str = JSON [{sn}]) of one product. */
    public function Del_Match_Data2(): JsonResponse
    {
        $user = $this->sessionUser();
        if (! $user) {
            return $this->noLogin();
        }
        if ($user['mi_type'] == AUTH_PHARM) {
            return $this->out('type111', '', '권한이외의 접근입니다.');
        }
        $hncode = $this->post('code');
        $str = $this->post('str');
        if ($str == '') {
            return $this->out('type113', '', '잘못된 접근입니다.');
        }
        $this->herbs->Delete_Product_Matches2($user['mi_cf'], array_column(json_decode($str, true), 'sn'));
        return $this->out('ok', ['Match' => $this->herbs->Cnt_Product_Match2($hncode, $user['mi_cf'])], '');
    }
}
