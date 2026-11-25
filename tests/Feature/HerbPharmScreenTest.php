<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\ScreenTables;
use Tests\TestCase;

/**
 * HerbPharmController (Mypharm/*) on in-memory SQLite. Screens are compared with CI4 by the screen
 * parity harness (tools/parity/screen_cases_pharm.php); here: role gate, a rendered screen, and the
 * two POST writes (herbReg_Do, Herb_Edit_Do).
 */
class HerbPharmScreenTest extends TestCase
{
    use ScreenTables;

    private const MI = 'MI_PHARM';

    protected function setUp(): void
    {
        parent::setUp();
        $this->createScreenTables();
        // herb_Product (CI4 insert target) == herb_product in SQLite (table names are case-insensitive).
        foreach (['herb_product', 'v_product_info_all'] as $table) {
            Schema::create($table, function ($t) {
                $t->increments('sn');
                foreach (['hn_ID', 'hn_code', 'fk_micode', 'fk_mdcode', 'fk_medicode', 'fk_mdname', 'fk_ncode', 'fk_t1code', 'fk_t2code',
                    'fk_wcode', 'hn_name', 'hn_number', 'hn_bigsell', 'hn_DateMethod', 'hn_MakeDate', 'hn_sellSDate', 'hn_sellEDate',
                    'hn_desc', 'hn_boxCnt', 'hn_isSell', 'hn_isok', 'n_key'] as $c) {
                    $t->string($c)->nullable();
                }
            });
        }
        Schema::create('herb_product_price', function ($t) {
            $t->increments('sn');
            foreach (['fk_hncode', 'hn_method', 'hn_gPrice', 'hn_pPrice', 'hn_stock', 'hn_period', 'hn_sellmethod', 'hn_weight'] as $c) {
                $t->string($c)->nullable();
            }
            $t->integer('hn_isDel')->default(0);
        });
        Schema::create('herb_member', function ($t) {
            $t->string('uid');
            $t->string('fk_micode');
        });
        DB::table('herb_member')->insert([['uid' => '7', 'fk_micode' => self::MI], ['uid' => '8', 'fk_micode' => 'MI_OTHER']]);
    }

    private function as(string $role = 'pharm', bool $ajax = false): static
    {
        return $this->screenUser($role, self::MI)->withHeaders($ajax ? ['X-Requested-With' => 'XMLHttpRequest'] : []);
    }

    private function regPost(array $over = []): array
    {
        return array_merge([
            'p_uid' => '7', 'micode' => self::MI, 'mdcode' => 'MD1', 'medicode' => 'ME1', 'mdname' => '감초', 'o_nation' => 'KR',
            'gubun1' => '1', 'o_option2' => '2', 'o_weight' => '3', 'o_name' => '감초 600g', 'o_number' => '', 'hn_bigsell' => '0',
            'method' => '1', 'makedate' => '2026-11-01', 's_date' => '2026-11-01', 'e_date' => '2027-11-01', 'editor_data' => '<p>x</p>',
            'boxCnt' => '10', 'hn_gPrice_1' => '1000', 'hn_pPrice_1' => '900', 'hn_stock_1' => '5', 'unuse' => 'off',
        ], $over);
    }

    public function test_screens_are_gated_by_role_and_render(): void
    {
        $this->get('/Mypharm/dashBoard')->assertRedirect('/Member/Login');
        $this->as('decoc')->get('/Mypharm/dashBoard')->assertOk()->assertSee('location.href', false); // alert + back to /
        $this->as('pharm')->get('/Mypharm/dashBoard')->assertOk()->assertViewIs('web.pharm.dashBoard_View')->assertViewHas(['meta', 'header', 'left_menu']);
        $this->as('master')->get('/Mypharm/deliveryInfo')->assertOk()->assertViewIs('web.pharm.deliInfo_View');
        $this->as('pharm')->get('/Mypharm/prodLog')->assertNotFound(); // CI4 has no prodLog method
    }

