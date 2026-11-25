<?php

namespace Tests\Feature;

use App\Models\Member;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Write actions of ApiDecocController, on an in-memory SQLite copy of the tables involved
 * (the shared MySQL DB is never touched). Read actions are verified against the original
 * CI4 code with the parity harness instead.
 */
class ApiDecocWriteTest extends TestCase
{
    private const TOKEN = 'test-token';

    protected function setUp(): void
    {
        parent::setUp();

        // Default connection is in-memory SQLite (phpunit.xml + Tests\TestCase guard).
        Schema::create('herb_company', function ($t) {
            $t->string('mi_code');
            $t->string('mi_cfcode');
        });
        Schema::create('v_pharm_medicine', function ($t) {
            $t->string('hn_code');
            $t->string('hp_code');
            $t->string('fk_micode');
            $t->integer('hn_package_type');
            $t->integer('hn_package_cnt');
            $t->integer('price');
        });
        Schema::create('herb_cart', function ($t) {
            $t->increments('sn');
            $t->string('cfcode');
            $t->string('fk_macode');
            $t->string('fk_hncode');
            $t->integer('ct_pType');
            $t->integer('ct_cnt');
            $t->integer('ct_gPrice');
            $t->integer('ct_tPrice');
            $t->string('ct_period');
            $t->integer('is_del')->default(0);
        });
        DB::statement('CREATE VIEW v_cart_info AS SELECT * FROM herb_cart');
        Schema::create('herb_order_goods', function ($t) {
            $t->increments('sn');
            $t->string('gd_code');
            $t->string('fk_odcode');
            $t->string('fk_cfcode');
            $t->string('fk_hncode');
            $t->string('fk_hpcode');
            $t->integer('gd_price');
            $t->integer('gd_cnt');
            $t->integer('gd_rPrice');
            $t->string('gd_delidate')->nullable();
            $t->integer('gd_isdel')->default(0);
            $t->string('gd_status')->nullable();
        });
        Schema::create('herb_order', function ($t) {
            $t->increments('sn');
            $t->string('od_cfcode');
            $t->string('od_code');
            $t->integer('od_price');
        });
        Schema::create('herb_medicine_like', function ($t) {
            $t->increments('sn');
            $t->string('fk_hncode');
            $t->string('cfcode');
            $t->integer('ptype');
        });
        Schema::create('herb_medicine_decoc_match', function ($t) {
            $t->increments('sn');
            $t->string('cfcode');
            $t->string('mm_medicine');
            $t->string('mm_title');
            $t->string('fk_hncode');
            $t->integer('is_use')->default(1);
            $t->integer('is_del')->default(0);
        });
        Schema::create('v_order_goods_info', function ($t) {
            foreach (['primarysn', 'cfcode', 'fk_cfcode', 'hn_name', 'fk_micode', 'gd_code', 'fk_odcode', 'hn_code', 'gd_pType', 'gd_period', 'gd_status', 'gd_isdel', 'gd_delidate', 'gd_delicomplete', 'od_regdate'] as $c) {
                $t->string($c)->nullable();
            }
            $t->integer('gd_cnt');
            $t->integer('gd_rPrice');
        });
        Schema::create('herb_order_return', function ($t) {
            $t->increments('sn');
            foreach (['rtyp', 'cfcode', 'wicode', 'rsn', 'gd_code', 'fk_odcode', 'fk_hncode', 'gd_pType', 'gd_price', 'gd_period', 'gd_cnt', 'gd_rPrice', 'gd_status', 'gd_isdel', 'gd_delidate', 'gd_delicomplete', 'od_regdate', 'rmsg'] as $c) {
                $t->string($c)->nullable();
            }
        });

        Schema::create('herb_medicine_decoc', function ($t) {
            $t->increments('sn');
            $t->string('cfcode');
            $t->string('mm_medicine');
            $t->integer('optimal_stock')->default(0);
            $t->integer('is_manage')->default(1);
        });
        Schema::create('v_order_info', function ($t) {
            $t->increments('sn');
            $t->string('od_code');
            $t->string('od_cfcode');
            $t->integer('od_status');
            $t->string('od_regdate');
        });

        DB::table('herb_company')->insert(['mi_code' => 'MI_DECOC', 'mi_cfcode' => 'cf']);
        DB::table('v_pharm_medicine')->insert([
            ['hn_code' => 'HN_UNIT', 'hp_code' => 'HP1', 'fk_micode' => 'MAKER1', 'hn_package_type' => 1, 'hn_package_cnt' => 1, 'price' => 1000],
            ['hn_code' => 'HN_BOX', 'hp_code' => 'HP2', 'fk_micode' => 'MAKER2', 'hn_package_type' => 2, 'hn_package_cnt' => 10, 'price' => 500],
        ]);
    }

