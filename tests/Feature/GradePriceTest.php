<?php

namespace Tests\Feature;

use App\Livewire\Pharm\GradePrice;
use App\Models\Member;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/** 약재상 등급별 가격 설정 (Mypharm/setprice, Livewire) on in-memory SQLite. */
class GradePriceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('herb_pharm_medicine_price_group', function ($t) {
            $t->increments('seq');
            $t->string('fk_micode');
            foreach (['grade_a', 'grade_b', 'grade_c', 'grade_d', 'grade_e'] as $c) {
                $t->integer($c)->default(0);
            }
            $t->integer('is_del')->default(0);
        });
    }

    private function as(string $role, string $micode = 'PH1'): void
    {
        $m = (new Member())->forceFill(['uid' => '1', 'userid' => 't', 'mi_code' => $micode, 'mi_name' => 'n', 'mi_type' => $role, 'mi_cfcode' => 'CF']);
        $m->exists = true;
        $this->actingAs($m);
    }

    public function test_only_pharm_and_master(): void
    {
        Livewire::test(GradePrice::class)->assertStatus(403);
        $this->as('decoc');
        Livewire::test(GradePrice::class)->assertStatus(403);
    }

    public function test_shows_defaults_then_the_saved_rates_with_examples(): void
    {
        $this->as('pharm');
        Livewire::test(GradePrice::class)
            ->assertSet('rates', ['a' => -10, 'b' => -5, 'c' => 0, 'd' => 5, 'e' => 10])
            ->assertSee(['9,000원', '9,500원', '10,000원', '10,500원', '11,000원']);

        DB::table('herb_pharm_medicine_price_group')->insert(['fk_micode' => 'PH1', 'grade_a' => -20, 'grade_b' => -7, 'grade_c' => 1, 'grade_d' => 3, 'grade_e' => 15]);
        DB::table('herb_pharm_medicine_price_group')->insert(['fk_micode' => 'OTHER', 'grade_a' => -50]);
        Livewire::test(GradePrice::class)
            ->assertSet('rates', ['a' => -20, 'b' => -7, 'c' => 1, 'd' => 3, 'e' => 15])
            ->assertSee('8,000원');
    }

    public function test_save_writes_a_new_row_and_retires_older_ones_of_this_company_only(): void
    {
        DB::table('herb_pharm_medicine_price_group')->insert([
            ['fk_micode' => 'PH1', 'grade_a' => -1],
            ['fk_micode' => 'OTHER', 'grade_a' => -50],
        ]);
        $this->as('pharm');

        Livewire::test(GradePrice::class)
            ->set('rates', ['a' => -15, 'b' => -5, 'c' => 0, 'd' => 5, 'e' => 12])
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('saved', true)
            ->assertSee('저장했습니다.');

        $live = DB::table('herb_pharm_medicine_price_group')->where('fk_micode', 'PH1')->where('is_del', 0)->get();
        $this->assertCount(1, $live);
        $this->assertSame([-15, 12], [(int) $live[0]['grade_a'], (int) $live[0]['grade_e']]);
        $this->assertSame(1, (int) DB::table('herb_pharm_medicine_price_group')->where('fk_micode', 'PH1')->where('grade_a', -1)->value('is_del'));
        $this->assertSame(0, (int) DB::table('herb_pharm_medicine_price_group')->where('fk_micode', 'OTHER')->value('is_del'));
    }

    public function test_validation_and_defaults_button(): void
    {
        $this->as('pharm');
        Livewire::test(GradePrice::class)
            ->set('rates.a', 'abc')->set('rates.b', '')->set('rates.e', 150)
            ->call('save')
            ->assertHasErrors(['rates.a' => 'integer', 'rates.b' => 'required', 'rates.e' => 'between'])
            ->assertSee('등급 E 값은 -100 ~ 100 사이로 입력하세요.')
            ->call('useDefaults')
            ->assertHasNoErrors()
            ->assertSet('rates', GradePrice::defaults());
        $this->assertSame(0, DB::table('herb_pharm_medicine_price_group')->count());
    }

    public function test_screen_uses_the_component(): void
    {
        Schema::create('V_CART_INFO', function ($t) { // header cart count (see Tests\Concerns\ScreenTables)
            $t->increments('sn');
            $t->string('cfcode')->nullable();
            $t->integer('is_del')->default(0);
        });
        $this->as('pharm');
        $this->get('/Mypharm/setprice')->assertOk()->assertSeeLivewire(GradePrice::class)->assertDontSee('취소·반품 내역');
    }
}