    public function test_herb_reg_inserts_product_and_prices(): void
    {
        DB::table('v_product_info_all')->insert(['hn_code' => 'OLD1', 'fk_mdcode' => 'MD1', 'hn_isSell' => '1']);

        $this->as('pharm', true)->post('/Mypharm/herbReg_Do', [])->assertJson(['result' => 'type101']);

        $res = $this->as('pharm', true)->post('/Mypharm/herbReg_Do', $this->regPost(['hn_add_2' => 'on', 'hn_gPrice_2' => '800', 'hn_pPrice_2' => '700', 'hn_period' => '30', 'unuse' => 'on']));
        $res->assertJson(['result' => 'ok', 'message' => 'success']);
        $code = $res->json('info.code');
        $this->assertStringStartsWith('PA', $code); // CI4 Make_Code(1)
        $row = (array) DB::table('herb_product')->where('hn_code', $code)->first();
        $this->assertSame(['7', self::MI, '100', '1', ''], [$row['hn_ID'], $row['fk_micode'], $row['hn_isok'], $row['hn_isSell'], $row['hn_number']]);
        $this->assertSame(2, DB::table('herb_product_price')->where('fk_hncode', $code)->count());
        $this->assertSame('0', DB::table('v_product_info_all')->where('hn_code', 'OLD1')->value('hn_isSell'));
    }

    public function test_herb_reg_without_unuse_is_500_and_rolls_back(): void
    {
        $post = $this->regPost();
        unset($post['unuse']); // unchecked checkbox: CI4 undefined key -> 500 AFTER inserting; here nothing is kept
        $this->as('pharm', true)->post('/Mypharm/herbReg_Do', $post)->assertStatus(500);
        $this->assertSame(0, DB::table('herb_product')->count());
        $this->assertSame(0, DB::table('herb_product_price')->count());
    }

    /** 약재 수정 저장 writes herb_medicine_pharm (the screen reads v_pharm_medicine), owner only. */
    public function test_herb_edit_saves_the_pharm_medicine_for_the_owner_only(): void
    {
        Schema::create('herb_medicine_pharm', function ($t) {
            $t->increments('sn');
            foreach (['hn_code', 'fk_micode', 'hn_name', 'hn_bigsell', 'hn_desc', 'optimal_stock', 'hn_update'] as $c) {
                $t->string($c)->nullable();
            }
        });
        $this->pharmPriceTables();
        foreach ([['PA1', self::MI], ['PA2', 'MI_OTHER']] as [$code, $mi]) {
            DB::table('herb_medicine_pharm')->insert(['hn_code' => $code, 'fk_micode' => $mi, 'hn_name' => $code, 'hn_bigsell' => '0', 'hn_desc' => 'old', 'optimal_stock' => '3']);
            DB::table('v_pharm_medicine')->insert(['hn_code' => $code, 'fk_micode' => $mi, 'hp_code' => 'HP_' . $code, 'price' => '1000', 'w_value' => '600', 'total_stock' => '3']);
        }
        // Same price as now -> no price row.
        $post = ['hncode' => 'PA1', 'p_uid' => '7', 'hn_bigsell' => '1', 'editor_data' => '<p>새 설명</p>',
            'hn_gPrice_1' => '1000', 'hn_pPrice_1' => '1000', 'hn_stock_1' => '3'];

        $this->as('pharm', true)->post('/Mypharm/Herb_Edit_Do', ['p_uid' => '999'] + $post)->assertJson(['result' => 'type111', 'info' => '']);
        $this->as('pharm', true)->post('/Mypharm/Herb_Edit_Do', ['hncode' => 'NOPE'] + $post)->assertJson(['result' => 'type102', 'info' => '']);
        $this->as('pharm', true)->post('/Mypharm/Herb_Edit_Do', ['p_uid' => '8'] + $post)->assertJson(['result' => 'type103', 'info' => '']);
        // Posted p_uid of the owner company, but logged in as another company -> refused (CI4 trusted p_uid).
        $this->as('pharm', true)->post('/Mypharm/Herb_Edit_Do', ['hncode' => 'PA2'] + $post)->assertJson(['result' => 'type103']);
        $this->assertSame('old', DB::table('herb_medicine_pharm')->where('hn_code', 'PA2')->value('hn_desc'));

        $this->as('pharm', true)->post('/Mypharm/Herb_Edit_Do', $post)->assertJson(['result' => 'ok', 'info' => ['code' => 'PA1']]);
        $row = (array) DB::table('herb_medicine_pharm')->where('hn_code', 'PA1')->first();
        // 대량구매 was removed from the screen, so hn_bigsell keeps its value.
        $this->assertSame(['0', '<p>새 설명</p>', 'PA1', '3'], [$row['hn_bigsell'], $row['hn_desc'], $row['hn_name'], $row['optimal_stock']]);
        $this->assertNotNull($row['hn_update']);
        // Unchanged price -> no price row; stock is never logged here; the old herb_product tables stay untouched.
        $this->assertSame(0, DB::table('herb_medicine_pharm_price')->count());
        $this->assertSame(0, DB::table('herb_pharm_medicine_stocklog')->count());
        $this->assertSame(0, DB::table('herb_product_price')->count());
        $this->assertSame(0, DB::table('herb_product')->count());

        // master may edit any company's medicine
        $this->as('master', true)->post('/Mypharm/Herb_Edit_Do', ['hncode' => 'PA2', 'p_uid' => '8'] + $post)->assertJson(['result' => 'ok']);
    }

