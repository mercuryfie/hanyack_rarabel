<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\ScreenTables;
use Tests\TestCase;

/**
 * HerbDecoc / Order / Herb / Board / Common screen controllers on in-memory SQLite: role gates
 * (CI4 Check_Auth, enforced here), rendered views with the variables CI4 passed, CI4 404 routes,
 * and Board/boardForm_Do (no write). HTML equality with CI4: tools/parity/screen_cases_*.php.
 */
class ScreenControllersTest extends TestCase
{
    use ScreenTables;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createScreenTables();
        Schema::create('herb_company', function ($t) {
            foreach (['mi_code', 'mi_name', 'mi_cfcode', 'mi_type', 'mi_use', 'mi_busiaddr'] as $c) {
                $t->string($c)->nullable();
            }
        });
        Schema::create('herb_company_address', function ($t) {
            $t->increments('sn');
            foreach (['fk_micode', 'mi_address1', 'mi_address2'] as $c) {
                $t->string($c)->nullable();
            }
            $t->integer('isDefault')->default(0);
        });
        Schema::create('han_board_env', function ($t) {
            $t->string('bid');
            $t->string('bname')->nullable();
            $t->integer('isOpen')->default(1);
        });
        Schema::create('herb_option_nation', function ($t) {
            foreach (['n_code', 'n_key', 'n_value'] as $c) {
                $t->string($c)->nullable();
            }
            $t->integer('n_isuse')->default(1);
        });
        DB::table('herb_company')->insert([
            ['mi_code' => 'DC1', 'mi_name' => '탕전A', 'mi_cfcode' => 'CF1', 'mi_type' => 'decoc', 'mi_use' => 'Y', 'mi_busiaddr' => '서울|||1층'],
            ['mi_code' => 'PH1', 'mi_name' => '약업사A', 'mi_cfcode' => '', 'mi_type' => 'pharm', 'mi_use' => 'Y', 'mi_busiaddr' => ''],
        ]);
    }

    public function test_roles_are_enforced_per_controller(): void
    {
        foreach (['/Mydecoc/dashBoard', '/Mypage/dashBoard', '/Board/bList', '/Order/Cart', '/pop/popMaching'] as $url) {
            $this->get($url)->assertRedirect('/Member/Login');
        }
        $this->screenUser('pharm', 'PH1')->get('/Mydecoc/orderList')->assertSee("alert(", false);
        $this->screenUser('decoc', 'DC1')->get('/Mypage/orderList')->assertSee("alert(", false);
        $this->screenUser('pharm', 'PH1')->get('/Mydecoc/SmartOrder')->assertSee("alert(", false);
    }

    public function test_ci4_404_routes(): void
    {
        foreach (['/Mydecoc/cancelOrder', '/Mydecoc/claim/exchange', '/Board/board_InqForm', '/Board/burkOrder', '/Mypharm/prodLog'] as $url) {
            $this->screenUser('master', 'DC1')->get($url)->assertNotFound();
        }
    }

    public function test_decoc_and_order_screens(): void
    {
        $as = fn () => $this->screenUser('decoc', 'DC1', 'CF1');
        $as()->get('/Mydecoc')->assertOk()->assertViewIs('web.decoc.dashBoard_View')->assertViewHas('body', []);
        $as()->get('/Mydecoc/orderList')->assertViewHas('body', ['cfcode' => 'CF1', 'pcnt' => 5, 'odcode' => ''])
            ->assertDontSee('id="orderDetailHead"', false);
        // Order detail (was a 404): same screen, filtered to one order.
        $as()->get('/Mydecoc/orderList/OD123')->assertOk()->assertViewIs('web.decoc.orderListDec_View')
            ->assertViewHas('body', ['cfcode' => 'CF1', 'pcnt' => 5, 'odcode' => 'OD123'])
            ->assertSee('data-odcode="OD123"', false)->assertSee('id="orderDetailHead"', false);
        $this->screenUser('decoc', 'DC1', 'CF1')->get('/Mydecoc/orderList/bad%3Cx%3E')->assertNotFound();
        // The unfinished orderDetail screen now forwards to the list / detail.
        $as()->get('/Mydecoc/orderDetail')->assertRedirect('/Mydecoc/orderList');
        $as()->get('/Mydecoc/orderDetail?cd=OD123')->assertRedirect('/Mydecoc/orderList/OD123');
        $as()->get('/Mydecoc/orderDetail?cd=' . urlencode('../x'))->assertRedirect('/Mydecoc/orderList');
        $as()->get('/Mydecoc/herbList')->assertViewHas('body', ['skey' => '', 'page' => 1, 'limit' => 50])->assertViewHas('search');
        $as()->get('/pop/popMaching')->assertViewIs('web.include.pop_Matching_View');
        $as()->get('/Mydecoc/return')->assertOk()->assertContent(''); // CI4: alert lost -> blank
        $as()->get('/Mydecoc/SmartOrder')->assertViewIs('web.decoc.newsmartOrder_View')->assertViewHas('body', ['cfcode' => 'CF1']);

        // Cart: business address fallback, then the default shipping address
        $as()->get('/Order/Cart')->assertViewHas('body', ['address' => '서울 1층'])->assertViewHas('left_menu', []);
        DB::table('herb_company_address')->insert(['fk_micode' => 'DC1', 'mi_address1' => '부산', 'mi_address2' => '2층', 'isDefault' => 1]);
        $as()->get('/Order/Cart')->assertViewHas('body', ['address' => '부산 2층']);
    }

    public function test_master_screens(): void
    {
        $as = fn () => $this->screenUser('master', 'M1');
        $as()->get('/Mypage')->assertOk()->assertViewIs('web.master.dashBoard_View');
        $as()->get('/Mypage/orderList')->assertViewHas('body', [
            'uid' => '7',
            'option1' => "<option value='DC1'>탕전A</option>",
            'option2' => "<option value='PH1'>약업사A</option>",
        ]);
        $as()->get('/Mypage/burkOrderForm')->assertViewHas('body', [
            'uid' => '7', 'd_list' => '<option selected value="0">선택하세요.</option>' . "<option value='DC1'>탕전A</option>",
        ]);
        $as()->get('/Mypage/herbMatch')->assertViewHas('body', fn ($b) => $b['decoc'] === "<option value='CF1'>탕전A</option>" && $b['nation'] === '');
    }

    public function test_board_screens_and_form_do(): void
    {
        $as = fn () => $this->screenUser('pharm', 'PH1');
        $as()->get('/Board/bList?bid=9')->assertContent("<script>console.log( 'PHP_Console: bid check.' );</script>");
        DB::table('han_board_env')->insert(['bid' => '1', 'bname' => '공지']);
        $as()->get('/Board/bList')->assertViewIs('web.common.board_Notice_View')
            ->assertViewHas('body', ['mitype' => 'pharm', 'uid' => '7', 'page' => '1', 'limit' => 15, 'env' => ['bid' => '1', 'bname' => '공지', 'isOpen' => '1']]);

        $as()->post('/Board/boardForm_Do', [])->assertJson(['result' => 'type101', 'code' => '']);
        $as()->post('/Board/boardForm_Do', ['uid' => '7', 'bid' => '1', 'bTitle' => 't', 'bContent' => 'c'])
            ->assertExactJson(['result' => 'type102', 'code' => '', 'msg' => '']); // CI4: undefined NOW() -> 500, nothing written
    }

    public function test_product_screens(): void
    {
        $this->get('/Product/itemDetail')->assertOk()->assertContent('');
        $this->get('/Product/mainHerbList')->assertOk()->assertContent('');
        $this->get('/Product/itemDetail_m')->assertRedirect('/Member/Login');
        $this->screenUser('decoc', 'DC1', 'CF1')->get('/Product/mainHerbList?hd=x')->assertViewIs('web.common.mainHerbList_View')
            ->assertViewHas('body', ['pcnt' => 16, 'option' => "<option value='PH1'>약업사A</option>"]);
    }
}
