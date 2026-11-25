<?php

namespace App\Http\Controllers\Api;

use App\DTOs\ResultDTO;
use App\Http\Controllers\Controller;
use App\Repositories\ShopRepository;
use Illuminate\Http\JsonResponse;

/** Port of CI4 App\Controllers\ApiShopController. */
class ApiShopController extends Controller
{
    public function __construct(private ShopRepository $shop)
    {
    }

    public function Load_Shop_Medicine(): JsonResponse
    {
        if ($fail = $this->requireLoginAndToken('로그인 세션이 만료되었습니다. 다시 로그인해 주세요.')) {
            return $fail;
        }
        $mi_type = $this->GetSessionData()['user']['mi_type'];
        if (! in_array($mi_type, [AUTH_MASTER, AUTH_PHARM, AUTH_CLIENT], true)) {
            return $this->respond(ResultDTO::fail('Error002', [], '접근권한이 없습니다.'));
        }
        $shopcode = MAIN_COM_CODE;
        if (empty($shopcode)) {
            return $this->respond(ResultDTO::fail('Error003', [], '잘못된 접근입니다.'));
        }
        $params = $this->params();
        if (empty($params)) {
            return $this->respond(ResultDTO::fail('Error004', [], '올바른 데이터 형식이 아닙니다.'));
        }

        $page = $params['page'] ?? 1;
        $datas = [
            'micode' => $shopcode,
            'sorting1' => $params['sorting1'] ?? 1,
            'sorting2' => $params['sorting2'] ?? 1,
            'page' => $page,
            'pcnt' => $params['pcnt'] ?? 1,
        ];

        $list = $this->shop->Load_Shop_Medicine($datas);
        return $this->respond(ResultDTO::success([
            'list' => $list,
            'tcnt' => count($list),
            'nPage' => $page + 1,
            'totalRs' => $this->shop->Cnt_Shop_Medicine($shopcode),
        ]));
    }
}