    private function pharmPriceTables(): void
    {
        Schema::create('v_pharm_medicine', function ($t) {
            $t->increments('sn');
            foreach (['hn_code', 'fk_micode', 'hp_code', 'price', 'w_value', 'total_stock'] as $c) {
                $t->string($c)->nullable();
            }
        });
        Schema::create('herb_medicine_pharm_price', function ($t) {
            $t->increments('sn');
            foreach (['fk_hpcode', 'fk_hncode', 'price', 'grade_a', 'grade_b', 'grade_c', 'grade_d', 'grade_e'] as $c) {
                $t->string($c)->nullable();
            }
            $t->integer('is_del')->default(0);
        });
        Schema::create('herb_pharm_medicine_stocklog', function ($t) {
            $t->increments('seq');
            foreach (['fk_hpcode', 'fk_hncode', 'fk_micode', 'memo', 'reason', 'indate'] as $c) {
                $t->string($c)->nullable();
            }
            foreach (['total', 'm_input', 'm_output'] as $c) {
                $t->integer($c)->default(0);
            }
        });
        Schema::create('herb_pharm_medicine_price_group', function ($t) {
            $t->increments('seq');
            $t->string('fk_micode');
            foreach (['grade_a', 'grade_b', 'grade_c', 'grade_d', 'grade_e'] as $c) {
                $t->integer($c)->default(0);
            }
            $t->integer('is_del')->default(0);
        });
    }

