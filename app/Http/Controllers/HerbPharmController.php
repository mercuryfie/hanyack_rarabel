<?php

namespace App\Http\Controllers;

use App\Repositories\HerbRepository;
use App\Repositories\MemberRepository;
use App\Repositories\OrderRepository;
use App\Repositories\PharmRepository;
use Illuminate\Support\Facades\DB;

/**
 * Port of CI4 App\Controllers\HerbPharmController (Mypharm/* screens, 약재상).
 * CI4 constructor Check_Auth([master, pharm]) -> route middleware role:master,pharm.
 *
 * CI4 quirks kept 1:1 (MIGRATION.md §6-34):
 *  - `fn_Alert(...)`/`fn_AlertClose(...)` followed by `return ''` / `return;` / no return:
 *    CI4 sets the alert on the shared response, but CodeIgniter::gatherOutput() then replaces the
 *    body with the (empty) controller output -> the user gets a BLANK page, never the alert.
 *    Laravel returns the same empty body ('').
 *  - mobile views (mobile/pharm/*) do not exist in CI4 either -> 500 on a mobile UA.
 *  - Load_ItemDetail is not routed in CI4 -> not ported.
 */
class HerbPharmController extends Controller
{
    public function __construct(
        private HerbRepository $herb,
        private OrderRepository $order,
        private MemberRepository $member,
        private PharmRepository $pharm,
    ) {
    }

    /** web view, or mobile/pharm/* (missing in CI4 too) on a mobile UA. */
    private function webOrMobile(string $name, array $data)
    {
        return fn_MobileCheck() ? view("mobile.pharm.{$name}", $data) : view("web.pharm.{$name}", $data);
    }

    /** GET screens whose skey/page come from POST (always empty on a GET route, as in CI4). */
    private function listBody(): array
    {
        return ['skey' => $this->post('skey'), 'page' => $this->post('page', 1), 'limit' => 50];
    }

