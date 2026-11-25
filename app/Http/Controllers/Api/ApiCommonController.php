<?php

namespace App\Http\Controllers\Api;

use App\DTOs\ResultDTO;
use App\Http\Controllers\Controller;
use App\Repositories\HerbRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Port of CI4 App\Controllers\ApiCommonController.
 * Response shapes are unchanged ({"result","info","message"} via ResultDTO).
 */
class ApiCommonController extends Controller
{
    public function __construct(private HerbRepository $herbs)
    {
    }

    public function Load_Medicine_Option1(): JsonResponse
    {
        if ($fail = $this->requireLoginAndToken()) {
            return $fail;
        }
        $params = $this->params();
        if (empty($params)) {
            return $this->respond(ResultDTO::fail('Error003', [], '올바른 데이터 형식이 아닙니다.'));
        }
        $mdcode = $params['mdcode'] ?? '';
        if (empty($mdcode)) {
            return $this->respond(ResultDTO::fail('Error004', [], '잘못된 접근입니다.'));
        }

        $list = $this->herbs->Load_option1($mdcode, ['t1_code', 't1_value']);
        return $this->respond(ResultDTO::success(['list' => $list, 'tcnt' => count($list)]));
    }

    /** Searches the djmedi master medicine list (external API). */
    public function Load_Herb_Info(): JsonResponse
    {
        if ($fail = $this->requireLoginAndToken()) {
            return $fail;
        }
        $params = $this->params();
        if (empty($params)) {
            return $this->respond(ResultDTO::fail('Error003', [], '올바른 데이터 형식이 아닙니다.'));
        }
        $word = $params['word'] ?? '';
        $target = $params['target'] ?? '';
        if (empty($word) || empty($target)) {
            return $this->respond(ResultDTO::fail('Error004', [], '잘못된 접근입니다.'));
        }

        // CI4 hard-coded the production host here (fn_ENV_URL() was commented out). Kept as is.
        $tUrl = 'https://api.djmedi.net';
        $w = rawurlencode($word); // CI4 interpolated the raw word; encoding keeps '&', '#' etc. from breaking the query
        $apiUrl = $target == 1
            ? "{$tUrl}/manager/medicine/?apiCode=medicinelist&language=kor&ckCfcode=dj&reData=herbGanada2&searchGanada={$w}&searchMedi=&ckStaffid=&v="
            : "{$tUrl}/manager/medicine/?apiCode=medicinelist&language=kor&ckCfcode=dj&ckStaffid=&v=&reData=admmedilist2&page=&searchTxt={$w}&searchType=&id=";

        try {
            $retVal = fn_CURL($apiUrl, 'get');
        } catch (Throwable $e) {
            // CI4 let HTTP/connection errors bubble up as a 500; answer with the intended message instead.
            Log::warning('Load_Herb_Info external API failed', ['error' => $e->getMessage()]);
            $retVal = null;
        }
        if (empty($retVal)) {
            return $this->respond(ResultDTO::fail('Error005', [], '네트웍크 장애로 인해 검색에 실패 하였습니다.'));
        }

        $list = empty($retVal['list']) ? [] : $retVal['list'];
        return $this->respond(ResultDTO::success(['list' => $list, 'tcnt' => count($list)]));
    }

    /** Public: product list (search + paging). */
    public function Load_Herb_ListAll(): JsonResponse
    {
        $params = $this->params();
        if (empty($params)) {
            return $this->respond(ResultDTO::fail('Error001', [], '올바른 데이터 형식이 아닙니다.'));
        }
        $page = $params['page'] ?? 1;
        $datas = [
            'pcnt' => $params['pcnt'] ?? 8,
            'page' => $page,
            'skey' => $params['skey'] ?? '',
        ];

        $totalRs = $this->herbs->Cnt_Herb_CountAll($datas);
        $list = $this->mapHerbRows($this->herbs->Load_Herb_ListAll($datas));

        return $this->respond(ResultDTO::success([
            'totalRs' => $totalRs,
            'list' => array_map(fn ($r) => $r['item'], $list),
            'tcnt' => count($list),
            'nPage' => $page + 1,
        ]));
    }

    /** Public: main page sections (hot / special / djmedi), shuffled. */
    public function Load_Herb_ListByMain(): JsonResponse
    {
        $hot = $special = $djmedi = [];
        foreach ($this->mapHerbRows($this->herbs->Load_Herb_MainAll()) as $row) {
            match ((int) $row['raw']['f_type']) {
                1 => $hot[] = $row['item'],
                2 => $special[] = $row['item'],
                3 => $djmedi[] = $row['item'],
                default => null,
            };
        }
        shuffle($hot);
        shuffle($special);
        shuffle($djmedi);

        return $this->respond(ResultDTO::success([
            'isLogin' => $this->GetSessionData()['islogin'],
            'djmedi' => $djmedi,
            'dcnt' => count($djmedi),
            'hot' => $hot,
            'hcnt' => count($hot),
            'special' => $special,
            'scnt' => count($special),
        ]));
    }

    /**
     * Shared row mapping of Load_Herb_ListAll / Load_Herb_ListByMain (duplicated in CI4).
     * Likes are fetched in one query instead of one per row.
     *
     * @return list<array{item: array, raw: array}>
     */
    private function mapHerbRows(array $rows): array
    {
        $session = $this->GetSessionData();
        $likes = $session['islogin']
            ? $this->herbs->Cnt_Product_Like_Map(array_column($rows, 'hn_code'), $session['user']['mi_cf'])
            : [];

        $out = [];
        foreach ($rows as $d) {
            $isBox = $d['hn_package_type'] != 1;
            $out[] = [
                'raw' => $d,
                'item' => [
                    'sn' => $d['sn'],
                    'hncode' => $d['hn_code'],
                    'fk_mdcode' => $d['fk_mdcode'],
                    'fk_mdname' => $d['fk_mdname'],
                    'fk_micode' => $d['fk_micode'],
                    'mi_name' => $d['mi_name'],
                    'fk_medicode' => $d['fk_medicode'],
                    'n_value' => $d['n_value'],
                    't1_value' => $d['t1_name'],
                    't2_value' => $d['t2_name'],
                    'hn_prd' => $d['hp_code'],
                    'hn_batch_no' => $d['hn_batch_no'],
                    'hn_product_date' => $d['hn_product_date'],
                    'hn_expired_date' => $d['hn_expired_date'],
                    'w_name' => $d['w_name'],
                    'w_value' => $d['w_value'],
                    'hn_name' => $d['hn_name'],
                    'hn_desc' => $d['hn_desc'],
                    'hn_isSell' => $d['hn_isSell'],
                    'hn_regdate' => $d['hn_regdate'],
                    'fname' => $d['thumnail'],
                    // price per geun (600g). CI4 threw DivisionByZeroError when w_value was 0.
                    'gunPrice' => $d['w_value'] > 0 ? $d['price'] / ($d['w_value'] / 600) : 0,
                    'hn_package_type' => $d['hn_package_type'],
                    'hn_package_cnt' => $d['hn_package_cnt'],
                    'price' => $isBox ? $d['price'] * $d['hn_package_cnt'] : $d['price'],
                    'unitName' => $isBox ? "{$d['hn_package_cnt']}개/Box" : '1개',
                    'Auth' => $session['islogin'] ? $session['user']['mi_type'] : '',
                    'hn_like' => $likes[$d['hn_code']] ?? 0,
                ],
            ];
        }
        return $out;
    }
}
