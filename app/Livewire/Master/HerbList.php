<?php

namespace App\Livewire\Master;

use App\Repositories\HerbRepository;
use App\Services\LoginSession;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * 관리자 > 전체 약재 목록 (Mypage/herbList).
 *
 * The jQuery screen called Api/Load_herbList, which never existed (404 in CI4 too, §6-22),
 * so the list was always empty. This component renders it in PHP: search + "더보기"
 * (each click shows PER_LOAD more rows, like the old append-style paging).
 *
 * Row markup keeps the names/data-* the existing jQuery handlers use (okCheck checkboxes for
 * 승인/승인취소/반려, btn_isok, setEvent/imageload/pdfload/go_itemDetail); those handlers
 * refresh the list with Livewire.dispatch('herb-list-refresh').
 */
class HerbList extends Component
{
    private const ROLES = [AUTH_MASTER];

    public const PER_LOAD = 50;

    /** Search box (wire:model). Applied only when search() runs, like the old 검색 button. */
    public string $searchInput = '';

    #[Locked]
    public string $skey = '';

    #[Locked]
    public int $shown = self::PER_LOAD;

    public function search(): void
    {
        $this->skey = trim($this->searchInput);
        $this->shown = self::PER_LOAD;
    }

    public function loadMore(): void
    {
        $this->shown += self::PER_LOAD;
    }

    /** JS: Livewire.dispatch('herb-list-refresh') after 승인/승인취소/반려/판매상태 changes. */
    #[On('herb-list-refresh')]
    public function refreshList(): void
    {
        // Re-render with the current search and row count.
    }

    public function render()
    {
        // /livewire/update skips the route's role:master middleware: check on every request.
        $login = app(LoginSession::class);
        abort_unless($login->isLoggedIn() && in_array($login->role(), self::ROLES, true), 403);

        $herbs = app(HerbRepository::class);
        $params = ['skey' => $this->skey, 'limit' => $this->shown, 'offset' => 0];
        $total = $herbs->Cnt_Product_ListMaster($params);
        $rows = $herbs->Load_Product_ListMaster($params);

        $codes = array_column($rows, 'hn_code');
        $prices = $this->pricesByCode($herbs->Load_Product_Price_In($codes));
        $files = $this->filesByCode($herbs->Load_Product_File_In($codes));

        $list = array_map(fn (array $r) => $r + [
            'status' => self::statusOf($r['hn_isok']),
            'price' => $prices[$r['hn_code']] ?? self::emptyPrices(),
            'fname' => $files[$r['hn_code']] ?? ['img' => '', 'data' => ''],
        ], $rows);

        return view('livewire.master.herb-list', [
            'list' => $list,
            'total' => $total,
            'hasMore' => $this->shown < $total,
        ]);
    }

    /** hn_isok -> [label, color] (the colors herbListMaster_Do.js used). */
    public static function statusOf($isok): array
    {
        return match ((string) $isok) {
            '100' => ['승인', 'green'],
            '0' => ['미승인', 'red'],
            '1' => ['반려', '#5c5c5c'],
            default => ['', ''],
        };
    }

    private static function emptyPrices(): array
    {
        $empty = ['hn_gPrice' => '', 'hn_pPrice' => '', 'hn_period' => ''];
        return [$empty, $empty];
    }

    /** Same slots as Controller::LoadPrice(): [0] = method 1 (일반), [1] = method 2 (정기). */
    private function pricesByCode(array $rows): array
    {
        $out = [];
        foreach ($rows as $p) {
            $slot = match ((string) $p['hn_method']) {
                '1' => 0,
                '2' => 1,
                default => null,
            };
            if ($slot === null) {
                continue;
            }
            $out[$p['fk_hncode']] ??= self::emptyPrices();
            $out[$p['fk_hncode']][$slot] = [
                'hn_gPrice' => $p['hn_gPrice'], 'hn_pPrice' => $p['hn_pPrice'], 'hn_period' => $p['hn_period'],
            ];
        }
        return $out;
    }

    /** Same as Controller::Product_FileInfo(): typ 1 = image, typ 2 = data file, last one wins. */
    private function filesByCode(array $rows): array
    {
        $out = [];
        foreach ($rows as $f) {
            $out[$f['fk_fncode']] ??= ['img' => '', 'data' => ''];
            if ($f['typ'] == 1) {
                $out[$f['fk_fncode']]['img'] = $f['fname'];
            } elseif ($f['typ'] == 2) {
                $out[$f['fk_fncode']]['data'] = $f['fname'];
            }
        }
        return $out;
    }
}
