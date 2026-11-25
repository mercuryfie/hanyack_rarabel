<?php

namespace App\Http\Controllers\Api\Legacy;

use App\DTOs\ResultDTO;
use Illuminate\Http\JsonResponse;

/**
 * ApiController group G: smart order product lists with decoc-room stock from the djmedi
 * "medicinestock" API. (Api/Load_DecocHerbList and Api/Load_herbList are CI4 404s.)
 * Lists read v_product_info_all, which is missing on the dev DB (§6-30).
 */
trait SmartOrderActions
{
    /**
     * Fill stock columns of matched rows from djmedi "medicinestock" (CI4 code kept as is:
     * an unknown code makes array_search() return false, i.e. row 0 — §6-32).
     */
    private function mergeDecocStock(array $dataarr, array $location, string $cfCode, string $mmMedi): array
    {
        $retVal = $this->djmediGet("apiCode=medicinestock&language=kor&ckCfcode={$cfCode}&mmMedicine={$mmMedi}");
        if (! empty($retVal)) {
            foreach ($retVal['list'] as $d) {
                $index = array_search($d[0], array_column($location, 'code'));
                $loca = $location[(int) $index]['location'];
                $r_stock = $location[(int) $index]['r_stock'];
                $dataarr[$loca]['stock'] = number_format((float) $d[2]);
                $dataarr[$loca]['common_stock'] = number_format((float) $d[1]);
                $dataarr[$loca]['month_stock'] = number_format((float) $d[3]);
                $dataarr[$loca]['recommand_stock'] = number_format((float) $r_stock);
            }
        }
        return $dataarr;
    }

    /** Products on sale (mainList_Do.js), 50 per page; with skey: all matches, sorted by stock. */
    public function Load_Sale_Herb(): JsonResponse
    {
        $user = $this->sessionUser();
        if (! $user) {
            return $this->noLogin();
        }
        if ($user['mi_type'] == AUTH_PHARM) {
            return $this->authFail();
        }
        if ($user['mi_type'] != AUTH_DECOC && $user['mi_type'] != AUTH_MASTER) {
            abort(500); // CI4: no branch -> undefined $result (unreachable behind role:master,pharm,decoc)
        }
        $sKey = $this->post('skey');
        $page = $this->post('page', 1);
        $cfCode = (string) $user['mi_cf'];
        $limit = 50;
        $param = [
            'skey' => $sKey,
            'micode' => $this->post('pharm'),
            'ptyp' => $this->post('ptyp'),
            'limit' => $limit,
            'offset' => ($sKey == '') ? $limit * ($page - 1) : '',
        ];
        $Rs = $this->herbs->Load_Product_Page_Sale($param);
        if (fn_ArrayCnt($Rs) <= 0) {
            return $this->out('ok', ['tCnt' => $this->herbs->Cnt_Product_Page_Sale($param)], 'Empty');
        }

        $dataarr = [];
        $loadstock = [];
        $location = [];
        foreach (array_values($Rs) as $i => $d) {
            $t = [
                'sn' => $d['sn'], 'hn_ID' => $d['hn_ID'], 'hn_code' => $d['hn_code'], 'fk_mdcode' => $d['fk_mdcode'],
                'fk_mdname' => $d['fk_mdname'], 'fk_medicode' => $d['fk_medicode'], 'fk_micode' => $d['fk_micode'],
                'mi_name' => $d['mi_name'], 'fk_ncode' => $d['fk_ncode'], 'n_value' => $d['n_value'],
                'fk_t1code' => $d['fk_t1code'], 't1_value' => ($d['fk_t1code'] == '0') ? '' : $d['t1_value'],
                'fk_t2code' => $d['fk_t2code'], 't2_value' => $d['t2_value'],
                'opt_str' => $this->Product_Option_str($d['t1_value'], $d['t2_value']),
                'fk_wcode' => $d['fk_wcode'], 'w_value' => $d['w_value'], 'w_name' => $d['w_name'], 'hn_name' => $d['hn_name'],
                'hn_sale' => $d['hn_sale'], 'hn_MakeDate' => fn_Short_Date($d['hn_MakeDate']),
                'hn_sellSDate' => fn_Short_Date($d['hn_sellSDate']), 'hn_sellEDate' => fn_Short_Date($d['hn_sellEDate']),
                'hn_tax' => $d['hn_tax'], 'hn_desc' => $d['hn_desc'], 'hn_isSell' => $d['hn_isSell'],
                'hn_isok' => $d['hn_isok'], 'hn_regdate' => $d['hn_regdate'], 'fname' => $d['thumnail'],
                'hn_gPrice' => $d['hn_gPrice'], 'hn_pPrice' => $d['hn_pPrice'], 'hn_method' => $d['hn_method'],
                'hn_period' => $d['hn_period'], 'hn_boxCnt' => $d['hn_boxCnt'],
                // CI4 passes mi_code as the cfcode argument (likes are stored per cfcode) — kept
                'hn_like' => $this->herbs->Cnt_Product_Like($d['hn_code'], $user['mi_code']),
                'LowCnt' => $this->LowPrice($d['fk_medicode'], $d['hn_gPrice'], $d['hn_method']),
            ];
            $cRs = $this->herbs->Load_Product_MatchedForPharm($d['hn_code'], $cfCode);
            if (fn_ArrayCnt($cRs) > 0) {
                $t += ['isMatch' => 1, 'mm_medicine' => $cRs[0]['mm_medicine'], 'stock' => '-', 'common_stock' => '-', 'month_stock' => '-', 'recommand_stock' => '-'];
                if (! in_array($cRs[0]['mm_medicine'], $loadstock)) {
                    $loadstock[] = $cRs[0]['mm_medicine'];
                }
                $location[] = ['code' => $cRs[0]['mm_medicine'], 'location' => $i, 'r_stock' => $cRs[0]['mm_stock']];
            } else {
                $t += ['isMatch' => 0, 'stock' => '', 'common_stock' => '', 'month_stock' => '', 'recommand_stock' => ''];
            }
            $dataarr[] = $t;
        }
        if (fn_ArrayCnt($loadstock) > 0) {
            $dataarr = $this->mergeDecocStock($dataarr, $location, $cfCode, implode(',', $loadstock));
        }
        $list = ($sKey != '') ? fn_ArrayMutiSorting($dataarr, 'stock', 'desc', 'hn_code', 'asc') : $dataarr;

        return $this->out('ok', ['page' => ($page + 1), 'list' => $list, 'tCnt' => $this->herbs->Cnt_Product_Page_Sale($param)], 'success');
    }

