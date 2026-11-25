<?php

namespace App\Http\Controllers\Api\Legacy;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * ApiController group C: cart, master bulk order, master order list, decoc delivery addresses.
 * (Api/Order_Step_Do and Api/Load_Cart_Count are CI4 404s -> ApiController::notFound.)
 */
trait CartOrderActions
{
    /**
     * Add products to the cart (mainList_Do.js, str = JSON [{code, ptyp, cnt}]).
     * CI4 bug (§6-26): calls Herb_m::Load_Cart_Info / Insert_Cart2, which do not exist -> 500 as
     * soon as one product code exists (nothing written: the call comes before any write). Items
     * with unknown codes are skipped, so an all-unknown cart is 'ok'. Same here, with an error
     * response instead of the 500 (§1-2). The working cart is ApiDecoc Add_Decoc_Cart.
     */
    public function Insert_Cart(): JsonResponse
    {
        $str = $this->post('str');
        if ($str == '') {
            return $this->out('type101', '', '선택하신 약재 정보를 확인하여주세요.');
        }
        $cart = json_decode($str, true);
        if (($cart == '') && (fn_ArrayCnt($cart) <= 0)) {
            return $this->out('type102', '', '구매약재 정보를 확인하여주세요.');
        }
        $user = $this->sessionUser();
        if (! $user) {
            return $this->noLogin();
        }
        if ($user['mi_type'] == AUTH_PHARM) {
            return $this->authFail();
        }
        foreach ($cart as $d) {
            if (fn_ArrayCnt($this->herbs->Load_Product_Code($d['code'])) > 0) {
                // CI4: LoadPrice() then $herb_m->Load_Cart_Info() -> undefined method -> 500 (§6-26)
                return $this->out('error', '', '장바구니 담기에 실패하였습니다.');
            }
        }
        return $this->out('ok', '', 'success');
    }

    /**
     * Master bulk order (burkOrderForm_Do.js): one herb_order + one herb_order_goods row from
     * str[0] = {code, cnt, ptyp, price, micode}. The two inserts now run in one transaction.
     * CI4: a non-master got a 500 (undefined $info) -> type101 response here (§1-2).
     */
    public function Insert_BigOrder(): JsonResponse
    {
        $str = $this->post('str');
        if ($str == '') {
            return $this->out('type101', '', '구매약재 정보를 확인하여주세요.');
        }
        $order = json_decode($str, true);
        if (fn_IsEmpty($order)) {
            return $this->out('type102', '', '구매약재 정보를 확인하여주세요.');
        }
        $user = $this->sessionUser();
        if (! $user) {
            return $this->noLogin();
        }
        if ($user['mi_type'] != AUTH_MASTER) {
            return $this->out('type101', '', '권한이외의 접근입니다.');
        }
        $o = $order[0];
        $price = $o['price'];
        $cnt = $o['cnt'];
        $total = $price * $cnt;
        $od_code = $this->Make_Code(3);

        $sn = DB::transaction(function () use ($o, $price, $cnt, $total, $od_code) {
            $sn = $this->herbs->Insert_Order(['od_micode' => $o['micode'], 'od_code' => $od_code, 'od_price' => $total]);
            if ($sn > 0) {
                $this->herbs->Insert_Order_Goods2([
                    'gd_code' => $this->Make_Code(4),
                    'fk_odcode' => $od_code,
                    'fk_hncode' => $o['code'],
                    'gd_pType' => $o['ptyp'],
                    'gd_period' => 0,
                    'gd_price' => $total,
                    'gd_cnt' => $cnt,
                    'gd_rPrice' => $price,
                ]);
            }
            return $sn;
        });
        if ($sn <= 0) {
            return $this->out('type104', '', '주문등록에 실패 하였습니다.다시 시도하여 주세요');
        }
        return $this->out('ok', ['code' => $od_code], 'success');
    }