    /** 근당가격 -> new price row of the latest lot (grades kept); 적정재고 -> optimal_stock (no stock log). */
    public function test_herb_edit_saves_base_price_and_optimal_stock(): void
    {
        Schema::create('herb_medicine_pharm', function ($t) {
            $t->increments('sn');
            foreach (['hn_code', 'fk_micode', 'hn_desc', 'optimal_stock', 'hn_update'] as $c) {
                $t->string($c)->nullable();
            }
        });
        $this->pharmPriceTables();
        DB::table('herb_medicine_pharm')->insert(['hn_code' => 'PA1', 'fk_micode' => self::MI, 'hn_desc' => '', 'optimal_stock' => '5000']);
        // 포장 1,200 g, 근당가격 (price) 11,000원; total 50 over two lots, latest lot HP2 has 20.
        DB::table('v_pharm_medicine')->insert(['hn_code' => 'PA1', 'fk_micode' => self::MI, 'hp_code' => 'HP2', 'price' => '11000', 'w_value' => '1200', 'total_stock' => '50']);
        // Grade prices typed in 가격수정 (not the rate formula): they must survive a base price change.
        DB::table('herb_medicine_pharm_price')->insert(['fk_hpcode' => 'HP2', 'fk_hncode' => 'PA1', 'price' => '11000',
            'grade_a' => '9000', 'grade_b' => '10450', 'grade_c' => '11000', 'grade_d' => '11550', 'grade_e' => '12100']);
        DB::table('herb_pharm_medicine_stocklog')->insert([
            ['fk_hpcode' => 'HP1', 'fk_hncode' => 'PA1', 'fk_micode' => self::MI, 'total' => 30, 'm_input' => 30],
            ['fk_hpcode' => 'HP2', 'fk_hncode' => 'PA1', 'fk_micode' => self::MI, 'total' => 20, 'm_input' => 20],
        ]);
        DB::table('herb_pharm_medicine_price_group')->insert(['fk_micode' => self::MI, 'grade_a' => -10, 'grade_b' => -5, 'grade_c' => 0, 'grade_d' => 5, 'grade_e' => 10]);
        $base = ['hncode' => 'PA1', 'p_uid' => '7', 'editor_data' => ''];

        // validation, nothing written
        $this->as('pharm', true)->post('/Mypharm/Herb_Edit_Do', $base + ['hn_gPrice_1' => 'abc', 'hn_stock_1' => '50'])->assertJson(['result' => 'type104']);
        $this->as('pharm', true)->post('/Mypharm/Herb_Edit_Do', $base + ['hn_gPrice_1' => '5500', 'hn_stock_1' => '-1'])->assertJson(['result' => 'type104']);
        $this->assertSame(1, DB::table('herb_medicine_pharm_price')->count());
        $this->assertSame('5000', DB::table('herb_medicine_pharm')->value('optimal_stock'));

        // 근당가격 12,000 is saved as price (not the 24,000 포장가격); 적정재고 5000 -> 7,000
        $this->as('pharm', true)->post('/Mypharm/Herb_Edit_Do', $base + ['hn_gPrice_1' => '12,000', 'hn_stock_1' => '7,000'])->assertJson(['result' => 'ok']);
        $this->assertSame('7000', DB::table('herb_medicine_pharm')->value('optimal_stock'));
        $this->assertSame(2, DB::table('herb_pharm_medicine_stocklog')->count()); // actual stock untouched

        // Base price only: the lot's grade prices are carried over unchanged.
        $live = DB::table('herb_medicine_pharm_price')->where('is_del', 0)->get();
        $this->assertCount(1, $live);
        $this->assertSame(['HP2', '12000', '9000', '10450', '11000', '11550', '12100'],
            [$live[0]['fk_hpcode'], $live[0]['price'], $live[0]['grade_a'], $live[0]['grade_b'], $live[0]['grade_c'], $live[0]['grade_d'], $live[0]['grade_e']]);
        $this->assertSame(1, (int) DB::table('herb_medicine_pharm_price')->where('price', '11000')->value('is_del'));

        // T/KG/G: the screen posts the typed value and formatWeightConvert()'s grams; only grams are stored.
        $this->as('pharm', true)->post('/Mypharm/Herb_Edit_Do', $base + ['hn_gPrice_1' => '12000', 'hn_stock_1' => '2.5', 'hn_stock_unit' => '3', 'optimal_stock_g' => '2500000'])->assertJson(['result' => 'ok']);
        $this->assertSame('2500000', DB::table('herb_medicine_pharm')->value('optimal_stock')); // 2.5 T
        $this->as('pharm', true)->post('/Mypharm/Herb_Edit_Do', $base + ['hn_gPrice_1' => '12000', 'hn_stock_1' => '1.2345', 'hn_stock_unit' => '2', 'optimal_stock_g' => '1234.5'])->assertJson(['result' => 'ok']);
        $this->assertSame('1235', DB::table('herb_medicine_pharm')->value('optimal_stock')); // 1.2345 KG -> 1,235 g (int column)
        // formatWeightConvert() turns junk into 0 — the typed value is still checked, nothing written.
        $this->as('pharm', true)->post('/Mypharm/Herb_Edit_Do', $base + ['hn_gPrice_1' => '12000', 'hn_stock_1' => 'abc', 'hn_stock_unit' => '2', 'optimal_stock_g' => '0'])->assertJson(['result' => 'type104']);
        $this->assertSame('1235', DB::table('herb_medicine_pharm')->value('optimal_stock'));

        // same price again -> no new price row (SQLite: set what the MySQL view would now show)
        DB::table('v_pharm_medicine')->update(['price' => '12000']);
        $this->as('pharm', true)->post('/Mypharm/Herb_Edit_Do', $base + ['hn_gPrice_1' => '12000', 'hn_stock_1' => '7000'])->assertJson(['result' => 'ok']);
        $this->assertSame(1, DB::table('herb_medicine_pharm_price')->where('is_del', 0)->count());

        // A lot with no price row yet: grades from the company's grade rates (-10/-5/0/5/10).
        DB::table('v_pharm_medicine')->update(['hp_code' => 'HP3', 'price' => '0']);
        $this->as('pharm', true)->post('/Mypharm/Herb_Edit_Do', $base + ['hn_gPrice_1' => '10000', 'hn_stock_1' => '45'])->assertJson(['result' => 'ok']);
        $new = (array) DB::table('herb_medicine_pharm_price')->where('fk_hpcode', 'HP3')->first();
        $this->assertSame(['10000', '9000', '9500', '10000', '10500', '11000'],
            [$new['price'], $new['grade_a'], $new['grade_b'], $new['grade_c'], $new['grade_d'], $new['grade_e']]);

        // a medicine without production cannot take a price change (적정재고 alone is fine)
        DB::table('v_pharm_medicine')->update(['hp_code' => null, 'price' => '10000']);
        $this->as('pharm', true)->post('/Mypharm/Herb_Edit_Do', $base + ['hn_gPrice_1' => '7000', 'hn_stock_1' => '50'])->assertJson(['result' => 'type105']);
        $this->as('pharm', true)->post('/Mypharm/Herb_Edit_Do', $base + ['hn_gPrice_1' => '10000', 'hn_stock_1' => '50'])->assertJson(['result' => 'ok']);
        $this->assertSame('50', DB::table('herb_medicine_pharm')->value('optimal_stock'));
    }

