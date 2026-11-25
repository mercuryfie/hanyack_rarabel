<?php

namespace Tests\Feature;

use App\Models\Member;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 약재상 주문내역 list (Api/Load_Pharm_Order): gd_cnt is a PACK count, so a 박스 line must show
 * boxes = gd_cnt / hn_package_cnt and the ordered amount, not 15x (the old getUnitInfo call).
 */
class PharmOrderListUnitTest extends TestCase
{
    private const TOKEN = 'test-token';

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('v_order_goods_info', function ($t) { // a view in MySQL
            $t->increments('primarysn');
            foreach (['gd_code', 'fk_odcode', 'fk_micode', 'fk_cfcode', 'decoc_name', 'gd_delidate', 'delicode', 'hn_code', 'hn_name', 'hp_code',
                'hn_batch_no', 'hn_product_date', 'hn_expired_date', 'w_name', 'n_value', 't1_name', 't2_name', 'thumnail', 'gd_delicomplete'] as $c) {
                $t->string($c)->nullable();
            }
            foreach (['gd_cnt', 'gd_status', 'gd_rPrice', 'gd_price', 'delitype', 'hn_package_type', 'hn_package_cnt', 'price', 'w_value'] as $c) {
                $t->integer($c)->default(0);
            }
            $t->dateTime('od_regdate')->nullable();
        });
        Schema::create('herb_order', function ($t) {
            $t->increments('sn');
            $t->string('od_code');
            $t->integer('od_ortype')->default(1);
        });
        Schema::create('herb_order_sales', function ($t) {
            $t->increments('seq');
            $t->string('fk_odcode');
            $t->integer('fk_sales_uid');
            $t->string('fk_micode')->default('PH1');
        });
        Schema::create('herb_pharm_sales_member', function ($t) {
            $t->increments('uid');
            $t->string('name');
        });
        DB::table('herb_pharm_sales_member')->insert(['uid' => 5, 'name' => '김<b>영업</b>']);
        DB::table('herb_order')->insert([['od_code' => 'OD1', 'od_ortype' => 2], ['od_code' => 'OD2', 'od_ortype' => 1], ['od_code' => 'OD3', 'od_ortype' => 2]]);
        DB::table('herb_order_sales')->insert([['fk_odcode' => 'OD1', 'fk_sales_uid' => 5], ['fk_odcode' => 'OD3', 'fk_sales_uid' => 0]]); // OD3: no rep -> 관리자

