<?php

namespace App\Http\Controllers\Api;

use App\DTOs\ResultDTO;
use App\Http\Controllers\Controller;
use App\Repositories\HerbRepository;
use App\Repositories\OrderRepository;
use App\Services\OrderReturnService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Port of CI4 App\Controllers\ApiDecocController (decoction room: cart, orders, likes,
 * medicine stock & product matching).
 *
 * Every action: login -> Bearer token -> role master|decoc -> params, with the same
 * result codes as CI4 (NoLogin, Error001..). Not ported: Cancel_Order and Like_Do —
 * CI4 routed those URLs to ApiController, so these copies were never reachable.
 */
class ApiDecocController extends Controller
{
    public function __construct(
        private HerbRepository $herbs,
        private OrderRepository $orders,
    ) {
    }

    /* ======================= likes ======================= */

    public function Process_Herb_Like(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $param = [
            'fk_hncode' => $params['code'] ?? '',
            'cfcode' => $this->user()['mi_cf'],
            'ptype' => 1,
        ];
        $Cnt = ($params['act'] ?? 1) == 1
            ? $this->herbs->Insert_Product_Like($param)
            : $this->herbs->Delete_Product_Like($param);

        return $this->respond(ResultDTO::success(['ecnt' => $Cnt]));
    }

    /* ======================= orders ======================= */

    public function Delete_Decoc_Order(OrderReturnService $returns): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $sn = $params['sn'] ?? '';
        if (empty($sn)) {
            return $this->respond(ResultDTO::fail('Error004', [], '필수항목이 누락되었습니다.'));
        }
        $Rs = $this->orders->Load_Order_Goods($sn);
        // Fix (MIGRATION §6-4): a decoction room may only cancel its own order lines.
        if (empty($Rs) || ! $this->ownsCfcode($Rs[0]['cfcode'])) {
            return $this->respond(ResultDTO::fail('Error005', [], '존재하지 않는 주문 상품입니다.'));
        }

