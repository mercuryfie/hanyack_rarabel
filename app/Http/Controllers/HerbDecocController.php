<?php

namespace App\Http\Controllers;

use App\Repositories\OrderRepository;

/**
 * Port of CI4 App\Controllers\HerbDecocController (Mydecoc/* screens, 탕전실 + pop/popMaching).
 * CI4 constructor Check_Auth([master, decoc]) -> route middleware role:master,decoc.
 *
 * Not ported (not routed in CI4): exportListToExcel, cancelCheck (view missing too), claim_step2_ (view missing).
 * Routed in CI4 but no method -> 404: Mydecoc/cancelOrder, Mydecoc/claim/exchange (§6-34).
 */
class HerbDecocController extends Controller
{
    public function __construct(private OrderRepository $order)
    {
    }

    /** The many CI4 actions that only render a view with meta/header/left_menu. */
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
        return view('web.decoc.herbListDec_View', $this->mainData($s, '약재리스트', ['header', 'left_menu', 'search'], ['body' => $body]));
    }

    /** Order list, or one order's detail when {odcode} is given (Mydecoc/orderList/{odcode}). */
    public function orderList(?string $odcode = null)
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        $body = ['cfcode' => $s['user']['mi_cf'], 'pcnt' => 5, 'odcode' => (string) $odcode];
        return view('web.decoc.orderListDec_View', $this->mainData($s, $odcode ? '주문상세' : '주문내역', ['header', 'left_menu'], ['body' => $body]));
    }

    /**
     * The old orderDetail screen was an unfinished copy of the order list that called a
     * non-existent Api/Load_Order_Decoc (404). Send it to the order list / order detail.
     */
    public function orderDetail()
    {
        $odcode = (string) $this->get('cd');
        return redirect(URL_Decoc . '/orderList' . (preg_match('/^[A-Za-z0-9_-]+$/', $odcode) ? '/' . $odcode : ''));
    }

    public function popMaching()
    {
        return $this->simple('web.include.pop_Matching_View', '상품등록');
    }

    public function putList()
    {
        return $this->simple('web.decoc.putListDec_View', '약재 입고 관리');
    }

    public function deliveryList()
    {
        return $this->simple('web.decoc.deliveryListDec_View', '상품등록');
    }

    public function deliveryInfo()
    {
        return $this->simple('web.decoc.deliveryInfo_View', '상품등록');
    }

    public function confirmOrder()
    {
        return $this->simple('web.include.pop_ConfirmOrder_View', '디제이메디 > 상품등록');
    }

    public function deliveryStatus()
    {
        return $this->simple('web.include.pop_DeliveryStatus_View', '상품등록');
    }

    public function stockListDecoc()
    {
        return $this->simple('web.decoc.stockListDecoc_View', '사용약재 리스트');
    }

    public function dashBoard()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        return view('web.decoc.dashBoard_View', $this->mainData($s, '상품등록', ['header', 'left_menu'], ['body' => []]));
    }

    public function claimList()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        $body = ['skey' => $this->post('skey'), 'page' => $this->post('page', 1), 'limit' => 50];
        return view('web.decoc.claimList_View', $this->mainData($s, '약재리스트', ['header', 'left_menu', 'search'], ['body' => $body]));
    }

    /**
     * Return/exchange form for one order line (gd = primarysn). Every refusal in CI4 is an
     * un-returned fn_Alert -> blank page (§6-34). No ownership check (§6-36).
     * dev DB: v_order_goods_info has no mm_medicine -> a found row is a 500 on both (§6-28).
     */
    public function claim()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        $sn = $this->get('gd');
        if ($sn == '') {
            return '';
        }
        $oRs = $this->order->Load_Order_Goods($sn);
        if (fn_ArrayCnt($oRs) <= 0) {
            return '';
        }
        $d = $oRs[0];
        if (fn_toDaysDiffUp($d['gd_delicomplete'], 7) || $d['gd_status'] < 4) {
            return '';
        }
        $info = [
            'sn' => $sn,
            'odcode' => $d['fk_odcode'],
            'gdcode' => $d['gd_code'],
            'w_name' => $d['mi_name'],
            'hn_name' => $d['hn_name'],
            'n_key' => $d['n_key'],
            'n_value' => $d['n_value'],
            'optionstr' => $this->Product_Option_str($d['t1_value'], $d['t2_value']),
            'gd_pType' => $d['gd_pType'],
            'gd_pstr' => $this->Order_Type_Name($d['gd_pType']),
            'gd_price' => $d['gd_price'],
            'gd_rPrice' => $d['gd_rPrice'],
            'gd_cnt' => $d['gd_cnt'],
            'hn_code' => $d['fk_hncode'],
            'mm_medicine' => $d['mm_medicine'],
        ];
        return view('web.decoc.return_View', $this->mainData($s, '반품/교환접수', ['header', 'left_menu', 'search'], ['body' => ['info' => $info]]));
    }
}