    /** 거래명세서 popup: the trade rows of the list's filters, in the popup's columns, with totals. */
    public function test_herb_statement_prints_the_filtered_trade_rows(): void
    {
        Schema::create('herb_pharm_medicine_trade_log', function ($t) {
            $t->increments('seq');
            foreach (['tcode', 'fk_vcode', 'logtype', 'fk_hpcode', 'fk_hncode', 'fk_micode', 'reg_date'] as $c) {
                $t->string($c)->nullable();
            }
            foreach (['quantity', 'unit_price', 'price'] as $c) {
                $t->integer($c)->default(0);
            }
        });
        Schema::create('herb_vendor', fn ($t) => [$t->string('ve_code'), $t->string('fk_micode'), $t->string('ve_name')]);
        Schema::create('v_pharm_medicine', function ($t) {
            foreach (['hn_code', 'hn_name', 'n_value', 'w_name', 'is_taxable'] as $c) {
                $t->string($c)->nullable();
            }
        });
        DB::table('herb_vendor')->insert([['ve_code' => 'V1', 'fk_micode' => self::MI, 've_name' => '채움생'], ['ve_code' => 'V2', 'fk_micode' => self::MI, 've_name' => '해밀']]);
        DB::table('v_pharm_medicine')->insert([
            ['hn_code' => 'PA1', 'hn_name' => '숙지황', 'n_value' => '인도네시아', 'w_name' => '600g', 'is_taxable' => '0'],
            ['hn_code' => 'PA2', 'hn_name' => '감초', 'n_value' => '국산', 'w_name' => '1.2kg', 'is_taxable' => '1'],
        ]);
        DB::table('herb_pharm_medicine_trade_log')->insert([
            ['tcode' => 'T_SALE', 'fk_vcode' => 'V1', 'logtype' => '2', 'fk_hncode' => 'PA1', 'fk_micode' => self::MI, 'reg_date' => '2026-10-02 10:00:00', 'quantity' => 1200, 'unit_price' => 6000, 'price' => 12000],
            ['tcode' => 'T_BUY', 'fk_vcode' => 'V2', 'logtype' => '1', 'fk_hncode' => 'PA2', 'fk_micode' => self::MI, 'reg_date' => '2026-10-01 10:00:00', 'quantity' => 600, 'unit_price' => 5000, 'price' => 5000],
            ['tcode' => 'T_OLD', 'fk_vcode' => 'V1', 'logtype' => '2', 'fk_hncode' => 'PA1', 'fk_micode' => self::MI, 'reg_date' => '2026-01-01 10:00:00', 'quantity' => 600, 'unit_price' => 1, 'price' => 1],
            ['tcode' => 'T_OTHER_CO', 'fk_vcode' => 'V1', 'logtype' => '2', 'fk_hncode' => 'PA1', 'fk_micode' => 'MI_OTHER', 'reg_date' => '2026-10-03 10:00:00', 'quantity' => 600, 'unit_price' => 1, 'price' => 1],
        ]);

        $res = $this->as('pharm')->get('/Mypharm/herbstatement?sdate=2026-06-01&edate=2026-11-30')
            ->assertOk()->assertViewIs('web.pharm.herbStatement_View')
            ->assertSee('보고기간: 2026-06-01 ~ 2026-11-30')
            ->assertSeeInOrder(['T_BUY', 'T_SALE'])                        // oldest first
            ->assertSee(['숙지황', '인도네시아', '채움생', '600g', '1.2kg', '12,000', '5,500']) // 감초 is taxable: 5,000 + 500
            ->assertDontSee('T_OLD')->assertDontSee('T_OTHER_CO')
            ->assertDontSee('(주)ㅇㅇ제약사');                                // no more sample rows
        $totals = $res->viewData('body')['totals'];
        $this->assertSame([1, 12000, 0, 12000], [$totals[0]['cnt'], $totals[0]['amount'], $totals[0]['tax'], $totals[0]['sum']]); // 판매
        $this->assertSame([1, 5000, 500, 5500], [$totals[1]['cnt'], $totals[1]['amount'], $totals[1]['tax'], $totals[1]['sum']]);  // 구매
        $this->assertSame(['cnt' => 2, 'amount' => 17000, 'tax' => 500, 'sum' => 17500], $res->viewData('body')['grand']);

        // filters: 업체 and 구분
        $this->as('pharm')->get('/Mypharm/herbstatement?sdate=2026-06-01&edate=2026-11-30&vendor=V1')
            ->assertSee('채움생')->assertSee('T_SALE')->assertDontSee('T_BUY');
        $this->as('pharm')->get('/Mypharm/herbstatement?sdate=2026-06-01&edate=2026-11-30&stype=1')
            ->assertSee('T_BUY')->assertDontSee('T_SALE');
        $this->as('pharm')->get('/Mypharm/herbstatement?sdate=2026-11-01&edate=2026-11-30')
            ->assertSee('조회 기간에 거래 내역이 없습니다.');

        // Checked rows only (tcodes), whatever the search; another company's code is never shown.
        $res = $this->as('pharm')->get('/Mypharm/herbstatement?sdate=2026-11-01&edate=2026-11-30&tcodes=T_SALE,T_OLD,T_OTHER_CO')
            ->assertSee('T_SALE')->assertSee('T_OLD')->assertDontSee('T_BUY')->assertDontSee('T_OTHER_CO')
            ->assertSee('보고기간: 2026-11-01 ~ 2026-11-30');
        $this->assertSame(['cnt' => 2, 'amount' => 12001, 'tax' => 0, 'sum' => 12001], $res->viewData('body')['grand']);
        // Many rows: 18 per A4 page, title/header/page number on every page, totals on the last page.
        $many = [];
        for ($i = 1; $i <= 40; $i++) {
            $many[] = ['tcode' => sprintf('T_M%02d', $i), 'fk_vcode' => 'V1', 'logtype' => '2', 'fk_hncode' => 'PA1', 'fk_micode' => self::MI,
                'reg_date' => sprintf('2026-10-%02d 09:00:00', min($i, 28)), 'quantity' => 600, 'unit_price' => 100, 'price' => 100];
        }
        DB::table('herb_pharm_medicine_trade_log')->insert($many);
        $codes = fn ($n) => implode(',', array_map(fn ($i) => sprintf('T_M%02d', $i), range(1, $n)));
        $html = $this->as('pharm')->get('/Mypharm/herbstatement?tcodes=' . $codes(40))->assertOk()->getContent();
        $this->assertSame(3, substr_count($html, '<section class="hs-page"'));
        $this->assertSame(3, substr_count($html, '<p class="hs-title">기간별 거래내역</p>'));
        $this->assertSame(3, substr_count($html, '<th>거래코드</th>'));
        $this->assertStringContainsString('페이지 1 / 3', $html);
        $this->assertStringContainsString('페이지 3 / 3', $html);
        $this->assertSame(1, substr_count($html, '<table class="hs-sum">'));
        $page3 = substr($html, strpos($html, 'data-page="3"'));
        $this->assertSame(4, substr_count($page3, '<td class="nowrap">T_M'));     // 40 = 18 + 18 + 4
        $this->assertStringContainsString('<table class="hs-sum">', $page3);
        // Never a page with only the totals: 15 rows = 1 page, 30 rows = 18 + 12, 36 rows = 18 + 18 (totals on the last data page).
        foreach ([15 => 1, 30 => 2, 36 => 2] as $n => $pagesExpected) {
            $html = $this->as('pharm')->get('/Mypharm/herbstatement?tcodes=' . $codes($n))->getContent();
            $this->assertSame($pagesExpected, substr_count($html, '<section class="hs-page"'), "$n rows");
            $this->assertSame($pagesExpected, substr_count($html, '<table class="hs-table">'), "$n rows: every page has data");
            $last = substr($html, strpos($html, 'data-page="' . $pagesExpected . '"'));
            $this->assertStringContainsString('<table class="hs-sum">', $last, "$n rows: totals on the last page");
            $this->assertStringContainsString("페이지 {$pagesExpected} / {$pagesExpected}", $html);
        }

        // Junk codes are dropped; nothing valid checked -> no rows.
        $this->as('pharm')->get("/Mypharm/herbstatement?tcodes=" . urlencode("x' OR 1=1 --,"))
            ->assertSee('조회 기간에 거래 내역이 없습니다.');
    }

