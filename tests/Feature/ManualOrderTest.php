<?php

namespace Tests\Feature;

use App\Livewire\Pharm\ManualOrder;
use App\Models\Member;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/** 약재상 주문내역 > 수기주문등록 (Livewire pop-up) on in-memory SQLite. */
class ManualOrderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('herb_pharm_sales_member', function ($t) {
            $t->increments('uid');
            $t->string('userid')->default('');
            $t->string('passwd')->default('');
            $t->string('name')->default('');
            $t->string('fk_micode')->default('');
            $t->string('mobile')->default('');
            $t->string('email')->default('');
            $t->string('memo')->default('');
            $t->integer('is_use')->default(1);
            $t->dateTime('indate')->nullable();
            $t->dateTime('update_date')->nullable();
        });
        Schema::create('herb_company', function ($t) {
            $t->string('mi_code')->primary();
            $t->string('mi_type')->default('');
            $t->string('mi_name')->default('');
            $t->string('mi_cfcode')->nullable();
            $t->string('mi_use')->default('Y');
        });
        Schema::create('herb_medicine_pharm', function ($t) {
            $t->increments('sn');
            $t->string('hn_code')->unique();
            $t->string('fk_micode');
            $t->string('hn_name')->default('');
            $t->string('fk_ncode')->default('0');
            $t->integer('fk_wcode')->default(0);
            $t->integer('hn_package_type')->default(1);
            $t->integer('hn_package_cnt')->default(0);
            $t->integer('is_del')->nullable()->default(0);
        });
        Schema::create('herb_option_weight', function ($t) {
            $t->increments('w_code');
            $t->string('w_name');
            $t->integer('w_value');
        });
        Schema::create('herb_option_nation', function ($t) {
            $t->increments('n_code');
            $t->string('n_key');
            $t->string('n_value');
        });
        Schema::create('herb_medicine_pharm_product', function ($t) {
            $t->increments('sn');
            $t->string('hp_code');
            $t->string('fk_hncode');
            $t->integer('is_del')->default(0);
        });
        Schema::create('herb_medicine_pharm_price', function ($t) {
            $t->increments('sn');
            $t->string('fk_hpcode');
            $t->integer('price')->default(0);
        });
        Schema::create('herb_order', function ($t) {
            $t->increments('sn');
            $t->string('od_cfcode')->default('');
            $t->string('od_code')->unique();
            $t->integer('od_price')->default(0);
            $t->integer('od_ortype')->default(1);
        });
        Schema::create('herb_order_goods', function ($t) {
            $t->increments('sn');
            $t->string('gd_code')->unique();
            $t->string('fk_odcode');
            $t->string('fk_cfcode')->nullable();
            $t->string('fk_hncode');
            $t->string('fk_hpcode')->nullable();
            $t->integer('gd_price')->default(0);
            $t->integer('gd_cnt')->default(0);
            $t->integer('gd_rPrice')->default(0);
            $t->string('gd_delidate')->default('');
        });
        Schema::create('herb_order_sales', function ($t) { // mirrors database/sql/herb_order_sales.sql
            $t->increments('seq');
            $t->string('fk_odcode')->unique();
            $t->integer('fk_sales_uid')->default(0);
            $t->string('fk_micode')->default('');
            $t->integer('reg_uid')->default(0);
            $t->dateTime('reg_date')->nullable();
        });

        DB::table('herb_pharm_sales_member')->insert([
            ['uid' => 11, 'userid' => 'kim01', 'name' => '김영업', 'fk_micode' => 'PH1', 'is_use' => 1],
            ['uid' => 12, 'userid' => 'lee02', 'name' => '이대기', 'fk_micode' => 'PH1', 'is_use' => 0],
            ['uid' => 13, 'userid' => 'oth01', 'name' => '남의영업', 'fk_micode' => 'OTHER', 'is_use' => 1],
        ]);
        DB::table('herb_company')->insert([
            ['mi_code' => 'D1', 'mi_type' => 'decoc', 'mi_name' => '맑은탕전실', 'mi_cfcode' => 'ms', 'mi_use' => 'Y'],
            ['mi_code' => 'D2', 'mi_type' => 'decoc', 'mi_name' => '삭제된탕전실', 'mi_cfcode' => 'xx', 'mi_use' => 'D'],
            ['mi_code' => 'PH1', 'mi_type' => 'pharm', 'mi_name' => '내약재상', 'mi_cfcode' => null, 'mi_use' => 'Y'],
        ]);
        DB::table('herb_option_weight')->insert([['w_code' => 6, 'w_name' => '600g', 'w_value' => 600], ['w_code' => 17, 'w_name' => '30kg', 'w_value' => 30000]]);
        DB::table('herb_option_nation')->insert([['n_key' => 'KR', 'n_value' => '한국'], ['n_key' => 'CN', 'n_value' => '중국']]);
        DB::table('herb_medicine_pharm')->insert([
            // 박스(15팩) 600g
            ['hn_code' => 'PA1', 'fk_micode' => 'PH1', 'hn_name' => '작약', 'fk_ncode' => 'KR', 'fk_wcode' => 6, 'hn_package_type' => 2, 'hn_package_cnt' => 15, 'is_del' => 0],
            // 팩 30kg
            ['hn_code' => 'PA2', 'fk_micode' => 'PH1', 'hn_name' => '마황', 'fk_ncode' => 'CN', 'fk_wcode' => 17, 'hn_package_type' => 1, 'hn_package_cnt' => 0, 'is_del' => 0],
            // no product yet -> listed, not orderable
            ['hn_code' => 'PA3', 'fk_micode' => 'PH1', 'hn_name' => '작약신규', 'fk_ncode' => 'KR', 'fk_wcode' => 6, 'hn_package_type' => 2, 'hn_package_cnt' => 15, 'is_del' => 0],
            ['hn_code' => 'PA4', 'fk_micode' => 'PH1', 'hn_name' => '작약삭제', 'fk_ncode' => 'KR', 'fk_wcode' => 6, 'hn_package_type' => 2, 'hn_package_cnt' => 15, 'is_del' => 1],
            ['hn_code' => 'PX1', 'fk_micode' => 'OTHER', 'hn_name' => '작약남의것', 'fk_ncode' => 'KR', 'fk_wcode' => 6, 'hn_package_type' => 1, 'hn_package_cnt' => 0, 'is_del' => 0],
        ]);
        DB::table('herb_medicine_pharm_product')->insert([
            ['hp_code' => 'PRD1', 'fk_hncode' => 'PA1', 'is_del' => 0],
            ['hp_code' => 'PRD1X', 'fk_hncode' => 'PA1', 'is_del' => 1], // newer but 판매중지 -> ignored
            ['hp_code' => 'PRD2', 'fk_hncode' => 'PA2', 'is_del' => 0],
            ['hp_code' => 'PRD9', 'fk_hncode' => 'PX1', 'is_del' => 0],
        ]);
        DB::table('herb_medicine_pharm_price')->insert([
            ['fk_hpcode' => 'PRD1', 'price' => 5000],  // older price
            ['fk_hpcode' => 'PRD1', 'price' => 6700],  // newest -> used
            ['fk_hpcode' => 'PRD1X', 'price' => 1],
            ['fk_hpcode' => 'PRD2', 'price' => 140010],
            ['fk_hpcode' => 'PRD9', 'price' => 1],
        ]);
    }

    private function as(string $role, string $micode = 'PH1'): void
    {
        $m = (new Member())->forceFill(['uid' => '7', 'userid' => 't', 'mi_code' => $micode, 'mi_name' => 'n', 'mi_type' => $role, 'mi_cfcode' => 'CF']);
        $m->exists = true;
        $this->actingAs($m);
    }

    public function test_count_is_packs_for_individual_and_boxes_for_box_medicines(): void
    {
        $pack600 = ['w_value' => 600, 'hn_package_type' => 1, 'hn_package_cnt' => 0];
        $box600 = ['w_value' => 600, 'hn_package_type' => 2, 'hn_package_cnt' => 15];

        $this->assertSame(['팩', '박스'], [ManualOrder::unitName($pack600), ManualOrder::unitName($box600)]);
        $this->assertSame(['packs' => 17, 'boxes' => null, 'packGrams' => 10200], ManualOrder::calc('17', $pack600));
        $this->assertSame(['packs' => 30, 'boxes' => 2, 'packGrams' => 18000], ManualOrder::calc('2', $box600));
        $this->assertSame('2박스 · 30팩 (18kg)', ManualOrder::sizeLabel(ManualOrder::calc('2', $box600)));
        $this->assertSame('17팩 (10.2kg)', ManualOrder::sizeLabel(ManualOrder::calc('17', $pack600)));
        $this->assertSame('3팩', ManualOrder::sizeLabel(ManualOrder::calc('3', ['hn_package_type' => 1]))); // no 규격 -> no weight
        $this->assertSame('1.02t', ManualOrder::weight(1020000));
        $this->assertSame('600g', ManualOrder::weight(600));
    }

    public function test_only_pharm_and_master(): void
    {
        Livewire::test(ManualOrder::class)->assertStatus(403);
        $this->as('decoc');
        Livewire::test(ManualOrder::class)->assertStatus(403);
    }

    public function test_popup_lists_approved_reps_decocs_and_searches_own_medicines(): void
    {
        $this->as('pharm');
        Livewire::test(ManualOrder::class)
            ->assertDontSee('수기주문등록')
            ->dispatch('manual-order-open')
            ->assertSet('showForm', true)
            ->assertSee(['김영업 (kim01)', '맑은탕전실'])
            ->assertDontSee(['이대기', '남의영업', '삭제된탕전실'])
            // ▼ with an empty box: the whole list of this pharm's medicines
            ->assertDontSee('작약[PA1]')
            ->call('toggleList')->assertSet('listOpen', true)
            ->assertSee(['작약[PA1]', '마황[PA2]', '작약신규[PA3]'])->assertDontSee(['작약삭제', '작약남의것'])
            ->call('toggleList')->assertSet('listOpen', false)->assertDontSee('마황[PA2]')
            // typing opens the filtered list
            ->set('skey', '작약')->assertSet('listOpen', true)
            ->assertSee(['작약[PA1]', '작약신규[PA3]', '박스(15팩)', '6,700원', '가격 미등록'])
            ->assertDontSee(['작약삭제', '작약남의것', '마황[PA2]'])
            // choosing closes the list and keeps the name in the box
            ->call('pick', 'PA1')->assertSet('listOpen', false)->assertSet('skey', '작약')->assertDontSee('작약신규[PA3]')
            ->set('qty', '2')
            ->assertSeeHtml('<span id="mo_unit" style="min-width:32px">박스</span>')
            ->assertSee('600g 2박스 · 30팩 (18kg) · 201,000원')
            ->set('skey', '마황')->call('pick', 'PA2')->set('qty', '34')
            ->assertSeeHtml('<span id="mo_unit" style="min-width:32px">팩</span>')
            ->assertSee('30kg 34팩 (1.02t) · 4,760,340원')
            ->assertDontSeeHtml('id="mo_unit" wire:model'); // no t/kg/g select any more
    }

    public function test_medicine_without_product_or_price_cannot_be_added(): void
    {
        $this->as('pharm');
        Livewire::test(ManualOrder::class)->dispatch('manual-order-open')
            ->call('pick', 'PA3')->assertSet('pickHn', 'PA3')
            ->set('qty', '2')->call('addLine')
            ->assertHasErrors(['qty'])->assertSee('작약신규: 생산정보 또는 가격이 등록되지 않아 주문할 수 없습니다.')
            ->assertCount('lines', 0)
            ->call('pick', 'PA4')->assertSet('pickHn', ''); // deleted
    }

    public function test_add_line_validation(): void
    {
        $this->as('pharm');
        Livewire::test(ManualOrder::class)->dispatch('manual-order-open')
            ->call('addLine')->assertHasErrors(['pickHn'])
            ->call('pick', 'PX1')->assertSet('pickHn', '') // another pharm's medicine cannot be picked
            ->call('pick', 'PA1')->set('qty', 'abc')->call('addLine')->assertHasErrors(['qty'])
            ->set('qty', '0')->call('addLine')->assertHasErrors(['qty'])
            ->set('qty', '1.5')->call('addLine')->assertHasErrors(['qty'])->assertSee('수량은 1 이상의 정수(박스)로 입력하세요.')
            ->set('qty', '7000')->call('addLine')->assertHasErrors(['qty']) // 7000 boxes = 105,000 packs > max
            ->set('qty', '5')->call('addLine')->assertHasNoErrors()->assertCount('lines', 1)
            ->assertSet('lines', [['hn' => 'PA1', 'qty' => '5']])
            ->assertSet('skey', '')->assertSet('pickHn', '') // search box cleared for the next medicine
            ->call('pick', 'PA1')->set('qty', '1')->call('addLine')->assertHasErrors(['pickHn'])
            ->assertSee('이미 담은 약재입니다');
    }

    public function test_submit_requires_decoc_and_lines_and_a_valid_rep_when_chosen(): void
    {
        $this->as('pharm');
        Livewire::test(ManualOrder::class)->dispatch('manual-order-open')
            ->assertSee('관리자 (영업사원 선택 안 함)')
            ->call('submit')
            ->assertHasErrors(['cfcode', 'lines'])->assertHasNoErrors(['salesUid']) // no rep = 관리자, allowed
            ->set('salesUid', '12') // not approved
            ->set('cfcode', 'xx')   // not in use
            ->call('submit')
            ->assertHasErrors(['salesUid', 'cfcode', 'lines'])
            ->set('salesUid', '13') // another pharm's rep
            ->call('submit')->assertHasErrors(['salesUid']);
        $this->assertSame(0, DB::table('herb_order')->count());
    }

    public function test_without_a_rep_the_order_is_recorded_as_entered_by_the_admin(): void
    {
        $this->as('pharm');
        Livewire::test(ManualOrder::class)->dispatch('manual-order-open')
            ->set('cfcode', 'ms')
            ->call('pick', 'PA1')->set('qty', '1')->call('addLine')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertDispatched('manual-order-saved', fn ($name, $params) => str_contains($params['message'], ' / 관리자 / 100,500원'));

        $order = DB::table('herb_order')->first();
        $this->assertSame(2, (int) $order['od_ortype']);
        $sales = DB::table('herb_order_sales')->first();
        $this->assertSame([$order['od_code'], 0, 'PH1', 7], [$sales['fk_odcode'], (int) $sales['fk_sales_uid'], $sales['fk_micode'], (int) $sales['reg_uid']]);
    }

    public function test_submit_writes_order_goods_and_sales_rep_like_the_existing_order(): void
    {
        $this->as('pharm');
        Livewire::test(ManualOrder::class)->dispatch('manual-order-open')
            ->set('salesUid', '11')->set('cfcode', 'ms')
            ->call('pick', 'PA1')->set('qty', '2')->call('addLine')   // 2박스
            ->call('pick', 'PA2')->set('qty', '34')->call('addLine')  // 34팩
            ->assertSee(['2박스', '2박스 · 30팩 (18kg)', '34팩 (1.02t)'])
            ->assertSeeHtml('<td class="num" id="mo_total">4,961,340원</td>')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSet('showForm', false)
            ->assertDispatched('manual-order-saved');

        $order = DB::table('herb_order')->first();
        $this->assertMatchesRegularExpression('/^OD\d{8}\d{6}$/', $order['od_code']);
        $this->assertSame(['ms', 30 * 6700 + 34 * 140010], [$order['od_cfcode'], (int) $order['od_price']]);
        $this->assertSame(2, (int) $order['od_ortype']); // 수기주문

        $goods = DB::table('herb_order_goods')->orderBy('sn')->get();
        $this->assertCount(2, $goods);
        // 박스 약재: gd_cnt = 2박스 x 15팩 = 30 (packs, like ApiDecocController::orderLine), newest product/price
        $this->assertSame(
            ['PA1', 'PRD1', 30, 6700, 201000, 'ms', $order['od_code']],
            [$goods[0]['fk_hncode'], $goods[0]['fk_hpcode'], (int) $goods[0]['gd_cnt'], (int) $goods[0]['gd_rPrice'], (int) $goods[0]['gd_price'], $goods[0]['fk_cfcode'], $goods[0]['fk_odcode']]
        );
        $this->assertSame([34, 34 * 140010], [(int) $goods[1]['gd_cnt'], (int) $goods[1]['gd_price']]);
        $this->assertMatchesRegularExpression('/^OP\d{14}$/', $goods[0]['gd_code']);
        $this->assertSame(date('Y-m-d', strtotime('+1 day')), $goods[0]['gd_delidate']);

        $sales = DB::table('herb_order_sales')->first();
        $this->assertSame([$order['od_code'], 11, 'PH1', 7], [$sales['fk_odcode'], (int) $sales['fk_sales_uid'], $sales['fk_micode'], (int) $sales['reg_uid']]);
    }

    public function test_order_list_page_has_the_button_and_component(): void
    {
        Schema::create('V_CART_INFO', function ($t) { // header cart count (see Tests\Concerns\ScreenTables)
            $t->increments('sn');
            $t->string('cfcode')->nullable();
            $t->integer('is_del')->default(0);
        });
        $this->as('pharm');
        $this->get('/Mypharm/orderList')->assertOk()
            ->assertSee('id="btnManualOrder"', false)->assertSee("Livewire.dispatch('manual-order-open')", false)
            ->assertSeeLivewire(ManualOrder::class);
    }

    public function test_sales_order_list_screen_has_the_rep_filter_and_menu(): void
    {
        Schema::create('V_CART_INFO', function ($t) { // header cart count (see Tests\Concerns\ScreenTables)
            $t->increments('sn');
            $t->string('cfcode')->nullable();
            $t->integer('is_del')->default(0);
        });
        $this->as('pharm');
        $this->get('/Mypharm/salesOrderList')->assertOk()
            ->assertSee('영업주문내역')->assertSee('수기로 등록한 주문만 표시합니다.')
            ->assertSee('<input type="hidden" id="manualOnly" value="1">', false)
            ->assertSee(['전체 영업사원', '관리자 (영업사원 없음)', '김영업 (kim01)', '이대기 (lee02) - 미승인'])
            ->assertDontSee('남의영업')                       // another pharm's rep
            ->assertSee('<th class="merlirow">영업사원</th>', false)
            ->assertSee('맑은탕전실')                         // same 탕전실 filter as 주문내역
            ->assertSee('go_salesOrderList()', false)        // menu item wired (no 준비 중 toast)
            ->assertDontSee('영업주문내역은 준비 중입니다.')
            ->assertDontSee('id="btnManualOrder"', false)    // 수기주문등록 only on 주문내역
            ->assertDontSeeLivewire(ManualOrder::class);

        $this->get('/Mypharm/orderList')->assertOk()
            ->assertDontSee('id="manualOnly"', false)->assertDontSee('id="salesUid"', false)
            ->assertSee('<th class="merlirow">구분</th>', false)
            ->assertSee('id="btnManualOrder"', false)->assertSeeLivewire(ManualOrder::class);
    }

    public function test_submit_rechecks_lines_against_the_db(): void
    {
        $this->as('pharm');
        $t = Livewire::test(ManualOrder::class)->dispatch('manual-order-open')
            ->set('salesUid', '11')->set('cfcode', 'ms')
            ->call('pick', 'PA1')->set('qty', '1')->call('addLine');
        DB::table('herb_medicine_pharm')->where('hn_code', 'PA1')->update(['is_del' => 1]);
        $t->call('submit')->assertHasErrors(['lines'])->assertSee('주문할 수 없는 약재가 있습니다');
        $this->assertSame(0, DB::table('herb_order')->count());
        $this->assertSame(0, DB::table('herb_order_sales')->count());
    }
}