    /** Master order list, 15 per page (orderListMaster_Do.js). Also routed as Api/Load_orderList. */
    public function Load_OrderList(): JsonResponse
    {
        $page = $this->post('page', 1);
        $user = $this->sessionUser();
        if (! $user) {
            [$result, $data, $message] = ['NoLogin', '', '로그인을 하셔야 합니다.'];
        } elseif ($user['mi_type'] != AUTH_MASTER) {
            [$result, $data, $message] = ['AUTH_FAIL', '', '접근 권한이 없습니다.'];
        } else {
            $limit = 15;
            $Rs = $this->orders->Load_Order_Master([
                'decoc' => $this->post('decoc'),
                'pharm' => $this->post('pharm'),
                'limit' => $limit,
                'offset' => $limit * ($page - 1),
            ]);
            if (fn_ArrayCnt($Rs) > 0) {
                $data = [];
                foreach ($Rs as $d) {
                    $data[] = [
                        'sn' => $d['sn'],
                        'gd_code' => $d['gd_code'],
                        'od_regdate' => fn_Short_Date($d['od_regdate']),
                        'mi_name' => $d['mi_name'],
                        'od_wname' => $d['od_wname'],
                        'fk_hncode' => $d['fk_hncode'],
                        'hn_name' => $d['hn_name'],
                        'hn_option' => $this->Product_Option_str($d['t1_value'], $d['t2_value']),
                        'gd_ptype' => $d['gd_pType'],
                        'gd_cnt' => $d['gd_cnt'],
                        'gd_rPrice' => $d['gd_rPrice'],
                        'gd_price' => $d['gd_price'],
                        'gd_status' => $d['gd_status'],
                        // 1 when not delivered yet, else bool "7+ days since delivery"
                        'deli_period' => fn_IsEmpty($d['gd_delicomplete']) ? 1 : fn_toDaysDiffUp($d['gd_delicomplete'], 7),
                    ];
                }
                [$result, $message] = ['ok', 'success'];
            } else {
                [$result, $data, $message] = ['ok', '', 'NotFound'];
            }
        }
        return $this->out($result, ['list' => $data, 'page' => ($page + 1)], $message);
    }

    /* ----------------------- delivery addresses (decoc only) ----------------------- */

    public function Load_DelInfo(): JsonResponse
    {
        $user = $this->sessionUser();
        if (! $user) {
            return $this->noLogin();
        }
        if ($user['mi_type'] != AUTH_DECOC) {
            return $this->out('type111', '', '권한이외의 접근입니다.');
        }
        $Rs = $this->herbs->Load_DelInfo(['fk_micode' => $user['mi_code']]);
        if (fn_ArrayCnt($Rs) <= 0) {
            return $this->out('type101', '', '탕전실 정보가 없습니다.');
        }
        $data = [];
        foreach ($Rs as $d) {
            $data[] = [
                'sn' => $d['sn'],
                'fk_micode' => $d['fk_micode'],
                'mi_zip' => $d['mi_zip'],
                'mi_address1' => $d['mi_address1'],
                'mi_address2' => $d['mi_address2'],
                'mi_name' => $d['mi_name'],
                'mi_tel' => $d['mi_tel'],
                'isDefault' => $d['isDefault'],
            ];
        }
        if ($user['mi_code'] != $d['fk_micode']) {
            // CI4: undefined $info -> 500 (§1-2)
            return $this->out('type200', '', 'micode is not mached. ');
        }
        return $this->out('ok', $data, 'success');
    }

    /** Response has only result + message (no info), as in CI4. A decoc with no address yet gets type108 (CI4). */
    public function Insert_DeliInfo(): JsonResponse
    {
        $user = $this->sessionUser();
        if (! $user) {
            return $this->respond(['result' => 'NoLogin', 'message' => '로그인을 하셔야 합니다.']);
        }
        [$result, $message] = $this->insertDeliInfo($user['mi_code'], $user['mi_type']);
        return $this->respond(['result' => $result, 'message' => $message]);
    }

    private function insertDeliInfo($mi_code, $mi_type): array
    {
        if ($mi_type != AUTH_DECOC) {
            return ['type101', '권한이외의 접근입니다.'];
        }
        $post = request()->post();
        if (empty($post)) {
            return ['type102', '잘못된 접근입니다.'];
        }
        $row = [
            'fk_micode' => $mi_code,
            'mi_zip' => $this->blank($post['zonecode']),
            'mi_Address1' => $this->blank($post['Add1']),
            'mi_Address2' => $this->blank($post['Add2']),
            'mi_name' => $this->blank($post['miname']),
            'mi_tel' => $this->blank($post['ctc']),
        ];
        $isDefault = $post['isDefault'];

        $Rs = $this->herbs->Load_DelInfo(['fk_micode' => $mi_code]);
        $db_micode = ! empty($Rs) ? $Rs[0]['fk_micode'] : '';
        if ($db_micode != $mi_code) {
            return ['type108', '변경 권한이 없습니다.'];
        }
        if ($isDefault == 1) {
            // CI4 ran these as two transactions; one here.
            return DB::transaction(function () use ($mi_code, $row) {
                if ($this->herbs->Update_DeliInfo_SetAllAsZero($mi_code, 0) <= 0) {
                    return ['type103', '기본 배송지 저장에 실패 하였습니다.'];
                }
                if ($this->herbs->Insert_DelInfo($row + ['isDefault' => 1]) <= 0) {
                    return ['type104', '새로운 주소 등록 실패'];
                }
                return ['ok', 'success'];
            });
        }
        if ($isDefault == 0) {
            if ($this->herbs->Insert_DelInfo($row + ['isDefault' => 0]) <= 0) {
                return ['type105', '새로운 주소 등록 실패2'];
            }
            return ['ok', 'success'];
        }
        return ['type106', '새로운 주소 등록 실패3'];
    }

