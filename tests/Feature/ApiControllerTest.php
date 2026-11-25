<?php

namespace Tests\Feature;

use App\Models\Member;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * ApiController (old-style POST fields) on in-memory SQLite — the shared MySQL DB is never
 * touched. External djmedi API calls are faked. Read actions are also covered by the parity
 * harness (tools/parity/cases_api_*.php) where the dev DB has rows.
 */
class ApiControllerTest extends TestCase
{
    private const API = 'https://djmedi.test';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['hanyack.djmedi.url' => self::API]);

        // v_order_goods_info is a view in MySQL (CI4 also UPDATEs it); a plain table here.
        Schema::create('v_order_goods_info', function ($t) {
            $t->increments('sn');
            foreach (['primarysn', 'gd_code', 'fk_odcode', 'fk_micode', 'fk_hncode', 'hn_code', 'mm_medicine', 'gd_pType', 'gd_rPrice', 'gd_price', 'gd_period',
                'gd_status', 'gd_isdel', 'gd_delidate', 'gd_delicomplete', 'od_regdate', 'od_wcode', 'od_wname', 'mi_name', 'hn_name', 't1_value', 't2_value',
                'memaker', 'n_value', 'n_key', 'hn_number', 'fk_medicode', 'hn_sellEDate', 'fk_t1code', 'fk_t2code', 'w_name', 'w_value'] as $c) {
                $t->string($c)->nullable();
            }
            $t->integer('gd_cnt')->default(0);
        });
        Schema::create('herb_order_return', function ($t) {
            $t->increments('sn');
            $t->string('rtyp')->nullable();
        });
        Schema::create('v_order_goods_return', function ($t) {
            $t->increments('sn');
            foreach (['micode', 'wicode', 'rtyp', 'gd_code', 'fk_odcode', 'mi_name', 'hn_name', 't1_value', 't2_value', 'gd_pType', 'gd_rPrice', 'gd_price', 'gd_cnt', 'od_wname', 'od_regdate'] as $c) {
                $t->string($c)->nullable();
            }
        });
        Schema::create('herb_medicine_like', function ($t) {
            $t->increments('sn');
            foreach (['fk_hncode', 'cfcode', 'ptype'] as $c) {
                $t->string($c)->nullable();
            }
        });
        Schema::create('v_product_info_all', function ($t) {
            $t->increments('sn');
            foreach (['hn_code', 'fk_micode', 'hn_isok', 'fk_mdcode', 'fk_medicode', 'fk_ncode', 'n_key', 'n_value', 'mi_name', 'hn_name', 'w_name', 't1_value', 't2_value'] as $c) {
                $t->string($c)->nullable();
            }
        });
        Schema::create('herb_order', function ($t) {
            $t->increments('sn');
            foreach (['od_micode', 'od_code', 'od_price'] as $c) {
                $t->string($c)->nullable();
            }
        });
        Schema::create('herb_order_goods', function ($t) {
            $t->increments('sn');
            foreach (['gd_code', 'fk_odcode', 'fk_hncode', 'gd_pType', 'gd_period', 'gd_price', 'gd_cnt', 'gd_rPrice', 'gd_status', 'delicode', 'delitype'] as $c) {
                $t->string($c)->nullable();
            }
        });
        Schema::create('herb_company_address', function ($t) {
            $t->increments('sn');
            foreach (['fk_micode', 'mi_zip', 'mi_address1', 'mi_address2', 'mi_name', 'mi_tel'] as $c) {
                $t->string($c)->default('');
            }
            $t->integer('isDefault')->default(0);
        });
    }

    protected function as(string $role = 'decoc', string $micode = 'MI_DECOC', string $cfcode = 'CF0001'): static
    {
        $m = (new Member())->forceFill([
            'uid' => '1', 'userid' => 't', 'grade' => '1', 'name' => 't', 'is_use' => '1',
            'mi_code' => $micode, 'mi_name' => 'n', 'mi_type' => $role, 'mi_cfcode' => $cfcode,
        ]);
        $m->exists = true;

        return $this->actingAs($m)->withHeaders(['X-Requested-With' => 'XMLHttpRequest']);
    }

    /** Not logged in, but an XHR like jQuery sends (RequireRole lets API calls through -> NoLogin). */
    protected function anon(): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest']);
    }

    /* ---------------- 404 routes (no method in CI4) ---------------- */

    public function test_routes_without_a_ci4_method_are_404(): void
    {
        foreach (['Cancel_Order', 'Load_herbList', 'Update_Delicode', 'Order_Step_Do', 'Load_Cart_Count', 'Load_DecocHerbList', 'Update_Edited_RContent'] as $ep) {
            $this->as()->post("/Api/{$ep}")->assertNotFound();
        }
    }

    /* ---------------- B: claims / return / like ---------------- */

    public function test_claim_list_is_scoped_by_role(): void
    {
        DB::table('v_order_goods_return')->insert([
            ['micode' => 'MI_DECOC', 'wicode' => 'MI_PHARM', 'rtyp' => '2', 'hn_name' => 'a', 't1_value' => 'x', 't2_value' => '', 'od_regdate' => '2026-01-02 10:00:00'],
            ['micode' => 'MI_OTHER', 'wicode' => 'MI_PHARM', 'rtyp' => '3', 'hn_name' => 'b', 't1_value' => 'x', 't2_value' => 'y', 'od_regdate' => '2026-01-03 10:00:00'],
        ]);

        $this->anon()->post('/Api/Load_Claim_Info')->assertJson(['result' => 'NoLogin']);
        $this->as()->post('/Api/Load_Claim_Info')
            ->assertExactJson(['result' => 'ok', 'message' => '', 'info' => ['list' => [[
                'rtyp' => '2', 'gd_code' => null, 'fk_odcode' => null, 'mi_name' => null, 'hn_name' => 'a', 'option_str' => 'x',
                'gd_pType' => null, 'gd_rPrice' => null, 'gd_price' => null, 'gd_cnt' => null, 'od_wname' => null, 'od_regdate' => '2026.01.02',
            ]]]]);
        $this->assertCount(2, $this->as('pharm', 'MI_PHARM')->post('/Api/Load_Claim_Info')->json('info.list'));
        $this->as('pharm', 'MI_NONE')->post('/Api/Load_Claim_Info')->assertExactJson(['result' => 'ok', 'info' => '', 'message' => '']);
    }

    public function test_return_do_calls_the_api_but_records_nothing_like_ci4(): void
    {
        DB::table('v_order_goods_info')->insert(['primarysn' => '7', 'fk_micode' => 'MI_PHARM', 'fk_hncode' => 'HN1', 'mm_medicine' => 'MM1', 'gd_cnt' => 5]);
        Http::fake([self::API . '/djherb/' => Http::response(['resultCode' => '200'])]);

        $this->as()->post('/Api/Return_Do', ['sn' => '7', 'process' => '6', 'cnt' => '2', 'msg' => 'm'])
            ->assertExactJson(['result' => 'error', 'info' => '', 'message' => '반품처리에 실패 하였습니다.']);

        Http::assertSent(fn (HttpRequest $r) => $r['apiCode'] === 'medicinereturn' && $r['cfcode'] === 'CF0001'
            && $r['data'] == ['wh_code' => 'HN1', 'wh_stock' => 'MM1', 'wh_cnt' => '2', 'wh_memo' => '약재 부분 반품']);
        $this->assertSame(0, DB::table('herb_order_return')->count()); // §6-24
    }

    public function test_return_do_errors(): void
    {
        $this->anon()->post('/Api/Return_Do', ['sn' => '7', 'process' => '5'])->assertJson(['result' => 'NoLogin']);
        $this->as()->post('/Api/Return_Do', ['sn' => '7'])->assertJson(['result' => 'error', 'message' => '잘못된 접근입니다.']);
        $this->as()->post('/Api/Return_Do', ['sn' => '7', 'process' => '5'])->assertJson(['result' => 'error', 'message' => '존재하지 않는 주문입니다.']);

        DB::table('v_order_goods_info')->insert(['primarysn' => '7', 'gd_cnt' => 5]);
        Http::fake([self::API . '/djherb/' => Http::sequence()
            ->push(['resultCode' => '500', 'resultMessage' => 'api says no'])
            ->push('', 500)]);
        $this->as()->post('/Api/Return_Do', ['sn' => '7', 'process' => '8', 'cnt' => '9'])->assertExactJson(['result' => 'error', 'info' => '', 'message' => 'api says no']);
        $this->as()->post('/Api/Return_Do', ['sn' => '7', 'process' => '5'])->assertJson(['result' => 'type102']); // CI4: 500 on HTTP error
    }

    public function test_like_do_checks_then_fails_like_ci4(): void
    {
        $this->anon()->post('/Api/Like_Do', ['code' => 'HN1', 'ptype' => '1'])->assertJson(['result' => 'NoLogin']);
        $this->as()->post('/Api/Like_Do', ['code' => 'HN1'])->assertJson(['result' => 'AUTH_FAIL']);
        $this->as('pharm')->post('/Api/Like_Do', ['code' => 'HN1', 'ptype' => '1'])->assertJson(['result' => 'AUTH_FAIL']);

        // §6-25: no mi_code column / undefined cfcode -> 500 either way
        foreach (['1', '0'] as $act) {
            $this->as()->post('/Api/Like_Do', ['code' => 'HN1', 'ptype' => '1', 'act' => $act])->assertStatus(500);
        }
        $this->assertSame(0, DB::table('herb_medicine_like')->count());
    }

    /* ---------------- C: cart / bulk order / order list / addresses ---------------- */

    public function test_insert_cart_fails_once_a_product_exists_like_ci4(): void
    {
        $this->as()->post('/Api/Insert_Cart')->assertJson(['result' => 'type101']);
        $this->as()->post('/Api/Insert_Cart', ['str' => 'not json'])->assertJson(['result' => 'type102']);
        $this->as('pharm')->post('/Api/Insert_Cart', ['str' => '[]'])->assertJson(['result' => 'AUTH_FAIL']);
        $this->as()->post('/Api/Insert_Cart', ['str' => '[{"code":"NOPE","ptyp":1,"cnt":1}]'])->assertExactJson(['result' => 'ok', 'info' => '', 'message' => 'success']);

        DB::table('v_product_info_all')->insert(['hn_code' => 'HN1']);
        $this->as()->post('/Api/Insert_Cart', ['str' => '[{"code":"HN1","ptyp":1,"cnt":1}]'])->assertJson(['result' => 'error']); // §6-26
    }

    public function test_insert_big_order_writes_order_and_goods(): void
    {
        $str = json_encode([['code' => 'HN1', 'cnt' => 3, 'ptyp' => 1, 'wicode' => 'W', 'price' => 1000, 'micode' => 'MI_X']]);
        $this->as()->post('/Api/Insert_BigOrder', ['str' => $str])->assertExactJson(['result' => 'type101', 'info' => '', 'message' => '권한이외의 접근입니다.']);

        $res = $this->as('master')->post('/Api/Insert_BigOrder', ['str' => $str])->assertJson(['result' => 'ok', 'message' => 'success']);
        $od = $res->json('info.code');
        $this->assertMatchesRegularExpression('/^OD\d{14}$/', $od);
        $this->assertSame(['MI_X', '3000'], array_values(array_intersect_key((array) DB::table('herb_order')->first(), array_flip(['od_micode', 'od_price']))));
        $g = (array) DB::table('herb_order_goods')->first();
        $this->assertSame([$od, 'HN1', '1', '0', '3000', '3', '1000'], [$g['fk_odcode'], $g['fk_hncode'], $g['gd_pType'], $g['gd_period'], $g['gd_price'], $g['gd_cnt'], $g['gd_rPrice']]);
    }

    public function test_order_list_for_master(): void
    {
        $this->anon()->post('/Api/Load_OrderList')->assertExactJson(['result' => 'NoLogin', 'info' => ['list' => '', 'page' => 2], 'message' => '로그인을 하셔야 합니다.']);
        DB::table('v_order_goods_info')->insert([
            ['gd_code' => 'G1', 'fk_micode' => 'P1', 'od_regdate' => '2026-01-01 10:00:00', 't1_value' => 'a', 't2_value' => 'b', 'gd_delicomplete' => null, 'gd_cnt' => 2],
            ['gd_code' => 'G2', 'fk_micode' => 'P2', 'od_regdate' => '2026-01-02 10:00:00', 't1_value' => '', 't2_value' => '', 'gd_delicomplete' => '2020-01-01 00:00:00', 'gd_cnt' => 1],
        ]);
        $list = $this->as('master')->post('/Api/Load_orderList', ['page' => '1'])->assertJson(['result' => 'ok', 'message' => 'success', 'info' => ['page' => 2]])->json('info.list');
        $this->assertSame(['G2', 'G1'], array_column($list, 'gd_code'));
        $this->assertSame([true, 1], array_column($list, 'deli_period'));
        $this->assertSame('a/b', $list[1]['hn_option']);

        $this->as('master')->post('/Api/Load_OrderList', ['page' => '1', 'pharm' => 'P1'])->assertJsonCount(1, 'info.list');
        $this->as('master')->post('/Api/Load_OrderList', ['page' => '2'])->assertExactJson(['result' => 'ok', 'info' => ['list' => '', 'page' => 3], 'message' => 'NotFound']);
    }

    public function test_delivery_address_insert_update_delete(): void
    {
        $addr = ['zonecode' => '12345', 'Add1' => 'a1', 'Add2' => 'a2', 'miname' => 'nm', 'ctc' => '010', 'isDefault' => '1'];

        // no address yet -> CI4 refuses (type108)
        $this->as()->post('/Api/Insert_DeliInfo', $addr)->assertExactJson(['result' => 'type108', 'message' => '변경 권한이 없습니다.']);
        $this->as('pharm')->post('/Api/Insert_DeliInfo', $addr)->assertExactJson(['result' => 'type101', 'message' => '권한이외의 접근입니다.']);

        DB::table('herb_company_address')->insert(['fk_micode' => 'MI_DECOC', 'mi_address1' => 'old', 'isDefault' => 1]);
        $this->as()->post('/Api/Insert_DeliInfo', $addr)->assertExactJson(['result' => 'ok', 'message' => 'success']);
        $this->assertSame([0, 1], DB::table('herb_company_address')->orderBy('sn')->pluck('isDefault')->map(fn ($v) => (int) $v)->all());

        $list = $this->as()->post('/Api/Load_DelInfo')->assertJson(['result' => 'ok'])->json('info');
        $this->assertSame(['a1', 'old'], array_column($list, 'mi_address1'));

        $res = $this->as()->post('/Api/Update_DeliInfo', array_merge($addr, ['sn' => '1', 'isDefault' => '0', 'Add1' => 'new']))
            ->assertJson(['result' => 'ok', 'param' => ['sn' => '1', 'mi_Address1' => 'new', 'isDefault' => 0]]);
        $this->assertSame('new', DB::table('herb_company_address')->where('sn', 1)->value('mi_address1'));
        $this->as('decoc', 'MI_OTHER')->post('/Api/Update_DeliInfo', ['sn' => '1'] + $addr)->assertExactJson(['result' => 'type108', 'message' => '변경 권한이 없습니다.', 'param' => []]);

        $this->as('decoc', 'MI_OTHER')->post('/Api/Delete_DeliInfo', ['sn' => '1'])->assertExactJson(['result' => 'type108', 'message' => '권한이 없습니다.', 'param' => [], 'ehoc' => '1', 'ehoc2' => 1]);
        $this->as()->post('/Api/Delete_DeliInfo', ['sn' => '1'])->assertExactJson(['result' => 'ok', 'message' => 'success', 'param' => [], 'ehoc' => '1', 'ehoc2' => 1]);
        $this->assertSame(1, DB::table('herb_company_address')->count());
        // CI4 500s (undefined $param/$echo) -> result code + nulls (§6-27)
        $this->as()->post('/Api/Delete_DeliInfo', ['sn' => '99'])->assertExactJson(['result' => 'type102', 'message' => '해당 제약사가 존재하지 않습니다.', 'param' => [], 'ehoc' => null, 'ehoc2' => null]);
        $this->anon()->post('/Api/Delete_DeliInfo', ['sn' => '1'])->assertExactJson(['result' => 'NoLogin', 'message' => '로그인을 하셔야 합니다.', 'param' => null, 'ehoc' => null, 'ehoc2' => null]);
    }

    /* ---------------- D: shipping / packages / decoc stock ---------------- */

    public function test_incoming_do_calls_the_api_then_marks_delivered(): void
    {
        DB::table('v_order_goods_info')->insert(['sn' => 7, 'primarysn' => '7', 'fk_hncode' => 'HN1', 'mm_medicine' => 'MM1', 'gd_price' => '900', 'n_value' => '국산', 'n_key' => 'KR', 'memaker' => 'MK', 'hn_sellEDate' => '2027-05-01 00:00:00', 'gd_cnt' => 3]);
        Http::fake([self::API . '/djherb/' => Http::response(['resultCode' => '200', 'data' => ['wh_remain' => '42']])]);

        $this->as('pharm')->post('/Api/Incoming_Do', ['sn' => '1'])->assertJson(['result' => 'AUTH_FAIL']);
        $this->as()->post('/Api/Incoming_Do', ['sn' => '9'])->assertJson(['result' => 'error', 'message' => '존재하지 않는 주문입니다.']);
        $this->as()->post('/Api/Incoming_Do', ['sn' => '7'])->assertExactJson(['result' => 'ok', 'info' => ['remain' => '42'], 'message' => '']);

        Http::assertSent(fn (HttpRequest $r) => $r['apiCode'] === 'medicineinstock' && $r['data']['wh_qty'] === 3
            && $r['data']['wh_expired'] === '2027.05.01' && $r['data']['wh_maker'] === '디제이허브' && $r['data']['wh_mmorigin'] === 'KR');
        // CI4 updates by `sn` (not primarysn): sn 1 is this row in SQLite
        $this->assertSame((string) ORDER_DELIVERED, (string) DB::table('v_order_goods_info')->where('sn', 7)->value('gd_status') ?? '');
    }

    public function test_decoc_total_stock_maps_the_api_list(): void
    {
        Http::fake([self::API . '/djherb/' => Http::sequence()
            ->push(['resultCode' => '200', 'data' => ['list' => [['mmCnt' => 1, 'mmMedicine' => 'M', 'mdCode' => 'D', 'mdMedi' => 'X', 'mmTitle' => 'T', 'mmCapa' => 10, 'mmStable' => 5]]]])
            ->push(['resultCode' => '400'])]);

        $this->as()->post('/Api/Load_DecocTotalStock', ['page' => '3', 'skey' => '감초'])->assertExactJson(['result' => 'ok', 'message' => '', 'info' => [
            'page' => 4,
            'list' => [['mmCnt' => 1, 'mmMedicine' => 'M', 'mdCode' => 'D', 'mdMedi' => 'X', 'mmTitle' => 'T', 'mmCapa' => 10, 'mmStable' => 5, 'stock' => 1, 'mmdelCnt' => 0]],
        ]]);
        Http::assertSent(fn (HttpRequest $r) => $r['apiCode'] === 'medicinelist' && $r['pgnum'] === 200 && $r['pgsize'] === 100 && $r['data']['searchTxt'] === '감초');
        $this->as()->post('/Api/Load_DecocTotalStock')->assertJson(['result' => 'type102']);
        $this->as('pharm')->post('/Api/Load_DecocTotalStock')->assertJson(['result' => 'AUTH_FAIL']);
    }

    public function test_ship_step_and_package_shipping_fail_before_writing_like_ci4(): void
    {
        Schema::create('V_ORDER_PACKAGE_LIST', function ($t) {
            $t->increments('sn');
            foreach (['fk_pcode', 'oSN', 'pa_code'] as $c) {
                $t->string($c)->nullable();
            }
            $t->integer('p_isDel')->default(0);
        });
        DB::table('v_order_goods_info')->insert(['gd_status' => '1', 'gd_cnt' => 1]);
        DB::table('V_ORDER_PACKAGE_LIST')->insert(['fk_pcode' => 'AP1', 'oSN' => '1', 'pa_code' => 'DA1']);

        $this->as('pharm')->post('/Api/Ship_Step', ['key' => ''])->assertExactJson(['result' => 'type112', 'message' => '출하처리 할 목록을 확인하세요.']);
        $this->as('pharm')->post('/Api/Ship_Step', ['key' => '99'])->assertExactJson(['result' => 'type113', 'message' => '출하 항목 정보 로드에 실패하였습니다.']);
        $this->as('pharm')->post('/Api/Ship_Step', ['key' => '1'])->assertJson(['result' => 'error']); // §6-29
        $this->as('decoc')->post('/Api/Ship_Step', ['key' => '1'])->assertJson(['result' => 'type111']);

        $this->as('pharm')->post('/Api/Insert_Package_Deli_Data', ['deltype' => 'CJ', 'delcode' => '123'])->assertExactJson(['result' => 'type112', 'message' => '출하 정보를 확인하세요.']);
        $this->as('pharm')->post('/Api/Insert_Package_Deli_Data', ['deltype' => 'CJ', 'delcode' => '123', 'pcode' => 'X'])->assertJson(['result' => 'type113']);
        $this->as('pharm')->post('/Api/Insert_Package_Deli_Data', ['deltype' => 'CJ', 'delcode' => '123', 'pcode' => 'AP1'])->assertJson(['result' => 'error']); // §6-29
        $this->assertSame('1', (string) DB::table('v_order_goods_info')->value('gd_status')); // nothing written
    }

    /** 입고관리: packages whose receiver cfcode is the logged-in 탕전실's (CI4: missing w_code column -> 500). */
    public function test_load_package_decoc_lists_packages_sent_to_this_decoc(): void
    {
        Schema::create('V_ORDER_PACKAGE', function ($t) {
            $t->increments('sn');
            foreach (['pcode', 'mi_code', 'mi_name', 'cfcode', 'cfname', 'delitype', 'delicode', 'delidate', 'pa_regdate'] as $c) {
                $t->string($c)->nullable();
            }
            foreach (['t_cnt', 't_weight', 'p_type'] as $c) {
                $t->integer($c)->default(0);
            }
        });
        DB::table('V_ORDER_PACKAGE')->insert([
            ['pcode' => 'AP_MINE_SHIPPED', 'mi_code' => 'MI_PHARM', 'mi_name' => '약재상', 'cfcode' => 'CF0001', 'p_type' => 2, 'pa_regdate' => '2026-11-01 10:00:00'],
            ['pcode' => 'AP_MINE_DRAFT', 'mi_code' => 'MI_PHARM', 'mi_name' => '약재상', 'cfcode' => 'CF0001', 'p_type' => 1, 'pa_regdate' => '2026-11-01 10:00:00'],
            ['pcode' => 'AP_OTHER', 'mi_code' => 'MI_PHARM', 'mi_name' => '약재상', 'cfcode' => 'CF9999', 'p_type' => 3, 'pa_regdate' => '2026-11-01 10:00:00'],
        ]);

        $res = $this->as('decoc', 'MI_DECOC', 'CF0001')->post('/Api/Load_Package_Decoc')->assertOk()->assertJson(['result' => 'ok']);
        $this->assertSame(['AP_MINE_SHIPPED'], array_column($res->json('info'), 'pcode'));
        $this->as('decoc', 'MI_DECOC', 'CF_NONE')->post('/Api/Load_Package_Decoc')->assertJson(['result' => 'ok', 'info' => '']);
        $this->as('pharm')->post('/Api/Load_Package_Decoc')->assertJson(['result' => 'type111']);
    }

    public function test_load_order_pharm_lists_own_lines(): void
    {
        Schema::create('herb_Product_file', function ($t) {
            $t->increments('sn');
            foreach (['fk_fncode', 'typ', 'fname'] as $c) {
                $t->string($c)->nullable();
            }
            $t->integer('isDel')->default(0);
        });
        DB::table('herb_Product_file')->insert([['fk_fncode' => 'HN1', 'typ' => '1', 'fname' => 'a.jpg'], ['fk_fncode' => 'HN1', 'typ' => '2', 'fname' => 'b.pdf']]);
        DB::table('v_order_goods_info')->insert([
            ['fk_micode' => 'MI_PHARM', 'fk_hncode' => 'HN1', 'gd_isdel' => '0', 'od_regdate' => '2026-03-04 01:02:03', 'gd_cnt' => 1],
            ['fk_micode' => 'MI_PHARM', 'fk_hncode' => 'HN2', 'gd_isdel' => '1', 'od_regdate' => '2026-03-04 01:02:03', 'gd_cnt' => 1],
            ['fk_micode' => 'MI_OTHER', 'fk_hncode' => 'HN3', 'gd_isdel' => '0', 'od_regdate' => '2026-03-04 01:02:03', 'gd_cnt' => 1],
        ]);
        $res = $this->as('pharm', 'MI_PHARM')->post('/Api/Load_Order_Pharm')->assertJson(['result' => 'ok', 'message' => 'success', 'info' => ['page' => 2]]);
        $this->assertSame([['hncode' => 'HN1', 'fname' => ['img' => 'a.jpg', 'data' => 'b.pdf'], 'oddate' => '2026.03.04']],
            array_map(fn ($r) => array_intersect_key($r, array_flip(['hncode', 'fname', 'oddate'])), $res->json('info.list')));
        $this->as('pharm', 'MI_NONE')->post('/Api/Load_Order_Pharm')->assertExactJson(['result' => 'ok', 'info' => '', 'message' => '주문정보 없습니다.']);
    }

    /* ---------------- E: matching ---------------- */

    private function matchTables(): void
    {
        Schema::create('herb_product_match', function ($t) {
            $t->increments('sn');
            foreach (['fk_hncode', 'fk_cfcode', 'fk_micode', 'fk_mdMedi', 'fk_mdcode', 'mm_medicine', 'mm_origin', 'md_title_kor', 'md_maker', 'mm_stock'] as $c) {
                $t->string($c)->nullable();
            }
        });
        DB::table('v_product_info_all')->insert([
            ['hn_code' => 'HN1', 'fk_micode' => 'MK1', 'fk_mdcode' => 'MD1', 'fk_medicode' => 'MEDI', 'fk_ncode' => 'N1', 'n_key' => 'KR', 'hn_isok' => '100', 'hn_name' => 'a'],
            ['hn_code' => 'HN2', 'fk_micode' => 'MK2', 'fk_mdcode' => 'MD2', 'fk_medicode' => 'MEDI', 'fk_ncode' => 'N1', 'n_key' => 'KR', 'hn_isok' => '100', 'hn_name' => 'b'],
            ['hn_code' => 'HN3', 'fk_micode' => 'MK3', 'fk_mdcode' => 'MD3', 'fk_medicode' => 'MEDI', 'fk_ncode' => 'N1', 'n_key' => 'CN', 'hn_isok' => '100', 'hn_name' => 'c'],
        ]);
    }

    public function test_master_match_insert_list_delete(): void
    {
        $this->matchTables();
        $f = ['cfcode' => 'CF1', 'mdMedi' => 'MEDI', 'mm_medicine' => 'MM1', 'mm_origin' => 'KR', 'md_title_kor' => 't', 'md_maker' => 'm', 'mm_stock' => '5'];

        $this->as()->post('/Api/Insert_Match_Data', ['data1' => ['HN1']] + $f)->assertJson(['result' => 'type111']);
        $this->as('master')->post('/Api/Insert_Match_Data', ['data1' => ['HN1']] + array_merge($f, ['md_maker' => '']))->assertJson(['result' => 'type113']);
        $this->as('master')->post('/Api/Insert_Match_Data', ['data1' => ['HN1', 'NOPE']] + $f)->assertExactJson(['result' => 'ok', 'info' => ['Match' => 1], 'message' => '']);
        $row = (array) DB::table('herb_product_match')->first();
        $this->assertSame(['HN1', 'CF1', 'MK1', 'MEDI', 'MD1', 'MM1', '5'], [$row['fk_hncode'], $row['fk_cfcode'], $row['fk_micode'], $row['fk_mdMedi'], $row['fk_mdcode'], $row['mm_medicine'], $row['mm_stock']]);

        $info = $this->as('master')->post('/Api/Load_Decoc_Match_Info', ['cf' => 'CF1', 'mdMedi' => 'MEDI', 'mmcode' => 'MM1', 'nation' => 'KR'])->assertJson(['result' => 'ok'])->json('info');
        $this->assertSame(['HN1'], array_column($info['list1'], 'hn_code'));
        $this->assertSame(['HN2'], array_column($info['list2'], 'hn_code')); // KR only, matched one excluded

        $this->as('master')->post('/Api/Del_Match_Data', ['data1' => [$row['sn']], 'cfcode' => 'CF1', 'mdMedi' => 'MEDI', 'mmMedi' => 'MM1'])->assertExactJson(['result' => 'ok', 'info' => ['Match' => 0], 'message' => '']);
        $this->as('master')->post('/Api/Del_Match_Data', ['cfcode' => 'CF1', 'mdMedi' => 'MEDI'])->assertJson(['result' => 'type113']);
    }

    public function test_decoc_match_insert_delete_for_own_cfcode(): void
    {
        $this->matchTables();
        $str = json_encode([['mdMedi' => 'MEDI', 'md_code' => 'MD9', 'mm_medicine' => 'MM1', 'mm_origin' => 'KR', 'md_title_kor' => 't', 'md_maker' => 'm']]);
        $this->as('pharm')->post('/Api/Insert_Match_Data2', ['code' => 'HN1', 'str' => $str])->assertJson(['result' => 'type111']);
        $this->as()->post('/Api/Insert_Match_Data2', ['code' => 'NOPE', 'str' => $str])->assertJson(['result' => 'error', 'message' => '존재하지 않는 약재입니다.']);
        $this->as()->post('/Api/Insert_Match_Data2', ['code' => 'HN1', 'str' => $str, 'stock' => '3'])->assertExactJson(['result' => 'ok', 'info' => ['Match' => 1], 'message' => '']);
        $this->assertSame(['CF0001', 'MK1', 'MD9', '3'], array_values(array_intersect_key((array) DB::table('herb_product_match')->first(), array_flip(['fk_cfcode', 'fk_micode', 'fk_mdcode', 'mm_stock']))));

        // other cfcode cannot delete it
        $this->as('decoc', 'X', 'CF9999')->post('/Api/Del_Match_Data2', ['code' => 'HN1', 'str' => '[{"sn":1}]'])->assertJson(['result' => 'ok', 'info' => ['Match' => 0]]);
        $this->assertSame(1, DB::table('herb_product_match')->count());
        $this->as()->post('/Api/Del_Match_Data2', ['code' => 'HN1', 'str' => '[{"sn":1}]'])->assertExactJson(['result' => 'ok', 'info' => ['Match' => 0], 'message' => '']);
        $this->assertSame(0, DB::table('herb_product_match')->count());
    }

    public function test_match_screens_reading_the_djmedi_list_api(): void
    {
        $this->matchTables();
        DB::table('herb_product_match')->insert(['fk_hncode' => 'HN1', 'fk_cfcode' => 'CF0001', 'fk_micode' => 'MI_DECOC', 'fk_mdMedi' => 'MEDI', 'mm_medicine' => 'MM1']);
        $item = fn ($mm) => ['mm_seq' => 1, 'mdMedi' => 'MEDI', 'md_code' => 'MD', 'mdMediName' => 'n', 'mm_medicine' => $mm, 'md_title_kor' => 't', 'md_maker' => 'm', 'mm_origin' => 'KR',
            'md_medi' => 'x', 'boxcnt' => 2, 'mm_stable' => 1, 'mm_title_kor' => 'mt'];
        Http::fake([self::API . '/manager/medicine/*' => Http::response(['resultCode' => '200', 'list' => [$item('MM1'), $item('MM2')]])]);

        $info = $this->as()->post('/Api/Load_Decoc_Match_Info2', ['code' => 'HN1'])->assertJson(['result' => 'ok'])->json('info');
        $this->assertSame(['MM1'], array_column($info['list1'], 'mm_medicine'));
        $this->assertSame(['MM2'], array_column($info['list2'], 'mm_medicine'));
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'apiCode=medicineclientlist') && str_contains($r->url(), 'ckCfcode=CF0001&medicode=MEDI&mmorigin=N1'));

        $list = $this->as('master')->post('/Api/Load_Decoc_Herb_List', ['medicode' => 'MEDI', 'cfcode' => 'CF0001', 'orgin' => 'KR'])->json('info.list');
        $this->assertSame(['1', '0'], array_map('strval', array_column($list, 'm_cnt')));

        $res = $this->as()->post('/Api/Load_herb_Decoc', ['page' => '2'])->assertJson(['result' => 'ok', 'message' => 'success', 'info' => ['page' => 3]]);
        $this->assertSame(['1', ''], array_map('strval', array_column($res->json('info.list'), 'match_sn')));

        $this->as()->post('/Api/Load_OrginHerb', ['cfcode' => 'C', 'medicode' => 'M'])->assertJson(['result' => 'ok', 'list' => [['mm_medicine' => 'MM1'], ['mm_medicine' => 'MM2']]]);
        $this->anon()->post('/Api/Load_herb_Decoc')->assertJson(['result' => 'NoLogin']); // CI4: 500 (undefined $data)
    }

    public function test_match_proc_guards(): void
    {
        $this->anon()->post('/Api/Match_Proc')->assertExactJson(['result' => 'type101', 'message' => '필수 입력값을 확인하여주세요.']);
        $this->anon()->post('/Api/Match_Proc', ['hn_code' => 'HN1'])->assertExactJson(['result' => 'NoLogin', 'message' => '로그인을 하셔야 합니다.']);
        $this->as()->post('/Api/Match_Proc', ['hn_code' => 'HN1'])->assertExactJson(['result' => 'type101', 'message' => '권한이외의 접근입니다.']);
    }

    /* ---------------- F: product info / approval / events / uploads ---------------- */

    private function productTables(): void
    {
        Schema::create('herb_product', function ($t) {
            $t->increments('sn');
            foreach (['hn_code', 'hn_isok', 'fk_mdname', 'hn_name'] as $c) {
                $t->string($c)->nullable();
            }
        });
        Schema::create('herb_product_price', function ($t) {
            $t->increments('sn');
            foreach (['fk_hncode', 'hn_method', 'hn_gPrice', 'hn_pPrice', 'hn_stock', 'hn_period'] as $c) {
                $t->string($c)->nullable();
            }
            $t->integer('hn_isDel')->default(0);
        });
        Schema::create('herb_product_reject', function ($t) {
            $t->increments('sn');
            foreach (['fk_hncode', 'hn_type', 'hn_memo'] as $c) {
                $t->string($c)->nullable();
            }
        });
        Schema::create('herb_product_event', function ($t) {
            $t->increments('sn');
            $t->string('fk_hncode')->nullable();
            $t->string('f_type')->nullable();
        });
        Schema::create('herb_Product_file', function ($t) {
            $t->increments('sn');
            foreach (['fk_fncode', 'typ', 'fname'] as $c) {
                $t->string($c)->nullable();
            }
            $t->integer('isDel')->default(0);
        });
        DB::table('herb_product')->insert([['hn_code' => 'HN1', 'hn_isok' => '0'], ['hn_code' => 'HN2', 'hn_isok' => '0']]);
        DB::table('v_product_info_all')->insert(['hn_code' => 'HN1', 'hn_name' => '감초', 'hn_isok' => '100']);
    }

    public function test_product_info_with_prices_and_search(): void
    {
        $this->productTables();
        DB::table('herb_product_price')->insert([
            ['fk_hncode' => 'HN1', 'hn_method' => '2', 'hn_pPrice' => '200', 'hn_period' => '30'],
            ['fk_hncode' => 'HN1', 'hn_method' => '1', 'hn_pPrice' => '100', 'hn_period' => '0'],
            ['fk_hncode' => 'HN1', 'hn_method' => '3', 'hn_pPrice' => '300', 'hn_period' => '0'],
        ]);
        $info = $this->anon()->post('/Api/Load_Product_Info', ['hncode' => 'HN1'])->assertJson(['result' => 'ok', 'message' => 'success'])->json('info');
        $this->assertSame('HN1', $info['info'][0]['hn_code']);
        $this->assertSame(['100', '200', '300'], array_column($info['price'], 'hn_pPrice'));
        $this->assertSame(['hn_method', 'hn_gPrice', 'hn_pPrice', 'hn_stock', 'hn_period', 'hn_sellmethod', 'hn_weight'], array_keys($info['price'][0]));
        $this->assertCount(5, $info['price'][2]); // CI4: method 3 slot has only the 5 copied keys
        $this->anon()->post('/Api/Load_Product_Info', ['hncode' => 'X'])->assertExactJson(['result' => 'type102', 'info' => '', 'message' => 'NotFound']);

        $this->anon()->post('/Api/Load_Medicine2', ['name' => '초'])->assertJson(['result' => 'ok', 'info' => ['list' => [['hn_code' => 'HN1']]]]);
        $this->anon()->post('/Api/Load_Medicine2', ['name' => '없음'])->assertExactJson(['result' => 'ok', 'info' => '', 'message' => '검색된 약재가 없습니다.']);
    }

    public function test_product_approval_reject_reapproval_sale(): void
    {
        $this->productTables();
        $this->as()->post('/Api/Update_Product_isOk', ['hncode' => 'HN1', 'hntype' => '100'])->assertExactJson(['result' => 'type101', 'message' => '권한이외의 접근입니다.']);
        $this->as('master')->post('/Api/Update_Product_isOk', ['hncode' => 'HN1,HN2', 'hntype' => '100'])->assertExactJson(['result' => 'ok', 'message' => 'success']);
        $this->assertSame(['100', '100'], DB::table('herb_product')->pluck('hn_isok')->all());
        $this->as('master')->post('/Api/Update_Product_IsOk', ['hncode' => 'NOPE', 'hntype' => '1'])->assertExactJson(['result' => 'error', 'message' => '적용된 약재가 없습니다.']);

        $this->as('master')->post('/Api/Update_Product_Reject', ['hncode' => 'X', 'hntype' => '1', 'hnmemo' => 'm'])->assertJson(['result' => 'type102']);
        $this->as('master')->post('/Api/Update_Product_Reject', ['hncode' => 'HN1', 'hntype' => '2', 'hnmemo' => 'why'])->assertExactJson(['result' => 'ok', 'message' => 'success']);
        $this->assertSame('1', DB::table('herb_product')->where('hn_code', 'HN1')->value('hn_isok'));
        $this->assertSame(['HN1', '2', 'why'], array_values(array_intersect_key((array) DB::table('herb_product_reject')->first(), array_flip(['fk_hncode', 'hn_type', 'hn_memo']))));

        $this->as('master')->post('/Api/Re_Approval', ['hncode' => 'HN1'])->assertExactJson(['result' => 'type101', 'data' => '', 'message' => '권한이외의 접근입니다.']);
        $this->as('pharm')->post('/Api/Re_Approval', ['hncode' => 'HN1'])->assertExactJson(['result' => 'ok', 'data' => '', 'message' => 'success']);
        $this->assertSame('0', DB::table('herb_product')->where('hn_code', 'HN1')->value('hn_isok'));

        DB::table('v_product_info_all')->where('hn_code', 'HN1')->update(['sn' => 1]);
        $this->as()->post('/Api/Update_Product_isSale', ['sn' => '1', 'issale' => '100'])->assertJson(['result' => 'AUTH_FAIL']);
        $this->as('pharm')->post('/Api/Update_Product_isSale', ['sn' => '1', 'issale' => '100'])->assertExactJson(['result' => 'ok', 'info' => ['chk' => 0], 'message' => '']);
        $this->as('pharm')->post('/Api/Update_Product_isSale', ['sn' => '1', 'issale' => '0'])->assertJson(['info' => ['chk' => 100]]);
        $this->as('pharm')->post('/Api/Update_Product_isSale', ['sn' => '9', 'issale' => '0'])->assertJson(['result' => 'type103']);
    }

    public function test_product_events(): void
    {
        $this->productTables();
        $this->as()->post('/Api/Insert_Product_Event', ['code' => 'HN1', 'etype' => '2'])->assertJson(['result' => 'type111']);
        $this->as('master')->post('/Api/Insert_Product_Event', ['code' => 'HN1', 'etype' => '2'])->assertExactJson(['result' => 'ok', 'info' => ['sn' => 1], 'message' => '']);
        $this->as('master')->post('/Api/Insert_Product_Event', ['code' => 'HN1', 'etype' => '2'])->assertExactJson(['result' => 'error', 'info' => '', 'message' => '이미 추천 약재 로 등록되어 있는 약재입니다.']);

        $this->as('master')->post('/Api/Load_ProductEvent', ['code' => 'HN1'])->assertJson(['result' => 'ok', 'info' => ['list' => [['fk_hncode' => 'HN1', 'f_type' => '2']]]]);
        $this->as('master')->post('/Api/Load_ProductEvent', ['code' => 'HN2'])->assertExactJson(['result' => 'ok', 'info' => '', 'message' => '']);
        $this->as()->post('/Api/Load_ProductEvent', ['code' => 'HN1'])->assertExactJson(['result' => 'AUTH_FAIL', 'info' => '', 'message' => '접근 권한이 없습니다.1']);
    }

    public function test_uploads(): void
    {
        $this->productTables();
        // Upload_file first checks whether the code is a herb_medicine_pharm medicine (none here).
        Schema::create('herb_medicine_pharm', fn ($t) => [$t->increments('sn'), $t->string('hn_code')]);
        $day = date('Ymd');
        $created = [];
        try {
            $res = $this->anon()->post('/Api/Upload_file_editor', ['upload' => \Illuminate\Http\UploadedFile::fake()->image('a.png')])->assertJson(['uploaded' => '1']);
            $created[] = public_path(ltrim($res->json('url'), '/'));
            $this->assertMatchesRegularExpression("#^/assets/editor/{$day}/[A-Za-z0-9]{16}\.png$#", $res->json('url'));
            $this->assertFileExists(end($created));
            $this->anon()->post('/Api/Upload_file_editor', ['upload' => \Illuminate\Http\UploadedFile::fake()->create('a.PNG', 1)])
                ->assertExactJson(['uploaded' => '0', 'error' => ['message' => '업로드는 [jpg,jpeg,gif,png] 확장자만 가능합니다.']]);
            $this->anon()->post('/Api/Upload_file_editor')->assertJson(['uploaded' => '0', 'error' => ['message' => '파일이 선택되지 않았습니다. 다시 시도하여주세요.(Error104)']]);

            DB::table('herb_Product_file')->insert(['fk_fncode' => 'HN1', 'typ' => '1', 'fname' => 'old.png']);
            $this->anon()->post('/Api/Upload_file', ['key' => 'attachImg', 'allow' => 'png,jpg', 'hn_code' => 'HN1', 'typ' => '1', 'method' => 'edit', 'attachImg' => \Illuminate\Http\UploadedFile::fake()->image('b.png')])
                ->assertExactJson(['result' => 'ok', 'info' => '', 'message' => 'success']);
            $new = (array) DB::table('herb_Product_file')->orderByDesc('sn')->first();
            $created[] = public_path('assets/product/image/' . $new['fname']);
            $this->assertFileExists(end($created));
            $this->assertSame(['1', '0'], DB::table('herb_Product_file')->orderBy('sn')->pluck('isDel')->map(fn ($v) => (string) $v)->all());

            $this->anon()->post('/Api/Upload_file', ['key' => 'attachImg', 'allow' => 'jpg', 'attachImg' => \Illuminate\Http\UploadedFile::fake()->image('b.png')])->assertJson(['result' => 'type102']);
            $this->anon()->post('/Api/Upload_file', ['key' => 'attachImg'])->assertJson(['result' => 'type111']);
            $this->anon()->post('/Api/Upload_file')->assertJson(['result' => 'type101']);
        } finally {
            foreach ($created as $f) {
                @unlink($f);
            }
            @rmdir(public_path("assets/editor/{$day}"));
        }
    }

    /* ---------------- G: smart order lists ---------------- */

    private function saleTables(): void
    {
        Schema::drop('v_product_info_all');
        Schema::create('v_product_info_all', function ($t) {
            $t->increments('sn');
            foreach (['hn_ID', 'hn_code', 'fk_mdcode', 'fk_mdname', 'fk_medicode', 'fk_micode', 'mi_name', 'fk_ncode', 'n_value', 'n_key', 'fk_t1code', 't1_value', 'fk_t2code', 't2_value',
                'fk_wcode', 'w_value', 'w_name', 'hn_name', 'hn_sale', 'hn_MakeDate', 'hn_sellSDate', 'hn_sellEDate', 'hn_tax', 'hn_desc', 'hn_isSell', 'hn_isok', 'hn_regdate',
                'thumnail', 'hn_boxCnt', 'mm_medicine', 'mm_title_kor', 'recommand_stock', 'SellCnt'] as $c) {
                $t->string($c)->nullable();
            }
        });
        Schema::create('herb_product_price', function ($t) {
            $t->increments('sn');
            foreach (['fk_hncode', 'fk_medicode', 'hn_method', 'hn_gPrice', 'hn_pPrice', 'hn_stock', 'hn_period'] as $c) {
                $t->string($c)->nullable();
            }
            $t->integer('hn_isDel')->default(0);
        });
        Schema::create('herb_product_match', function ($t) {
            $t->increments('sn');
            foreach (['fk_hncode', 'fk_cfcode', 'mm_medicine', 'mm_stock'] as $c) {
                $t->string($c)->nullable();
            }
        });
        Schema::create('herb_company', function ($t) {
            $t->string('mi_code');
            $t->string('mi_cfcode')->nullable();
        });
        DB::table('herb_company')->insert(['mi_code' => 'MI_DECOC', 'mi_cfcode' => 'CF0001']);
        $base = ['fk_t1code' => '1', 't1_value' => 'x', 't2_value' => '', 'hn_isSell' => '1', 'hn_isok' => '100', 'hn_MakeDate' => '2026-01-01 00:00:00', 'n_key' => 'kr'];
        DB::table('v_product_info_all')->insert([
            $base + ['hn_code' => 'HN1', 'hn_name' => '감초', 'fk_micode' => 'P1', 'mm_medicine' => 'MM1', 'recommand_stock' => '7'],
            ['hn_code' => 'HN2', 'hn_name' => '감국', 'fk_micode' => 'P2', 'n_key' => 'cn', 'mm_medicine' => null, 'recommand_stock' => null] + $base,
        ]);
        DB::table('herb_product_price')->insert([
            ['fk_hncode' => 'HN1', 'hn_method' => '1', 'hn_gPrice' => '100', 'hn_pPrice' => '110'],
            ['fk_hncode' => 'HN2', 'hn_method' => '1', 'hn_gPrice' => '200', 'hn_pPrice' => '220'],
        ]);
        DB::table('herb_product_match')->insert(['fk_hncode' => 'HN1', 'fk_cfcode' => 'CF0001', 'mm_medicine' => 'MM1', 'mm_stock' => '1234']);
    }

    public function test_sale_herb_list_with_decoc_stock(): void
    {
        $this->saleTables();
        Http::fake([self::API . '/manager/medicine/*' => Http::response(['list' => [['MM1', 5000, 1500, 300]]])]);

        $res = $this->as()->post('/Api/Load_Sale_Herb', ['page' => '1'])->assertJson(['result' => 'ok', 'message' => 'success', 'info' => ['page' => 2, 'tCnt' => 2]]);
        $list = $res->json('info.list');
        $this->assertSame(['HN2', 'HN1'], array_column($list, 'hn_code')); // hn_code DESC
        $this->assertSame(['isMatch' => 1, 'mm_medicine' => 'MM1', 'stock' => '1,500', 'common_stock' => '5,000', 'month_stock' => '300', 'recommand_stock' => '1,234'],
            array_intersect_key($list[1], array_flip(['isMatch', 'mm_medicine', 'stock', 'common_stock', 'month_stock', 'recommand_stock'])));
        $this->assertSame([0, ''], [$list[0]['isMatch'], $list[0]['stock']]);
        $this->assertSame('x', $list[0]['opt_str']);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'apiCode=medicinestock&language=kor&ckCfcode=CF0001&mmMedicine=MM1'));

        $this->as('master')->post('/Api/Load_Sale_Herb', ['skey' => '없음'])->assertExactJson(['result' => 'ok', 'info' => ['tCnt' => 0], 'message' => 'Empty']);
        $this->as('master')->post('/Api/Load_Sale_Herb', ['pharm' => 'P2'])->assertJsonCount(1, 'info.list');
    }

    public function test_pharm_herb_list_new_style(): void
    {
        $this->saleTables();
        Http::fake([self::API . '/manager/medicine/*' => Http::response(['list' => [['MM1', 10, 20, 30]]])]);
        $api = fn (array $params, string $role = 'decoc', string $token = 'tk') => $this->as($role)->withSession(['_token' => 'tk'])
            ->withHeaders(['Authorization' => 'Bearer ' . $token])->post('/Api/Load_PharmHerbList', ['params' => $params]);

        $api(['page' => 1], 'decoc', 'bad')->assertExactJson(['result' => 'Error003', 'info' => [], 'message' => '잘못된 토큰입니다.']);
        $api(['page' => 1], 'pharm')->assertJson(['result' => 'AUTH_FAIL']);
        $api(['page' => 1, 'title' => '없음'])->assertJson(['result' => 'type1']);

        $info = $api(['page' => 1, 'origin' => 'kr'])->assertJson(['result' => 'ok'])->json('info');
        $this->assertSame([2, 1, 1], [$info['page'], $info['tcnt'], $info['pageTotal']]);
        $row = $info['list'][0];
        $this->assertSame(['HN1', '100', '110', '1', 1, '20', '7'], [$row['hn_code'], $row['hn_gPrice'], $row['hn_pPrice'], $row['hn_method'], $row['isMatch'], $row['stock'], $row['recommand_stock']]);
    }

    public function test_smart_order_herb_fails_when_the_list_has_items(): void
    {
        $this->saleTables();
        Http::fake([self::API . '/manager/medicine/*' => Http::sequence()->push(['list' => []])->push(['list' => [['mm_medicine' => 'MM1', 'mdMedi' => 'M']]])]);
        $this->as()->post('/Api/Load_SmartOrderHerb', ['page' => '1'])->assertExactJson(['result' => 'ok', 'info' => ['page' => 2, 'list' => []], 'message' => 'success']);
        $this->as()->post('/Api/Load_SmartOrderHerb')->assertJson(['result' => 'error']); // §6-32
        $this->as('pharm')->post('/Api/Load_SmartOrderHerb')->assertJson(['result' => 'type101']);
    }

    /* ---------------- A: board ---------------- */

    private function boardTables(): void
    {
        Schema::create('han_board', function ($t) {
            $t->increments('bcode');
            foreach (['uid', 'writer', 'bid', 'btyp', 'bTitle', 'bContent', 'regidate', 'update_date', 'bHit', 'brecom', 'bReply', 'depth', 'isAgree', 'isFix'] as $c) {
                $t->string($c)->nullable();
            }
            $t->integer('isDel')->default(0);
        });
        Schema::create('han_board_reply', function ($t) {
            $t->increments('sn');
            foreach (['fk_bcode', 'rContent', 'regidate'] as $c) {
                $t->string($c)->nullable();
            }
            $t->integer('isDel')->default(0);
        });
        Schema::create('han_board_file', function ($t) {
            $t->increments('sn');
            foreach (['fk_bcode', 'fname', 'path', 'f_type'] as $c) {
                $t->string($c)->nullable();
            }
            $t->integer('isDel')->default(0);
        });
        Schema::create('herb_member', function ($t) {
            $t->string('uid');
            $t->string('userid');
        });
        DB::table('herb_member')->insert(['uid' => '1', 'userid' => 'u1']);
    }

    public function test_board_post_edit_delete_reply(): void
    {
        $this->boardTables();
        $post = ['p_uid' => '1', 'bid' => '2', 'btyp' => '3', 'bTitle' => 'T', 'bContent' => 'C'];

        $this->anon()->post('/Api/Insert_BContent', $post)->assertStatus(500); // CI4: session user '' -> 500
        $this->as()->post('/Api/Insert_BContent')->assertExactJson(['result' => 'type101', 'code' => '', 'msg' => '필수 입력값을 확인하여주세요.']);
        $this->as()->post('/Api/Insert_BContent', $post)->assertExactJson(['result' => 'ok', 'code' => 1, 'msg' => 'success']);
        $row = (array) DB::table('han_board')->first();
        $this->assertSame(['1', 't', '2', '3', 'T', 'C'], [$row['uid'], $row['writer'], $row['bid'], $row['btyp'], $row['bTitle'], $row['bContent']]);

        $list = $this->as()->post('/Api/Load_Board_List', ['bid' => '2'])->assertJson(['result' => 'ok', 'info' => ['page' => 2, 'limit' => 15, 'offset' => 0]])->json('info.list');
        $this->assertSame(['취소/교환/반품', 'u1', 'decoc', ''], [$list[0]['btyp'], $list[0]['userid'], $list[0]['mitype'], $list[0]['filePath']]);

        $edit = ['b_uid' => '1', 'bcode' => '1', 'btyp' => '1', 'bTitle' => 'T2', 'bContent' => 'C2'];
        $this->as()->post('/Api/Update_Edited_BContent', array_merge($edit, ['b_uid' => '9']))->assertExactJson(['result' => 'type102', 'msg' => '계정 권한을 확인하여주세요.']);
        $this->as()->post('/Api/Update_Edited_BContent', $edit)->assertExactJson(['result' => 'ok', 'msg' => 'success']);
        $this->assertSame('T2', DB::table('han_board')->value('bTitle'));
        $this->assertSame('', $this->as()->post('/Api/Update_Edited_BContent')->assertOk()->getContent()); // CI4 returned nothing

        $this->as()->post('/Api/Insert_RContent', ['bcode' => '1', 'rContent' => 'R'])->assertExactJson(['result' => 'type102', 'msg' => '계정 권한을 확인하여 주세요.']);
        $this->as('master')->post('/Api/Insert_RContent', ['bcode' => '1', 'rContent' => 'R'])->assertExactJson(['result' => 'ok', 'msg' => 'success']);
        $this->assertSame([['fk_bcode' => '1', 'rContent' => 'R']], array_map(fn ($r) => array_intersect_key($r, array_flip(['fk_bcode', 'rContent'])), $this->as()->post('/Api/Load_Board_List', ['bid' => '2'])->json('info.list.0.reply')));

        $this->as('master')->post('/Api/del_Reply', ['bcode' => '1'])->assertExactJson(['result' => 'ok', 'message' => 'success']);
        $this->as('master')->post('/Api/del_Reply', ['bcode' => '99'])->assertExactJson(['result' => 'type103', 'message' => 'nothing is replied']);
        $this->as('master')->post('/Api/del_Reply')->assertExactJson(['result' => 'type101', 'message' => '필수 입력값을 확인하여주세요.']);
        $this->as()->post('/Api/del_Reply', ['bcode' => '1'])->assertStatus(500); // CI4: undefined $result

        $this->as()->post('/Api/Del_bContent_Data', ['b_uid' => '9', 'bcode' => '1'])->assertExactJson(['result' => 'type102', 'msg' => '계정 권한을 확인하여주세요.']);
        $this->as()->post('/Api/Del_bContent_Data', ['b_uid' => '1', 'bcode' => '1'])->assertExactJson(['result' => 'ok', 'msg' => 'success']);
        $this->assertSame([], $this->as()->post('/Api/Load_Board_List', ['bid' => '2'])->json('info.list'));
        $this->as()->post('/Api/Del_bContent_Data', ['b_uid' => '1', 'bcode' => '99'])->assertExactJson(['result' => 'type102', 'msg' => 'nothing is updated']);
    }

    public function test_board_uploads(): void
    {
        $this->boardTables();
        $day = date('Ymd');
        $created = [];
        try {
            $this->anon()->post('/Api/Upload_Board_AttachedImg', ['imgs' => \Illuminate\Http\UploadedFile::fake()->image('a.png')])
                ->assertExactJson(['uploaded' => '0', 'error' => ['message' => '파일이 선택되지 않았습니다. 다시 시도하여주세요.(Error104)']]); // §6-33

            foreach (['Upload_Board_Attachment' => 'files', 'Update_Board_Attachment' => 'attachedImg'] as $ep => $key) {
                $this->anon()->post("/Api/{$ep}", ['key' => $key, 'allow' => 'png,pdf', 'bcode' => '5', 'typ' => '2', $key => \Illuminate\Http\UploadedFile::fake()->create('a.pdf', 3)])
                    ->assertExactJson(['result' => 'ok', 'msg' => 'success']);
                $f = (array) DB::table('han_board_file')->orderByDesc('sn')->first();
                $sub = $key === 'files' ? 'file' : 'img';
                $this->assertSame(["/assets/board/{$sub}/{$day}", '5', '2'], [$f['path'], $f['fk_bcode'], $f['f_type']]);
                $created[] = public_path(ltrim($f['path'], '/') . '/' . $f['fname']);
                $this->assertFileExists(end($created));
            }
            $this->anon()->post('/Api/Upload_Board_Attachment', ['key' => 'other', 'allow' => 'pdf', 'other' => \Illuminate\Http\UploadedFile::fake()->create('a.pdf', 3)])->assertJson(['result' => 'type105']);
            $this->anon()->post('/Api/Upload_Board_Attachment', ['key' => 'files', 'allow' => 'png', 'files' => \Illuminate\Http\UploadedFile::fake()->create('a.pdf', 3)])->assertJson(['result' => 'type102']);
            $this->anon()->post('/Api/Upload_Board_Attachment')->assertExactJson(['result' => 'type101', 'msg' => '잘못된 접근입니다.']);
            $this->assertSame(2, DB::table('han_board_file')->count());
        } finally {
            foreach ($created as $f) {
                @unlink($f);
            }
            @rmdir(public_path("assets/board/file/{$day}"));
            @rmdir(public_path("assets/board/img/{$day}"));
        }
    }
}