    private function asDecoc(string $role = 'decoc'): static
    {
        $m = (new Member())->forceFill([
            'uid' => '1', 'userid' => 't', 'grade' => '1', 'name' => 't', 'is_use' => '1',
            'mi_code' => 'MI_DECOC', 'mi_name' => 'n', 'mi_type' => $role, 'mi_cfcode' => 'cf',
        ]);
        $m->exists = true;

        return $this->actingAs($m)
            ->withSession(['_token' => self::TOKEN])
            ->withHeaders(['X-CSRF-TOKEN' => self::TOKEN, 'Authorization' => 'Bearer ' . self::TOKEN]);
    }

    private function api(string $ep, array $params, string $role = 'decoc')
    {
        return $this->asDecoc($role)->post("/Api/{$ep}", $params ? ['params' => $params] : []);
    }

    public function test_add_cart_inserts_then_merges_quantities(): void
    {
        $this->api('Add_Decoc_Cart', ['code' => 'HN_BOX', 'cnt' => 2])->assertJson(['result' => 'ok']);
        $row = DB::table('herb_cart')->first();
        // box of 10 x 2 boxes = 20 units, 20 x 500
        $this->assertSame(['MAKER2', 20, 500, 10000], [$row['fk_macode'], (int) $row['ct_cnt'], (int) $row['ct_gPrice'], (int) $row['ct_tPrice']]);

        $this->api('Add_Decoc_Cart', ['code' => 'HN_BOX', 'cnt' => 1])->assertJson(['result' => 'ok', 'info' => ['ecnt' => 1]]);
        $this->assertSame(1, DB::table('herb_cart')->count());
        $row = DB::table('herb_cart')->first();
        $this->assertSame([30, 15000], [(int) $row['ct_cnt'], (int) $row['ct_tPrice']]);
    }

    public function test_add_cart_validation(): void
    {
        $this->api('Add_Decoc_Cart', ['cnt' => 1])->assertJson(['result' => 'Error004']);
        $this->api('Add_Decoc_Cart', ['code' => 'HN_UNIT', 'cnt' => 0])->assertJson(['result' => 'Error005']);
        $this->api('Add_Decoc_Cart', ['code' => 'NOPE', 'cnt' => 1])->assertJson(['result' => 'Error006']);
        $this->api('Add_Decoc_Cart', ['code' => 'HN_UNIT', 'cnt' => 1], 'pharm')->assertJson(['result' => 'Error002']);
        $this->assertSame(0, DB::table('herb_cart')->count());
    }

    public function test_delete_cart_soft_deletes(): void
    {
        $sn = DB::table('herb_cart')->insertGetId(['cfcode' => 'cf', 'fk_macode' => 'M', 'fk_hncode' => 'HN_UNIT', 'ct_pType' => 1, 'ct_cnt' => 1, 'ct_gPrice' => 1, 'ct_tPrice' => 1, 'ct_period' => '0']);
        $this->api('Del_Decoc_Cart', ['sn' => $sn])->assertJson(['result' => 'ok', 'info' => ['ecnt' => 1]]);
        $this->assertSame(1, (int) DB::table('herb_cart')->where('sn', $sn)->value('is_del'));
        $this->api('Del_Decoc_Cart', ['sn' => 999])->assertJson(['result' => 'Error004']);
    }

