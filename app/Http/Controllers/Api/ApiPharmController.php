<?php

namespace App\Http\Controllers\Api;

use App\DTOs\ResultDTO;
use App\Http\Controllers\Controller;
use App\Repositories\HerbRepository;
use App\Repositories\OrderRepository;
use App\Repositories\PharmRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Port of CI4 App\Controllers\ApiPharmController (pharmacy/maker: products, prices,
 * stock in/out, materials, vendors, trade logs, orders and delivery packages).
 *
 * CI4 constructor Check_Auth([master, pharm, decoc]) -> route middleware 'role:master,pharm,decoc'.
 * Every action then checks: login -> Bearer token -> role (master|pharm, or +decoc for
 * Search_Medicine_Pharm / Load_Pharm_Order) -> params, with the same result codes as CI4.
 *
 * Changes vs CI4 (allowed by MIGRATION §1-2): multi-step writes run in one DB transaction.
 * CI4 bugs are kept 1:1 and listed in MIGRATION §6 (Update_Pharm_Vendor, VendorForSearch,
 * Material_Log skey, the Input_Psharm_Material_InOut route typo, ...).
 */
class ApiPharmController extends Controller
{
    private const PHARM = [AUTH_MASTER, AUTH_PHARM];
    private const PHARM_DECOC = [AUTH_MASTER, AUTH_DECOC, AUTH_PHARM];

    public function __construct(
        private PharmRepository $pharm,
        private HerbRepository $herbs,
        private OrderRepository $orders,
    ) {
    }

    /* ======================= products / prices ======================= */

    public function Load_Pharm_Medicine_Info(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $pRs = $this->pharm->Load_Pharm_Medicine_InfoByHncode($params['hncode'] ?? '');
        $list = empty($pRs) ? [] : $pRs[0];

        return $this->respond(ResultDTO::success(['list' => $list, 'tcnt' => ! empty($list) ? 1 : 0]));
    }

    public function Insert_Pharm_Medicine_Price(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $hncode = $params['hncode'] ?? '';
        $prices = [
            'fk_hpcode' => $params['hpcode'] ?? '',
            'fk_hncode' => $hncode,
            'price' => $params['price'] ?? '',
            'grade_a' => $params['priceA'] ?? '',
            'grade_b' => $params['priceB'] ?? '',
            'grade_c' => $params['priceC'] ?? '',
            'grade_d' => $params['priceD'] ?? '',
            'grade_e' => $params['priceE'] ?? '',
        ];
        $effect = DB::transaction(function () use ($hncode, $prices) {
            $this->pharm->Update_Pharm_Medicine_Price($hncode, ['is_del' => 1]);
            return $this->pharm->Insert_Pharm_Medicine_Price($prices);
        });

        return $this->respond(ResultDTO::success(['ecnt' => $effect]));
    }

    public function Load_Pharm_Medicine_Product_Price(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $hpcode = $params['hpcode'] ?? '';
        if (empty($hpcode)) {
            return $this->respond(ResultDTO::fail('Error004', [], '잘못된 접근입니다.'));
        }
        $list = $this->pharm->Load_Pharm_Medicine_Price($hpcode) ?: [];

        return $this->respond(ResultDTO::success(['list' => $list, 'tcnt' => count($list)]));
    }

    /**
     * Streams the test-report file. Like CI4: no token check, params come from a JSON body
     * ({"params":{"cd":hpcode}}), errors are CI4 failNotFound() 404 JSON.
     */
    public function View_Pharm_Image(): Response
    {
        $session = $this->GetSessionData();
        if (! $session['islogin']) {
            return $this->failNotFound('로그인이 필요합니다.');
        }
        if (! in_array($session['user']['mi_type'], self::PHARM)) {
            return $this->failNotFound('접근권한이 없습니다.');
        }

        $body = json_decode((string) request()->getContent(), true);
        $params = is_array($body) ? ($body['params'] ?? []) : [];
        $prdcode = $params['cd'] ?? '';
        if (empty($prdcode)) {
            return $this->failNotFound('잘못된 접근입니다.');
        }

        $cRs = $this->pharm->Load_Pharm_Medicine_ProductByHpcode($prdcode);
        $fname = empty($cRs) ? '' : $cRs[0]['hn_exam'];
        $filePath = EXAM_IMAGE_PATH . $fname;
        if (empty($fname) || ! is_file($filePath)) {
            return $this->failNotFound('등록된 시험성적서 파일을 찾을 수 없습니다.');
        }

        return response(file_get_contents($filePath), 200, [
            'Content-Type' => mime_content_type($filePath),
            'Content-Disposition' => 'inline; filename="' . basename($filePath) . '"',
            'Cache-Control' => 'private, no-cache, no-store, must-revalidate',
        ]);
    }