        $now = now()->toDateTimeString();
        $base = ['fk_micode' => 'PH1', 'fk_cfcode' => 'ms', 'decoc_name' => '맑은샘', 'gd_status' => 1, 'w_name' => '600g', 'w_value' => 600, 'od_regdate' => $now];
        DB::table('v_order_goods_info')->insert([
            // 박스(15팩): 2 boxes = 30 packs, ordered at 6,700/pack
            $base + ['gd_code' => 'OP1', 'fk_odcode' => 'OD1', 'hn_name' => '작약', 'hn_package_type' => 2, 'hn_package_cnt' => 15, 'gd_cnt' => 30, 'gd_rPrice' => 6700, 'gd_price' => 201000, 'price' => 6700],
            // 팩: 17 packs
            $base + ['gd_code' => 'OP2', 'fk_odcode' => 'OD1', 'hn_name' => '계지', 'hn_package_type' => 1, 'hn_package_cnt' => 0, 'gd_cnt' => 17, 'gd_rPrice' => 1200, 'gd_price' => 20400, 'price' => 1200],
            // old data whose pack count is not a whole number of boxes
            $base + ['gd_code' => 'OP3', 'fk_odcode' => 'OD2', 'hn_name' => '시호', 'hn_package_type' => 2, 'hn_package_cnt' => 15, 'gd_cnt' => 20, 'gd_rPrice' => 6800, 'gd_price' => 0, 'price' => 6800],
            // 수기주문 entered by the admin (no rep)
            $base + ['gd_code' => 'OP4', 'fk_odcode' => 'OD3', 'hn_name' => '감초', 'hn_package_type' => 1, 'hn_package_cnt' => 0, 'gd_cnt' => 3, 'gd_rPrice' => 8000, 'gd_price' => 24000, 'price' => 8000],
        ]);
    }

    private function list(array $extra = []): array
    {
        return collect($this->listResponse($extra)['list'])->keyBy('gd_code')->all();
    }

    private function listResponse(array $extra = []): array
    {
        $m = (new Member())->forceFill(['uid' => '1', 'userid' => 't', 'grade' => '1', 'name' => 't', 'is_use' => '1', 'mi_code' => 'PH1', 'mi_name' => 'n', 'mi_type' => 'pharm', 'mi_cfcode' => '']);
        $m->exists = true;
        return $this->actingAs($m)->withSession(['_token' => self::TOKEN])
            ->withHeaders(['X-CSRF-TOKEN' => self::TOKEN, 'Authorization' => 'Bearer ' . self::TOKEN, 'X-Requested-With' => 'XMLHttpRequest'])
            ->post('/Api/Load_Pharm_Order', ['params' => ['page' => 1, 'pCnt' => 30] + $extra])
            ->assertOk()->assertJsonPath('result', 'ok')->json('info');
    }

    public function test_sales_order_list_shows_only_manual_orders_and_filters_by_rep(): void
    {
        // another pharm's sales row for OD2 must not make OD2 a 수기주문 here
        DB::table('herb_order_sales')->insert(['fk_odcode' => 'OD2', 'fk_sales_uid' => 9, 'fk_micode' => 'OTHER']);

        $all = $this->listResponse(['manualOnly' => 1, 'salesUid' => '']);
        $this->assertSame(['OP1', 'OP2', 'OP4'], collect($all['list'])->pluck('gd_code')->sort()->values()->all());
        $this->assertSame(3, (int) $all['totalRs']);

        $rep = $this->listResponse(['manualOnly' => 1, 'salesUid' => '5']);
        $this->assertSame(['OP1', 'OP2'], collect($rep['list'])->pluck('gd_code')->sort()->values()->all());
        $this->assertSame(2, (int) $rep['totalRs']);

        $admin = $this->listResponse(['manualOnly' => 1, 'salesUid' => '0']);
        $this->assertSame(['OP4'], collect($admin['list'])->pluck('gd_code')->all());
        $this->assertSame('관리자', $admin['list'][0]['sales_name']);

        $this->assertSame(0, (int) $this->listResponse(['manualOnly' => 1, 'salesUid' => '9'])['totalRs']); // OTHER's rep
        $this->assertSame(4, (int) $this->listResponse()['totalRs']); // 주문내역: everything
    }

    public function test_box_and_pack_lines_show_real_quantity_and_amount(): void
    {
        $rows = $this->list();

        $this->assertSame(['Box(15개)', 2, '2Box', 201000], [$rows['OP1']['packageStr'], $rows['OP1']['defaultCnt'], $rows['OP1']['buyStr'], $rows['OP1']['totalPrice']]);
        $this->assertSame(['개', 17, '17개', 20400], [$rows['OP2']['packageStr'], $rows['OP2']['defaultCnt'], $rows['OP2']['buyStr'], $rows['OP2']['totalPrice']]);
        // 20 packs of 15-pack boxes -> "1Box 5개"; no stored amount -> 20 x 6,800
        $this->assertSame([1.33, '1Box 5개', 136000], [$rows['OP3']['defaultCnt'], $rows['OP3']['buyStr'], $rows['OP3']['totalPrice']]);
        $this->assertSame(6700, $rows['OP1']['geunPrice']); // 근당(600g) price unchanged
    }

    public function test_manual_orders_are_marked_with_the_sales_rep(): void
    {
        $rows = $this->list();

        // OD1: 수기주문 (od_ortype 2 + herb_order_sales) — both of its lines
        $this->assertSame([true, '수기', '김<b>영업</b>'], [$rows['OP1']['is_manual'], $rows['OP1']['ortype_str'], $rows['OP1']['sales_name']]);
        $this->assertSame([true, '수기'], [$rows['OP2']['is_manual'], $rows['OP2']['ortype_str']]);
        // OD2: 일반 주문
        $this->assertSame([false, '일반', ''], [$rows['OP3']['is_manual'], $rows['OP3']['ortype_str'], $rows['OP3']['sales_name']]);
        // OD3: 수기주문 without a rep -> 관리자
        $this->assertSame([true, '수기', '관리자'], [$rows['OP4']['is_manual'], $rows['OP4']['ortype_str'], $rows['OP4']['sales_name']]);
    }

    public function test_list_page_has_the_column_and_escapes_the_rep_name(): void
    {
        $js = file_get_contents(public_path('assets/web/js/pharm/orderListPharm_Do.js'));
        $this->assertStringContainsString('escHtml(el.sales_name)', $js);
        $this->assertStringContainsString('<td>${ortypestr}</td>', $js);
        $this->assertStringContainsString('colspan="16"', $js);
        $view = file_get_contents(resource_path('views/web/pharm/orderListPharm_View.blade.php'));
        // rendered header (구분 / 영업사원) is checked in ManualOrderTest::test_sales_order_list_screen_has_the_rep_filter_and_menu
        $this->assertMatchesRegularExpression('/주문번호<\/th>\s*<th class="merlirow">\{\{ \$salesMode \? \'영업사원\' : \'구분\' \}\}<\/th>/u', $view);
    }
}