    public function test_order_by_cart_creates_one_order_and_clears_cart(): void
    {
        $c1 = DB::table('herb_cart')->insertGetId(['cfcode' => 'cf', 'fk_macode' => 'M', 'fk_hncode' => 'HN_UNIT', 'ct_pType' => 1, 'ct_cnt' => 3, 'ct_gPrice' => 1000, 'ct_tPrice' => 3000, 'ct_period' => '0']);
        $c2 = DB::table('herb_cart')->insertGetId(['cfcode' => 'cf', 'fk_macode' => 'M', 'fk_hncode' => 'HN_BOX', 'ct_pType' => 1, 'ct_cnt' => 10, 'ct_gPrice' => 500, 'ct_tPrice' => 5000, 'ct_period' => '0']);

        $this->api('Add_Decoc_OrderByCart', [
            ['cartsn' => $c1, 'code' => 'HN_UNIT', 'cnt' => 3, 'delidate' => '2026-12-01'],
            ['cartsn' => $c2, 'code' => 'HN_BOX', 'cnt' => 1, 'delidate' => '2026-12-02'],
            ['cartsn' => 999, 'code' => 'NOPE', 'cnt' => 1, 'delidate' => '2026-12-02'], // skipped, like CI4
        ])->assertJson(['result' => 'ok', 'info' => ['tcnt' => 2]]);

        $order = DB::table('herb_order')->first();
        $this->assertSame(1, DB::table('herb_order')->count());
        $this->assertSame(3000 + 5000, (int) $order['od_price']);
        $this->assertSame(2, DB::table('herb_order_goods')->where('fk_odcode', $order['od_code'])->count());
        $this->assertSame(0, DB::table('herb_cart')->where('is_del', 0)->count());
    }

    public function test_single_order(): void
    {
        $this->api('Add_Decoc_OrderByList', ['code' => 'HN_BOX', 'cnt' => 2, 'delidate' => '2026-12-01'])->assertJson(['result' => 'ok']);
        $goods = DB::table('herb_order_goods')->first();
        $this->assertSame([20, 10000, 500, 'HP2'], [(int) $goods['gd_cnt'], (int) $goods['gd_price'], (int) $goods['gd_rPrice'], $goods['fk_hpcode']]);
        $this->assertSame($goods['fk_odcode'], DB::table('herb_order')->value('od_code'));

        $this->api('Add_Decoc_OrderByList', ['code' => 'NOPE', 'cnt' => 1])->assertJson(['result' => 'Error004']);
        $this->assertSame(1, DB::table('herb_order')->count());
    }

    public function test_like_toggle(): void
    {
        $this->api('Process_Herb_Like', ['code' => 'HN_UNIT', 'act' => 1])->assertJson(['result' => 'ok']);
        $this->assertSame(1, DB::table('herb_medicine_like')->where(['fk_hncode' => 'HN_UNIT', 'cfcode' => 'cf', 'ptype' => 1])->count());

        $this->api('Process_Herb_Like', ['code' => 'HN_UNIT', 'act' => 2])->assertJson(['result' => 'ok', 'info' => ['ecnt' => 1]]);
        $this->assertSame(0, DB::table('herb_medicine_like')->count());
    }

    public function test_match_add_duplicate_guard_and_delete(): void
    {
        $add = ['typ' => 2, 'cfcode' => 'cf', 'mm_medicine' => 'MM1', 'hncode' => 'HN_UNIT', 'hntitle' => '감초'];
        $this->api('Update_Medicine_Decoc_Match', $add)->assertJson(['result' => 'ok', 'info' => ['pCnt' => 1]]);
        $this->api('Update_Medicine_Decoc_Match', $add)->assertJson(['result' => 'Error006']);

        $sn = DB::table('herb_medicine_decoc_match')->value('sn');
        $this->api('Update_Medicine_Decoc_Match', ['typ' => 1, 'cfcode' => 'cf', 'mm_medicine' => 'MM1', 'sn' => $sn])
            ->assertJson(['result' => 'ok', 'info' => ['pCnt' => 0]]);
        $this->api('Update_Medicine_Decoc_Match', ['typ' => 1, 'cfcode' => 'cf', 'sn' => $sn])->assertJson(['result' => 'Error006']);
    }

    private function orderLine(int $sn, string $cfcode): void
    {
        DB::table('herb_order_goods')->insert(['sn' => $sn, 'gd_code' => "GD{$sn}", 'fk_odcode' => 'OD', 'fk_cfcode' => $cfcode, 'fk_hncode' => 'HN_UNIT', 'fk_hpcode' => 'HP1', 'gd_price' => 3000, 'gd_cnt' => 3, 'gd_rPrice' => 1000]);
        DB::table('v_order_goods_info')->insert(['primarysn' => (string) $sn, 'cfcode' => $cfcode, 'fk_micode' => 'MAKER1', 'gd_code' => "GD{$sn}", 'fk_odcode' => 'OD', 'hn_code' => 'HN_UNIT', 'gd_cnt' => 3, 'gd_rPrice' => 1000, 'od_regdate' => '2026-11-01 10:00:00']);
    }