    public function Insert_Pharm_Medicine_Product(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        // CI4: $this->request->getFile('params.test_file'), moved with getRandomName().
        $file = request()->file('params.test_file');
        if (! ($file && $file->isValid())) {
            return $this->respond(ResultDTO::fail('Error004', [], '시험성적서 파일 업로드에 실패했습니다.'));
        }
        $ext = $file->guessExtension() ?: $file->getClientOriginalExtension();
        $uploadedFileName = time() . '_' . bin2hex(random_bytes(10)) . ($ext !== '' ? '.' . $ext : '');
        $file->move(EXAM_IMAGE_PATH, $uploadedFileName);

        // CI4 reads these keys without defaults (missing key = PHP warning -> 500, kept).
        $hncode = $params['hncode'];
        $hpcode = $this->Make_Code(8);
        $prices = [
            'fk_hpcode' => $hpcode,
            'fk_hncode' => $hncode,
            'price' => $this->blank($params['gPrice']),
            'grade_a' => $this->blank($params['grade_a']),
            'grade_b' => $this->blank($params['grade_b']),
            'grade_c' => $this->blank($params['grade_c']),
            'grade_d' => $this->blank($params['grade_d']),
            'grade_e' => $this->blank($params['grade_e']),
        ];
        $products = [
            'hp_code' => $hpcode,
            'fk_hncode' => $hncode,
            'hn_batch_no' => $this->blank($params['p_batchno']),
            'hn_product_date' => $this->blank($params['birthDate']),
            'hn_expired_date' => $this->blank($params['periodDate']),
            'hn_exam' => $uploadedFileName,
        ];
        $effect = DB::transaction(function () use ($hncode, $prices, $products) {
            $this->pharm->Update_Pharm_Medicine_Price($hncode, ['is_del' => 1]);
            $this->pharm->Update_Pharm_Medicine_Product($hncode, ['is_del' => 1]);
            $this->pharm->Insert_Pharm_Medicine_Price($prices);
            return $this->pharm->Insert_Pharm_Medicine_Product($products);
        });

        return $this->respond(ResultDTO::success(['hpcode' => $hpcode, 'ecnt' => $effect]));
    }

    public function Insert_Pharm_Medicine_GPrice(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $mi_code = $this->user()['mi_code'];
        $datas = [
            'fk_micode' => $mi_code,
            'grade_a' => $params['grade_a'] ?? 0,
            'grade_b' => $params['grade_b'] ?? 0,
            'grade_c' => $params['grade_c'] ?? 0,
            'grade_d' => $params['grade_d'] ?? 0,
            'grade_e' => $params['grade_e'] ?? 0,
        ];
        DB::transaction(function () use ($mi_code, $datas) {
            $nowseq = $this->pharm->Insert_Pharm_Medicine_GPrice($datas);
            $this->pharm->Delete_Pharm_Medicine_GPrice($mi_code, $nowseq);
        });

        return $this->respond(ResultDTO::success(['ecnt' => 1]));
    }

    /** No params check in CI4. */
    public function Load_Pharm_Medicine_GPrice(): JsonResponse
    {
        if ($fail = $this->guard($params, self::PHARM, false)) {
            return $fail;
        }
        $gRs = $this->pharm->Load_Pharm_Medicine_GPrice($this->user()['mi_code']);
        if (empty($gRs)) {
            $list = ['a' => PRICE_GROUP_A, 'b' => PRICE_GROUP_B, 'c' => PRICE_GROUP_C, 'd' => PRICE_GROUP_D, 'e' => PRICE_GROUP_E];
        } else {
            $g = $gRs[0];
            $list = ['a' => $g['grade_a'], 'b' => $g['grade_b'], 'c' => $g['grade_c'], 'd' => $g['grade_d'], 'e' => $g['grade_e']];
        }

        return $this->respond(ResultDTO::success(['list' => $list, 'tcnt' => count($list)]));
    }

    public function Load_Pharm_Medicine_Product(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $hncode = $params['hncode'] ?? '';
        if (empty($hncode)) {
            return $this->respond(ResultDTO::fail('Error004', [], '잘못된 접근입니다.'));
        }
        $Rs = $this->pharm->Load_Pharm_Medicine_ProductByHncode($hncode);
        $list = empty($Rs) ? [] : $Rs;

        return $this->respond(ResultDTO::success(['list' => $list, 'tcnt' => count($list)]));
    }

    public function Load_Pharm_Medicine_SearchByMdcode(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $md_code = $params['mdcode'] ?? '';
        if (empty($md_code)) {
            return $this->respond(ResultDTO::fail('Error004', [], '잘못된 접근입니다.'));
        }
        $Rs = $this->herbs->Load_Medicine_infoByMdcode(['micode' => $this->user()['mi_code'], 'mdcode' => $md_code]);
        $list = empty($Rs) ? [] : $Rs;

        return $this->respond(ResultDTO::success(['list' => $list, 'tcnt' => count($list)]));
    }

    public function Load_Pharm_Medicine_All(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $page = $params['page'] ?? 1;
        $datas = [
            'page' => $page,
            'pcnt' => $params['pcnt'] ?? 30,
            'skey' => $params['skey'] ?? '',
            'micode' => $this->user()['mi_code'],
        ];

        $list = [];
        $totalRs = $this->herbs->Cnt_Pharm_Medicine_All($datas);
        $mRs = $this->herbs->Load_Pharm_Medicine_All($datas);
        foreach ($mRs as $d) {
            if (is_null($d['hp_code'])) {
                $totalPrice = $packageStr = $geunPrice = $defaultCnt = '';
            } else {
                $unitInfo = $this->getUnitInfo($d['hn_package_type'], $d['hn_package_cnt'], $d['w_value'], 1, $d['price']);
                $totalPrice = $unitInfo['totalPrice'];
                $packageStr = $unitInfo['packageStr'];
                $geunPrice = $unitInfo['geunPrice'];
                $defaultCnt = $unitInfo['defaultCnt'];
            }
            $stock_status = ($d['total_stock'] > $d['optimal_stock']) ? 'high' : 'low';

            $list[] = [
                'sn' => $d['sn'],
                'hn_code' => $d['hn_code'],
                'hn_name' => $d['hn_name'],
                'optimal_stock' => $d['optimal_stock'],
                'total_stock' => $d['total_stock'],
                'stock_status' => $stock_status,
                'hp_code' => $d['hp_code'],
                'hn_batch_no' => $d['hn_batch_no'],
                'hn_product_date' => fn_Short_Date($d['hn_product_date']),
                'hn_expired_date' => fn_Short_Date($d['hn_expired_date']),
                'hn_package_type' => $d['hn_package_type'],
                'hn_package_cnt' => $d['hn_package_cnt'],
                'totalPrice' => $totalPrice,
                'packageStr' => $packageStr,
                'geunPrice' => $geunPrice,
                'defaultCnt' => $defaultCnt,
                'option_str' => $this->Product_Option_str($d['t1_name'], $d['t2_name']),
                'w_name' => $d['w_name'],
                'w_value' => $d['w_value'],
                'n_value' => $d['n_value'],
                't1_name' => $d['t1_name'],
                't2_name' => $d['t2_name'],
                'thumnail' => $d['thumnail'],
            ];
        }

        return $this->respond(ResultDTO::success(['list' => $list, 'tcnt' => count($list), 'nPage' => $page + 1, 'totalRs' => $totalRs]));
    }

