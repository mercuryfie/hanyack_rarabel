<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\ApiPharmController;
use App\Models\Member;
use App\Repositories\LogRepository;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Write actions of ApiPharmController on an in-memory SQLite copy of the tables involved
 * (the shared MySQL DB is never touched). Read actions: parity harness (cases_pharm.php).
 */
class ApiPharmWriteTest extends TestCase
{
    private const TOKEN = 'test-token';
    private const MI = 'MI_PHARM';

    private array $cleanup = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Log_Reg writes through LogRepository (connection 'djmedi4', blocked in tests) ->
        // point it at the default SQLite connection instead.
        $this->app->instance(LogRepository::class, new class extends LogRepository {
            protected ?string $connection = null;
        });
        Schema::create('herb_Log', function ($t) {
            $t->increments('sn');
            foreach (['micode', 'typ', 'log', 'ip'] as $c) {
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
        Schema::create('herb_medicine_pharm_product', function ($t) {
            $t->increments('sn');
            foreach (['hp_code', 'fk_hncode', 'hn_batch_no', 'hn_product_date', 'hn_expired_date', 'hn_exam'] as $c) {
                $t->string($c)->nullable();
            }
            $t->integer('is_del')->default(0);
        });
        DB::statement('CREATE VIEW v_Pharm_medicine_product AS SELECT * FROM herb_medicine_pharm_product');
        Schema::create('herb_pharm_medicine_price_group', function ($t) {
            $t->increments('seq');
            foreach (['fk_micode', 'grade_a', 'grade_b', 'grade_c', 'grade_d', 'grade_e'] as $c) {
                $t->string($c)->nullable();
            }
            $t->integer('is_del')->default(0);
        });
        foreach (['medicine' => ['fk_hpcode', 'fk_hncode'], 'material' => ['fk_mtcode']] as $kind => $keys) {
            Schema::create("herb_pharm_{$kind}_stocklog", function ($t) use ($keys) {
                $t->increments('seq');
                foreach ([...$keys, 'fk_micode', 'memo', 'reason', 'indate'] as $c) {
                    $t->string($c)->nullable();
                }
                foreach (['total', 'm_input', 'm_output'] as $c) {
                    $t->integer($c);
                }
            });
            Schema::create("herb_pharm_{$kind}_trade_log", function ($t) use ($keys) {
                $t->increments('seq');
                foreach ([...$keys, 'tcode', 'fk_vcode', 'logtype', 'fk_micode', 'quantity', 'price', 'unit_price'] as $c) {
                    $t->string($c)->nullable();
                }
            });
        }
        Schema::create('herb_pharm_material', function ($t) {
            $t->increments('seq');
            foreach (['mtcode', 'mtname', 'waste_rate', 'optimal_stock', 'memo', 'fk_micode'] as $c) {
                $t->string($c)->nullable();
            }
            $t->integer('is_del')->default(0);
        });
        Schema::create('herb_vendor', function ($t) {
            $t->increments('ve_code');
            foreach (['fk_micode', 've_name', 've_desc', 've_email', 've_busino', 've_busiemail', 've_busizip', 've_busiaddr1', 've_busiaddr2', 've_busitel', 've_indate'] as $c) {
                $t->string($c)->nullable();
            }
            $t->integer('ve_isdel')->default(0);
        });

        // Orders / packages. v_order_goods_info and V_ORDER_PACKAGE_LIST are views in MySQL
        // (CI4 even UPDATEs v_order_goods_info); plain tables here.
        Schema::create('v_order_goods_info', function ($t) {
            foreach (['primarysn', 'gd_code', 'fk_odcode', 'fk_cfcode', 'fk_micode', 'decoc_name', 'gd_status', 'delicode', 'delitype', 'delidate'] as $c) {
                $t->string($c)->nullable();
            }
            $t->integer('gd_cnt');
            $t->integer('w_value');
        });
        Schema::create('herb_order_goods', function ($t) {
            $t->increments('sn');
            $t->string('gd_status')->nullable();
        });
        Schema::create('herb_order_Package', function ($t) {
            $t->increments('sn');
            foreach (['pcode', 'mi_code', 'cfcode', 'cfname', 'delicode', 'delitype', 'delidate'] as $c) {
                $t->string($c)->nullable();
            }
            $t->integer('p_type')->default(1);
            $t->integer('t_cnt')->default(0);
            $t->integer('t_weight')->default(0);
        });
        Schema::create('herb_order_Package_Goods', function ($t) {
            $t->increments('sn');
            foreach (['pa_code', 'fk_pcode', 'fk_odcode', 'fk_gdcode'] as $c) {
                $t->string($c);
            }
            $t->integer('t_cnt');
            $t->integer('t_weight');
        });
        Schema::create('V_ORDER_PACKAGE_LIST', function ($t) {
            $t->increments('sn');
            $t->string('fk_pcode');
            $t->string('fk_gdcode');
            $t->integer('p_isDel')->default(0);
        });
    }

    protected function tearDown(): void
    {
        foreach ($this->cleanup as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    private function as(string $role = 'pharm', string $micode = self::MI): static
    {
        $m = (new Member())->forceFill([
            'uid' => '1', 'userid' => 't', 'grade' => '1', 'name' => 't', 'is_use' => '1',
            'mi_code' => $micode, 'mi_name' => 'n', 'mi_type' => $role, 'mi_cfcode' => '',
        ]);
        $m->exists = true;

        return $this->actingAs($m)
            ->withSession(['_token' => self::TOKEN])
            ->withHeaders(['X-CSRF-TOKEN' => self::TOKEN, 'Authorization' => 'Bearer ' . self::TOKEN, 'X-Requested-With' => 'XMLHttpRequest']);
    }

    private function api(string $ep, array $params, string $role = 'pharm', string $micode = self::MI)
    {
        return $this->as($role, $micode)->post("/Api/{$ep}", $params ? ['params' => $params] : []);
    }

    /* ---------------- prices ---------------- */

    public function test_insert_price_retires_old_prices(): void
    {
        DB::table('herb_medicine_pharm_price')->insert(['fk_hpcode' => 'HP0', 'fk_hncode' => 'HN1', 'price' => '100']);
        $this->api('Insert_Pharm_Medicine_Price', ['hncode' => 'HN1', 'hpcode' => 'HP1', 'price' => 200, 'priceA' => 1, 'priceE' => 5])
            ->assertJson(['result' => 'ok', 'info' => ['ecnt' => 2]]);
        $rows = DB::table('herb_medicine_pharm_price')->orderBy('sn')->get();
        $this->assertSame(['1', '0'], [(string) $rows[0]['is_del'], (string) $rows[1]['is_del']]);
        $this->assertSame(['HP1', '200', '1', '', '5'], [$rows[1]['fk_hpcode'], $rows[1]['price'], $rows[1]['grade_a'], $rows[1]['grade_b'], $rows[1]['grade_e']]);
    }

    public function test_insert_group_price_keeps_only_the_newest(): void
    {
        DB::table('herb_pharm_medicine_price_group')->insert(['fk_micode' => self::MI, 'grade_a' => '-1']);
        DB::table('herb_pharm_medicine_price_group')->insert(['fk_micode' => 'OTHER', 'grade_a' => '-2']);
        $this->api('Insert_Pharm_Medicine_GPrice', ['grade_a' => -10, 'grade_e' => 10])->assertJson(['result' => 'ok', 'info' => ['ecnt' => 1]]);

        $this->assertSame([1, 0, 0], DB::table('herb_pharm_medicine_price_group')->orderBy('seq')->pluck('is_del')->map(fn ($v) => (int) $v)->all());
        $this->api('Load_Pharm_Medicine_GPrice', [])->assertJson(['result' => 'ok', 'info' => ['list' => ['a' => '-10', 'b' => '0', 'e' => '10'], 'tcnt' => 5]]);
    }

    public function test_insert_product_uploads_file_and_retires_old_rows(): void
    {
        DB::table('herb_medicine_pharm_price')->insert(['fk_hpcode' => 'OLD', 'fk_hncode' => 'HN1']);
        DB::table('herb_medicine_pharm_product')->insert(['hp_code' => 'OLD', 'fk_hncode' => 'HN1']);
        $params = ['hncode' => 'HN1', 'gPrice' => 300, 'grade_a' => 1, 'grade_b' => 2, 'grade_c' => 3, 'grade_d' => 4, 'grade_e' => 5,
            'p_batchno' => 'B1', 'birthDate' => '2026-01-01', 'periodDate' => '2027-01-01'];

        // no file -> Error004, nothing written
        $this->api('Insert_Pharm_Medicine_Product', $params)->assertJson(['result' => 'Error004']);
        $this->assertSame(1, DB::table('herb_medicine_pharm_product')->count());

        $res = $this->as()->post('/Api/Insert_Pharm_Medicine_Product', ['params' => $params + ['test_file' => UploadedFile::fake()->create('report.pdf', 10, 'application/pdf')]]);
        $res->assertJson(['result' => 'ok', 'info' => ['ecnt' => 2]]);
        $hpcode = $res->json('info.hpcode');
        $this->assertStringStartsWith('PRD' . date('Ymd'), $hpcode);

        $new = DB::table('herb_medicine_pharm_product')->where('hp_code', $hpcode)->first();
        $this->cleanup[] = EXAM_IMAGE_PATH . $new['hn_exam'];
        $this->assertFileExists(EXAM_IMAGE_PATH . $new['hn_exam']);
        $this->assertSame(['B1', '2026-01-01', '2027-01-01', '0'], [$new['hn_batch_no'], $new['hn_product_date'], $new['hn_expired_date'], (string) $new['is_del']]);
        $this->assertSame(1, (int) DB::table('herb_medicine_pharm_product')->where('hp_code', 'OLD')->value('is_del'));
        $this->assertSame(1, (int) DB::table('herb_medicine_pharm_price')->where('fk_hpcode', 'OLD')->value('is_del'));
        $this->assertSame('300', DB::table('herb_medicine_pharm_price')->where('fk_hpcode', $hpcode)->value('price'));

        // View_Pharm_Image streams it (JSON body, no token check)
        $view = $this->as()->call('POST', '/Api/View_Pharm_Image', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['params' => ['cd' => $hpcode]]));
        $view->assertOk();
        $this->assertStringContainsString('inline; filename="' . $new['hn_exam'] . '"', $view->headers->get('Content-Disposition'));
    }

    public function test_view_image_not_found_is_ci4_fail_not_found(): void
    {
        $this->as()->call('POST', '/Api/View_Pharm_Image', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['params' => ['cd' => 'NOPE']]))
            ->assertStatus(404)->assertExactJson(['status' => 404, 'error' => 404, 'messages' => ['error' => '등록된 시험성적서 파일을 찾을 수 없습니다.']]);
        $this->as('decoc')->call('POST', '/Api/View_Pharm_Image', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}')
            ->assertStatus(404)->assertJsonPath('messages.error', '접근권한이 없습니다.');
    }

    /* ---------------- stock in/out ---------------- */

    public function test_medicine_in_out_keeps_running_total_and_trade_log(): void
    {
        $base = ['hncode' => 'HN1', 'hpcode' => 'HP1', 'reason' => 'r', 'indate' => '2026-11-23'];
        $this->api('Input_Pharm_Medicine_InOut', $base + ['typ' => 1, 'stock' => 10])->assertJson(['result' => 'ok', 'info' => ['ecnt' => 1]]);
        $this->api('Input_Pharm_Medicine_InOut', $base + ['typ' => 2, 'stock' => 3, 'vcode' => 'V1', 'v_price' => 300, 'v_unitprice' => 100])->assertJson(['result' => 'ok', 'info' => ['ecnt' => 2]]);

        $logs = DB::table('herb_pharm_medicine_stocklog')->orderBy('seq')->get();
        $this->assertSame([[10, 10, 0], [7, 0, 3]], $logs->map(fn ($r) => [(int) $r['total'], (int) $r['m_input'], (int) $r['m_output']])->all());
        $trade = DB::table('herb_pharm_medicine_trade_log')->first();
        $this->assertStringStartsWith('TDH', $trade['tcode']);
        $this->assertSame(['V1', '2', '3', '300', '100', self::MI], [$trade['fk_vcode'], $trade['logtype'], $trade['quantity'], $trade['price'], $trade['unit_price'], $trade['fk_micode']]);

        $this->api('Input_Pharm_Medicine_InOut', ['hncode' => 'HN1', 'typ' => 1, 'stock' => 1])->assertJson(['result' => 'Error004']);
        $this->api('Input_Pharm_Medicine_InOut', $base + ['typ' => 1, 'stock' => 1, 'vcode' => 'V1'])->assertJson(['result' => 'Error005']);
        $this->api('Input_Pharm_Medicine_InOut', $base + ['typ' => 1, 'stock' => 1], 'decoc')->assertJson(['result' => 'Error002']);
        $this->assertSame(2, DB::table('herb_pharm_medicine_stocklog')->count());
    }

    public function test_material_in_out_route_is_404_like_ci4(): void
    {
        $this->api('Input_Pharm_Material_InOut', ['mtcode' => 'M1', 'typ' => 1, 'stock' => 1, 'reason' => 'r', 'indate' => 'd'])->assertNotFound();
        $this->assertSame(0, DB::table('herb_pharm_material_stocklog')->count());
    }

    public function test_material_in_out_action(): void
    {
        // The action itself (unreachable via the CI4 route typo, §6-13) on a test-only route.
        Route::middleware('web')->post('/_test/material-inout', [ApiPharmController::class, 'Input_Pharm_Material_InOut']);
        $base = ['mtcode' => 'M1', 'reason' => 'r', 'indate' => '2026-11-23'];
        $this->as()->post('/_test/material-inout', ['params' => $base + ['typ' => 1, 'stock' => 5]])->assertJson(['result' => 'ok']);
        $this->as()->post('/_test/material-inout', ['params' => $base + ['typ' => 2, 'stock' => 2, 'vcode' => 'V', 'v_price' => 2, 'v_unitprice' => 1]])->assertJson(['result' => 'ok']);

        $this->assertSame([5, 3], DB::table('herb_pharm_material_stocklog')->orderBy('seq')->pluck('total')->map(fn ($v) => (int) $v)->all());
        $this->assertStringStartsWith('TDM', DB::table('herb_pharm_material_trade_log')->value('tcode'));
    }

    /* ---------------- materials ---------------- */

    public function test_material_insert_update_delete_scoped_to_own_micode(): void
    {
        $this->api('Insert_Pharm_Material', ['mtname' => '포장지', 'waste_rate' => 1])->assertJson(['result' => 'Error004']);
        $this->api('Insert_Pharm_Material', ['mtname' => '포장지', 'waste_rate' => 1, 'optimal_stock' => 50, 'memo' => 'm'])->assertJson(['result' => 'ok', 'info' => ['ecnt' => 1]]);
        $mt = DB::table('herb_pharm_material')->first();
        $this->assertStringStartsWith('HB' . date('Ymd'), $mt['mtcode']);
        $this->assertSame(self::MI, $mt['fk_micode']);

        $this->api('Update_Pharm_Material', ['mtcode' => $mt['mtcode']])->assertJson(['result' => 'Error005']);
        $this->api('Update_Pharm_Material', ['mtcode' => $mt['mtcode'], 'mtname' => 'X'], 'pharm', 'OTHER')->assertJson(['result' => 'ok', 'info' => ['ecnt' => 0]]);
        $this->api('Update_Pharm_Material', ['mtcode' => $mt['mtcode'], 'mtname' => '박스', 'optimal_stock' => 70])->assertJson(['result' => 'ok', 'info' => ['ecnt' => 1]]);
        $this->assertSame(['박스', '70', 'm'], array_values((array) DB::table('herb_pharm_material')->first(['mtname', 'optimal_stock', 'memo'])));

        $this->api('Delete_Pharm_Material', ['mtcode' => $mt['mtcode']])->assertJson(['result' => 'ok', 'info' => ['ecnt' => 1]]);
        $this->assertSame(1, (int) DB::table('herb_pharm_material')->value('is_del'));
    }

    /* ---------------- vendors ---------------- */

    public function test_vendor_insert_update_delete(): void
    {
        $this->api('Insert_Pharm_Vendor', ['ve_name' => '공급사', 've_busitel' => '02'])->assertJson(['result' => 'ok', 'info' => ['ecnt' => 1]]);
        $v = DB::table('herb_vendor')->first();
        $this->assertSame([self::MI, '공급사', '', '02'], [$v['fk_micode'], $v['ve_name'], $v['ve_desc'], $v['ve_busitel']]);

        // CI4 bug kept (§6-15): the RAW params are written (ve_isdel=1 wins over the filtered
        // $datas['ve_isdel']=0) and fk_micode is not checked (another account can do it).
        $this->api('Update_Pharm_Vendor', ['ve_code' => $v['ve_code'], 've_name' => '변경', 've_isdel' => 1], 'pharm', 'OTHER')
            ->assertJson(['result' => 'ok', 'info' => ['ecnt' => 1]]);
        $this->assertSame(['변경', 1], [DB::table('herb_vendor')->value('ve_name'), (int) DB::table('herb_vendor')->value('ve_isdel')]);
        DB::table('herb_vendor')->update(['ve_isdel' => 0]);

        // An emptied field is stored as '' like CI4, not NULL (ConvertEmptyStringsToNull, MIGRATION §2).
        $this->api('Update_Pharm_Vendor', ['ve_code' => $v['ve_code'], 've_name' => '변경', 've_desc' => ''])->assertJson(['result' => 'ok']);
        $this->assertSame('', DB::table('herb_vendor')->value('ve_desc'));

        $this->api('Delete_Pharm_Vendor', [])->assertJson(['result' => 'Error003']);
        $this->api('Delete_Pharm_Vendor', ['x' => 1])->assertJson(['result' => 'Error004']);
        $this->api('Delete_Pharm_Vendor', ['vecode' => $v['ve_code']])->assertJson(['result' => 'ok', 'info' => ['ecnt' => 1]]);
        $this->assertSame(1, (int) DB::table('herb_vendor')->value('ve_isdel'));
    }

    public function test_vendor_search_without_key_returns_empty_body_like_ci4(): void
    {
        $res = $this->api('Load_Pharm_VendorForSearch', ['page' => 1]);
        $res->assertOk();
        $this->assertSame('', $res->getContent());
    }

    /* ---------------- orders / packages ---------------- */

    private function seedOrderLine(string $sn, string $status = '1'): void
    {
        DB::table('v_order_goods_info')->insert(['primarysn' => $sn, 'gd_code' => "GD{$sn}", 'fk_odcode' => 'OD1', 'fk_cfcode' => 'CF1', 'fk_micode' => self::MI, 'decoc_name' => '탕전실', 'gd_status' => $status, 'gd_cnt' => 2, 'w_value' => 600]);
        DB::table('herb_order_goods')->insert(['sn' => $sn, 'gd_status' => $status]);
    }

    public function test_order_step_creates_then_reuses_open_package(): void
    {
        $this->seedOrderLine('1');
        $this->seedOrderLine('2');

        $this->api('Update_Pharm_OrderByStep', ['sn' => 1, 'nowstep' => 1, 'nextstep' => 2])->assertJson(['result' => 'ok', 'info' => ['ecnt' => 1]]);
        $this->api('Update_Pharm_OrderByStep', ['sn' => 2, 'nowstep' => 1, 'nextstep' => 2])->assertJson(['result' => 'ok', 'info' => ['ecnt' => 1]]);

        $this->assertSame(1, DB::table('herb_order_Package')->count());
        $pkg = DB::table('herb_order_Package')->first();
        $this->assertStringStartsWith('AP' . date('Ymd'), $pkg['pcode']);
        $this->assertSame([self::MI, 'CF1', '탕전실', 4, 2400], [$pkg['mi_code'], $pkg['cfcode'], $pkg['cfname'], (int) $pkg['t_cnt'], (int) $pkg['t_weight']]);
        $this->assertSame(['GD1', 'GD2'], DB::table('herb_order_Package_Goods')->orderBy('sn')->pluck('fk_gdcode')->all());
        $this->assertSame(['2', '2'], DB::table('herb_order_goods')->orderBy('sn')->pluck('gd_status')->map(fn ($v) => (string) $v)->all());
        $this->assertSame('Order_Step:배송준비중|ostep:1|nstep:2|data:1', DB::table('herb_Log')->value('log'));
    }

    public function test_order_step_rejects_wrong_current_step(): void
    {
        $this->seedOrderLine('1', '3');
        $this->api('Update_Pharm_OrderByStep', ['sn' => 1, 'nowstep' => 1, 'nextstep' => 2])->assertJson(['result' => 'Error005']);
        $this->api('Update_Pharm_OrderByStep', ['sn' => 9, 'nowstep' => 1, 'nextstep' => 2])->assertJson(['result' => 'Error006']);
        $this->api('Update_Pharm_OrderByStep', ['sn' => 1, 'nowstep' => 1])->assertJson(['result' => 'Error004']);
        $this->assertSame(0, DB::table('herb_order_Package')->count());
    }

    public function test_delivery_info_updates_lines_and_package(): void
    {
        $this->seedOrderLine('1', '2');
        DB::table('herb_order_Package')->insert(['pcode' => 'P1', 'mi_code' => self::MI, 'cfcode' => 'CF1']);
        DB::table('V_ORDER_PACKAGE_LIST')->insert(['fk_pcode' => 'P1', 'fk_gdcode' => 'GD1']);

        $this->api('Update_Pharm_Delivery_Info', ['pCode' => 'NOPE', 'pStep' => 2, 'oStep' => 3])->assertJson(['result' => 'Error005']);
        $this->api('Update_Pharm_Delivery_Info', ['pCode' => 'P1', 'pStep' => 2, 'oStep' => 3, 'deliType' => 'CJ', 'deliCode' => '123'])
            ->assertJson(['result' => 'ok', 'info' => ['ecnt' => 1]]);

        $line = DB::table('v_order_goods_info')->first();
        $pkg = DB::table('herb_order_Package')->first();
        $this->assertSame(['3', 'CJ', '123'], [$line['gd_status'], $line['delitype'], $line['delicode']]);
        $this->assertSame(['2', 'CJ', '123'], [(string) $pkg['p_type'], $pkg['delitype'], $pkg['delicode']]);
        $this->assertNotEmpty($pkg['delidate']);
    }
}
