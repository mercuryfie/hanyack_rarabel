<?php

namespace App\Livewire\Pharm;

use App\Repositories\PharmRepository;
use App\Services\LoginSession;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * 약재상 > 생산 내역 목록 (Mypharm/prodList).
 *
 * Replaces the jQuery flow MainFrame.loadList() -> Api/Load_Pharm_Medicine_Product -> render().
 * Rows and paging are rendered here; the row buttons (입고/출고/내역/시험성적서/가격수정/바코드)
 * keep their name/data-* attributes so the existing modal handlers in prodList_Do.js still work.
 * Those modals refresh the list with Livewire.dispatch('prod-list-refresh').
 */
class ProdList extends Component
{
    private const ROLES = [AUTH_MASTER, AUTH_PHARM];

    private const PAGE_BLOCK = 10;

    /** Locked: the browser cannot change which medicine's products are listed. */
    #[Locked]
    public string $hncode = '';

    #[Locked]
    public int $perPage = 30;

    public int $page = 1;

    public function mount(string $hncode, int $perPage = 30): void
    {
        $this->hncode = $hncode;
        $this->perPage = max(1, $perPage);
    }

    public function goPage(int $page): void
    {
        $this->page = max(1, $page);
    }

    /** JS: Livewire.dispatch('prod-list-refresh', { resetPage: true }) */
    #[On('prod-list-refresh')]
    public function refreshList(bool $resetPage = false): void
    {
        if ($resetPage) {
            $this->page = 1;
        }
        // Re-render happens automatically after this call.
    }

    public function render()
    {
        // /livewire/update does not pass through the route's role:master,pharm middleware,
        // so every request (first render and each click) checks access here.
        $login = app(LoginSession::class);
        abort_unless($login->isLoggedIn() && in_array($login->role(), self::ROLES, true), 403);

        $all = collect(app(PharmRepository::class)->Load_Pharm_Medicine_ProductByHncode($this->hncode) ?: []);

        $total = $all->count();
        $totalPage = max(1, (int) ceil($total / $this->perPage));
        $this->page = min(max(1, $this->page), $totalPage);

        // Same page block as control.js Make_Page_Html('simple'): 10 page buttons per block.
        $startPage = intdiv($this->page - 1, self::PAGE_BLOCK) * self::PAGE_BLOCK + 1;
        $endPage = min($startPage + self::PAGE_BLOCK - 1, $totalPage);

        return view('livewire.pharm.prod-list', [
            'list' => $all->forPage($this->page, $this->perPage),
            'total' => $total,
            'totalPage' => $totalPage,
            'startPage' => $startPage,
            'endPage' => $endPage,
        ]);
    }
}