        // Fix (MIGRATION §6-1): CI4 passed ORDER_CANCEL ('6'), which CancelorReturn treats as
        // a full RETURN (rtyp 2). A cancel is process 5 -> rtyp 1.
        $ok = $returns->CancelorReturn([
            'cfcode' => $Rs[0]['cfcode'],
            'wicodde' => $Rs[0]['fk_micode'],
            'process' => OrderReturnService::PROCESS_CANCEL,
            'nowCnt' => $Rs[0]['gd_cnt'],
            'msg' => '탕전실 주문취소',
            'sn' => $sn,
        ]);
        if (! $ok) {
            return $this->respond(ResultDTO::fail('Error005', [], '취소처리에 실패 하였습니다.<br>다시 시도 하여주세요.'));
        }
        return $this->respond(ResultDTO::success(['ecnt' => 1]));
    }

    public function Load_Decoc_OrderList(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $cfcode = $this->user()['mi_cf'];
        $page = $params['page'] ?? 1;
        $searchName = $params['name'] ?? '';
        $datas = [
            'cfcode' => $cfcode,
            'name' => $searchName,
            // Order detail (Mydecoc/orderList/{odcode}): only this order of the user's company.
            'odcode' => (string) ($params['odcode'] ?? ''),
            'sdate' => $params['sdate'] ?? '',
            'edate' => $params['edate'] ?? '',
            'page' => $page,
            'pcnt' => $params['pcnt'] ?? '1',
        ];

        $distinct = [];
        if (! empty($searchName)) {
            $distinct = array_column($this->orders->Distinct_Order_Decoc($datas), 'fk_odcode');
            if (empty($distinct)) {
                return $this->respond(ResultDTO::success(['list' => [], 'tcnt' => 0, 'nPage' => 1, 'totalRs' => 0]));
            }
        }

        $totalRs = $this->orders->Cnt_Order_Decoc_All($datas, $distinct);
        $list = [];
        foreach ($this->orders->Load_Order_Decoc_All($datas, $distinct) as $d) {
            $goods = $this->orders->Load_Order_Decoc_Goods($cfcode, $d['od_code']);
            if (empty($goods)) {
                continue;
            }
            $t_data = [];
            foreach ($goods as $f) {
                $t_data[] = [
                    'sn' => $f['primarysn'],
                    'hncode' => $f['hn_code'],
                    'fk_mdname' => $f['fk_mdname'],
                    'gd_cnt' => $f['gd_cnt'],
                    'gd_price' => $f['gd_price'],
                    'gd_rPrice' => $f['gd_rPrice'],
                    'gd_status' => $f['gd_status'],
                    'gd_delidate' => $f['gd_delidate'],
                    'hn_package_type' => $f['hn_package_type'],
                    'hn_package_cnt' => $f['hn_package_cnt'],
                    'delicode' => $f['delicode'],
                    'delitype' => $f['delitype'],
                    'hn_name' => $f['hn_name'],
                    'mi_name' => $f['mi_name'],
                    'n_value' => $f['n_value'],
                    't1_value' => $f['t1_name'],
                    't2_value' => $f['t2_name'],
                    'option_str' => $this->Product_Option_str($f['t1_name'], $f['t2_name']),
                    'w_name' => $f['w_name'],
                    'fname' => $f['thumnail'],
                    'od_regdate' => $f['od_regdate'],
                    'diff' => fn_toDaysDiffUp($f['od_regdate'], 4),
                    'diff2' => fn_IsEmpty($f['gd_delicomplete']) ? '' : fn_toDaysDiffUp($f['gd_delicomplete'], 7),
                    'match' => $this->orders->Load_Decoc_Goods_Match($f['hn_code'], $cfcode),
                ];
            }
            $list[] = [
                'od_code' => $d['od_code'],
                'od_cfcode' => $d['od_cfcode'],
                'mi_name' => $d['mi_name'],
                'mi_email' => $d['mi_busiemail'],
                'mi_address' => $d['mi_busiaddr'],
                'od_price' => $d['od_price'],
                'regidate' => fn_Short_Date($d['od_regdate']),
                'goods' => $t_data,
            ];
        }

        return $this->respond(ResultDTO::success([
            'list' => $list,
            'tcnt' => count($list),
            'nPage' => $page + 1,
            'totalRs' => $totalRs,
        ]));
    }

    /** Route: Api/Add_Decoc_OrderByList */
    public function Add_Decoc_SingleOrder(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $hInfo = $this->herbs->Load_Pharm_Info($params['code'] ?? '');
        if (empty($hInfo)) {
            return $this->respond(ResultDTO::fail('Error004', [], '존재하지 않는 악재정보입니다.'));
        }
        $cfcode = $this->user()['mi_cf'];
        $od_code = $this->Make_Code(3);
        $line = $this->orderLine($hInfo[0], $params['cnt'] ?? 0);

        // CI4 inserted goods and order in separate transactions; one transaction here.
        $effect_order = DB::transaction(function () use ($line, $od_code, $cfcode, $params, $hInfo) {
            $this->herbs->Insert_Order_Single_Goods([
                'gd_code' => $this->Make_Code(4),
                'fk_odcode' => $od_code,
                'fk_cfcode' => $cfcode,
                'fk_hncode' => $params['code'],
                'fk_hpcode' => $hInfo[0]['hp_code'],
                'gd_price' => $line['price'],
                'gd_cnt' => $line['cnt'],
                'gd_rPrice' => $hInfo[0]['price'],
                'gd_delidate' => $params['delidate'] ?? fn_AddDay(3, 1),
            ]);
            return $this->herbs->Insert_Order(['od_cfcode' => $cfcode, 'od_code' => $od_code, 'od_price' => $line['price']]);
        });

        return $this->respond(ResultDTO::success(['ecnt' => $effect_order]));
    }

    public function Add_Decoc_OrderByCart(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $cfcode = $this->user()['mi_cf'];
        $od_code = $this->Make_Code(3);

        $cartArr = DB::transaction(function () use ($params, $cfcode, $od_code) {
            $cartArr = [];
            $allPrice = 0;
            foreach ($params as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $hInfo = $this->herbs->Load_Pharm_Info($item['code'] ?? '');
                if (empty($hInfo)) {
                    continue;
                }
                $line = $this->orderLine($hInfo[0], $item['cnt'] ?? 0);
                $allPrice += $line['price'];

                $goodsId = $this->herbs->Insert_Order_Single_Goods([
                    'gd_code' => $this->Make_Code(4),
                    'fk_odcode' => $od_code,
                    'fk_cfcode' => $cfcode,
                    'fk_hncode' => $item['code'],
                    'fk_hpcode' => $hInfo[0]['hp_code'],
                    'gd_price' => $line['price'],
                    'gd_cnt' => $line['cnt'],
                    'gd_rPrice' => $hInfo[0]['price'],
                    'gd_delidate' => $item['delidate'] ?? null,
                ]);
                if ($goodsId > 0) {
                    $this->herbs->Delete_Cart($item['cartsn']);
                    $cartArr[] = $item['cartsn'];
                }
            }
            if (! empty($cartArr)) {
                $this->herbs->Insert_Order(['od_cfcode' => $cfcode, 'od_code' => $od_code, 'od_price' => $allPrice]);
            }
            return $cartArr;
        });

        return $this->respond(ResultDTO::success(['list' => $cartArr, 'tcnt' => count($cartArr)]));
    }

    /* ======================= cart ======================= */

    public function Del_Decoc_Cart(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $cartSn = $params['sn'] ?? '';
        if (empty($cartSn)) {
            return $this->respond(ResultDTO::fail('Error004', [], '필수항목이 누락되었습니다.'));
        }
        $result = $this->herbs->Delete_Cart($cartSn);
        if ($result <= 0) {
            return $this->respond(ResultDTO::fail('Error004', [], '삭제에 실패하였습니다.\n다시 시도하여주세요.'));
        }
        return $this->respond(ResultDTO::success(['ecnt' => $result]));
    }

    /** Cart grouped by maker. (No params needed: CI4 did not read them here.) */
    public function Load_Decoc_Cart(): JsonResponse
    {
        if ($fail = $this->guard($params, requireParams: false)) {
            return $fail;
        }
        $cfcode = $this->user()['mi_cf'];
        $data = [];
        foreach ($this->herbs->distinct_Cart($cfcode) as $d) {
            $rows = $this->herbs->Load_Cart_InfoByMaker($cfcode, $d['maker']);
            if (empty($rows)) {
                continue;
            }
            $m_arr = [];
            foreach ($rows as $s) {
                $m_arr[] = [
                    'sn' => $s['sn'],
                    'hnname' => $s['hn_name'],
                    'cfcode' => $s['cfcode'],
                    'macode' => $s['fk_macode'],
                    'maname' => $s['ma_name'],
                    'hncode' => $s['fk_hncode'],
                    'ptype' => $s['ct_pType'],
                    't_cnt' => $s['ct_cnt'],
                    'hn_package_type' => $s['hn_package_type'],
                    'hn_package_cnt' => $s['hn_package_cnt'],
                    't_gPrice' => $s['ct_gPrice'],
                    't_tPrice' => $s['ct_tPrice'],
                    'period' => $s['ct_pType'],
                    'regdate' => fn_Short_Date($s['ct_period']),
                    'hn_option' => $this->Product_Option_str($s['t1_name'], $s['t2_name']),
                    'w_name' => $s['w_name'],
                    'w_value' => $s['w_value'],
                    'n_value' => $s['n_value'],
                    't1_value' => $s['t1_name'],
                    't2_value' => $s['t2_name'],
                    'thumnail' => $s['thumnail'],
                    'LowCnt' => $this->LowPrice($s['fk_medicode'], $s['ct_gPrice'], $s['ct_pType']),
                ];
            }
            $last = end($rows);
            $data[] = [
                'maname' => $last['ma_name'],
                'macode' => $last['fk_macode'],
                'Cnt' => count($m_arr),
                'list' => $m_arr,
            ];
        }

        return $this->respond(ResultDTO::success(['list' => $data, 'tcnt' => count($data)]));
    }

    public function Add_Decoc_Cart(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $hncode = $params['code'] ?? '';
        $tcnt = $params['cnt'] ?? 0;
        if (empty($hncode)) {
            return $this->respond(ResultDTO::fail('Error004', [], '상품 코드가 누락되었습니다.'));
        }
        if (intval($tcnt) <= 0) {
            return $this->respond(ResultDTO::fail('Error005', [], '수량은 1개 이상이어야 합니다.'));
        }
        $hRs = $this->herbs->Load_Pharm_Info($hncode);
        if (empty($hRs)) {
            return $this->respond(ResultDTO::fail('Error006', [], '존재 하지 않는 약재입니다.'));
        }

        $cfcode = $this->Load_CfCode($this->user()['mi_code']);
        $unitPrice = $hRs[0]['price'];
        $orderCnt = $hRs[0]['hn_package_type'] == 1 ? $tcnt : ($tcnt * $hRs[0]['hn_package_cnt']);
        $totalPrice = $unitPrice * $orderCnt;

        $existing = $this->herbs->Load_Cart_InfoByHncode($cfcode, $hncode);
        if (empty($existing)) {
            $result = $this->herbs->Insert_Cart([
                'cfcode' => $cfcode,
                'fk_macode' => $hRs[0]['fk_micode'],
                'fk_hncode' => $hncode,
                'ct_pType' => 1,
                'ct_cnt' => $orderCnt,
                'ct_gPrice' => $unitPrice,
                'ct_tPrice' => $totalPrice,
                'ct_period' => 0,
            ]);
        } else {
            $result = $this->herbs->Update_Cart($existing[0]['sn'], [
                'ct_cnt' => $existing[0]['ct_cnt'] + $orderCnt,
                'ct_tPrice' => $existing[0]['ct_tPrice'] + $totalPrice,
            ]);
        }

        return $this->respond(ResultDTO::success(['ecnt' => $result]));
    }

    /* ======================= medicine stock & matching ======================= */

    /** Columns the stock screen (nsmartOrder_Do.js) edits via Update_Decoc_Info. */
    private const DECOC_INFO_COLUMNS = ['optimal_stock', 'is_manage'];

    /**
     * Updates herb_medicine_decoc row `sn`.
     * Fix (MIGRATION §6-3): CI4 wrote every posted param as a column (Make_Params) and did
     * not check ownership. Now only DECOC_INFO_COLUMNS, and a decoc account only touches
     * its own rows (another room's sn -> ecnt 0).
     */
    public function Update_Decoc_Info(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $sn = $params['sn'] ?? '';
        if (empty($sn)) {
            return $this->respond(ResultDTO::fail('Error004', [], '필수항목이 누락되었습니다.'));
        }
        $datas = $this->blankAll(array_intersect_key($params, array_flip(self::DECOC_INFO_COLUMNS)));
        if (empty($datas)) {
            return $this->respond(ResultDTO::fail('Error005', [], '업데이트 할 정보가 없습니다.'));
        }
        $owner = $this->isMaster() ? null : $this->user()['mi_cf'];
        return $this->respond(ResultDTO::success(['ecnt' => $this->herbs->Update_Decoc_Medicine_Info($sn, $datas, $owner)]));
    }

    /** Matched products for one medicine, with the quantity needed to restock. */
    public function Load_Decoc_Match_Product(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $cfcode = $this->scopedCfcode($params);
        $mm_medicine = $params['mm_medicine'] ?? '';
        if (empty($cfcode) || empty($mm_medicine)) {
            return $this->respond(ResultDTO::fail('Error005', [], '필수항목이 누락되었습니다.'));
        }

        $fields = ['c.hn_code', 'c.hn_name', 'a.sn as matchedsn', 'a.mm_medicine', 'b.stock', 'b.stock_ware', 'b.stock_week', 'b.stock_month', 'b.is_manage', 'c.priceSn', 'c.fk_medicode', 'c.price', 'c.mi_name', 'c.w_name', 'c.w_value', 'c.n_value', 'c.t1_name', 'c.t2_name', 'c.hn_package_type', 'c.hn_package_cnt'];
        $cRs = $this->herbs->Load_Decoc_Match_Product($cfcode, $mm_medicine, $fields);

        $list = [];
        foreach ($cRs as $d) {
            $orgin_price = $d['price'];
            $tStock = $d['stock'] + $d['stock_ware'];
            $stock_month = $d['stock_month'];
            $isBox = $d['hn_package_type'] != 1;
            $w_value = ($d['w_value'] === null || $d['w_value'] === '') ? '600' : $d['w_value'];

            $needed_quantity = 0;
            if (($tStock * 0.1) < $stock_month && $w_value > 0) {
                $temp_quantity = ceil(($stock_month - ($tStock * 0.1)) / $w_value);
                // CI4: type 1 -> units, type 2 -> boxes (any other type left the variable undefined).
                $needed_quantity = $isBox && $d['hn_package_cnt'] > 0
                    ? ceil($temp_quantity / $d['hn_package_cnt'])
                    : $temp_quantity;
            }
            $need_One = $isBox ? $orgin_price * $d['hn_package_cnt'] : $orgin_price;

            $list[] = [
                'hn_code' => $d['hn_code'],
                'hn_name' => $d['hn_name'],
                'mm_medicine' => $d['mm_medicine'],
                'priceSn' => $d['priceSn'],
                'medicode' => $d['fk_medicode'],
                'price' => $d['price'],
                'mi_name' => $d['mi_name'],
                'w_name' => $d['w_name'],
                'w_value' => $w_value,
                'n_value' => $d['n_value'],
                't1_name' => $d['t1_name'],
                't2_name' => $d['t2_name'],
                'is_manage' => $d['is_manage'],
                'matchedsn' => $d['matchedsn'],
                'hn_package_type' => $d['hn_package_type'],
                'hn_package_cnt' => $d['hn_package_cnt'],
                'guenPrice' => $this->calculatePricePerGeun($d['price'], $w_value),
                'need' => $needed_quantity,
                'needPrice' => $needed_quantity * $need_One,
                'needOne' => $need_One,
                'option_str' => $this->Product_Option_str($d['t1_name'], $d['t2_name']),
            ];
        }

        return $this->respond(ResultDTO::success(['list' => $list, 'tcnt' => count($cRs)]));
    }

    /** typ 1 = remove a match (by sn), typ 2 = add a match. Returns the new match count. */
    public function Update_Medicine_Decoc_Match(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $f_type = $params['typ'] ?? '';
        if (empty($f_type)) {
            return $this->respond(ResultDTO::fail('Error004', [], '필수항목이 누락되었습니다.'));
        }
        $cfcode = $this->scopedCfcode($params);
        $mm_medicine = $params['mm_medicine'] ?? '';

        if ($f_type == 1) {
            $MatchSn = $params['sn'] ?? '';
            if (empty($cfcode) || empty($MatchSn)) {
                return $this->respond(ResultDTO::fail('Error005', [], '필수항목이 누락되었습니다.'));
            }
            if ($this->herbs->Count_Medicine_Decoc_Match($cfcode, $MatchSn) == 0) {
                return $this->respond(ResultDTO::fail('Error006', [], '존재하지 않는 매칭 정보 입니다.'));
            }
            $this->herbs->Delete_Medicine_Decoc_Match($cfcode, $MatchSn);
        } elseif ($f_type == 2) {
            $hncode = $params['hncode'] ?? '';
            $hntitle = $params['hntitle'] ?? '';
            if (empty($cfcode) || empty($hncode) || empty($hntitle)) {
                return $this->respond(ResultDTO::fail('Error005', [], '필수항목이 누락되었습니다.'));
            }
            if ($this->herbs->Count_Medicine_Decoc_Match2($cfcode, $hncode) > 0) {
                return $this->respond(ResultDTO::fail('Error006', [], '선택하신 약재는 이미 다른 약재랑 매칭 되어 있습니다. \n매칭되어 있는 약재를 삭제 하시고 다시 시도하여주세요.'));
            }
            $this->herbs->Insert_Medicine_Decoc_Match([
                'cfcode' => $cfcode,
                'mm_medicine' => $mm_medicine,
                'mm_title' => $hntitle,
                'fk_hncode' => $hncode,
                'is_use' => 1,
            ]);
        }

        $tCnt = $this->herbs->Count_Medicine_Decoc_Match3($cfcode, $mm_medicine);
        return $this->respond(ResultDTO::success(['result' => 'ok', 'pCnt' => $tCnt]));
    }

    /** Route: Api/Load_Medicine_decoc — decoction-room medicine stock list. */
    public function Load_Medicine_decoc(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $cfcode = $this->scopedCfcode($params);
        if (empty($cfcode)) {
            return $this->respond(ResultDTO::fail('Error004', [], '필수항목이 누락되었습니다.'));
        }
        $page = $params['page'] ?? 1;
        $searchStr = $params['sStr'] ?? '';
        $options = [
            'opt' => $params['opt'] ?? 1,
            'page' => $page,
            'pCnt' => $params['pCnt'] ?? 30,
            'bname' => '',
            'sStr' => $searchStr,
        ];
        $totalRs = $this->herbs->Cnt_Medicine_Decoc_All($cfcode, $searchStr);
        $fields = ['a.*', 'IFNULL((SELECT COUNT(*) FROM herb_medicine_decoc_match WHERE cfcode = a.cfcode AND mm_medicine = a.mm_medicine AND is_del = 0 AND is_use = 1), 0) AS matched'];

        $list = [];
        foreach ($this->herbs->Load_Medicine_Decoc_All($cfcode, $options, $fields) as $d) {
            $totalStock = $d['stock'] + $d['stock_ware'];
            $list[] = [
                'sn' => $d['sn'],
                'cfcode' => $d['cfcode'],
                'mm_medicine' => $d['mm_medicine'],
                'mm_title' => $d['mm_title'],
                'medicode' => $d['md_Medi'],
                'optimal_stock' => $d['optimal_stock'],
                'stock' => $d['stock'],
                'stock_month' => $d['stock_month'],
                'stock_week' => $d['stock_week'],
                'stock_ware' => $d['stock_ware'],
                'matched' => $d['matched'],
                'is_manage' => $d['is_manage'],
                'totalStock' => $totalStock,
                'update' => $d['update'],
                'stock_status' => $this->Check_Stock_Status($d['optimal_stock'], $totalStock, $d['stock_month']),
            ];
        }

        return $this->respond(ResultDTO::success([
            'list' => $list,
            'tcnt' => count($list),
            'nPage' => $page + 1,
            'totalRs' => $totalRs,
        ]));
    }

    /** Route: Api/Load_Medicine_Decoc_Match — matched products + candidates for one medicine. */
    public function Load_Medicine_Decoc_Match(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $cfcode = $this->scopedCfcode($params);
        $mmcode = $params['code'] ?? '';
        $medicode = $params['medicode'] ?? '';
        if (empty($cfcode) || empty($mmcode) || empty($medicode)) {
            return $this->respond(ResultDTO::fail('Error004', [], '필수항목이 누락되었습니다.'));
        }

        $matched = [];
        $fields = ['a.*', 'b.hn_name', 'b.n_value', 'b.t1_name', 'b.t2_name', 'b.mi_name', 'b.w_name'];
        foreach ($this->herbs->Load_Medicine_Decoc_Matched($cfcode, $mmcode, $fields) as $d) {
            $matched[] = [
                'matchedsn' => $d['sn'],
                'hn_code' => $d['fk_hncode'],
                'mm_medicine' => $d['mm_medicine'],
                'hn_name' => $d['hn_name'],
                'hn_origin' => $d['n_value'],
                'hn_option' => $this->Product_Option_str($d['t1_name'], $d['t2_name']),
                'hn_wname' => $d['mi_name'],
                'w_name' => $d['w_name'],
            ];
        }

        $matching = [];
        foreach ($this->herbs->Load_Madicine_Decoc_Matching($cfcode, $medicode) as $d) {
            $matching[] = [
                'hn_code' => $d['hn_code'],
                'hn_name' => $d['hn_name'],
                'hn_origin' => $d['n_value'],
                'hn_option' => $this->Product_Option_str($d['t1_name'], $d['t2_name']),
                'hn_wname' => $d['mi_name'],
                'w_name' => $d['w_name'],
            ];
        }

        return $this->respond(ResultDTO::success([
            'matched' => $matched,
            'matchedCnt' => count($matched),
            'matching' => $matching,
            'matchingCnt' => count($matching),
        ]));
    }

    /* ======================= helpers ======================= */

    /**
     * CI4's per-action preamble. Fills $params on success, returns the failure response otherwise.
     *   NoLogin -> Error001 (token) -> Error002 (role master|decoc) -> Error003 (params)
     */
    private function guard(?array &$params, bool $requireParams = true): ?JsonResponse
    {
        $params = [];
        if ($fail = $this->requireLoginAndToken()) {
            return $fail;
        }
        if (! in_array($this->user()['mi_type'], [AUTH_MASTER, AUTH_DECOC], true)) {
            return $this->respond(ResultDTO::fail('Error002', [], '접근권한이 없습니다.'));
        }
        $params = $this->params();
        if ($requireParams && empty($params)) {
            return $this->respond(ResultDTO::fail('Error003', [], '올바른 데이터 형식이 아닙니다.'));
        }
        return null;
    }

    private function user(): array
    {
        return $this->GetSessionData()['user'];
    }

    private function isMaster(): bool
    {
        return $this->user()['mi_type'] === AUTH_MASTER;
    }

    /**
     * Fix (MIGRATION §6-4): CI4 took cfcode from the request, so a decoc account could read
     * and change another decoction room's stock/matching. A decoc account is now always
     * scoped to its own session cfcode (a posted cfcode is ignored); only master may pick
     * one, falling back to its own session cfcode.
     */
    private function scopedCfcode(array $params): string
    {
        $own = (string) ($this->user()['mi_cf'] ?? '');
        if (! $this->isMaster()) {
            return $own;
        }
        $posted = (string) ($params['cfcode'] ?? '');
        return $posted !== '' ? $posted : $own;
    }

    /** Whether the current account may act on data of decoction room $cfcode. */
    private function ownsCfcode(?string $cfcode): bool
    {
        return $this->isMaster() || (string) $cfcode === (string) ($this->user()['mi_cf'] ?? '');
    }

    /** Quantity/price of one order line: package type 1 = units, otherwise boxes of hn_package_cnt. */
    private function orderLine(array $herb, $cnt): array
    {
        $totalCnt = $herb['hn_package_type'] == 1 ? $cnt : $herb['hn_package_cnt'] * $cnt;
        return ['cnt' => $totalCnt, 'price' => $totalCnt * $herb['price']];
    }
}
