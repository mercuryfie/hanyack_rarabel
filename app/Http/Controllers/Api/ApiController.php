<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Repositories\BoardRepository;
use App\Repositories\HerbRepository;
use App\Repositories\OrderRepository;
use App\Services\OrderReturnService;
use Illuminate\Http\JsonResponse;

/**
 * Port of CI4 App\Controllers\ApiController (~60 routes). The actions are split by domain
 * into traits under Api\Legacy\* — URLs and JSON stay exactly as in CI4.
 *
 * "Old style" API: single POST fields (getPost('sn')), no `params`, no token check — only
 * login + an inline role check per action, with CI4's result codes (NoLogin, AUTH_FAIL, typeNNN).
 * CI4 constructor Check_Auth([master, pharm, decoc]) -> route middleware 'role:master,pharm,decoc'.
 *
 * Routes whose method does not exist in CI4 (404 there too) are kept as 404 — see notFound().
 * CI4 bugs are kept 1:1 and listed in MIGRATION §6; 500s turned into error responses are
 * marked "(§1-2)" in the code.
 */
class ApiController extends Controller
{
    use Legacy\ClaimActions;
    use Legacy\CartOrderActions;
    use Legacy\ShippingActions;
    use Legacy\MatchActions;
    use Legacy\ProductActions;
    use Legacy\SmartOrderActions;
    use Legacy\BoardActions;

    public function __construct(
        protected HerbRepository $herbs,
        protected OrderRepository $orders,
        protected OrderReturnService $returns,
        protected BoardRepository $boards,
    ) {
    }

    /**
     * Routes registered in CI4 Routes.php whose method is missing from ApiController
     * (Cancel_Order, Load_herbList, Update_Delicode, Order_Step_Do, Load_Cart_Count,
     * Load_DecocHerbList, Update_Edited_RContent): CI4 answers 404, so do we. MIGRATION §6-22.
     */
    public function notFound(): never
    {
        abort(404);
    }

    /* ----------------------------- helpers ----------------------------- */

    /** CI4 ['result' => .., 'info' => .., 'message' => ..] — info is often '' (not []), kept as is. */
    protected function out(string $result, $info = '', $message = ''): JsonResponse
    {
        return $this->respond(['result' => $result, 'info' => $info, 'message' => $message]);
    }

    protected function noLogin(): JsonResponse
    {
        return $this->out('NoLogin', '', '로그인을 하셔야 합니다.');
    }

    protected function authFail(): JsonResponse
    {
        return $this->out('AUTH_FAIL', '', '접근 권한이 없습니다.');
    }

    /** Session user array, or null when not logged in. */
    protected function sessionUser(): ?array
    {
        $s = $this->GetSessionData();
        return $s['islogin'] ? $s['user'] : null;
    }

    /**
     * POST call to the djmedi "djherb" API, as CI4 did with fn_CURL(fn_ENV_URL().'/djherb/').
     * CI4 threw (500) on connection errors and HTTP 4xx/5xx; here that returns null, which the
     * callers already treat like an empty answer (type102 / Error101) — §1-2.
     */
    protected function djherb(array $body): ?array
    {
        try {
            $ret = fn_CURL(fn_ENV_URL() . '/djherb/', 'POST', [], $body);
        } catch (\Throwable $e) {
            report($e);
            return null;
        }
        return is_array($ret) ? $ret : null;
    }
}
