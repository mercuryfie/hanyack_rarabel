<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * ApiDjmediController (cron stock sync) with the djmedi API faked (Http::fake, stray requests
 * blocked) and herb_medicine_decoc on in-memory SQLite. The real endpoints are never called.
 */
class ApiDjmediSyncTest extends TestCase
{
    private const TOKEN = 'cron-token';
    private const LIVE = 'https://live.example.test';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['hanyack.djmedi.token' => self::TOKEN, 'hanyack.djmedi.live_url' => self::LIVE.'/']);

        Schema::create('herb_medicine_decoc', function ($t) {
            $t->increments('sn');
            foreach (['cfcode', 'md_code', 'mm_code', 'mm_medicine', 'md_Medi', 'mm_title',
                'stock', 'stock_week', 'stock_month', 'optimal_stock', 'update'] as $c) {
                $t->string($c)->nullable();
            }
        });
        DB::table('herb_medicine_decoc')->insert([
            ['cfcode' => 'hs', 'mm_medicine' => 'M1', 'mm_title' => '감초', 'stock' => '1'],
            ['cfcode' => 'on', 'mm_medicine' => 'M1', 'mm_title' => '감초(다른 탕전실)', 'stock' => '7'],
        ]);
    }

    /** One faked API answer per call, in order (Http::fake stubs registered first would win). */
    private function fakeApi(array ...$lists): void
    {
        $seq = Http::sequence();
        foreach ($lists as $list) {
            $seq->push(['resultCode' => 200, 'resultMessage' => '', 'list' => $list]);
        }
        Http::fake([self::LIVE.'/manager/medicine/*' => $seq]);
    }

    private function item(string $medicine, string $qty): array
    {
        return ['mm_medicine' => $medicine, 'mediqty' => $qty, 'md_code' => 'MD'.$medicine,
            'mm_code' => 'MM'.$medicine, 'md_Medi' => 'medi', 'mm_title' => 'T'.$medicine, 'mm_stable' => '50'];
    }

    private function row(string $cf, string $medicine): array
    {
        return (array) DB::table('herb_medicine_decoc')->where('cfcode', $cf)->where('mm_medicine', $medicine)->first();
    }

    public function test_token_and_cfcode_are_checked_before_any_api_call(): void
    {
        Http::fake();

        $this->get('Api/syncMedicineData?tk=wrong&cf=hs')->assertExactJson(['result' => 'Error101', 'info' => [], 'message' => '잘못된 토큰입니다.']);
        $this->get('Api/syncMedicineData?cf=hs')->assertJson(['result' => 'Error101']);
        // getGet(): token in the POST body does not count
        $this->post('Api/syncMedicineWeek?cf=hs', ['tk' => self::TOKEN])->assertJson(['result' => 'Error101']);
        $this->get('Api/syncMedicineMonth?tk='.self::TOKEN)->assertExactJson(['result' => 'Error102', 'info' => [], 'message' => '잘못된 접근입니다.']);

        config(['hanyack.djmedi.token' => '']);
        $this->get('Api/syncMedicineData?tk=&cf=hs')->assertJson(['result' => 'Error101']);

        Http::assertNothingSent();
    }

    public function test_sync_data_updates_existing_and_inserts_new_medicines(): void
    {
        $this->fakeApi([$this->item('M1', '30'), $this->item('M2', '12')]);

        $this->get('Api/syncMedicineData?tk='.self::TOKEN.'&cf=hs')
            ->assertExactJson(['result' => 'ok', 'info' => ['cfcode' => 'hs', 'tcnt' => 2], 'message' => '']);

        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'GET'
            && str_starts_with($r->url(), self::LIVE.'/manager/medicine/?')
            && $r['apiCode'] === 'mediaverageusage' && $r['ckCfcode'] === 'hs'
            && $r['kind'] === 'mediqty' && $r['language'] === 'kor'
            && $r->header('Cfauthkey') === [APIKEY]);

        $m1 = $this->row('hs', 'M1');
        $this->assertSame('30', $m1['stock']);
        $this->assertNotNull($m1['update']);
        $this->assertSame('7', $this->row('on', 'M1')['stock']); // other cfcode untouched

        $m2 = $this->row('hs', 'M2');
        $this->assertSame(['MDM2', 'MMM2', 'medi', 'TM2', '12', '50'],
            [$m2['md_code'], $m2['mm_code'], $m2['md_Medi'], $m2['mm_title'], $m2['stock'], $m2['optimal_stock']]);
    }

    public function test_week_and_month_update_their_column_but_new_rows_get_stock(): void
    {
        $this->fakeApi([$this->item('M1', '4'), $this->item('M3', '9')], [$this->item('M1', '20')]);
        $this->get('Api/syncMedicineWeek?tk='.self::TOKEN.'&cf=hs')->assertJson(['result' => 'ok', 'info' => ['tcnt' => 2]]);
        Http::assertSent(fn (HttpRequest $r) => $r['kind'] === 'week');

        $m1 = $this->row('hs', 'M1');
        $this->assertSame(['1', '4'], [$m1['stock'], $m1['stock_week']]);
        // CI4 bug kept (MIGRATION §6-20): new row stores weekly usage in 'stock'
        $m3 = $this->row('hs', 'M3');
        $this->assertSame(['9', null], [$m3['stock'], $m3['stock_week']]);

        $this->post('Api/syncMedicineMonth?tk='.self::TOKEN.'&cf=hs')->assertJson(['result' => 'ok', 'info' => ['tcnt' => 1]]);
        Http::assertSent(fn (HttpRequest $r) => $r['kind'] === 'month');
        $this->assertSame('20', $this->row('hs', 'M1')['stock_month']);
    }

    public function test_empty_list_is_ok(): void
    {
        $this->fakeApi([]);
        $this->get('Api/syncMedicineData?tk='.self::TOKEN.'&cf=hs')
            ->assertExactJson(['result' => 'ok', 'info' => ['cfcode' => 'hs', 'tcnt' => 0], 'message' => '']);
    }

    public function test_api_errors(): void
    {
        Http::fake([self::LIVE.'/*' => Http::sequence()
            ->push(['resultCode' => 500, 'resultMessage' => 'api says no'])
            ->push('not json', 200)
            ->push(['resultCode' => 200], 502)
            ->pushFailedConnection()]);
        $url = 'Api/syncMedicineData?tk='.self::TOKEN.'&cf=hs';

        $this->get($url)->assertExactJson(['result' => 'Error104', 'info' => [], 'message' => 'api says no']);
        $this->get($url)->assertExactJson(['result' => 'Error103', 'info' => [], 'message' => 'API 서버 연결에 실패했습니다.']);
        $this->get($url)->assertJson(['result' => 'Error103']); // HTTP 502
        $this->get($url)->assertJson(['result' => 'Error103']); // connection failure

        $this->assertSame('1', $this->row('hs', 'M1')['stock']);
    }
}
