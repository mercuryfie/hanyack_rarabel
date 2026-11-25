<?php

namespace App\Http\Controllers;

use App\Repositories\OrderRepository;

/**
 * Port of CI4 App\Controllers\OrderController — routed: Order/Cart, Mydecoc/SmartOrder (NewSmartOrder).
 * CI4 constructor Check_Auth([master, decoc]) -> route middleware role:master,decoc.
 * Not routed in CI4, not ported: SmartOrder, OList (its view does not exist).
 */
class OrderController extends Controller
{
    public function __construct(private OrderRepository $order)
    {
    }

    public function NewSmartOrder()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        $Rs = $this->order->Load_Company($s['user']['mi_code']);
        $cfcode = $Rs[0]['mi_cfcode']; // CI4: no row -> undefined index 500, same here
        return view('web.decoc.newsmartOrder_View', $this->mainData($s, '스마트 오더', ['header', 'search'], ['body' => ['cfcode' => $cfcode]]));
    }

    public function Cart()
    {
        $s = $this->GetSessionData();
        if (! $s['islogin']) {
            return $this->loginRedirect();
        }
        $address_arr = $this->LoadAddress($s['user']['mi_code']);
        $address = fn_ArrayCnt($address_arr) > 0 ? $address_arr['address1'] . ' ' . $address_arr['address2'] : '';
        return view('web.decoc.cart_View', $this->mainData($s, '장바구니', ['header', 'search'], [
            'left_menu' => [],
            'body' => ['address' => $address],
        ]));
    }
}
