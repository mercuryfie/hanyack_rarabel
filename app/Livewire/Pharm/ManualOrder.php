<?php

namespace App\Livewire\Pharm;

use App\Repositories\ManualOrderRepository;
use App\Repositories\SalesMemberRepository;
use App\Services\LoginSession;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * 약재상 > 주문내역 > 수기주문등록 pop-up (Mypharm/orderList).
 *
 * A sales rep's order taken outside the site: 주문자(승인된 영업사원) + 주문 탕전실 + the pharm's
 * medicines (herb_medicine_pharm) with a count in the medicine's own unit:
 *   hn_package_type 1 (개별) -> 팩,  hn_package_type 2 (박스) -> 박스 of hn_package_cnt packs.
 * herb_order_goods.gd_cnt stores packs (boxes x hn_package_cnt) and the price is per pack, exactly
 * like ApiDecocController::orderLine(). 주문하기 writes the order like the 탕전실's own 주문하기
 * (herb_order + herb_order_goods) and records the rep in herb_order_sales. Prices are always
 * re-read from the DB on submit.
 */
class ManualOrder extends Component
{
    private const ROLES = [AUTH_MASTER, AUTH_PHARM];

    public const MAX_PACKS = 100000;

    public bool $showForm = false;

    public string $salesUid = '';

    public string $cfcode = '';

    public string $skey = '';

    /** 약재 검색 dropdown (the 약재 등록 본초 search widget) is open */
    public bool $listOpen = false;

    /** hn_code picked from the search results */
    public string $pickHn = '';

    /** count in the picked medicine's unit (팩 or 박스) */
    public string $qty = '';

    /** @var list<array{hn: string, qty: string}> */
    public array $lines = [];

    #[On('manual-order-open')]
    public function open(): void
    {
        $this->authorizeAccess();
        $this->reset(['salesUid', 'cfcode', 'skey', 'listOpen', 'pickHn', 'qty', 'lines']);
        $this->resetValidation();
        $this->showForm = true;
    }

    /** Typing opens the list (filtered by the text). */
    public function updatedSkey(): void
    {
        $this->listOpen = true;
    }

    /** ▼ button: open/close the list (all medicines when the box is empty). */
    public function toggleList(): void
    {
        $this->listOpen = ! $this->listOpen;
    }

    public function closeList(): void
    {
        $this->listOpen = false;
    }

    public function close(): void
    {
        $this->showForm = false;
        $this->resetValidation();
    }

    public function pick(string $hn): void
    {
        $this->authorizeAccess();
        $med = $this->repo()->Medicines_By_Code($this->micode(), [$hn])[$hn] ?? null;
        $this->pickHn = $med ? $hn : '';
        if ($med) {
            $this->skey = $med['hn_name']; // like the 본초 search: the chosen name stays in the box
            $this->listOpen = false;
        }
        $this->resetValidation(['pickHn', 'qty']);
    }

    public function addLine(): void
    {
        $this->authorizeAccess();
        $this->resetValidation(['pickHn', 'qty', 'lines']);
        $med = $this->repo()->Medicines_By_Code($this->micode(), [$this->pickHn])[$this->pickHn] ?? null;
        if ($med === null) {
            $this->addError('pickHn', '약재를 검색해서 선택하세요.');
            return;
        }
        if (collect($this->lines)->contains('hn', $this->pickHn)) {
            $this->addError('pickHn', '이미 담은 약재입니다. 목록에서 삭제 후 다시 담으세요.');
            return;
        }
        $error = self::lineError($this->qty, $med);
        if ($error !== null) {
            $this->addError('qty', $error);
            return;
        }
        $this->lines[] = ['hn' => $this->pickHn, 'qty' => (string) (int) trim($this->qty)];
        $this->reset(['pickHn', 'qty', 'skey', 'listOpen']);
    }

    public function removeLine(int $i): void
    {
        unset($this->lines[$i]);
        $this->lines = array_values($this->lines);
    }