    /** §6-1: a cancel is recorded as rtyp 1 (취소) with the whole line price, not as a full return. */
    public function test_delete_order_records_a_cancel(): void
    {
        $this->orderLine(7, 'cf');

        $this->api('Delete_Decoc_Order', ['sn' => 7])->assertJson(['result' => 'ok', 'info' => ['ecnt' => 1]]);

        $ret = DB::table('herb_order_return')->first();
        $this->assertSame(['1', '3', '3000', 'MAKER1', '탕전실 주문취소'], [$ret['rtyp'], $ret['gd_cnt'], $ret['gd_price'], $ret['wicode'], $ret['rmsg']]);
        $this->assertSame(1, (int) DB::table('herb_order_goods')->where('sn', 7)->value('gd_isdel'));

        $this->api('Delete_Decoc_Order', ['sn' => 999])->assertJson(['result' => 'Error005']);
    }

    /** §6-4: another decoction room's order line cannot be cancelled (master can). */
    public function test_delete_order_of_another_room_is_refused(): void
    {
        $this->orderLine(8, 'other');

        $this->api('Delete_Decoc_Order', ['sn' => 8])->assertJson(['result' => 'Error005']);
        $this->assertSame(0, DB::table('herb_order_return')->count());
        $this->assertSame(0, (int) DB::table('herb_order_goods')->where('sn', 8)->value('gd_isdel'));

        $this->api('Delete_Decoc_Order', ['sn' => 8], 'master')->assertJson(['result' => 'ok']);
    }

    /** §6-2: without a date range the total, the list and the name search use the same rule. */
    public function test_order_list_count_matches_list_without_dates(): void
    {
        $today = now()->format('Y-m-d H:i:s');
        DB::table('v_order_info')->insert([
            ['od_code' => 'OLD_OPEN', 'od_cfcode' => 'cf', 'od_status' => 1, 'od_regdate' => '2026-01-05 10:00:00'],
            ['od_code' => 'OLD_DONE', 'od_cfcode' => 'cf', 'od_status' => 5, 'od_regdate' => '2026-01-06 10:00:00'],
            ['od_code' => 'TODAY', 'od_cfcode' => 'cf', 'od_status' => 1, 'od_regdate' => $today],
            ['od_code' => 'OTHER', 'od_cfcode' => 'other', 'od_status' => 1, 'od_regdate' => $today],
        ]);
        DB::table('v_order_goods_info')->insert(['fk_odcode' => 'OLD_OPEN', 'fk_cfcode' => 'cf', 'hn_name' => '감초', 'gd_cnt' => 1, 'gd_rPrice' => 1]);

        $orders = app(\App\Repositories\OrderRepository::class);
        $p = ['cfcode' => 'cf', 'name' => '', 'sdate' => '', 'edate' => '', 'page' => 1, 'pcnt' => 100];

        $this->assertSame(['TODAY', 'OLD_OPEN'], array_column($orders->Load_Order_Decoc_All($p, []), 'od_code'));
        $this->assertSame(2, $orders->Cnt_Order_Decoc_All($p, []));
        $this->assertSame(['OLD_OPEN'], array_column($orders->Distinct_Order_Decoc(['name' => '감초'] + $p), 'fk_odcode'));

        $ranged = ['sdate' => '2026-01-01', 'edate' => '2026-01-31'] + $p;
        $this->assertSame(2, $orders->Cnt_Order_Decoc_All($ranged, []));
        $this->assertCount(2, $orders->Load_Order_Decoc_All($ranged, []));
    }

