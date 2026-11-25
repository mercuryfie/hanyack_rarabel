<?php

namespace App\Livewire\Pharm;

use App\Repositories\PharmRepository;
use App\Services\LoginSession;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

/**
 * 약재상 > 환경설정 > 등급별 가격 설정 (Mypharm/setprice).
 *
 * The screen was an unfinished copy (a "취소·반품 내역" mockup with the shipping-address JS).
 * This edits the company's grade rates — the same herb_pharm_medicine_price_group rows the
 * 가격 설정 pop-up on 상품리스트 writes through Api/Insert_Pharm_Medicine_GPrice: a new row,
 * then older rows is_del = 1, in one transaction. Grade price = base x (1 + rate / 100),
 * like control.js getDiscountPrice().
 */
class GradePrice extends Component
{
    private const ROLES = [AUTH_MASTER, AUTH_PHARM];

    public const GRADES = ['a', 'b', 'c', 'd', 'e'];

    public const EXAMPLE_BASE = 10000;

    /** Rates in % (e.g. -10 = 10% 할인). Keys a..e. */
    public array $rates = [];

    public bool $saved = false;

    public function mount(): void
    {
        $this->authorizeAccess();
        $this->rates = $this->loadRates();
    }

    public function save(): void
    {
        $this->authorizeAccess();
        $this->saved = false;
        $this->validate(
            collect(self::GRADES)->mapWithKeys(fn ($g) => ["rates.$g" => 'required|integer|between:-100,100'])->all(),
            [
                'required' => '등급 :attribute 값을 입력하세요.',
                'integer' => '등급 :attribute 값은 정수(%)로 입력하세요.',
                'between' => '등급 :attribute 값은 -100 ~ 100 사이로 입력하세요.',
            ],
            collect(self::GRADES)->mapWithKeys(fn ($g) => ["rates.$g" => strtoupper($g)])->all(),
        );

        $micode = $this->user()['mi_code'];
        $row = ['fk_micode' => $micode];
        foreach (self::GRADES as $g) {
            $row["grade_$g"] = (int) $this->rates[$g];
        }
        $pharm = app(PharmRepository::class);
        DB::transaction(function () use ($pharm, $micode, $row) {
            $seq = $pharm->Insert_Pharm_Medicine_GPrice($row);
            $pharm->Delete_Pharm_Medicine_GPrice($micode, $seq);
        });

        $this->rates = $this->loadRates();
        $this->saved = true;
    }

    /** Puts the default rates in the form (saved only when 저장 is pressed). */
    public function useDefaults(): void
    {
        $this->rates = self::defaults();
        $this->saved = false;
        $this->resetValidation();
    }

    public function updatedRates(): void
    {
        $this->saved = false;
    }

    public function render()
    {
        $this->authorizeAccess();
        return view('livewire.pharm.grade-price', [
            'examples' => collect(self::GRADES)->mapWithKeys(fn ($g) => [$g => self::gradePrice(self::EXAMPLE_BASE, $this->rates[$g] ?? 0)])->all(),
        ]);
    }

    /** floor(base x (1 + rate / 100)), the same rounding as control.js getDiscountPrice(). */
    public static function gradePrice(int $base, $rate): ?int
    {
        if (! is_numeric($rate)) {
            return null;
        }
        return (int) floor($base * (1 + ((float) $rate) / 100));
    }

    public static function defaults(): array
    {
        return ['a' => (int) PRICE_GROUP_A, 'b' => (int) PRICE_GROUP_B, 'c' => (int) PRICE_GROUP_C, 'd' => (int) PRICE_GROUP_D, 'e' => (int) PRICE_GROUP_E];
    }

    private function loadRates(): array
    {
        $rows = app(PharmRepository::class)->Load_Pharm_Medicine_GPrice($this->user()['mi_code']);
        if (empty($rows)) {
            return self::defaults();
        }
        return collect(self::GRADES)->mapWithKeys(fn ($g) => [$g => (int) $rows[0]["grade_$g"]])->all();
    }

    private function user(): array
    {
        return app(LoginSession::class)->user();
    }

    /** /livewire/update skips the route's role:master,pharm middleware: check every request. */
    private function authorizeAccess(): void
    {
        $login = app(LoginSession::class);
        abort_unless($login->isLoggedIn() && in_array($login->role(), self::ROLES, true), 403);
    }
}
