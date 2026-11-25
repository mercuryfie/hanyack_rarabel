<?php

namespace App\Http\Controllers;

use App\Repositories\HerbRepository;
use App\Repositories\MemberRepository;

/**
 * Port of CI4 App\Controllers\CommonController (Product/* screens). No Check_Auth in CI4 ->
 * no role middleware; itemDetail is public.
 * Kept 1:1: un-returned fn_Alert -> blank page (§6-34); mainHerbList with no pharm company
 * leaves $option undefined -> 500.
 */
class CommonController extends Controller
{
    public function __construct(private HerbRepository $herb, private MemberRepository $member)
    {
    }

    public function mainHerbList()
    {
        $s = $this->GetSessionData();
        $skey = request()->query('hd') ?? '';
        if ($s['islogin'] == false) {
            return ''; // CI4: fn_Alert('로그인이 필요합니다. ', '/Member/Login') without return -> blank
        }
        $mRs = $this->member->Load_Company_miType('pharm');
        if (fn_ArrayCnt($mRs) > 0) {
            $option = '';
            foreach ($mRs as $d) {
                $option .= "<option value='{$d['mi_code']}'>{$d['mi_name']}</option>";
            }
        }
        $body = ['pcnt' => 16, 'option' => $option]; // undefined when no pharm company (CI4 500 too)
        return view('web.common.mainHerbList_View', $this->mainData($s, '상품 리스트', ['header', 'left_menu'], ['body' => $body], ['skey' => $skey]));
    }

    public function itemDetail()
    {
        $s = $this->GetSessionData();
        $hncode = $this->get('hd');
        $ptype = $this->get('pt', 1);
        if ($hncode == '') {
            return '';
        }
        $Rs = $this->herb->Load_Pharm_Info($hncode);
        if (empty($Rs)) {
            return ''; // CI4: "판매중지되었거나 존재하지 않는 약재" alert lost -> blank
        }
        $r = $Rs[0];
        $info = [
            'thumnail' => $r['thumnail'],
            'hn_code' => $r['hn_code'],
            'hn_name' => $r['hn_name'],
            'w_name' => $r['w_name'],
            'w_value' => $r['w_value'],
            't1_value' => $r['t1_name'],
            't2_value' => $r['t2_name'],
            'option' => $this->Product_Option_str($r['t1_name'], $r['t2_name']),
            'n_value' => $r['n_value'],
            'mi_name' => $r['mi_name'],
            'hn_product_date' => fn_Short_Date($r['hn_product_date']),
            'hn_expired_date' => fn_Short_Date($r['hn_expired_date']),
            'hn_bigsell' => $r['hn_bigsell'],
            'hn_desc' => $r['hn_desc'],
            'hn_package_type' => $r['hn_package_type'],
            'hn_package_cnt' => $r['hn_package_cnt'],
            'unitPrice' => $r['price'],
        ];
        if (! $s['islogin']) {
            $info += ['hn_like' => 0, 'hn_matched' => 0, 'unitInfo' => ''];
            $auth = '';
            $match = [];
        } else {
            $auth = $s['user']['mi_type'];
            if ($auth == AUTH_PHARM) {
                $info += ['hn_like' => 0, 'hn_matched' => 0, 'unitInfo' => ''];
                $match = [];
            } else {
                $info['hn_like'] = $this->herb->Cnt_Product_Like($hncode, $s['user']['mi_code'], $ptype);
                $match = $this->herb->Load_Product_Match_info2($s['user']['mi_cf'], $hncode);
                $info['hn_matched'] = fn_ArrayCnt($match);
                $info['unitInfo'] = $this->getUnitInfo($r['hn_package_type'], $r['hn_package_cnt'], $r['w_value'], 1, $r['price']);
            }
        }
        $data = [
            'info' => $info,
            'match' => $match,
            'auth' => $auth,
            'ptype' => $ptype,
            'pname' => $this->Order_Type_Name($ptype),
            'islogin' => $s['islogin'],
        ];
        return view('web.common.itemDetail_View', $this->mainData($s, '디제이메디', ['header'], ['body' => $data]));
    }

    public function itemDetail_m()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        return view('mobile.common.mainThum_View', $this->mainData($s, '상품등록', ['header', 'left_menu']));
    }
}
