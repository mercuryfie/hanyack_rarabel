<?php

namespace App\Http\Controllers\Api;

use App\DTOs\ResultDTO;
use App\Http\Controllers\Controller;
use App\Repositories\HerbRepository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Port of CI4 App\Controllers\ApiDjmediController: cron endpoints that pull per-medicine
 * stock / weekly / monthly usage of a decoction room (cfcode) from the djmedi API
 * (GET {live_url}/manager/medicine/, apiCode=mediaverageusage) into herb_medicine_decoc.
 *
 *   Api/syncMedicineData?tk=<DJMEDI_API_TOKEN>&cf=<cfcode>   kind=mediqty -> stock
 *   Api/syncMedicineWeek ...                                  kind=week    -> stock_week
 *   Api/syncMedicineMonth ...                                 kind=month   -> stock_month
 *
 * No login / role check (CI4 constructor Check_Auth is commented out); the ?tk= token is the
 * only guard. CSRF is exempted for these URLs in bootstrap/app.php (CI4 had no CSRF filter).
 * The three CI4 methods were copy-pasted and differ only in `kind` and the updated column,
 * so they share sync() here.
 *
 * Changes vs CI4 (MIGRATION §1-2: 500 -> intended error):
 *  - connection failure / HTTP 4xx-5xx from the API (CI4: CURLRequest exception -> 500) -> Error103.
 *  - missing 'list' / 'resultMessage' keys (CI4: undefined index -> 500) -> treated as empty.
 *  - an empty/unset token never matches (CI4: getenv() false never matched; '' would have).
 * Kept 1:1 (MIGRATION §6-20): a NEW medicine row always gets stock = mediqty, even from the
 * week/month sync (where mediqty is the weekly/monthly usage), and stock_week/stock_month stay
 * empty until the next run; calls always go to the live API, never the dev one.
 */
class ApiDjmediController extends Controller
{
    public function __construct(private HerbRepository $herbs)
    {
    }

    public function syncMedicineData(Request $request): JsonResponse
    {
        return $this->sync($request, 'mediqty', 'stock');
    }

    public function syncMedicineWeek(Request $request): JsonResponse
    {
        return $this->sync($request, 'week', 'stock_week');
    }

    public function syncMedicineMonth(Request $request): JsonResponse
    {
        return $this->sync($request, 'month', 'stock_month');
    }

    private function sync(Request $request, string $kind, string $column): JsonResponse
    {
        // CI4 getGet(): query string only, even on POST.
        $token = (string) ($request->query('tk') ?? '');
        $expected = config('hanyack.djmedi.token');
        $is_cron = is_string($expected) && $expected !== '' && hash_equals($expected, $token);
        if (! $is_cron) {
            return $this->respond(ResultDTO::fail('Error101', [], '잘못된 토큰입니다.'));
        }
        $cfcode = $request->query('cf') ?? '';
        if (empty($cfcode)) {
            return $this->respond(ResultDTO::fail('Error102', [], '잘못된 접근입니다.'));
        }

        $body = [
            'apiCode' => 'mediaverageusage',
            'ckCfcode' => $cfcode,
            'kind' => $kind, // week | month | mediqty
            'language' => 'kor',
        ];

        $apiUrl = rtrim((string) config('hanyack.djmedi.live_url'), '/').'/manager/medicine/';
        try {
            $response = fn_CURL($apiUrl, 'GET', [], $body); // Http facade, Cfauthkey header
        } catch (ConnectionException|RequestException) {
            $response = null;
        }
        if (empty($response) || ! is_array($response) || ! isset($response['resultCode'])) {
            return $this->respond(ResultDTO::fail('Error103', [], 'API 서버 연결에 실패했습니다.'));
        }
        $resultCode = $response['resultCode'];
        if ($resultCode != 200) {
            return $this->respond(ResultDTO::fail('Error104', [], $response['resultMessage'] ?? ''));
        }

        $t_cnt = 0;
        $data = $response['list'] ?? null;
        if (is_array($data) && ! empty($data)) {
            foreach ($data as $d) {
                $mm_medicine = $d['mm_medicine'];
                $stock = $d['mediqty'];
                $cnt = $this->herbs->Chk_Medicine_Info($cfcode, $mm_medicine);
                if ($cnt <= 0) {
                    $t_arr = [
                        'cfcode' => $cfcode,
                        'md_code' => $d['md_code'],
                        'mm_code' => $d['mm_code'],
                        'mm_medicine' => $mm_medicine,
                        'md_Medi' => $d['md_Medi'],
                        'mm_title' => $d['mm_title'],
                        'stock' => $d['mediqty'], // §6-20: 'stock' for every kind
                        'optimal_stock' => $d['mm_stable'],
                    ];
                    $sID = $this->herbs->Insert_Medicine_Info($t_arr);
                } else {
                    $params = [$column => $stock, 'update' => date('Y-m-d H:i:s')];
                    $sID = $this->herbs->Update_Medicine_Stock($cfcode, $mm_medicine, $params);
                }
                if (! empty($sID)) {
                    $t_cnt++;
                }
            }
        }

        return $this->respond(ResultDTO::success(['cfcode' => $cfcode, 'tcnt' => $t_cnt]));
    }
}