    /** Order detail (Mydecoc/orderList/{odcode}): one order of the own company, any status/date. */
    public function test_order_list_odcode_shows_only_that_own_order(): void
    {
        $today = now()->format('Y-m-d H:i:s');
        DB::table('v_order_info')->insert([
            ['od_code' => 'OLD_DONE', 'od_cfcode' => 'cf', 'od_status' => 5, 'od_regdate' => '2026-01-06 10:00:00'],
            ['od_code' => 'TODAY', 'od_cfcode' => 'cf', 'od_status' => 1, 'od_regdate' => $today],
            ['od_code' => 'OTHER', 'od_cfcode' => 'other', 'od_status' => 1, 'od_regdate' => $today],
        ]);
        $orders = app(\App\Repositories\OrderRepository::class);
        $p = ['cfcode' => 'cf', 'name' => '', 'sdate' => '', 'edate' => '', 'page' => 1, 'pcnt' => 100];

        // A finished old order is outside the default (open orders) list but still has a detail.
        $this->assertSame(['OLD_DONE'], array_column($orders->Load_Order_Decoc_All(['odcode' => 'OLD_DONE'] + $p, []), 'od_code'));
        $this->assertSame(1, $orders->Cnt_Order_Decoc_All(['odcode' => 'OLD_DONE'] + $p, []));
        // Another company's order code finds nothing.
        $this->assertSame([], $orders->Load_Order_Decoc_All(['odcode' => 'OTHER'] + $p, []));
        $this->assertSame(0, $orders->Cnt_Order_Decoc_All(['odcode' => 'OTHER'] + $p, []));
    }

    public function test_update_decoc_info_requires_sn_and_fields(): void
    {
        $this->api('Update_Decoc_Info', ['is_manage' => 1])->assertJson(['result' => 'Error004']);
        $this->api('Update_Decoc_Info', ['sn' => 1])->assertJson(['result' => 'Error005']);
        // Only unknown columns -> nothing to update.
        $this->api('Update_Decoc_Info', ['sn' => 1, 'cfcode' => 'x'])->assertJson(['result' => 'Error005']);
    }

    /** §6-3: only whitelisted columns, only the room's own rows (master: any row). */
    public function test_update_decoc_info_whitelist_and_ownership(): void
    {
        $own = DB::table('herb_medicine_decoc')->insertGetId(['cfcode' => 'cf', 'mm_medicine' => 'MM1']);
        $other = DB::table('herb_medicine_decoc')->insertGetId(['cfcode' => 'other', 'mm_medicine' => 'MM1']);

        $this->api('Update_Decoc_Info', ['sn' => $own, 'optimal_stock' => 500, 'cfcode' => 'hijack', 'mm_medicine' => 'X'])
            ->assertJson(['result' => 'ok', 'info' => ['ecnt' => 1]]);
        $row = DB::table('herb_medicine_decoc')->where('sn', $own)->first();
        $this->assertSame(['500', 'cf', 'MM1'], [(string) $row['optimal_stock'], $row['cfcode'], $row['mm_medicine']]);

        $this->api('Update_Decoc_Info', ['sn' => $other, 'is_manage' => 0])->assertJson(['result' => 'ok', 'info' => ['ecnt' => 0]]);
        $this->assertSame(1, (int) DB::table('herb_medicine_decoc')->where('sn', $other)->value('is_manage'));

        $this->api('Update_Decoc_Info', ['sn' => $other, 'is_manage' => 0], 'master')->assertJson(['result' => 'ok', 'info' => ['ecnt' => 1]]);
    }

    /** §6-4: a decoc account is pinned to its session cfcode; master may choose one. */
    public function test_match_uses_session_cfcode_for_decoc(): void
    {
        $add = ['typ' => 2, 'cfcode' => 'other', 'mm_medicine' => 'MM1', 'hncode' => 'HN_UNIT', 'hntitle' => '감초'];
        $this->api('Update_Medicine_Decoc_Match', $add)->assertJson(['result' => 'ok', 'info' => ['pCnt' => 1]]);
        $this->assertSame(['cf'], DB::table('herb_medicine_decoc_match')->pluck('cfcode')->all());

        // Another room's match cannot be deleted by passing its cfcode.
        $otherSn = DB::table('herb_medicine_decoc_match')->insertGetId(['cfcode' => 'other', 'mm_medicine' => 'MM2', 'mm_title' => 't', 'fk_hncode' => 'HN_BOX']);
        $this->api('Update_Medicine_Decoc_Match', ['typ' => 1, 'cfcode' => 'other', 'sn' => $otherSn])->assertJson(['result' => 'Error006']);
        $this->assertSame(1, DB::table('herb_medicine_decoc_match')->where('sn', $otherSn)->count());

        $this->api('Update_Medicine_Decoc_Match', ['typ' => 1, 'cfcode' => 'other', 'mm_medicine' => 'MM2', 'sn' => $otherSn], 'master')
            ->assertJson(['result' => 'ok', 'info' => ['pCnt' => 0]]);
    }
}
