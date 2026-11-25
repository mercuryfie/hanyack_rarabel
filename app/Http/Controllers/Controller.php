<?php

namespace App\Http\Controllers;

use App\DTOs\ResultDTO;
use App\Repositories\LogRepository;
use App\Repositories\MemberRepository;
use App\Services\LoginSession;
use Illuminate\Http\JsonResponse;

/**
 * Port of CI4 App\Controllers\BaseController.
 *
 * Only the framework-level helpers are here so far. The domain helpers
 * (CancelorReturn, LoadPrice, LoadDecocOption, OrderStepName, ...) move in with the
 * API controllers that use them — ideally into App\Services rather than this class.
 */
abstract class Controller
{
    /** CI4 GetSessionData(): ['islogin' => bool, 'user' => [...]] */
    protected function GetSessionData(): array
    {
        return app(LoginSession::class)->get();
    }

    /** CI4 ResponseTrait::respond() — JSON, status 200. */
    protected function respond($data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, [], JSON_UNESCAPED_UNICODE);
    }

    /** CI4 $this->request->getPost('x') == '' ? $default : value */
    protected function post(string $key, $default = '')
    {
        $value = request()->post($key);
        return ($value === null || $value === '') ? $default : $value;
    }

    /**
     * Laravel's ConvertEmptyStringsToNull turns an empty field into null; the legacy tables
     * expect '' (CI4 stored ''), and many columns are NOT NULL. Use this where a request value
     * is written to the DB as-is. A missing key still errors like CI4 (the caller indexes it).
     */
    protected function blank($value)
    {
        return $value ?? '';
    }

    /** blank() for every value of a request array written as-is (e.g. Update_Pharm_Vendor). */
    protected function blankAll(array $values): array
    {
        return array_map(fn ($v) => is_array($v) ? $this->blankAll($v) : $this->blank($v), $values);
    }

    /** CI4: $this->request->getPost('params') ?? [] — the payload commonRequest() sends. [] if not a non-empty array. */
    protected function params(): array
    {
        $params = request()->post('params');
        return is_array($params) ? $params : [];
    }

    /**
     * The guard every "new style" Api action starts with in CI4:
     *   NoLogin  -> 로그인 필요,  Error001 -> 잘못된 토큰 (Bearer != session token)
     * Returns the failure response, or null when the request may proceed.
     */
    protected function requireLoginAndToken(string $noLoginMessage = '로그인이 필요합니다.'): ?JsonResponse
    {
        $session = $this->GetSessionData();
        if (! $session['islogin']) {
            return $this->respond(ResultDTO::fail('NoLogin', [], $noLoginMessage));
        }
        if (! Check_Token($session)) {
            return $this->respond(ResultDTO::fail('Error001', [], '잘못된 토큰입니다.'));
        }
        return null;
    }

    public function Check_Auth_API($AuthList): bool
    {
        $login = app(LoginSession::class);
        return $login->isLoggedIn() && in_array($login->role(), $AuthList, true);
    }

    public function Load_CfCode($mi_code)
    {
        $minfo = app(MemberRepository::class)->Load_Company_micode($mi_code);
        return count($minfo) > 0 ? $minfo[0]['mi_cfcode'] : '';
    }

    public function Make_Params($params)
    {
        $datas = [];
        foreach ($params as $key => $value) {
            if ($key === 'sn') {
                continue;
            }
            $datas[$key] = $value;
        }
        return $datas;
    }

    public function Log_Reg($micode, $typ, $Log)
    {
        app(LogRepository::class)->Insert_Log([
            'micode' => $micode,
            'typ' => $typ,
            'log' => $Log,
            'ip' => request()->ip(),
        ]);
    }

    /** "t1/t2" option label, skipping empty parts. */
    public function Product_Option_str($t1value, $t2value)
    {
        $parts = array_filter([(string) $t1value, (string) $t2value], fn ($v) => $v !== '');
        return implode('/', $parts);
    }

    /** Price per geun (600g). precision 1 = rounded to 1 decimal, as in CI4. */
    public function calculatePricePerGeun($price, $weight_g, $precision = 1, $standard_geun = 600)
    {
        if ($weight_g <= 0) {
            return 0;
        }
        $result = ($price / $weight_g) * $standard_geun;
        return $precision === 1 ? round($result, $precision) : $result;
    }

    /** true = stock OK. With an optimal stock set, compare against it; else against STOCK_LEVEL of monthly use. */
    public function Check_Stock_Status($opStock, $tStock, $chkStock)
    {
        if ($opStock > 0) {
            return ! ($opStock > $tStock);
        }
        return ! ($tStock < ($chkStock * STOCK_LEVEL));
    }

    /** Number of cheaper offers for the same medicine. */
    public function LowPrice($mdicode, $chkprice, $ptyp)
    {
        return app(\App\Repositories\HerbRepository::class)->Load_LowPrice($mdicode, $chkprice, $ptyp);
    }

    public function OrderStepName($step)
    {
        $names = [
            0 => '미확인', 1 => '제품준비중', 2 => '배송준비중', 3 => '배송중', 4 => '배송완료',
            5 => '주문취소', 6 => '반품진행중', 7 => '반품완료', 8 => '교환진행중', 9 => '교환완료',
        ];
        // CI4 used switch, i.e. loose == ('3' matches case 3), same as here.
        foreach ($names as $k => $name) {
            if ($step == $k) {
                return $name;
            }
        }
        return '';
    }

    /**
     * Package/price info for a product line. Typed int params like CI4 (DB strings are
     * coerced; a NULL column is a TypeError there too).
     */
    public function getUnitInfo(int $packageType, int $packageCnt, int $unitWeight, int $buyCnt, int $unitPrice): array
    {
        $info = ['totalPrice' => 0, 'packageStr' => '', 'geunPrice' => 0, 'defaultCnt' => 0];
        if ($buyCnt <= 0 || $unitPrice <= 0 || $unitWeight <= 0) {
            return $info;
        }
        if ($packageType == 1) {
            $info['packageStr'] = '개';
            $info['totalPrice'] = $buyCnt * $unitPrice;
            $info['defaultCnt'] = $buyCnt * 1;
        } else {
            $info['packageStr'] = 'Box(' . $packageCnt . '개)';
            $info['totalPrice'] = ($packageCnt * $buyCnt) * $unitPrice;
            $info['defaultCnt'] = ($packageCnt * $buyCnt);
        }
        $info['geunPrice'] = round(($unitPrice / $unitWeight) * 600);
        return $info;
    }

    /**
     * Price rows of a product by hn_method: [0] = method 1 (single), [1] = method 2 (period),
     * method 3 appends [2]. Empty strings when missing. Like CI4, an unknown hn_method reuses
     * the previous row's slot, and fails (500) if it is the first row.
     */
    public function LoadPrice($hncode)
    {
        $empty = ['hn_method' => '', 'hn_gPrice' => '', 'hn_pPrice' => '', 'hn_stock' => '', 'hn_period' => '', 'hn_sellmethod' => '', 'hn_weight' => ''];
        $pricearr = [$empty, $empty];
        $posion = null;
        foreach (app(\App\Repositories\HerbRepository::class)->Load_Product_Price($hncode) as $p) {
            if ($p['hn_method'] == 1) {
                $posion = 0;
            } elseif ($p['hn_method'] == 2) {
                $posion = 1;
            } elseif ($p['hn_method'] == 3) {
                $posion = 2;
            }
            if ($posion === null) {
                throw new \RuntimeException('LoadPrice: unknown hn_method'); // CI4: undefined $posion
            }
            foreach (['hn_method', 'hn_gPrice', 'hn_pPrice', 'hn_stock', 'hn_period'] as $k) {
                $pricearr[$posion][$k] = $p[$k];
            }
        }
        return $pricearr;
    }

    /** ['img' => typ 1 file, 'data' => typ 2 file] of a product (last one wins, as in CI4). */
    public function Product_FileInfo($hncode)
    {
        $fname = ['img' => '', 'data' => ''];
        foreach (app(\App\Repositories\HerbRepository::class)->Load_Product_File_Code($hncode) as $c) {
            if ($c['typ'] == 1) {
                $fname['img'] = $c['fname'];
            } elseif ($c['typ'] == 2) {
                $fname['data'] = $c['fname'];
            }
        }
        return $fname;
    }

    /* ---- screen controllers ---- */

    /** CI4: redirect()->to('/Member/Login')->with('msg', '로그인이 필요합니다.') */
    protected function loginRedirect()
    {
        return redirect('/Member/Login')->with('msg', '로그인이 필요합니다.');
    }

    /**
     * The $main_data array every CI4 screen action builds: meta + the Form parts it asked for
     * (header / left_menu / search, in that key order) + any extra keys (body, ...).
     * Only the listed keys are set, exactly like each CI4 action.
     */
    protected function mainData(array $sessinarr, string $title, array $parts, array $extra = [], array $headerParam = []): array
    {
        $form = new \App\Libraries\Form();
        $data = ['meta' => $form->fnMake_Meta(['h_title' => $title, 'h_type' => 1])];
        foreach ($parts as $p) {
            $data[$p] = match ($p) {
                'header' => $form->fnMake_Header($sessinarr, $headerParam),
                'left_menu' => $form->fnMake_Left($sessinarr),
                'search' => $form->fnMake_Search([]),
            };
        }
        return $data + $extra;
    }

    /** CI4 $this->request->getGet('x') == '' ? $default : value */
    protected function get(string $key, $default = '')
    {
        $value = request()->query($key);
        return ($value === null || $value === '') ? $default : $value;
    }

    /** Default shipping address of a company, else its business address. [] if unknown. */
    public function LoadAddress($micode)
    {
        if ($micode == '') {
            return [];
        }
        $Rs = app(\App\Repositories\HerbRepository::class)->Load_Company_Address($micode);
        if (fn_ArrayCnt($Rs) > 0) {
            return ['address1' => $Rs[0]['mi_address1'], 'address2' => $Rs[0]['mi_address2']];
        }
        $cRs = app(MemberRepository::class)->Load_Company_micode($micode);
        if (fn_ArrayCnt($cRs) <= 0) {
            return [];
        }
        $t_arr = explode('|||', $cRs[0]['mi_busiaddr']);
        // CI4: $t_arr[1] without a check — an address without '|||' is a warning (500) there too.
        return ['address1' => $t_arr[0], 'address2' => $t_arr[1]];
    }

    /** Companies of a type (mi_use='Y'): [['mi_cfcode','mi_code','mi_name'], ...] */
    public function LoadDecoc($mitype)
    {
        return array_map(fn ($d) => ['mi_cfcode' => $d['mi_cfcode'], 'mi_code' => $d['mi_code'], 'mi_name' => $d['mi_name']],
            app(\App\Repositories\HerbRepository::class)->Load_Decoc_List($mitype));
    }

    /** <option value=cfcode> list of LoadDecoc($mitype), $selectcf selected. */
    public function LoadDecocOption($mitype, $selectcf)
    {
        $optionstr = '';
        foreach ($this->LoadDecoc($mitype) as $c) {
            $sel = $selectcf == $c['mi_cfcode'] ? 'selected ' : '';
            $optionstr .= "<option {$sel}value='{$c['mi_cfcode']}'>{$c['mi_name']}</option>";
        }
        return $optionstr;
    }

    /** <option value=n_key> list of the nations in use, $select selected. */
    public function LoadNationOption($select)
    {
        $optionstr = '';
        foreach (app(\App\Repositories\HerbRepository::class)->Load_option_nation() as $c) {
            $sel = $select == $c['n_key'] ? 'selected ' : '';
            $optionstr .= "<option {$sel}value='{$c['n_key']}'>{$c['n_value']}</option>";
        }
        return $optionstr;
    }

    public function Order_Type_Name($ptype)
    {
        return match (true) {
            $ptype == 1 => '일반',
            $ptype == 2 => '정기',
            $ptype == 3 => '대량',
            default => '',
        };
    }

    public function Make_Code($type)
    {
        $prefixes = [
            1 => ['PA', 5], 2 => ['DC', 6], 3 => ['OD', 6], 4 => ['OP', 6], 5 => ['DA', 6],
            6 => ['AP', 6], 7 => ['HB', 6], 8 => ['PRD', 5], 9 => ['TDM', 5], 10 => ['TDH', 5],
        ];
        if (! isset($prefixes[$type])) {
            return '';
        }
        [$prefix, $digits] = $prefixes[$type];
        $rnd = mt_rand(10 ** ($digits - 1), (10 ** $digits) - 1);
        return $prefix . date('Ymd') . $rnd;
    }
}