    public function Load_Pharm_MedicineLog(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $page = $params['page'] ?? 1;
        $datas = [
            'page' => $page,
            'pcnt' => $params['pcnt'] ?? 30,
            'skey' => $params['skey'] ?? '',
            'micode' => $this->user()['mi_code'],
            'prdcode' => $params['prdcode'], // no default in CI4 (missing = warning -> 500)
        ];

        $list = [];
        $totalRs = $this->pharm->Cnt_Pharm_Medicine_StockLog($datas);
        foreach ($this->pharm->Load_Pharm_Medicine_StockLog($datas) as $d) {
            $list[] = [
                'seq' => $d['seq'],
                'fk_hpcode' => $d['fk_hpcode'],
                'fk_hncode' => $d['fk_hncode'],
                'fk_micode' => $d['fk_micode'],
                'total' => $d['total'],
                'm_input' => $d['m_input'],
                'm_output' => $d['m_output'],
                'memo' => $d['memo'],
                'reason' => $d['reason'],
                'indate' => fn_Short_Date($d['indate']),
                'regdate' => fn_Short_Date($d['regdate']),
            ];
        }

        return $this->respond(ResultDTO::success(['list' => $list, 'tcnt' => count($list), 'nPage' => $page + 1, 'totalRs' => $totalRs]));
    }

    public function Search_Medicine_Pharm(): JsonResponse
    {
        if ($fail = $this->guard($params, self::PHARM_DECOC)) {
            return $fail;
        }
        $searchKey = $params['skey']; // no default in CI4
        if (empty($searchKey)) {
            return $this->respond(ResultDTO::fail('Error004', [], '필수항목이 누락되었습니다.'));
        }

        $list = [];
        foreach ($this->herbs->Search_Medicine_Pharm($searchKey) as $d) {
            $list[] = [
                'hn_code' => $d['hn_code'],
                'hn_name' => $d['hn_name'],
                'hn_origin' => $d['n_value'],
                'hn_option' => $this->Product_Option_str($d['t1_name'], $d['t2_name']),
                'hn_wname' => $d['mi_name'],
                'w_name' => $d['w_name'],
            ];
        }

        return $this->respond(ResultDTO::success(['list' => $list, 'tcnt' => count($list)]));
    }

    /* ======================= stock in/out ======================= */

    public function Input_Pharm_Medicine_InOut(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $mi_code = $this->user()['mi_code'];
        $hncode = $params['hncode'] ?? '';
        $hpcode = $params['hpcode'] ?? '';
        $typ = $params['typ'] ?? '';
        $stock = $params['stock'] ?? 0;
        $reason = $params['reason'] ?? '';
        $vcode = $params['vcode'] ?? '';
        $v_price = $params['v_price'] ?? '';
        $v_unitprice = $params['v_unitprice'] ?? '';
        $in_memo = $params['in_memo'] ?? '';
        $indate = $params['indate'] ?? '';
        if (empty($hncode) || empty($hpcode) || empty($typ) || empty($stock) || empty($reason) || empty($indate)) {
            return $this->respond(ResultDTO::fail('Error004', [], '필수항목이 누락되었습니다.'));
        }
        if (! empty($vcode) && (empty($v_price) || empty($v_unitprice))) {
            return $this->respond(ResultDTO::fail('Error005', [], '거래내역 필수항목이 누락되었습니다.'));
        }

        $effect = DB::transaction(function () use ($mi_code, $hncode, $hpcode, $typ, $stock, $reason, $vcode, $v_price, $v_unitprice, $in_memo, $indate) {
            $sRs = $this->pharm->Load_Pharm_Medicine_StockLog_Limit($mi_code, $hpcode);
            $nowStock = empty($sRs) ? 0 : $sRs[0]['total'];
            [$newStock, $m_input, $m_output] = $typ == 1 ? [$nowStock + $stock, $stock, 0] : [$nowStock - $stock, 0, $stock];

            $effect = $this->pharm->Insert_Pharm_Medicine_StockLog([
                'fk_hpcode' => $hpcode,
                'fk_hncode' => $hncode,
                'fk_micode' => $mi_code,
                'total' => $newStock,
                'm_input' => $m_input,
                'm_output' => $m_output,
                'memo' => $in_memo,
                'reason' => $reason,
                'indate' => $indate,
            ]);
            if (! empty($vcode)) {
                $this->pharm->Insert_Pharm_Medicine_TradeLog([
                    'tcode' => $this->Make_Code(10),
                    'fk_vcode' => $vcode,
                    'logtype' => $typ,
                    'fk_hpcode' => $hpcode,
                    'fk_hncode' => $hncode,
                    'fk_micode' => $mi_code,
                    'quantity' => $stock,
                    'price' => $v_price,
                    'unit_price' => $v_unitprice,
                ]);
            }
            return $effect;
        });

        return $this->respond(ResultDTO::success(['ecnt' => $effect]));
    }