    /**
     * Decoc smart order (no JS caller). CI4 bug (§6-32): calls Herb_m::Load_Product_Matched,
     * which does not exist -> 500 as soon as the djmedi list has an item; and NoLogin returns
     * undefined $data -> 500. Both -> responses here (§1-2). An empty list is 'ok'.
     */
    public function Load_SmartOrderHerb(): JsonResponse
    {
        $user = $this->sessionUser();
        if (! $user) {
            return $this->noLogin();
        }
        if ($user['mi_type'] != AUTH_DECOC) {
            return $this->out('type101', '', '권한이외의 접근입니다.');
        }
        $page = $this->post('page', 1);
        $maxcnt = $this->post('maxcnt', 100);
        $cfCode = $this->Load_CfCode($user['mi_code']);
        $retVal = $this->djmediGet('apiCode=medicineclientlist&language=kor&ckCfcode=' . $cfCode . '&ckStaffid=afsafd&v=1747622142118&page=1&psize=' . $maxcnt . '&searchTxt=&searchStatus=undefined&searchmedicinetype=undefined&reData=smartorder');
        if (! empty($retVal) && fn_ArrayCnt($retVal['list']) > 0) {
            // CI4: $herb_m->Load_Product_Matched() -> undefined method -> 500 (§6-32)
            return $this->out('error', '', '약재 정보를 불러오지 못했습니다.');
        }
        return $this->out('ok', ['page' => ($page + 1), 'list' => []], 'success');
    }