    public function submit(): void
    {
        $this->authorizeAccess();
        $this->resetValidation();
        $micode = $this->micode();

        // 주문자: 영업사원을 고르지 않으면 관리자(로그인한 계정)가 등록한 주문 -> herb_order_sales.fk_sales_uid = 0.
        $rep = null;
        if ($this->salesUid !== '') {
            $rep = ctype_digit($this->salesUid) ? app(SalesMemberRepository::class)->Find_Sales_Member($micode, (int) $this->salesUid) : null;
            if ($rep === null || (int) $rep['is_use'] !== 1) {
                $this->addError('salesUid', '승인된 영업사원만 선택할 수 있습니다.');
            }
        }
        $decoc = $this->repo()->Find_Decoc_Cfcode($this->cfcode);
        if ($decoc === null) {
            $this->addError('cfcode', '주문한 탕전실을 선택하세요.');
        }
        if ($this->lines === []) {
            $this->addError('lines', '약재를 1개 이상 담으세요.');
        }
        $meds = $this->repo()->Medicines_By_Code($micode, array_column($this->lines, 'hn'));
        foreach ($this->lines as $l) {
            $med = $meds[$l['hn']] ?? null;
            $error = $med === null ? '주문할 수 없는 약재가 있습니다. 목록에서 삭제하세요.' : self::lineError($l['qty'], $med);
            if ($error !== null) {
                $this->addError('lines', $error);
                break;
            }
        }
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        $odCode = self::makeCode('OD');
        $delidate = fn_AddDay(3, 1); // same default 출하요청일 as Add_Decoc_SingleOrder
        $goods = [];
        $total = 0;
        foreach ($this->lines as $l) {
            $med = $meds[$l['hn']];
            $calc = self::calc($l['qty'], $med);
            $amount = $calc['packs'] * (int) $med['price'];
            $total += $amount;
            $goods[] = [
                'gd_code' => self::makeCode('OP'),
                'fk_odcode' => $odCode,
                'fk_cfcode' => $decoc['mi_cfcode'],
                'fk_hncode' => $med['hn_code'],
                'fk_hpcode' => $med['hp_code'],
                'gd_price' => $amount,
                'gd_cnt' => $calc['packs'],
                'gd_rPrice' => (int) $med['price'],
                'gd_delidate' => $delidate,
            ];
        }
        $this->repo()->Insert_Manual_Order(
            ['od_cfcode' => $decoc['mi_cfcode'], 'od_code' => $odCode, 'od_price' => $total, 'od_ortype' => ManualOrderRepository::ORTYPE_MANUAL],
            $goods,
            ['fk_sales_uid' => $rep ? (int) $rep['uid'] : 0, 'fk_micode' => $micode, 'reg_uid' => (int) (app(LoginSession::class)->user()['uid'] ?? 0)],
        );

        $who = $rep ? "영업사원 {$rep['name']}" : '관리자';
        $this->dispatch('manual-order-saved', message: "수기주문을 등록했습니다.\n주문번호 {$odCode} / {$decoc['mi_name']} / {$who} / " . number_format($total) . '원');
        $this->close();
    }

    public function render()
    {
        $this->authorizeAccess();
        if (! $this->showForm) {
            return view('livewire.pharm.manual-order', ['reps' => [], 'decocs' => [], 'results' => [], 'picked' => null, 'pickCalc' => null, 'rows' => [], 'total' => 0]);
        }
        $micode = $this->micode();
        $meds = $this->repo()->Medicines_By_Code($micode, array_merge(array_column($this->lines, 'hn'), $this->pickHn !== '' ? [$this->pickHn] : []));
        $picked = $meds[$this->pickHn] ?? null;
        $pickCalc = null;
        if ($picked && self::lineError($this->qty, $picked) === null) {
            $pickCalc = self::calc($this->qty, $picked);
            $pickCalc['amount'] = $pickCalc['packs'] * (int) $picked['price'];
        }
        $rows = [];
        $total = 0;
        foreach ($this->lines as $i => $l) {
            $med = $meds[$l['hn']] ?? null;
            $error = $med ? self::lineError($l['qty'], $med) : '주문할 수 없는 약재입니다.';
            $calc = $error === null ? self::calc($l['qty'], $med) : null;
            $amount = $calc ? $calc['packs'] * (int) $med['price'] : 0;
            $total += $amount;
            $rows[] = ['i' => $i, 'line' => $l, 'med' => $med, 'calc' => $calc, 'error' => $error, 'amount' => $amount];
        }

        return view('livewire.pharm.manual-order', [
            'reps' => app(SalesMemberRepository::class)->List_Sales_Member($micode, '', '1'), // 승인된 영업사원만
            'decocs' => $this->repo()->Decoc_Companies(),
            'results' => $this->listOpen ? $this->repo()->Search_Medicines($micode, $this->skey, 100) : [],
            'picked' => $picked,
            'pickCalc' => $pickCalc,
            'rows' => $rows,
            'total' => $total,
        ]);
    }