    /**
     * CI4 routes Api/Input_Pharm_Material_InOut to "Input_Psharm_Material_InOut" (typo), which
     * does not exist -> 404 in CI4. Kept 1:1 (MIGRATION §6-13); the real action below is ported
     * and tested, so the fix is pointing the route at it.
     */
    public function Input_Psharm_Material_InOut(): never
    {
        abort(404);
    }

    public function Input_Pharm_Material_InOut(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $mi_code = $this->user()['mi_code'];
        $mtcode = $params['mtcode'] ?? '';
        $typ = $params['typ'] ?? '';
        $stock = $params['stock'] ?? 0;
        $reason = $params['reason'] ?? '';
        $vcode = $params['vcode'] ?? '';
        $v_price = $params['v_price'] ?? '';
        $v_unitprice = $params['v_unitprice'] ?? '';
        $in_memo = $params['in_memo'] ?? '';
        $indate = $params['indate'] ?? '';
        if (empty($mtcode) || empty($typ) || empty($stock) || empty($reason) || empty($indate)) {
            return $this->respond(ResultDTO::fail('Error004', [], '필수항목이 누락되었습니다.'));
        }
        if (! empty($vcode) && (empty($v_price) || empty($v_unitprice))) {
            return $this->respond(ResultDTO::fail('Error005', [], '거래내역 필수항목이 누락되었습니다.'));
        }

        $effect = DB::transaction(function () use ($mi_code, $mtcode, $typ, $stock, $reason, $vcode, $v_price, $v_unitprice, $in_memo, $indate) {
            $sRs = $this->pharm->Load_Pharm_MaterialStockLog_Limit($mi_code, $mtcode);
            $nowStock = empty($sRs) ? 0 : $sRs[0]['total'];
            [$newStock, $m_input, $m_output] = $typ == 1 ? [$nowStock + $stock, $stock, 0] : [$nowStock - $stock, 0, $stock];

            $effect = $this->pharm->Insert_Pharm_Material_StockLog([
                'fk_mtcode' => $mtcode,
                'fk_micode' => $mi_code,
                'total' => $newStock,
                'm_input' => $m_input,
                'm_output' => $m_output,
                'memo' => $in_memo,
                'reason' => $reason,
                'indate' => $indate,
            ]);
            if (! empty($vcode)) {
                $this->pharm->Insert_Pharm_Material_TradeLog([
                    'tcode' => $this->Make_Code(9),
                    'fk_vcode' => $vcode,
                    'logtype' => $typ,
                    'fk_mtcode' => $mtcode,
                    'fk_micode' => $mi_code,
                    'quantity' => $stock,
                    'price' => $v_price,
                    'unit_price' => $v_unitprice,
                ]);
            }
            return $effect;
        });

        return $this->respond(ResultDTO::success(['ecnt' => $effect]));
    }

    /* ======================= trade logs ======================= */

    public function Load_Pharm_Medicine_TradeList(): JsonResponse
    {
        return $this->tradeList('Cnt_Pharm_TradeMedicine_LogAll', 'Load_Pharm_TradeMedicine_LogAll', ['a.*', 'b.ve_name', 'c.hn_name'], 'hnname', 'hn_name');
    }

    public function Load_Pharm_Material_TradeList(): JsonResponse
    {
        return $this->tradeList('Cnt_Pharm_TradeMaterial_LogAll', 'Load_Pharm_TradeMaterial_LogAll', ['a.*', 'b.ve_name', 'c.mtname'], 'mtname', 'mtname');
    }

    /** The two CI4 trade-list actions are identical except for the item-name column. */
    private function tradeList(string $cnt, string $load, array $fields, string $nameKey, string $nameCol): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $page = $params['page'] ?? 1;
        $datas = [
            'page' => $page,
            'pcnt' => $params['pCnt'] ?? 10,
            'micode' => $this->user()['mi_code'],
            'sdate' => $params['sdate'] ?? '',
            'edate' => $params['edate'] ?? '',
            'skey' => $params['skey'] ?? '',
            'vendor' => $params['vendor'] ?? '',
            'stype' => $params['stype'] ?? '',
            'tradetype' => $params['tradetype'] ?? '',
        ];
        $list = [];
        $totalRs = $this->pharm->{$cnt}($datas);
        foreach ($this->pharm->{$load}($datas, $fields) as $d) {
            $list[] = [
                'tcode' => $d['tcode'],
                've_name' => $d['ve_name'],
                $nameKey => $d[$nameCol],
                'logtype' => $d['logtype'],
                'quantity' => $d['quantity'],
                'unit_price' => $d['unit_price'],
                'price' => $d['price'],
                'reg_date' => fn_Short_Date($d['reg_date']),
            ];
        }