    /** Smart order list (smartOrder_Do.js) — new style: params + token, ResultDTO. Token failure is Error003 here (CI4). */
    public function Load_PharmHerbList(): JsonResponse
    {
        $session = $this->GetSessionData();
        if ($session['islogin'] == false) {
            return $this->respond(ResultDTO::fail('NoLogin', [], '로그인이 필요합니다.'));
        }
        if (! Check_Token($session)) {
            return $this->respond(ResultDTO::fail('Error003', [], '잘못된 토큰입니다.'));
        }
        if ($session['user']['mi_type'] === AUTH_PHARM) {
            return $this->respond(ResultDTO::fail('AUTH_FAIL', [], '접근 권한이 없습니다.'));
        }
        $mi_code = $session['user']['mi_code'];
        $p = request()->post('params') ?? [];
        $page = $p['page'] ?? 1;
        $limit = $p['rcnt'] ?? 30;
        $params = [
            'micode' => $mi_code,
            'search_title' => $p['title'] ?? '',
            'search_maker' => $p['maker'] ?? '',
            'searh_origin' => $p['origin'] ?? '',
            'sort_sell' => $p['sell'] ?? '',
            'offset' => $limit * ($page - 1),
            'limit' => $limit,
        ];
        $total = $this->herbs->GetMyDecocPharmListCount($params);
        $cRs = $this->herbs->GetMyDecocPharmList($params);
        if (count($cRs) <= 0) {
            return $this->respond(ResultDTO::fail('type1', [], '사용하실수 있는 약재가 없습니다.'));
        }

        $dataarr = [];
        $loadstock = '';
        $location = [];
        foreach (array_values($cRs) as $i => $d) {
            $price = $this->LoadPrice($d['hn_code']);
            $t = [
                'sn' => $d['sn'], 'hn_ID' => $d['hn_ID'], 'hn_code' => $d['hn_code'], 'fk_mdcode' => $d['fk_mdcode'],
                'fk_mdname' => $d['fk_mdname'], 'fk_medicode' => $d['fk_medicode'], 'fk_micode' => $d['fk_micode'],
                'mi_name' => $d['mi_name'], 'fk_ncode' => $d['fk_ncode'], 'n_value' => $d['n_value'],
                'fk_t1code' => $d['fk_t1code'], 't1_value' => ($d['fk_t1code'] == '0') ? '' : $d['t1_value'],
                'fk_t2code' => $d['fk_t2code'], 't2_value' => $d['t2_value'], 'fk_wcode' => $d['fk_wcode'],
                'w_value' => $d['w_value'], 'w_name' => $d['w_name'], 'hn_name' => $d['hn_name'],
                'hn_gPrice' => $price[0]['hn_gPrice'], 'hn_pPrice' => $price[0]['hn_pPrice'], 'hn_method' => $price[0]['hn_method'],
                'hn_sale' => $d['hn_sale'], 'hn_MakeDate' => fn_Short_Date($d['hn_MakeDate']),
                'hn_sellSDate' => fn_Short_Date($d['hn_sellSDate']), 'hn_sellEDate' => fn_Short_Date($d['hn_sellEDate']),
                'hn_tax' => $d['hn_tax'], 'hn_desc' => $d['hn_desc'], 'hn_isSell' => $d['hn_isSell'],
                'hn_isok' => $d['hn_isok'], 'hn_regdate' => $d['hn_regdate'],
            ];
            if ($this->herbs->Cnt_Product_MatchedForPharm($d['hn_code']) > 0) {
                $t += ['isMatch' => 1, 'mm_medicine' => $d['mm_medicine'], 'mm_title_kor' => $d['mm_title_kor'],
                    'stock' => '-', 'common_stock' => '-', 'month_stock' => '-', 'recommand_stock' => '-'];
                $loadstock = ($loadstock == '') ? $d['mm_medicine'] : $loadstock . ',' . $d['mm_medicine'];
                $location[] = ['code' => $d['mm_medicine'], 'location' => $i, 'r_stock' => $d['recommand_stock']];
            } else {
                $t += ['isMatch' => 0, 'stock' => '', 'common_stock' => '', 'month_stock' => '', 'recommand_stock' => ''];
            }
            $dataarr[] = $t;
        }
        if ($loadstock != '') {
            $dataarr = $this->mergeDecocStock($dataarr, $location, (string) $this->Load_CfCode($mi_code), $loadstock);
        }

        return $this->respond(ResultDTO::success([
            'page' => ($page + 1),
            'list' => $dataarr,
            'tcnt' => count($dataarr),
            'pageTotal' => $total,
        ]));
    }
}
