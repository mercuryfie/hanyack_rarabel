<?php

namespace Tests\Feature;

use App\Livewire\Master\HerbList;
use App\Models\Member;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Livewire 관리자 전체 약재 목록 (Mypage/herbList) on in-memory SQLite.
 * Replaces the screen's call to Api/Load_herbList, which stays a 404 (§6-22).
 */
class HerbListMasterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('herb_product', function ($t) {
            $t->increments('sn');
            foreach (['hn_code', 'hn_name', 'fk_mdname', 'fk_micode', 'fk_ncode', 'fk_t1code', 'fk_t2code', 'fk_wcode', 'hn_isok', 'hn_isSell'] as $c) {
                $t->string($c)->nullable();
            }
        });
        Schema::create('herb_company', fn ($t) => [$t->string('mi_code'), $t->string('mi_name')]);
        Schema::create('herb_option_nation', fn ($t) => [$t->string('n_key'), $t->string('n_value')]);
        Schema::create('herb_option_type1', fn ($t) => [$t->string('t1_code'), $t->string('t1_value')]);
        Schema::create('herb_option_type2', fn ($t) => [$t->string('t2_code'), $t->string('t2_value')]);
        Schema::create('herb_option_weight', fn ($t) => [$t->string('w_code'), $t->string('w_name')]);
        Schema::create('herb_product_price', function ($t) {
            $t->increments('sn');
            foreach (['fk_hncode', 'hn_method', 'hn_gPrice', 'hn_pPrice', 'hn_period'] as $c) {
                $t->string($c)->nullable();
            }
            $t->integer('hn_isDel')->default(0);
        });
        Schema::create('herb_Product_file', function ($t) {
            $t->increments('sn');
            foreach (['fk_fncode', 'typ', 'fname'] as $c) {
                $t->string($c)->nullable();
            }
            $t->integer('isDel')->default(0);
        });

        DB::table('herb_company')->insert(['mi_code' => 'MK1', 'mi_name' => '광명당']);
        DB::table('herb_option_nation')->insert(['n_key' => 'KR', 'n_value' => '국산']);
        DB::table('herb_option_type2')->insert(['t2_code' => '27', 't2_value' => '절편']);
        DB::table('herb_option_weight')->insert(['w_code' => '6', 'w_name' => '600']);
        DB::table('herb_product')->insert([
            ['hn_code' => 'HN1', 'hn_name' => '감초', 'fk_mdname' => '감초', 'fk_micode' => 'MK1', 'fk_ncode' => 'KR', 'fk_t1code' => '0', 'fk_t2code' => '27', 'fk_wcode' => '6', 'hn_isok' => '100', 'hn_isSell' => '1'],
            ['hn_code' => 'HN2', 'hn_name' => '당귀', 'fk_mdname' => '당귀', 'fk_micode' => 'NOPE', 'fk_ncode' => 'XX', 'fk_t1code' => '0', 'fk_t2code' => '0', 'fk_wcode' => '0', 'hn_isok' => '0', 'hn_isSell' => '1'],
            ['hn_code' => 'HN3', 'hn_name' => '<b>황기</b>', 'fk_mdname' => '황기', 'fk_micode' => 'MK1', 'fk_ncode' => 'KR', 'fk_t1code' => '0', 'fk_t2code' => '0', 'fk_wcode' => '6', 'hn_isok' => '1', 'hn_isSell' => '1'],
        ]);
        DB::table('herb_product_price')->insert([
            ['fk_hncode' => 'HN1', 'hn_method' => '1', 'hn_gPrice' => '12000', 'hn_pPrice' => '12000', 'hn_period' => '0', 'hn_isDel' => 0],
            ['fk_hncode' => 'HN1', 'hn_method' => '2', 'hn_gPrice' => '11000', 'hn_pPrice' => '11000', 'hn_period' => '3', 'hn_isDel' => 0],
            ['fk_hncode' => 'HN1', 'hn_method' => '1', 'hn_gPrice' => '99999', 'hn_pPrice' => '99999', 'hn_period' => '0', 'hn_isDel' => 1],
        ]);
        DB::table('herb_Product_file')->insert(['fk_fncode' => 'HN1', 'typ' => '1', 'fname' => 'a.jpg', 'isDel' => 0]);
    }

    private function as(string $role): void
    {
        $m = (new Member())->forceFill(['uid' => '1', 'userid' => 't', 'mi_code' => 'M', 'mi_name' => 'n', 'mi_type' => $role, 'mi_cfcode' => 'CF']);
        $m->exists = true;
        $this->actingAs($m);
    }

    public function test_only_master_can_render_it(): void
    {
        Livewire::test(HerbList::class)->assertStatus(403);

        $this->as('pharm');
        Livewire::test(HerbList::class)->assertStatus(403);
    }

    public function test_lists_products_with_option_names_prices_and_files(): void
    {
        $this->as('master');
        $t = Livewire::test(HerbList::class);

        $t->assertSeeHtml('wire:key="herb-1"')
            ->assertSeeHtml('wire:key="herb-2"')        // unknown company/options still listed (left joins)
            ->assertSeeInOrder(['HN3', 'HN2', 'HN1'])   // newest first
            ->assertSee(['광명당', '국산', '절편', '600'])
            ->assertSee(['12,000원', '3개월', '11,000원'])
            ->assertDontSee('99,999')                   // deleted price row ignored
            ->assertSeeHtml("imageload('a.jpg')")
            ->assertSee(['승인', '미승인', '반려'])
            ->assertSeeHtml('data-id="HN2" data-status="0"')
            ->assertSee('&lt;b&gt;황기&lt;/b&gt;', false);  // names are escaped
    }

    public function test_search_applies_on_submit_and_load_more_grows_the_list(): void
    {
        $this->as('master');
        $t = Livewire::test(HerbList::class);

        $t->set('searchInput', '감')->assertSee('당귀');     // typing alone does not filter
        $t->call('search')->assertSee('감초')->assertDontSee('당귀')->assertSet('skey', '감');
        $t->set('searchInput', '없는약재')->call('search')->assertSee('검색 결과가 없습니다.');

        $t->set('searchInput', '')->call('search');
        DB::table('herb_product')->insert(array_map(fn ($i) => ['hn_code' => "X{$i}", 'hn_name' => "약{$i}", 'hn_isok' => '100'], range(1, HerbList::PER_LOAD)));
        $t->dispatch('herb-list-refresh');
        $this->assertSame(HerbList::PER_LOAD, substr_count($t->html(), 'wire:key="herb-'));
        $t->assertSeeHtml('wire:click="loadMore"');

        $t->call('loadMore');
        $this->assertSame(HerbList::PER_LOAD + 3, substr_count($t->html(), 'wire:key="herb-'));
        $t->assertDontSeeHtml('wire:click="loadMore"');
    }

    public function test_search_key_and_row_count_cannot_be_set_from_the_browser(): void
    {
        $this->as('master');
        $this->expectException(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);
        Livewire::test(HerbList::class)->set('shown', 100000);
    }
}