        return $this->respond(ResultDTO::success(['list' => $list, 'tcnt' => count($list), 'nPage' => $page + 1, 'totalRs' => $totalRs]));
    }

    /* ======================= materials ======================= */

    public function Load_Pharm_Material_All(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $page = $params['page'] ?? 1;
        $datas = [
            'page' => $page,
            'pcnt' => $params['pcnt'] ?? 30,
            'micode' => $this->user()['mi_code'],
            'skey' => $params['skey'] ?? '',
        ];
        $list = [];
        $totalRs = $this->pharm->Cnt_Pharm_Material_All($datas);
        foreach ($this->pharm->Load_Pharm_Material_All($datas) as $d) {
            $optimal_stock = $d['optimal_stock'];
            $current_stock = $d['current_stock'];
            $list[] = [
                'mtcode' => $d['mtcode'],
                'micode' => $d['fk_micode'],
                'mtname' => $d['mtname'],
                'optimal_stock' => $optimal_stock,
                'waste_rate' => $d['waste_rate'],
                'memo' => $d['memo'],
                'reg_date' => fn_Short_Date($d['reg_date']),
                'update_date' => fn_Short_Date($d['update_date']),
                'current_stock' => $current_stock,
                'last_stock_update' => is_null($d['last_stock_update']) ? '' : fn_Short_Date($d['last_stock_update']),
                'stock_status' => ($current_stock > $optimal_stock) ? 'high' : 'low',
            ];
        }

        return $this->respond(ResultDTO::success(['list' => $list, 'tcnt' => count($list), 'nPage' => $page + 1, 'totalRs' => $totalRs]));
    }

    public function Insert_Pharm_Material(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $mtname = $params['mtname'] ?? '';
        $waste_rate = $params['waste_rate'] ?? '';
        $optimal_stock = $params['optimal_stock'] ?? '';
        if (empty($mtname) || empty($waste_rate) || empty($optimal_stock)) {
            return $this->respond(ResultDTO::fail('Error004', [], '필수항목이 누락되었습니다.'));
        }
        $effect = $this->pharm->Insert_Pharm_Material([
            'mtcode' => $this->Make_Code(7),
            'mtname' => $mtname,
            'waste_rate' => $waste_rate,
            'optimal_stock' => $optimal_stock,
            'memo' => $params['memo'] ?? '',
            'fk_micode' => $this->user()['mi_code'],
        ]);

        return $this->respond(ResultDTO::success(['ecnt' => $effect]));
    }

    public function Update_Pharm_Material(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $mtcode = $params['mtcode'] ?? '';
        if (empty($mtcode)) {
            return $this->respond(ResultDTO::fail('Error004', [], '잘못된 접근입니다.'));
        }
        $datas = [];
        foreach (['mtname', 'optimal_stock', 'waste_rate', 'memo'] as $key) {
            if (! empty($params[$key] ?? '')) {
                $datas[$key] = $params[$key];
            }
        }
        if (empty($datas)) {
            return $this->respond(ResultDTO::fail('Error005', [], '수정할 내용이 없습니다.'));
        }
        $effect = $this->pharm->Update_Pharm_Material($mtcode, $this->user()['mi_code'], $datas);

        return $this->respond(ResultDTO::success(['ecnt' => $effect]));
    }

    public function Delete_Pharm_Material(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $mtcode = $params['mtcode'] ?? '';
        if (empty($mtcode)) {
            return $this->respond(ResultDTO::fail('Error004', [], '잘못된 접근입니다.'));
        }
        $effect = $this->pharm->Update_Pharm_Material($mtcode, $this->user()['mi_code'], ['is_del' => 1]);

        return $this->respond(ResultDTO::success(['ecnt' => $effect]));
    }

    public function Load_Pharm_Material_Log(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $mtcode = $params['mtcode'] ?? '';
        if (empty($mtcode)) {
            return $this->respond(ResultDTO::fail('Error004', [], '잘못된 접근입니다.'));
        }
        $page = $params['page'] ?? 1;
        $datas = [
            'mtcode' => $mtcode,
            'page' => $page,
            'pcnt' => $params['pCnt'] ?? 30,
            'micode' => $this->user()['mi_code'],
            'sdate' => $params['sdate'] ?? '',
            'edate' => $params['edate'] ?? '',
            'skey' => $params['$searchkey'] ?? '', // sic: CI4 reads the literal key '$searchkey' (§6)
        ];
        $list = [];
        $totalRs = $this->pharm->Cnt_Pharm_Material_LogAll($datas);
        foreach ($this->pharm->Load_Pharm_Material_LogAll($datas) as $d) {
            $list[] = [
                'total' => $d['total'],
                'm_input' => $d['m_input'],
                'm_output' => $d['m_output'],
                'memo' => $d['memo'],
                'reason' => $d['reason'],
                'indate' => fn_Short_Date($d['indate']),
            ];
        }

        return $this->respond(ResultDTO::success(['list' => $list, 'tcnt' => count($list), 'nPage' => $page + 1, 'totalRs' => $totalRs]));
    }

    /* ======================= vendors ======================= */

    public function Load_Pharm_Vendor_All(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $page = $params['page'] ?? 1;
        $datas = [
            'page' => $page,
            'pcnt' => $params['pcnt'] ?? 30,
            'micode' => $this->user()['mi_code'],
            'skey' => $params['skey'] ?? '',
        ];
        $totalRs = $this->pharm->Cnt_Pharm_Vendor_All($datas);
        $list = array_map(fn ($d) => $this->vendorRow($d), $this->pharm->Load_Pharm_Vendor_All($datas));

        return $this->respond(ResultDTO::success(['list' => $list, 'tcnt' => count($list), 'nPage' => $page + 1, 'totalRs' => $totalRs]));
    }

    /**
     * CI4 bug kept (§6-14): with neither skey nor ve_code the action runs the query but
     * returns nothing -> empty 200 body (the JS JSON parse fails).
     */
    public function Load_Pharm_VendorForSearch(): Response
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $mi_code = $this->user()['mi_code'];
        $page = $params['page'] ?? 1;
        $pCnt = $params['pcnt'] ?? 30;
        $skey = $params['skey'] ?? '';
        $vcode = $params['ve_code'] ?? '';

        if (empty($skey) && empty($vcode)) {
            $this->pharm->Load_Pharm_Vendor_All(['micode' => $mi_code, 'skey' => $skey, 'page' => $page, 'pcnt' => $pCnt]);
            return response('');
        }

        $vRs = $this->pharm->Load_Pharm_Vendor_Search(['skey' => $skey, 'micode' => $mi_code, 'page' => $page, 'pcnt' => $pCnt, 've_code' => $vcode]);
        $list = array_map(fn ($d) => $this->vendorRow($d), $vRs);

        return $this->respond(ResultDTO::success(['list' => $list, 'tcnt' => count($list)]));
    }

    public function Insert_Pharm_Vendor(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $row = ['fk_micode' => $this->user()['mi_code']];
        foreach (self::VENDOR_FIELDS as $key) {
            $row[$key] = $params[$key] ?? '';
        }
        $effect = $this->pharm->Insert_Pharm_Vendor_Info($row);
        if ($effect <= 0) {
            return $this->respond(ResultDTO::fail('Error004', [], '등록에 실패하였습니다.\n다시 시도하여주세요.'));
        }

        return $this->respond(ResultDTO::success(['ecnt' => $effect]));
    }

    /**
     * CI4 bug kept (§6-15): builds a filtered $datas but updates with the RAW params (any
     * posted column, including ve_isdel/fk_micode), by ve_code only — no owner check. The
     * Error004 branch is unreachable because $datas always has ve_isdel.
     */
    public function Update_Pharm_Vendor(): JsonResponse
    {
        if ($fail = $this->guard($params, self::PHARM, true, '접근 권한이 없습니다.')) {
            return $fail;
        }
        $vecode = $params['ve_code'] ?? '';
        $datas = [];
        foreach (self::VENDOR_FIELDS as $key) {
            if (! empty($params[$key] ?? '')) {
                $datas[$key] = $params[$key];
            }
        }
        $datas['ve_isdel'] = 0;
        if (empty($datas)) {
            return $this->respond(ResultDTO::fail('Error004', [], '수정하실 정보가 없습니다. '));
        }
        $effect = $this->pharm->Update_Pharm_Vendor_Info($vecode, $this->user()['mi_code'], $this->blankAll($params));

        return $this->respond(ResultDTO::success(['ecnt' => $effect]));
    }

    public function Delete_Pharm_Vendor(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $vecode = $params['vecode'] ?? '';
        if (empty($vecode)) {
            return $this->respond(ResultDTO::fail('Error004', [], '잘못된 접근입니다.'));
        }
        $effect = $this->pharm->Update_Pharm_Vendor_Info($vecode, $this->user()['mi_code'], ['ve_isdel' => 1]);

        return $this->respond(ResultDTO::success(['ecnt' => $effect]));
    }

    private const VENDOR_FIELDS = ['ve_name', 've_desc', 've_email', 've_busino', 've_busiemail', 've_busizip', 've_busiaddr1', 've_busiaddr2', 've_busitel'];

    private function vendorRow(array $d): array
    {
        $row = ['ve_code' => $d['ve_code']];
        foreach (self::VENDOR_FIELDS as $key) {
            $row[$key] = $d[$key];
        }
        $row['ve_indate'] = fn_Short_Date($d['ve_indate']);
        return $row;
    }

    /* ======================= orders / packages ======================= */

    public function Load_Pharm_Order(): JsonResponse
    {
        if ($fail = $this->guard($params, self::PHARM_DECOC)) {
            return $fail;
        }
        $page = $params['page'] ?? 1;
        $datas = [
            'page' => $page,
            'pcnt' => $params['pCnt'] ?? 10,
            'sdate' => $params['sdate'] ?? '',
            'edate' => $params['edate'] ?? '',
            'cfcode' => $params['cfcode'] ?? '',
            'delistatus' => $params['deliStatus'] ?? '',
            'micode' => $this->user()['mi_code'],
            'skey' => $params['skey'] ?? '',
            // 영업주문내역 (Mypharm/salesOrderList): manualOnly = 1, salesUid = '' 전체 / '0' 관리자 / rep uid
            'manual_only' => ! empty($params['manualOnly']),
            'sales_uid' => isset($params['salesUid']) && ctype_digit((string) $params['salesUid']) ? (int) $params['salesUid'] : null,
        ];
        $list = [];
        $totalRs = $this->orders->Cnt_Order_Pharm_All($datas);
        $rows = $this->orders->Load_Order_Pharm_All($datas);
        // 주문 구분 (수기/일반 + 영업사원): v_order_goods_info has no od_ortype, so one lookup per page.
        $kinds = app(\App\Repositories\ManualOrderRepository::class)->Order_Kinds(array_column($rows, 'fk_odcode'));
        foreach ($rows as $d) {
            $unitInfo = $this->orderUnitInfo($d);
            $kind = $kinds[$d['fk_odcode']] ?? ['manual' => false, 'sales_name' => ''];
            $list[] = [
                'sn' => $d['primarysn'],
                'gd_code' => $d['gd_code'],
                'fk_odcode' => $d['fk_odcode'],
                'is_manual' => $kind['manual'],
                'ortype_str' => $kind['manual'] ? '수기' : '일반',
                'sales_name' => $kind['sales_name'],
                'decoc_name' => $d['decoc_name'],
                'gd_cnt' => $d['gd_cnt'],
                'gd_status' => $d['gd_status'],
                'gd_rPrice' => $d['gd_rPrice'],
                'gd_price' => $d['gd_price'],
                'gd_delidate' => $d['gd_delidate'],
                'delicode' => $d['delicode'],
                'delitype' => $d['delitype'],
                'od_regdate' => $d['od_regdate'],
                'gd_delicomplete' => $d['gd_delicomplete'],
                'hn_code' => $d['hn_code'],
                'hn_name' => $d['hn_name'],
                'hp_code' => $d['hp_code'],
                'hn_batch_no' => $d['hn_batch_no'],
                'hn_product_date' => $d['hn_product_date'],
                'hn_expired_date' => $d['hn_expired_date'],
                'hn_package_type' => $d['hn_package_type'],
                'hn_package_cnt' => $d['hn_package_cnt'],
                'totalPrice' => $unitInfo['totalPrice'],
                'packageStr' => $unitInfo['packageStr'],
                'geunPrice' => $unitInfo['geunPrice'],
                'defaultCnt' => $unitInfo['defaultCnt'],
                'buyStr' => $unitInfo['buyStr'],
                'option_str' => $this->Product_Option_str($d['t1_name'], $d['t2_name']),
                'w_name' => $d['w_name'],
                'w_value' => $d['w_value'],
                'n_value' => $d['n_value'],
                't1_name' => $d['t1_name'],
                't2_name' => $d['t2_name'],
                'thumnail' => $d['thumnail'],
            ];
        }

        return $this->respond(ResultDTO::success(['list' => $list, 'tcnt' => count($list), 'nPage' => $page + 1, 'totalRs' => $totalRs]));
    }

    /**
     * Moves one order line to the next step and adds it to the open (p_type 1) delivery
     * package for that decoction room, creating the package if needed.
     * CI4 rejects when the line is NOT at nowstep (count of rows with gd_status != nowstep).
     */
    public function Update_Pharm_OrderByStep(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $mi_code = $this->user()['mi_code'];
        $sn = $params['sn'] ?? '';
        $nowstep = $params['nowstep'] ?? '';
        $nextstep = $params['nextstep'] ?? '';
        if (empty($sn) || empty($nowstep) || empty($nextstep)) {
            return $this->respond(ResultDTO::fail('Error004', [], '잘못된 접근입니다.'));
        }
        if ($this->orders->Cnt_Order_Step_Check($sn, $nowstep, $mi_code) > 0) {
            return $this->respond(ResultDTO::fail('Error005', [], '주문상태가 잘못되었습니다.\n 입력하신 주문 확인하여주세요.'));
        }
        $gRs = $this->orders->Load_Order_Goods($sn);
        if (empty($gRs)) {
            return $this->respond(ResultDTO::fail('Error006', [], '배송 항목 정보 확인에 실패하였습니다.'));
        }
        $g = $gRs[0];
        $t_cnt = $g['gd_cnt'];
        $weight = $g['w_value'];
        $cfcode = $g['fk_cfcode'];

        $eCnt = DB::transaction(function () use ($mi_code, $sn, $nowstep, $nextstep, $g, $t_cnt, $weight, $cfcode) {
            $Rs2 = $this->orders->Load_Package_Goods_Active(['mi_code' => $mi_code, 'cfcode' => $cfcode]);
            if (empty($Rs2)) {
                $fk_pcode = $this->Make_Code(6);
                $this->orders->Insert_Package(['pcode' => $fk_pcode, 'mi_code' => $mi_code, 'cfcode' => $cfcode, 'cfname' => $g['decoc_name']]);
            } else {
                $fk_pcode = $Rs2[0]['pcode'];
            }
            $this->orders->Insert_Package_Goods([
                'pa_code' => $this->Make_Code(5),
                'fk_pcode' => $fk_pcode,
                'fk_odcode' => $g['fk_odcode'],
                'fk_gdcode' => $g['gd_code'],
                't_cnt' => $t_cnt,
                't_weight' => ($t_cnt * $weight),
            ]);
            $eCnt = $this->orders->Update_Package_Info($fk_pcode, ['pcode' => $fk_pcode, 'cnt' => $t_cnt, 'weight' => ($t_cnt * $weight)]);

            $Log = 'Order_Step:' . $this->OrderStepName($nextstep) . '|ostep:' . $nowstep . '|nstep:' . $nextstep . '|data:' . $sn;
            $this->Log_Reg($mi_code, 'Order_Step', $Log);

            $this->orders->Update_Order_Step($sn, $nextstep);
            return $eCnt;
        });

        return $this->respond(ResultDTO::success(['ecnt' => $eCnt]));
    }

    public function Load_Pharm_Package(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $page = $params['page'] ?? 1;
        $datas = [
            'page' => $page,
            'pcnt' => $params['pCnt'] ?? 10,
            'sdate' => $params['sdate'] ?? '',
            'edate' => $params['edate'] ?? '',
            'cfcode' => $params['cfcode'] ?? '',
            'delistatus' => $params['deliStatus'] ?? '',
            'skey' => $params['skey'] ?? '',
            'micode' => $this->user()['mi_code'],
        ];
        $list = [];
        $totalRs = $this->orders->Cnt_Order_Package_Pharm($datas);
        foreach ($this->orders->Load_Order_Package_Pharm($datas) as $d) {
            $list[] = [
                'sn' => $d['sn'],
                'pcode' => $d['pcode'],
                'cfcode' => $d['cfcode'],
                'cfname' => $d['cfname'],
                't_cnt' => $d['t_cnt'],
                't_weight' => $d['t_weight'],
                'delitype' => $d['delitype'],
                'delicode' => $d['delicode'],
                'delidate' => $d['delidate'],
                'p_type' => $d['p_type'],
                'pa_regdate' => fn_Short_Date($d['pa_regdate']),
            ];
        }

        return $this->respond(ResultDTO::success(['list' => $list, 'tcnt' => count($list), 'nPage' => $page + 1, 'totalRs' => $totalRs]));
    }

    /** No owner check on pcode in CI4 (§6-16). */
    public function Load_Pharm_PackageDetail(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $pcode = $params['pcode'] ?? '';
        if (empty($pcode)) {
            return $this->respond(ResultDTO::fail('Error004', [], '잘못된 접근입니다.'));
        }
        $list = [];
        foreach ($this->orders->Load_Order_Package_List($pcode) as $d) {
            $list[] = [
                'sn' => $d['sn'],
                'pa_code' => $d['pa_code'],
                'gd_status' => $d['gd_status'],
                'fk_pcode' => $d['fk_pcode'],
                'fk_hncode' => $d['hn_code'],
                'hn_name' => $d['hn_name'],
                't1_value' => $d['t1_name'],
                't2_value' => $d['t2_name'],
                't_cnt' => $d['t_cnt'],
                't_weight' => $d['t_weight'],
                'delidate' => $d['gd_delidate'],
            ];
        }

        return $this->respond(ResultDTO::success(['list' => $list, 'tcnt' => count($list)]));
    }

    /** No owner check on pcode in CI4 (§6-16). */
    public function Update_Pharm_Delivery_Info(): JsonResponse
    {
        if ($fail = $this->guard($params)) {
            return $fail;
        }
        $pcode = $params['pCode'] ?? '';
        $packageStep = $params['pStep'] ?? '';
        $orderStep = $params['oStep'] ?? '';
        $deliType = $params['deliType'] ?? '';
        $deliCode = $params['deliCode'] ?? '';
        if (empty($pcode) || empty($packageStep) || empty($orderStep)) {
            return $this->respond(ResultDTO::fail('Error004', [], '잘못된 접근입니다.'));
        }
        $Rs = $this->orders->Load_Order_Package_List($pcode);
        if (empty($Rs)) {
            return $this->respond(ResultDTO::fail('Error005', [], '존재하지 않는 배송정보입니다.'));
        }
        $t_arr = array_column($Rs, 'fk_gdcode');

        if (! empty($deliType) || ! empty($deliCode)) {
            $now = now()->toDateTimeString();
            $params1 = ['gd_status' => $orderStep, 'delicode' => $deliCode, 'delitype' => $deliType, 'delidate' => $now];
            $params2 = ['p_type' => $packageStep, 'delicode' => $deliCode, 'delitype' => $deliType, 'delidate' => $now];
        } else {
            $params1 = ['gd_status' => $orderStep];
            $params2 = ['p_type' => $packageStep];
        }
        $Cnt2 = DB::transaction(function () use ($t_arr, $params1, $pcode, $params2) {
            $this->orders->Process_Order_StepInfo($t_arr, $params1);
            return $this->orders->Update_Package_StepInfo($pcode, $params2);
        });

        return $this->respond(ResultDTO::success(['ecnt' => $Cnt2]));
    }

    /* ======================= helpers ======================= */

    /** login -> token -> role -> params (non-empty array), as in every CI4 action. */
    private function guard(&$params, array $roles = self::PHARM, bool $requireParams = true, string $deniedMessage = '접근권한이 없습니다.'): ?JsonResponse
    {
        $params = [];
        if ($fail = $this->requireLoginAndToken()) {
            return $fail;
        }
        if (! in_array($this->user()['mi_type'], $roles)) {
            return $this->respond(ResultDTO::fail('Error002', [], $deniedMessage));
        }
        if ($requireParams) {
            $params = $this->params();
            if (empty($params)) {
                return $this->respond(ResultDTO::fail('Error003', [], '올바른 데이터 형식이 아닙니다.'));
            }
        }
        return null;
    }

    private function user(): array
    {
        return $this->GetSessionData()['user'];
    }

    /**
     * 주문내역 row: getUnitInfo() takes a BOX count for 박스 medicines (product lists pass 1 =
     * one box), but herb_order_goods.gd_cnt is a PACK count (ApiDecocController::orderLine stores
     * boxes x hn_package_cnt). Passing gd_cnt straight in showed 박스 orders 15x too big
     * (e.g. 1 box = 15 packs -> "225Box", 15 x the price). Here: defaultCnt = boxes for 박스
     * (packs for 팩), totalPrice = the ordered amount gd_price (gd_cnt x price if it is empty).
     */
    private function orderUnitInfo(array $d): array
    {
        $info = $this->getUnitInfo((int) $d['hn_package_type'], (int) $d['hn_package_cnt'], (int) $d['w_value'], 1, (int) $d['price']);
        $packs = (int) $d['gd_cnt'];
        $perBox = (int) $d['hn_package_cnt'];
        $isBox = (int) $d['hn_package_type'] !== 1 && $perBox > 0;
        $info['defaultCnt'] = $isBox
            ? ($packs % $perBox === 0 ? intdiv($packs, $perBox) : round($packs / $perBox, 2))
            : $packs;
        // 구매량 text: "2Box", or for older lines that are not whole boxes "3Box 10개" / "1개".
        $boxes = $isBox ? intdiv($packs, $perBox) : 0;
        $rest = $isBox ? $packs % $perBox : $packs;
        $info['buyStr'] = trim(($boxes > 0 ? number_format($boxes) . 'Box ' : '') . ($rest > 0 || $boxes === 0 ? number_format($rest) . '개' : ''));
        $info['totalPrice'] = (int) $d['gd_price'] > 0 ? (int) $d['gd_price'] : $packs * (int) $d['price'];
        return $info;
    }

    /** CI4 ResponseTrait::failNotFound() body. */
    private function failNotFound(string $message): JsonResponse
    {
        return $this->respond(['status' => 404, 'error' => 404, 'messages' => ['error' => $message]], 404);
    }
}
