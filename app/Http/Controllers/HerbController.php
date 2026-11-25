<?php

namespace App\Http\Controllers;

/**
 * Port of CI4 App\Controllers\HerbController (Mypage/* screens, 디제이메디 master).
 * CI4 constructor Check_Auth([master]) -> route middleware role:master.
 * Not routed in CI4, not ported: updateApproval (it also references an unimported Herb_m class).
 */
class HerbController extends Controller
{
    private function simple(string $view, string $title)
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        return view($view, $this->mainData($s, $title, ['header', 'left_menu']));
    }

    public function herbList()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        $body = ['skey' => $this->post('skey'), 'page' => $this->post('page', 1), 'limit' => 50];
        return view('web.master.herbListMaster_View', $this->mainData($s, '상품리스트', ['header', 'left_menu', 'search'], ['body' => $body]));
    }

    public function herbMatch()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        $cf_code = $this->post('cf');
        $body = [
            'cf_code' => $cf_code,
            'hn_name' => $this->post('hn'),
            'decoc' => $this->LoadDecocOption(AUTH_DECOC, $cf_code),
            'nation' => $this->LoadNationOption(''),
            'page' => $this->post('page', 1),
            'limit' => 50,
        ];
        return view('web.master.herbMatch_View', $this->mainData($s, '약재매칭', ['header', 'left_menu', 'search'], ['body' => $body]));
    }

    private function companyOptions(string $type, $selected): string
    {
        $html = '';
        foreach ($this->LoadDecoc($type) as $c) {
            $html .= $selected == $c['mi_code']
                ? "<option selected value='{$c['mi_code']}'>{$c['mi_name']}</option>"
                : "<option value='{$c['mi_code']}'>{$c['mi_name']}</option>";
        }
        return $html;
    }

    public function orderList()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        $body = [
            'uid' => $s['user']['uid'],
            'option1' => $this->companyOptions(AUTH_DECOC, $this->post('micode')),
            'option2' => $this->companyOptions(AUTH_PHARM, $this->post('wocode')),
        ];
        return view('web.master.orderListMaster_View', $this->mainData($s, '전체주문내역', ['header', 'left_menu'], ['body' => $body]));
    }

    public function deliveryList()
    {
        return $this->simple('web.master.deliveryListMaster_View', '상품등록');
    }

    public function claim()
    {
        return $this->simple('web.master.claim_View', '상품등록');
    }

    public function claimList()
    {
        return $this->simple('web.master.claimList_View', '취소·반품·교환 리스트');
    }

    public function reOrder()
    {
        return $this->simple('web.master.reOrder_View', '상품등록');
    }

    /**
     * burkOrderForm / regularOrder. CI4: a non-master leaves $body_data undefined -> 500; the
     * role:master middleware stops non-masters before that here.
     */
    private function orderForm(string $view)
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        if ($s['user']['mi_type'] != 'master') {
            abort(500, '권한이외의 접근입니다.'); // CI4: undefined $body_data
        }
        $decocarr = $this->LoadDecoc('decoc');
        if (fn_ArrayCnt($decocarr) > 0) {
            $decocoption = '<option selected value="0">선택하세요.</option>';
            foreach ($decocarr as $c) {
                $decocoption .= "<option value='{$c['mi_code']}'>{$c['mi_name']}</option>";
            }
        } else {
            $decocoption = "<option value=''>옵션 없음.</option>";
        }
        $body = ['uid' => $s['user']['uid'], 'd_list' => $decocoption];
        return view($view, $this->mainData($s, '대량주문 양식', ['header', 'left_menu'], ['body' => $body]));
    }

    public function burkOrderForm()
    {
        return $this->orderForm('web.master.burkOrderForm_View');
    }

    public function regularOrder()
    {
        return $this->orderForm('web.master.regularOrder_View');
    }

    public function popThum()
    {
        return $this->simple('web.include.pop_ThumMaster_View', '상품등록');
    }

    public function popReject()
    {
        return $this->simple('web.include.pop_RejectMaster_View', '상품등록');
    }

    public function dashBoard()
    {
        return $this->simple('web.master.dashBoard_View', '상품등록');
    }
}