    /** '팩' for 개별 (hn_package_type 1), '박스' for 박스 (2). */
    public static function unitName(array $med): string
    {
        return (int) ($med['hn_package_type'] ?? 1) === 2 ? '박스' : '팩';
    }

    /** null when the count is usable for this medicine, else the message. */
    public static function lineError($qty, array $med): ?string
    {
        $unit = self::unitName($med);
        $qty = trim((string) $qty);
        if (! ctype_digit($qty) || (int) $qty <= 0) {
            return "수량은 1 이상의 정수({$unit})로 입력하세요.";
        }
        if (empty($med['hp_code']) || (int) ($med['price'] ?? 0) <= 0) {
            return "{$med['hn_name']}: 생산정보 또는 가격이 등록되지 않아 주문할 수 없습니다.";
        }
        if ((int) $med['hn_package_type'] === 2 && (int) $med['hn_package_cnt'] <= 0) {
            return "{$med['hn_name']}: 박스당 수량(hn_package_cnt)이 없어 주문할 수 없습니다.";
        }
        if (self::calc($qty, $med)['packs'] > self::MAX_PACKS) {
            return '수량이 너무 많습니다. (' . number_format(self::MAX_PACKS) . '팩 이하)';
        }
        return null;
    }

    /**
     * Count -> order size.
     *   개별 (1): packs = count
     *   박스 (2): boxes = count, packs = boxes x hn_package_cnt
     * 'packs' is what goes into herb_order_goods.gd_cnt; 'boxes' is null for 팩 medicines.
     * packGrams = packs x 규격 (0 when the 규격 is unknown; display only).
     *
     * @return array{packs: int, boxes: ?int, packGrams: int}
     */
    public static function calc($qty, array $med): array
    {
        $n = (int) $qty;
        $boxes = null;
        $packs = $n;
        if ((int) ($med['hn_package_type'] ?? 1) === 2) {
            $boxes = $n;
            $packs = $n * (int) ($med['hn_package_cnt'] ?? 0);
        }
        return ['packs' => $packs, 'boxes' => $boxes, 'packGrams' => $packs * (int) ($med['w_value'] ?? 0)];
    }

    /** "17팩 (10.2kg)" or "2박스 · 30팩 (18kg)" (weight left out when the 규격 is unknown) */
    public static function sizeLabel(array $calc): string
    {
        $packs = number_format($calc['packs']) . '팩' . ($calc['packGrams'] > 0 ? ' (' . self::weight($calc['packGrams']) . ')' : '');
        return $calc['boxes'] === null ? $packs : number_format($calc['boxes']) . '박스 · ' . $packs;
    }

    /** 600 -> 600g, 10200 -> 10.2kg, 2000000 -> 2t */
    public static function weight(int $grams): string
    {
        if ($grams >= 1000000) {
            return rtrim(rtrim(number_format($grams / 1000000, 3, '.', ','), '0'), '.') . 't';
        }
        if ($grams >= 1000) {
            return rtrim(rtrim(number_format($grams / 1000, 3, '.', ','), '0'), '.') . 'kg';
        }
        return number_format($grams) . 'g';
    }

    /** Same format as Controller::Make_Code(3 = OD, 4 = OP): prefix + Ymd + 6 random digits. */
    private static function makeCode(string $prefix): string
    {
        return $prefix . date('Ymd') . mt_rand(100000, 999999);
    }

    private function repo(): ManualOrderRepository
    {
        return app(ManualOrderRepository::class);
    }

    private function micode(): string
    {
        return (string) app(LoginSession::class)->user()['mi_code'];
    }

    /** /livewire/update skips the route's role:master,pharm middleware: check every request. */
    private function authorizeAccess(): void
    {
        $login = app(LoginSession::class);
        abort_unless($login->isLoggedIn() && in_array($login->role(), self::ROLES, true), 403);
    }
}