    /** Response: result, message, param (the saved row, [] or ''), as in CI4. */
    public function Update_DeliInfo(): JsonResponse
    {
        $user = $this->sessionUser();
        if (! $user) {
            return $this->respond(['result' => 'NoLogin', 'message' => '로그인을 하셔야 합니다.', 'param' => []]);
        }
        [$result, $message, $param] = $this->updateDeliInfo($user['mi_code'], $user['mi_type']);
        return $this->respond(['result' => $result, 'message' => $message, 'param' => $param]);
    }

    private function updateDeliInfo($mi_code, $mi_type): array
    {
        if ($mi_type != AUTH_DECOC) {
            return ['type101', '권한이외의 접근입니다.', ''];
        }
        $post = request()->post();
        if (empty($post)) {
            return ['type102', '잘못된 접근입니다.', ''];
        }
        $sn = $post['sn'];
        $row = [
            'sn' => $sn,
            'fk_micode' => $mi_code,
            'mi_zip' => $this->blank($post['zonecode']),
            'mi_Address1' => $this->blank($post['Add1']),
            'mi_Address2' => $this->blank($post['Add2']),
            'mi_name' => $this->blank($post['miname']),
            'mi_tel' => $this->blank($post['ctc']),
        ];
        $isDefault = $post['isDefault'];

        $Rs = $this->herbs->Load_DelInfo_Sn(['sn' => $sn]);
        if (fn_ArrayCnt($Rs) <= 0) {
            return ['type102', '해당 주소 정보가 존재하지 않습니다.', ''];
        }
        if ($Rs[0]['fk_micode'] != $mi_code) {
            return ['type108', '변경 권한이 없습니다.', []];
        }
        if ($Rs[0]['sn'] != $sn) {
            return ['type109', '해당 주소가 없습니다.', ''];
        }
        if ($isDefault == 1) {
            $row['isDefault'] = 1;
            return DB::transaction(function () use ($mi_code, $row) {
                if ($this->herbs->Update_DeliInfo_SetAllAsZero($mi_code, 0) <= 0) {
                    return ['type103', '기본 배송지 저장에 실패 하였습니다.', ''];
                }
                $this->herbs->Update_DelInfo($row); // result ignored (CI4)
                return ['ok', 'success', $row];
            });
        }
        if ($isDefault == 0) {
            $row['isDefault'] = 0;
            $this->herbs->Update_DelInfo($row);
            return ['ok', 'success', $row];
        }
        return ['type106', '새로운 주소 등록 실패3', ''];
    }

    /**
     * Response: result, message, param, ehoc, ehoc2 (debug echo of sn / db sn), as in CI4.
     * CI4 bug (§6-27): $param/$echo are only defined once the address row was found, so
     * NoLogin / wrong role / empty POST / unknown sn were all 500s. Those now answer with
     * their result code and null for the undefined keys (§1-2).
     */
    public function Delete_DeliInfo(): JsonResponse
    {
        $user = $this->sessionUser();
        $param = null;
        $echo = $echo2 = null;
        if (! $user) {
            [$result, $message] = ['NoLogin', '로그인을 하셔야 합니다.'];
        } elseif ($user['mi_type'] != AUTH_DECOC) {
            [$result, $message] = ['type101', '권한이외의 접근입니다.'];
        } elseif (empty($post = request()->post())) {
            [$result, $message] = ['type102', '잘못된 접근입니다.'];
        } else {
            $sn = $post['sn'];
            $param = [];
            $Rs = $this->herbs->Load_DelInfo_Sn(['sn' => $sn]);
            if (fn_ArrayCnt($Rs) <= 0) {
                [$result, $message] = ['type102', '해당 제약사가 존재하지 않습니다.'];
            } else {
                $dbSn = $Rs[0]['sn'];
                [$echo, $echo2] = [$sn, $dbSn];
                if ($Rs[0]['fk_micode'] != $user['mi_code']) {
                    [$result, $message] = ['type108', '권한이 없습니다.'];
                } elseif ($dbSn != $sn) {
                    [$result, $message] = ['type109', '해당 주소가 없습니다.'];
                } elseif ($this->herbs->Delete_DelInfo($sn) <= 0) {
                    [$result, $message] = ['type110', '삭제 실패 하였습니다.'];
                } else {
                    [$result, $message] = ['ok', 'success'];
                }
            }
        }
        return $this->respond(['result' => $result, 'message' => $message, 'param' => $param, 'ehoc' => $echo, 'ehoc2' => $echo2]);
    }
}