    /** Upload_file for a herb_medicine_pharm code writes herb_medicine_pharm_file (what the screen shows). */
    public function test_upload_for_a_pharm_medicine_goes_to_its_file_table(): void
    {
        Schema::create('herb_medicine_pharm', fn ($t) => [$t->increments('sn'), $t->string('hn_code')]);
        Schema::create('herb_medicine_pharm_file', fn ($t) => [$t->increments('sn'), $t->string('fk_fncode'), $t->string('fname'), $t->string('typ'), $t->integer('is_del')->default(0), $t->string('regidate')->nullable()]);
        Schema::create('herb_Product_file', fn ($t) => [$t->increments('sn'), $t->string('fk_fncode'), $t->string('fname'), $t->string('typ'), $t->integer('isDel')->default(0)]);
        DB::table('herb_medicine_pharm')->insert(['hn_code' => 'PA1']);
        DB::table('herb_medicine_pharm_file')->insert(['fk_fncode' => 'PA1', 'fname' => 'old.jpg', 'typ' => '1']);
        $dir = public_path('assets/product/image');
        $before = is_dir($dir) ? scandir($dir) : [];

        $this->as('pharm', true)->post('/Api/Upload_file', [
            'key' => 'attachImg', 'hn_code' => 'PA1', 'allow' => 'jpg,jpeg,png,gif', 'typ' => 1, 'method' => 'edit',
            'attachImg' => \Illuminate\Http\UploadedFile::fake()->image('new.jpg'),
        ])->assertJson(['result' => 'ok']);

        $this->assertSame(1, (int) DB::table('herb_medicine_pharm_file')->where('fname', 'old.jpg')->value('is_del'));
        $new = DB::table('herb_medicine_pharm_file')->where('is_del', 0)->get();
        $this->assertCount(1, $new);
        $this->assertStringEndsWith('.jpg', $new[0]['fname']);
        $this->assertSame(0, DB::table('herb_Product_file')->count());

        @unlink($dir . DIRECTORY_SEPARATOR . $new[0]['fname']); // keep public/ clean
        $this->assertSame($before, is_dir($dir) ? scandir($dir) : []);
    }
}
