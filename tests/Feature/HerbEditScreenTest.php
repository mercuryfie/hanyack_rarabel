<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\ScreenTables;
use Tests\TestCase;

/** 약재 수정 screens (Mypharm/herb_Edit, herb_Edit2) reading v_pharm_medicine, in-memory SQLite. */
class HerbEditScreenTest extends TestCase
{
    use ScreenTables;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createScreenTables();
        Schema::create('v_pharm_medicine', function ($t) {
            $t->increments('sn');
            foreach (['hn_code', 'fk_micode', 'fk_mdcode', 'fk_mdname', 'hn_name', 'fk_t1code', 'fk_t2code', 'fk_wcode', 'n_key', 'n_value',
                't1_name', 't2_name', 'w_name', 'w_value', 'hn_package_cnt', 'hn_batch_no', 'hn_product_date', 'hn_expired_date',
                'price', 'total_stock', 'optimal_stock', 'hn_bigsell', 'hn_desc', 'hn_exam', 'mi_name'] as $c) {
                $t->string($c)->nullable();
            }
        });
        Schema::create('herb_medicine_pharm_file', fn ($t) => [$t->increments('sn'), $t->string('fk_fncode'), $t->string('fname'), $t->string('typ'), $t->integer('is_del')->default(0)]);
        Schema::create('herb_option_type2', fn ($t) => [$t->string('t2_code'), $t->string('t2_value'), $t->integer('t2_isuse')->default(1)]);
        Schema::create('herb_option_weight', fn ($t) => [$t->string('w_code'), $t->string('w_name'), $t->string('w_value')->nullable(), $t->integer('w_isuse')->default(1)]);
        Schema::create('herb_option_nation', fn ($t) => [$t->string('n_code')->nullable(), $t->string('n_key'), $t->string('n_value'), $t->integer('n_isuse')->default(1)]);

        DB::table('herb_option_type2')->insert(['t2_code' => '27', 't2_value' => '절편']);
        DB::table('herb_option_weight')->insert(['w_code' => '6', 'w_name' => '600g', 'w_value' => '600']);
        DB::table('herb_option_nation')->insert([['n_key' => 'CN', 'n_value' => '중국'], ['n_key' => 'KR', 'n_value' => '국산']]);
        DB::table('v_pharm_medicine')->insert([
            'hn_code' => 'PA1', 'fk_micode' => 'PH1', 'fk_mdcode' => 'HD10605_61', 'fk_mdname' => '등심초', 'hn_name' => '등심초(특)',
            'fk_t1code' => '0', 'fk_t2code' => '27', 'fk_wcode' => '6', 'n_key' => 'CN', 'n_value' => '중국',
            't1_name' => '', 't2_name' => '절편', 'w_name' => '600g', 'w_value' => '1200', 'hn_package_cnt' => '15',
            'hn_batch_no' => 'B-1213', 'hn_product_date' => '2026-09-16', 'hn_expired_date' => '2028-12-14',
            'price' => '11000', 'total_stock' => '1271', 'optimal_stock' => '5000', 'hn_bigsell' => '1', 'hn_desc' => '<p>설명</p>', 'hn_exam' => 'exam.png', 'mi_name' => '씨케이',
        ]);
        DB::table('herb_medicine_pharm_file')->insert([
            ['fk_fncode' => 'PA1', 'fname' => 'old.jpg', 'typ' => '1', 'is_del' => 1],
            ['fk_fncode' => 'PA1', 'fname' => 'thumb.jpg', 'typ' => '1', 'is_del' => 0],
        ]);
    }

    public function test_herb_edit_shows_the_pharm_medicine(): void
    {
        $this->screenUser('pharm', 'PH1')->get('/Mypharm/herb_Edit?hd=PA1')
            ->assertOk()->assertViewIs('web.pharm.herbModifier_View')
            ->assertSee(['PA1', '등심초 (HD10605_61)', '등심초(특)', 'B-1213', '절편', '600g', '15개', '중국', '2026-09-16', '2028-12-14'], false)
            ->assertSee('/assets/product/image/thumb.jpg', false)
            ->assertSee('exam.png', false)
            ->assertSee('<p>설명</p>', false)
            // 구매방법: 일반구매 from v_pharm_medicine, 정기구독 empty (no such price in the new model).
            // price = 근당가격 (as in 생산 내역 > 가격수정); 포장가격 is commented out; the stock field is 적정재고.
            ->assertSee('id="hn_gPrice_1" name="hn_gPrice_1" placeholder="숫자만 입력" class="inputType160" value="11000"', false)
            ->assertDontSee('id="hn_pPrice_1"', false)
            ->assertSee('<p class="title">적정재고</p>', false)
            ->assertDontSee('<p class="title">재고수량</p>', false)
            ->assertSee('id="hn_stock_1" name="hn_stock_1" placeholder="숫자만 입력" class="inputType160" value="5000" data-grams="5000"', false)
            ->assertSee('<option value="3">T</option>', false)
            ->assertSee('<option value="2">KG</option>', false)
            ->assertSee('<option value="1" selected>G</option>', false)
            ->assertSee('id="optimal_stock_g" name="optimal_stock_g" value="5000"', false)
            ->assertSee('formatWeightConvert(', false)
            // Removed from this screen: 생산 등록 button, 구매방법 / 구매방법2 정기구독 rows, 대량구매.
            ->assertDontSee('<p class="title">구매방법</p>', false)
            ->assertDontSee('<p class="title">구매방법2</p>', false)
            ->assertDontSee('<p class="title2">정기구독</p>', false)
            ->assertDontSee('id="hn_add_2"', false)
            ->assertDontSee('생산 등록')
            ->assertDontSee('name="hn_bigsell"', false);
    }

    public function test_herb_edit2_selects_the_current_options(): void
    {
        $this->screenUser('pharm', 'PH1')->get('/Mypharm/herb_Edit2?hd=PA1')
            ->assertOk()->assertViewIs('web.pharm.herbModifier_View2')
            ->assertSee('<option value="27" selected>절편</option>', false)
            ->assertSee('data-val="600" selected>600g</option>', false)
            ->assertSee('<option value="CN" selected>중국</option>', false);
    }

    public function test_unknown_code_stays_a_blank_page_like_ci4(): void
    {
        $this->screenUser('pharm', 'PH1')->get('/Mypharm/herb_Edit?hd=NOPE')->assertOk()->assertContent('');
        $this->screenUser('pharm', 'PH1')->get('/Mypharm/herb_Edit')->assertOk()->assertContent('');
    }
}