    public function deliveryInfo()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        return view('web.pharm.deliInfo_View', $this->mainData($s, '상품등록', ['header', 'left_menu']));
    }

    public function claimList()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        return view('web.pharm.claimList_View', $this->mainData($s, '약재리스트', ['header', 'left_menu', 'search'], ['body' => $this->listBody()]));
    }

    /** Box label (statementBox) and pallet label (statementPallet) — same data, different view. */
    private function packageLabel(string $viewName)
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return ''; // CI4: fn_AlertClose + return '' -> blank page
        }
        $hncode = request()->query('cd') ?? '';
        if (empty($hncode)) {
            return '';
        }
        $Rs = $this->order->Load_Order_Package_ListByPacode($hncode);
        if (empty($Rs)) {
            return '';
        }
        $d_arr = [
            'pacode' => $Rs[0]['pa_code'],
            'hncode' => $Rs[0]['hn_code'],
            'hpcode' => $Rs[0]['hp_code'],
            'hn_name' => $Rs[0]['hn_name'],
            'mi_name' => $Rs[0]['mi_name'],
            'e_date' => fn_Short_Date($Rs[0]['hn_expired_date']),
            'de_name' => $Rs[0]['decoc_name'],
            'unitWeight' => $Rs[0]['w_name'],
        ];
        return view($viewName, $this->mainData($s, '박스라벨출력', ['header', 'left_menu', 'search'], ['body' => $d_arr]));
    }

    public function statementBox()
    {
        return $this->packageLabel('web.pharm.statementBox_View');
    }

    public function statementPallet()
    {
        return $this->packageLabel('web.pharm.statementPallet_View');
    }

    public function Statement()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return '';
        }
        $pcode = request()->query('cd') ?? '';
        if (empty($pcode)) {
            return '';
        }
        $package = $this->order->Load_Order_PackageByPcode($pcode);
        if (empty($package)) {
            return '';
        }
        $company = $this->order->Load_Company($package[0]['mi_code']);
        $pList = $this->order->Load_Order_Package_List($pcode);
        if (empty($pList)) {
            return '';
        }
        $p_arr = [
            'sn' => $package[0]['sn'],
            'pcode' => $package[0]['pcode'],
            'regdate' => fn_Short_Date($package[0]['pa_regdate']),
            'ptype' => $package[0]['p_type'],
        ];
        $list = [];
        $i = 1;
        foreach ($pList as $d) {
            $list[] = [
                'num' => $i++,
                'pa_code' => $d['pa_code'],
                'hn_code' => $d['hn_code'],
                'hn_name' => $d['hn_name'],
                't_cnt' => $d['t_cnt'],
                't_weight' => $d['t_weight'],
                'delidate' => $d['gd_delidate'],
            ];
        }
        $body = ['info' => $p_arr, 'company' => $company, 'sub' => $list];
        return view('web.pharm.statement_View', $this->mainData($s, '거래명세서', ['header', 'left_menu', 'search'], ['body' => $body]));
    }

    /**
     * 거래명세서 (기간별 거래보고) popup of 약재 거래내역 (tradeMedicineList "거래명세서 출력").
     * CI4 left the data loading commented out (fixed sample rows). Now: the trade rows checked in
     * the list (tcodes) of this company, oldest first, in the popup's columns, with totals by 구분.
     * The list's search (sdate/edate, stype, vendor, skey) is shown in the header; without tcodes
     * the statement falls back to every row of that search.
     *   구분 logtype 1 = 구매 (계정과목 매입), 2 = 판매 (매출) — the list's own labels.
     *   금액 = price; 세액 = 10% of 금액 when the medicine is taxable (v_pharm_medicine.is_taxable), else 0;
     *   합계 = 금액 + 세액.
     */
    public function HerbStatement()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return '';
        }
        $q = fn ($k) => trim((string) request()->query($k, ''));
        $isDate = fn ($d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
        $params = [
            'micode' => $s['user']['mi_code'],
            'sdate' => $isDate($q('sdate')) ? $q('sdate') : '',
            'edate' => $isDate($q('edate')) ? $q('edate') : '',
            'stype' => in_array($q('stype'), ['1', '2'], true) ? $q('stype') : '',
            'vendor' => $q('vendor'),
            'skey' => $q('skey'),
        ];
        // Only the rows checked in the list (tcodes=TDH...,TDH...). The search conditions stay in
        // the header but do not filter the checked rows (the user may have changed them after searching).
        $query = $params;
        if (request()->has('tcodes')) {
            $query = ['micode' => $params['micode'], 'tcodes' => array_values(array_filter(
                array_map('trim', explode(',', $q('tcodes'))),
                fn ($c) => preg_match('/^[A-Za-z0-9_-]{1,40}$/', $c)
            ))];
        }

        $typeName = ['1' => ['구매', '매입'], '2' => ['판매', '매출']];
        $rows = [];
        $totals = ['2' => ['cnt' => 0, 'amount' => 0, 'tax' => 0, 'sum' => 0], '1' => ['cnt' => 0, 'amount' => 0, 'tax' => 0, 'sum' => 0]];
        foreach ($this->pharm->Load_Pharm_TradeMedicine_Statement($query) as $d) {
            $type = (string) $d['logtype'] === '1' ? '1' : '2';
            $amount = (int) $d['price'];
            $tax = (int) $d['is_taxable'] === 1 ? (int) floor($amount * 0.1) : 0;
            $rows[] = [
                'date' => fn_Short_Date($d['reg_date']),
                'type' => $typeName[$type][0],
                'account' => $typeName[$type][1],
                'name' => $d['hn_name'],
                'origin' => $d['n_value'],
                'vendor' => $d['ve_name'],
                'unit' => $d['w_name'],
                'weight' => fnFormatWeight((float) $d['quantity']), // the list's "총 무게" (formatWeight)
                'unit_price' => (int) $d['unit_price'],
                'amount' => $amount,
                'tax' => $tax,
                'sum' => $amount + $tax,
                'tcode' => $d['tcode'],
            ];
            $totals[$type]['cnt']++;
            $totals[$type]['amount'] += $amount;
            $totals[$type]['tax'] += $tax;
            $totals[$type]['sum'] += $amount + $tax;
        }
        $grand = ['cnt' => 0, 'amount' => 0, 'tax' => 0, 'sum' => 0];
        foreach ($totals as $t) {
            foreach ($grand as $k => $_) {
                $grand[$k] += $t[$k];
            }
        }

        $body = [
            'issuer' => $s['user']['mi_name'],
            'target' => $params['vendor'] === '' ? '전체' : ($this->pharm->Load_Pharm_Vendor_Name($params['micode'], $params['vendor']) ?: '전체'),
            'stype' => $params['stype'] === '' ? '전체' : $typeName[$params['stype']][0],
            'skey' => $params['skey'],
            'period' => ($params['sdate'] !== '' && $params['edate'] !== '') ? $params['sdate'] . ' ~ ' . $params['edate'] : '전체',
            'rows' => $rows,
            'totals' => [
                ['판매', '매출'] + $totals['2'],
                ['구매', '매입'] + $totals['1'],
            ],
            'grand' => $grand,
        ];
        return view('web.pharm.herbStatement_View', $this->mainData($s, '거래명세서', ['header', 'left_menu', 'search'], ['body' => $body]));
    }

    /** CI4 option-list loop: $empty when no rows, else $first + $make(row) for each row. */
    private function options(array $rows, string $empty, string $first, callable $make): string
    {
        if (fn_ArrayCnt($rows) <= 0) {
            return $empty;
        }
        $html = $first;
        foreach ($rows as $d) {
            $html .= $make($d);
        }
        return $html;
    }

    public function register()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        $rcode = $this->get('rc');
        $none = '<option selected value="0">옵션 없음.</option>';
        $choose = '<option selected value="0" selected>선택하세요.</option>';

        $option2 = $this->options($this->herb->Load_option2(['t2_code', 't2_value']), $none, $choose,
            fn ($d) => "<option value='{$d['t2_code']}'>{$d['t2_value']}</option>");
        $option3 = $this->options($this->herb->Load_option3(['w_code', 'w_name', 'w_value']), $none, $choose,
            fn ($d) => "<option value='{$d['w_code']}' data-val='{$d['w_value']}'>{$d['w_name']}</option>");
        $nation = $this->options($this->herb->Load_option_nation(['n_code', 'n_key', 'n_value', 'is_taxable']), $none, $choose,
            fn ($d) => "<option value='{$d['n_key']}' data-tax='{$d['is_taxable']}'>{$d['n_value']}</option>");

        $info = [];
        if ($rcode != '') {
            $cRs = $this->herb->Load_Product_Code($rcode); // v_product_info_all (missing in dev, §6-30)
            if (fn_ArrayCnt($cRs) > 0) {
                $d = $cRs[0];
                $info = ['code' => $d['hn_code'], 'mdname' => $d['fk_mdname'], 'medicode' => $d['fk_medicode'], 'mdcode' => $d['fk_mdcode']];
            }
        }

        $body = [
            'uid' => $s['user']['uid'],
            'micode' => $s['user']['mi_code'],
            'option2' => $option2,
            'option3' => $option3,
            'nation' => $nation,
            'info' => $info,
        ];
        return view('web.pharm.register_View', $this->mainData($s, '상품등록', ['header', 'left_menu'], ['body' => $body]));
    }

    /**
     * CI4: no login check, the owner uid comes from POST p_uid (§6-35). Missing fields are
     * undefined-key 500s like CI4. Unlike CI4 the product + prices + isSell update run in one
     * transaction, so a 500 half-way (e.g. no `unuse` field) leaves nothing behind.
     */
    public function herbReg_Do()
    {
        $post = request()->post();
        if (empty($post)) {
            return $this->respond(['result' => 'type101', 'info' => '', 'message' => '필수 입력값을 확인하여주세요.']);
        }
        $post = $this->blankAll($post);

        return DB::transaction(function () use ($post) {
            $NewCode = $this->Make_Code(1);
            $data = [
                'hn_ID' => $post['p_uid'],
                'hn_code' => $NewCode,
                'fk_micode' => $post['micode'],
                'fk_mdcode' => $post['mdcode'],
                'fk_medicode' => $post['medicode'],
                'fk_mdname' => $post['mdname'],
                'fk_ncode' => $post['o_nation'],
                'fk_t1code' => $post['gubun1'],
                'fk_t2code' => $post['o_option2'],
                'fk_wcode' => $post['o_weight'],
                'hn_name' => $post['o_name'],
                'hn_number' => $post['o_number'],
                'hn_bigsell' => $post['hn_bigsell'],
                'hn_DateMethod' => $post['method'],
                'hn_MakeDate' => $post['makedate'],
                'hn_sellSDate' => $post['s_date'],
                'hn_sellEDate' => $post['e_date'],
                'hn_desc' => $post['editor_data'],
                'hn_boxCnt' => $post['boxCnt'],
                'hn_isSell' => 1,
                'hn_isok' => 100,
            ];
            $Cnt = $this->herb->Insert_Product($data);
            if (! ($Cnt > 0)) {
                return $this->respond(['result' => 'type102', 'info' => '', 'message' => '']);
            }
            $price = [[
                'fk_hncode' => $NewCode, 'hn_method' => 1, 'hn_gPrice' => $post['hn_gPrice_1'],
                'hn_pPrice' => $post['hn_pPrice_1'], 'hn_stock' => $post['hn_stock_1'], 'hn_period' => 0,
            ]];
            if (($post['hn_add_2'] ?? '') != '') {
                $price[] = [
                    'fk_hncode' => $NewCode, 'hn_method' => 2, 'hn_gPrice' => $post['hn_gPrice_2'],
                    'hn_pPrice' => $post['hn_pPrice_2'], 'hn_stock' => 0, 'hn_period' => $post['hn_period'],
                ];
            }
            $this->herb->Insert_Product_price($price);
            if ($post['unuse'] == 'on') {
                $this->herb->Update_Product_isSell($post['mdcode'], $NewCode, 0);
            }
            return $this->respond(['result' => 'ok', 'info' => ['code' => $NewCode], 'message' => 'success']);
        });
    }

    /**
     * 약재 수정 저장 (herbModifier_View -> herb_Edit_Do.js). Writes herb_medicine_pharm, the
     * base table of v_pharm_medicine the screen reads (CI4 wrote the old herb_product).
     *
     * Saved:
     *  - 상세설명 (hn_desc), 적정재고 (optimal_stock_g = formatWeightConvert(입력값, T/KG/G) -> optimal_stock
     *    in g), hn_update on herb_medicine_pharm.
     *  - 근당가격 (hn_gPrice_1), when changed: saved as `price` — the base 근당가격 shown at the top of
     *    생산 내역 > 가격수정 — in a new herb_medicine_pharm_price row of the latest production lot,
     *    with that lot's grade prices unchanged, like Insert_Pharm_Medicine_Price (older price rows
     *    of the medicine is_del = 1).
     * Actual stock is not changed here (생산 내역 입고/출고). 포장가격, 구매방법/정기구독 and 대량구매
     * are not on the screen.
     * Images/attachments go through Api/Upload_file (herb_medicine_pharm_file for these codes).
     *
     * Checks: CI4's p_uid member check is kept (type111) and the login must be the same
     * company as the medicine (master: any) — CI4 trusted the posted p_uid alone (§6-35).
     */
    public function Herb_Edit_Do()
    {
        $post = request()->post();
        if (empty($post)) {
            return $this->respond(['result' => 'type101', 'info' => '', 'message' => '필수 입력값을 확인하여주세요.']);
        }
        $post = $this->blankAll($post);
        $hncode = $post['hncode'] ?? '';
        $mRs = $this->member->Load_Member_Uid($post['p_uid'] ?? '');
        if (fn_ArrayCnt($mRs) <= 0) {
            return $this->respond(['result' => 'type111', 'info' => '', 'message' => '존재하지 않는 로그인 정보 입니다. ']);
        }
        $info = $hncode === '' ? [] : $this->herb->Load_Medicine_info($hncode, ['hn_code', 'fk_micode', 'hp_code', 'price']); // v_pharm_medicine
        if (fn_ArrayCnt($info) <= 0) {
            return $this->respond(['result' => 'type102', 'info' => '', 'message' => '선택하신 HB코드는 존재하지 않는 약재 입니다.']);
        }
        $s = $this->GetSessionData();
        $isMaster = $s['islogin'] && $s['user']['mi_type'] === AUTH_MASTER;
        $sameCompany = $info[0]['fk_micode'] == $mRs[0]['fk_micode']
            && $s['islogin'] && $info[0]['fk_micode'] == $s['user']['mi_code'];
        if (! $isMaster && ! $sameCompany) {
            return $this->respond(['result' => 'type103', 'info' => '', 'message' => '약재 수정은 등록업체만 가능합니다.']);
        }

        $cur = $info[0];
        $fail = fn ($code, $msg) => $this->respond(['result' => $code, 'info' => '', 'message' => $msg]);
        $gPrice = str_replace(',', '', trim((string) ($post['hn_gPrice_1'] ?? '')));
        if ($gPrice !== '' && ! ctype_digit($gPrice)) {
            return $fail('type104', '근당가격은 숫자만 입력하세요.');
        }
        // 적정재고: herbModifier_View sends the typed value (hn_stock_1, in T/KG/G) and the g value
        // control.js formatWeightConvert() made from it (optimal_stock_g). Only g is stored.
        // (herbModifier_View2 has no unit select: hn_stock_1 is taken as g.)
        $typed = str_replace(',', '', trim((string) ($post['hn_stock_1'] ?? '')));
        if ($typed !== '' && (! is_numeric($typed) || (float) $typed < 0)) {
            return $fail('type104', '적정재고는 0 이상의 숫자만 입력하세요.');
        }
        $grams = array_key_exists('optimal_stock_g', $post) ? str_replace(',', '', trim((string) $post['optimal_stock_g'])) : $typed;
        if ($grams !== '' && (! is_numeric($grams) || (float) $grams < 0)) {
            return $fail('type104', '적정재고는 0 이상의 숫자만 입력하세요.');
        }
        $stock = ($typed === '' || $grams === '') ? '' : (string) (int) round((float) $grams); // optimal_stock is int(11), g

        $newGeun = $gPrice === '' ? null : (int) $gPrice;
        $priceChanged = $newGeun !== null && $newGeun !== (int) $cur['price'];
        if ($priceChanged && empty($cur['hp_code'])) {
            return $fail('type105', '생산 등록된 약재만 가격을 수정할 수 있습니다.');
        }

        DB::transaction(function () use ($hncode, $post, $cur, $newGeun, $priceChanged, $stock) {
            $info = ['hn_desc' => $post['editor_data'] ?? '', 'hn_update' => date('Y-m-d H:i:s')];
            if ($stock !== '') {
                $info['optimal_stock'] = (int) $stock; // 적정재고
            }
            $this->pharm->Update_Pharm_Medicine_Info($hncode, $info);
            if ($priceChanged) {
                // 근당가격 is the base price only: the lot's grade prices (set in 생산 내역 > 가격수정)
                // are carried over unchanged. A lot with no price row yet gets them from the
                // company's grade rates (control.js getDiscountPrice()).
                $prev = collect($this->pharm->Load_Pharm_Medicine_Price($cur['hp_code']))->sortByDesc('sn')->first();
                $row = ['fk_hpcode' => $cur['hp_code'], 'fk_hncode' => $hncode, 'price' => $newGeun];
                $gRs = $prev ? [] : $this->pharm->Load_Pharm_Medicine_GPrice($cur['fk_micode']);
                foreach (['a' => PRICE_GROUP_A, 'b' => PRICE_GROUP_B, 'c' => PRICE_GROUP_C, 'd' => PRICE_GROUP_D, 'e' => PRICE_GROUP_E] as $g => $default) {
                    if ($prev) {
                        $row["grade_$g"] = $prev["grade_$g"];
                    } else {
                        $rate = empty($gRs) ? (float) $default : (float) $gRs[0]["grade_$g"];
                        $row["grade_$g"] = (int) floor($newGeun * (1 + $rate / 100));
                    }
                }
                $this->pharm->Update_Pharm_Medicine_Price($hncode, ['is_del' => 1]);
                $this->pharm->Insert_Pharm_Medicine_Price($row);
            }
        });
        return $this->respond(['result' => 'ok', 'info' => ['code' => $hncode], 'message' => '']);
    }

    public function materialList()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        return $this->webOrMobile('materialList_View', $this->mainData($s, '상품리스트', ['header', 'left_menu', 'search'], ['body' => ['pCnt' => 30]]));
    }

    public function materialLog()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        $body = ['mtcode' => request()->query('mc') ?? '', 'mtname' => request()->query('mn') ?? '', 'pCnt' => 30];
        return $this->webOrMobile('materialLog_View', $this->mainData($s, '상품리스트', ['header', 'left_menu', 'search'], ['body' => $body]));
    }

    public function medicineLog()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        $body = [
            'hncode' => request()->query('hn') ?? '',
            'hpcode' => request()->query('hp') ?? '',
            'hnname' => request()->query('nm') ?? '',
            'pCnt' => 30,
        ];
        return $this->webOrMobile('medicineLog_View', $this->mainData($s, '상품리스트', ['header', 'left_menu', 'search'], ['body' => $body]));
    }

    private function vendorOptions($micode): string
    {
        $option = '';
        foreach ($this->pharm->Load_Pharm_Vendor($micode) as $d) {
            $option .= "<option value='{$d['ve_code']}'>{$d['ve_name']}</option>";
        }
        return $option;
    }

    public function tradeMaterialList()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        $micode = $s['user']['mi_code'];
        if (empty($micode)) {
            return ''; // CI4: fn_Alert + return '' -> blank
        }
        $body = ['pCnt' => 30, 'vcode' => request()->query('cd') ?? '', 'option' => $this->vendorOptions($micode)];
        return $this->webOrMobile('tradeMaterial_View', $this->mainData($s, ' 원자재거래내역', ['header', 'left_menu', 'search'], ['body' => $body]));
    }

    public function tradeMedicineList()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        $micode = $s['user']['mi_code'];
        if (empty($micode)) {
            return '';
        }
        $body = ['pCnt' => 30, 'option' => $this->vendorOptions($micode)];
        return $this->webOrMobile('tradeMedicine_View', $this->mainData($s, '약재 거래내역', ['header', 'left_menu', 'search'], ['body' => $body]));
    }

    public function prodList()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        $hncode = request()->query('cd') ?? '';
        if (empty($hncode)) {
            return '';
        }
        $Rs = $this->herb->Load_Medicine_info($hncode);
        if (empty($Rs)) {
            return '';
        }
        $gRs = $this->pharm->Load_Pharm_Medicine_GPrice($s['user']['mi_code']);
        $grade = empty($gRs)
            ? ['grade_a' => PRICE_GROUP_A, 'grade_b' => PRICE_GROUP_B, 'grade_c' => PRICE_GROUP_C, 'grade_d' => PRICE_GROUP_D, 'grade_e' => PRICE_GROUP_E]
            : ['grade_a' => $gRs[0]['grade_a'], 'grade_b' => $gRs[0]['grade_b'], 'grade_c' => $gRs[0]['grade_c'], 'grade_d' => $gRs[0]['grade_d'], 'grade_e' => $gRs[0]['grade_e']];
        $body = [
            'hncode' => $hncode,
            'hnname' => $Rs[0]['hn_name'],
            'wvalue' => $Rs[0]['w_value'],
            'wname' => $Rs[0]['w_name'],
            'pcnt' => 30,
            'grade' => $grade,
        ];
        return $this->webOrMobile('prodList_View', $this->mainData($s, '상품리스트', ['header', 'left_menu', 'search'], ['body' => $body]));
    }

    public function vendorList()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        return $this->webOrMobile('vendorList_View', $this->mainData($s, '상품리스트', ['header', 'left_menu', 'search'], ['body' => $this->listBody()]));
    }

    public function customerList()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        return $this->webOrMobile('customerList_View', $this->mainData($s, '상품리스트', ['header', 'left_menu', 'search'], ['body' => $this->listBody()]));
    }

    public function herbList()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        return $this->webOrMobile('herbListPharm_View', $this->mainData($s, '상품리스트', ['header', 'left_menu', 'search'], ['body' => $this->listBody()]));
    }

    public function registerAll()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        return view('web.pharm.registerAll_View', $this->mainData($s, '상품등록', ['header', 'left_menu']));
    }

    /**
     * herb_Edit / herb_Edit2: same data; Edit2 has slightly different "선택하세요." options.
     * Unknown hd -> CI4 fn_Alert without return -> blank page.
     *
     * Data source: v_pharm_medicine (herb_medicine_pharm + latest production / price), the rows
     * the 약재관리 list shows. CI4 read the old product view v_product_info_all (herb_product,
     * PRD codes), so a PA code never opened (500 on dev, §6-30). The screens are unchanged:
     * pharmEditData() maps the view's columns onto the keys they use.
     */
    private function herbEdit(bool $v2)
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        $hncode = $this->get('hd');
        $Rs = $hncode === '' ? [] : $this->herb->Load_Medicine_info($hncode); // v_pharm_medicine
        if (fn_ArrayCnt($Rs) <= 0) {
            return '';
        }
        [$data, $price, $fname] = $this->pharmEditData($Rs[0]);
        $n_key = $data['n_key'];
        $fk_wcode = $data['fk_wcode'];
        $fk_t2code = $data['fk_t2code'];
        $none = '<option selected value="0">옵션 없음.</option>';
        $choose = $v2 ? '<option selected value="0">선택하세요.</option>' : '<option selected value="0" selected>선택하세요.</option>';

        $option2 = $this->options($this->herb->Load_option2(['t2_code', 't2_value']), $none, $choose,
            fn ($d) => $d['t2_code'] == $fk_t2code
                ? '<option value="' . $d['t2_code'] . '" selected>' . $d['t2_value'] . '</option>'
                : '<option value="' . $d['t2_code'] . '">' . $d['t2_value'] . '</option>');
        $option3 = $this->options($this->herb->Load_option3(['w_code', 'w_name', 'w_value']), $none, $choose,
            fn ($d) => $d['w_code'] == $fk_wcode
                ? '<option value="' . $d['w_code'] . '" data-val="' . $d['w_value'] . '" selected>' . $d['w_name'] . '</option>'
                : '<option value="' . $d['w_code'] . '" data-val="' . $d['w_value'] . '" >' . $d['w_name'] . '</option>');
        $nation = $this->options($this->herb->Load_option_nation(['n_code', 'n_key', 'n_value']), $none,
            $v2 ? '<option selected value="">선택하세요.</option>' : $choose,
            fn ($d) => $d['n_key'] == $n_key
                ? '<option value="' . $d['n_key'] . '" selected>' . $d['n_value'] . '</option>'
                : '<option value="' . $d['n_key'] . '">' . $d['n_value'] . '</option>');

        $body = [
            'uid' => $s['user']['uid'],
            'mi_code' => $s['user']['mi_code'],
            'option2' => $option2,
            'option3' => $option3,
            'nation' => $nation,
            'data' => $data,
            'fname' => $fname,
            // CI4 left price out for Edit2, but herbModifier_View2 reads $body['price'] -> 500 there too.
            'price' => $price,
        ];
        return view($v2 ? 'web.pharm.herbModifier_View2' : 'web.pharm.herbModifier_View',
            $this->mainData($s, '약재수정', ['header', 'left_menu'], ['body' => $body]));
    }

    /**
     * v_pharm_medicine row -> [data, price, fname] in the shape herbModifier_View(2) expects
     * (the old herb_product keys). Columns the new model does not have stay ''.
     *   제조번호 hn_number   <- hn_batch_no (latest production)
     *   박스당갯수 hn_boxCnt  <- hn_package_cnt
     *   제조일자/유통기한 hn_sellSDate/hn_sellEDate <- hn_product_date / hn_expired_date
     *   구분/가공방법 t1_value/t2_value <- t1_name / t2_name
     *   일반구매 price[0]: 근당가격 = price (the base 근당가격 of 생산 내역 > 가격수정),
     *                     포장가격 = round(price x w_value / 600) (calcPricePerGeun(); the screen has it
     *                     commented out), hn_stock = 적정재고 optimal_stock (g; shown as T/KG/G by the view)
     *   정기구독 price[1], price[2]: no such prices in the new model -> empty (unchecked)
     *   대표이미지 <- herb_medicine_pharm_file typ 1, 시험성적서 <- hn_exam (latest production)
     */
    private function pharmEditData(array $r): array
    {
        $data = $r + [
            'hn_number' => $r['hn_batch_no'] ?? '',
            'hn_boxCnt' => $r['hn_package_cnt'] ?? '',
            'hn_sellSDate' => $r['hn_product_date'] ?? '',
            'hn_sellEDate' => $r['hn_expired_date'] ?? '',
            't1_value' => $r['t1_name'] ?? '',
            't2_value' => $r['t2_name'] ?? '',
            'hn_DateMethod' => '',
        ];

        $empty = ['hn_method' => '', 'hn_gPrice' => '', 'hn_pPrice' => '', 'hn_stock' => '', 'hn_period' => '', 'hn_sellmethod' => '', 'hn_weight' => ''];
        $geun = (float) ($r['price'] ?? 0);
        $weight = (float) ($r['w_value'] ?? 0);
        $price = [
            ['hn_method' => 1, 'hn_gPrice' => $geun > 0 ? (int) $geun : '',
                'hn_pPrice' => $geun > 0 && $weight > 0 ? (int) round($geun * $weight / 600) : '',
                'hn_stock' => $r['optimal_stock'] ?? '', 'hn_period' => '', 'hn_sellmethod' => '', 'hn_weight' => ''],
            $empty,
            $empty,
        ];

        // Files uploaded on this screen (Upload_file -> herb_medicine_pharm_file) win; the 시험성적서
        // falls back to the latest production's hn_exam. Last one wins, like Product_FileInfo().
        $fname = ['img' => '', 'data' => (string) ($r['hn_exam'] ?? '')];
        foreach ($this->pharm->Load_Pharm_Medicine_File($r['hn_code'], ['typ', 'fname']) as $f) {
            if ($f['typ'] == 1) {
                $fname['img'] = $f['fname'];
            } elseif ($f['typ'] == 2) {
                $fname['data'] = $f['fname'];
            }
        }

        return [$data, $price, $fname];
    }

    public function herb_Edit()
    {
        return $this->herbEdit(false);
    }

    public function herb_Edit2()
    {
        return $this->herbEdit(true);
    }

    public function burkOrder()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        $none = '<option selected value="0">옵션 없음.</option>';
        $choose = '<option selected value="">선택하세요.</option>';
        $body = [
            'uid' => $s['user']['uid'],
            'micode' => $s['user']['mi_code'],
            'option2' => $this->options($this->herb->Load_option2(['t2_code', 't2_value']), $none, $choose,
                fn ($d) => '<option value="' . $d['t2_code'] . '">' . $d['t2_value'] . '</option>'),
            'option3' => $this->options($this->herb->Load_option3(['w_code', 'w_name', 'w_value']), $none, $choose,
                fn ($d) => '<option value="' . $d['w_code'] . '">' . $d['w_name'] . '</option>'),
            'nation' => $this->options($this->herb->Load_option_nation(['n_code', 'n_key', 'n_value']), $none, $choose,
                fn ($d) => '<option value="' . $d['n_key'] . '">' . $d['n_value'] . '</option>'),
        ];
        return view('web.pharm.burkOrder_View', $this->mainData($s, '상품등록', ['header', 'left_menu'], ['body' => $body]));
    }

    private function decocOptions(): string
    {
        $miHtml = '';
        foreach ($this->member->Load_Company_miType('decoc') as $d) {
            $miHtml .= '<option value="' . $d['mi_cfcode'] . '">' . $d['mi_name'] . '</option>';
        }
        return $miHtml;
    }

    public function shipList()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        return view('web.pharm.shipListPharm_View', $this->mainData($s, '배송내역', ['header', 'left_menu'], ['body' => ['decoc' => $this->decocOptions()]]));
    }

    public function PrnInfo()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        $hncode = request()->query('hn') ?? [];
        $hpcode = request()->query('hp') ?? [];
        if (empty($hncode) || empty($hpcode)) {
            return ''; // CI4: fn_AlertClose + return; -> blank
        }
        $fRs = $this->herb->Load_Product_PrdInfo($hncode, $hpcode);
        if (empty($fRs)) {
            return '';
        }
        $body = [
            'hpcode' => $fRs[0]['hp_code'],
            'mi_name' => $fRs[0]['mi_name'],
            'hnname' => $fRs[0]['hn_name'],
            'mi_address' => str_replace('|||', '  ', $fRs[0]['mi_busiaddr']),
            'mi_tel' => '',
            'mi_weigth' => $fRs[0]['w_name'],
            'mi_nation' => $fRs[0]['n_value'],
            'hn_batch_no' => $fRs[0]['hn_batch_no'],
            'hn_expired_date' => $fRs[0]['hn_expired_date'],
        ];
        return view('web.pharm.prn_Info_View', $this->mainData($s, '프린트', ['header', 'left_menu'], ['body' => $body]));
    }

    public function SetPrice()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        return $this->webOrMobile('SetPrice_View', $this->mainData($s, '등급별 가격 설정', ['header', 'left_menu']));
    }

    /** 환경설정 > 영업사원 관리 (Livewire App\Livewire\Pharm\SalesMember). */
    public function salesMember()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        return view('web.pharm.salesMember_View', $this->mainData($s, '영업사원 관리', ['header', 'left_menu']));
    }

    public function MemberList()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        return $this->webOrMobile('MemberList_View', $this->mainData($s, '등급별 가격 설정', ['header', 'left_menu']));
    }

    public function orderList()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        return view('web.pharm.orderListPharm_View', $this->mainData($s, '주문내역', ['header', 'left_menu'], ['body' => ['decoc' => $this->decocOptions()]]));
    }

    /**
     * 영업주문내역: the 주문내역 screen showing only 수기주문 (herb_order_sales), with the same filters
     * plus 영업사원 (전체 / 관리자 = no rep / each rep of this pharm, 미승인 ones too for old orders).
     */
    public function salesOrderList()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        $reps = app(\App\Repositories\SalesMemberRepository::class)->List_Sales_Member((string) $s['user']['mi_code']);
        return view('web.pharm.orderListPharm_View', $this->mainData($s, '영업주문내역', ['header', 'left_menu'], ['body' => [
            'decoc' => $this->decocOptions(),
            'salesMode' => true,
            'reps' => $reps,
        ]]));
    }

    public function deliveryList()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        return view('web.pharm.deliveryListPharm_View', $this->mainData($s, '상품등록', ['header', 'left_menu']));
    }

    public function dashBoard()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        return view('web.pharm.dashBoard_View', $this->mainData($s, '상품등록', ['header', 'left_menu']));
    }

    public function prdBarcode()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        return view('web.pharm.prdBarcode_View', $this->mainData($s, '상품등록', ['header', 'left_menu']));
    }

    public function prdBarcodePreview()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        $code = $this->get('cd');
        if ($code == '') {
            return '';
        }
        $fields = ['a.*', 'b.fk_micode', 'b.hn_name', 'b.mi_name', 'b.w_name', 'b.n_value', 'c.*', 'b.fk_mdcode'];
        $Rs = $this->herb->Load_Medicine_infoByHpcode($code, $fields);
        if (empty($Rs)) {
            return '';
        }
        $d = $Rs[0];
        if ($d['fk_micode'] != $s['user']['mi_code']) {
            return ''; // CI4: '해당 약제사의 약재코드가 아닙니다.' alert, lost -> blank
        }
        $micode = $d['fk_micode'];
        $cRs = $this->member->Load_Company_micode($micode);
        $phone = fn_ArrayCnt($cRs) > 0 ? $cRs[0]['mi_busitel'] : '';
        $authnumber = fn_ArrayCnt($cRs) > 0 ? $cRs[0]['mi_pharm_code'] : '';
        $add_arr = $this->LoadAddress($micode);

        $body = [
            'hncode' => $d['fk_hncode'],
            'hpcode' => $d['hp_code'],
            'hnname' => $d['hn_name'],
            'winame' => $d['mi_name'],
            'address' => fn_ArrayCnt($add_arr) > 0 ? $add_arr['address1'] : '',
            'phone' => $phone,
            'w_name' => $d['w_name'],
            'n_value' => $d['n_value'],
            'hn_number' => $d['hn_batch_no'],
            'hn_end' => fn_Short_Date($d['hn_expired_date']),
            'mdcode' => $d['fk_mdcode'],
            'auth' => $authnumber,
        ];
        return view('web.pharm.prdBarcodePreview_View', $this->mainData($s, '약재바코드', ['header', 'left_menu'], ['body' => $body]));
    }
}
