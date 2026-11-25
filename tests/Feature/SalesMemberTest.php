<?php

namespace Tests\Feature;

use App\Livewire\Pharm\SalesMember;
use App\Models\Member;
use App\Repositories\SalesMemberRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/** 약재상 영업사원 관리 (Mypharm/salesMember, Livewire) on in-memory SQLite. */
class SalesMemberTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Mirrors database/sql/herb_pharm_sales_member.sql
        Schema::create('herb_pharm_sales_member', function ($t) {
            $t->increments('uid');
            $t->string('userid', 20)->default('')->unique();
            $t->string('passwd', 50)->default('');
            $t->string('name', 50)->default('');
            $t->string('fk_micode', 20)->default('');
            $t->string('mobile', 15)->default('');
            $t->string('email', 50)->default('');
            $t->string('memo', 256)->default('');
            $t->integer('is_use')->default(1);
            $t->dateTime('indate')->nullable();
            $t->dateTime('update_date')->nullable();
        });
    }

    private function as(string $role, string $micode = 'PH1'): void
    {
        $m = (new Member())->forceFill(['uid' => '1', 'userid' => 't', 'mi_code' => $micode, 'mi_name' => 'n', 'mi_type' => $role, 'mi_cfcode' => 'CF']);
        $m->exists = true;
        $this->actingAs($m);
    }

    private function seedRep(array $over = []): int
    {
        return (int) DB::table('herb_pharm_sales_member')->insertGetId($over + [
            'userid' => 'rep' . mt_rand(1000, 9999), 'passwd' => SalesMemberRepository::passwordHash('pw1234'),
            'name' => '홍길동', 'fk_micode' => 'PH1', 'mobile' => '010-1111-2222', 'email' => '', 'memo' => '',
            'is_use' => 1, 'indate' => '2026-11-01 10:00:00', 'update_date' => '2026-11-01 10:00:00',
        ]);
    }

    public function test_only_pharm_and_master(): void
    {
        Livewire::test(SalesMember::class)->assertStatus(403);
        $this->as('decoc');
        Livewire::test(SalesMember::class)->assertStatus(403);
        $this->as('master');
        Livewire::test(SalesMember::class)->assertOk();
    }

    public function test_password_hash_matches_mysql_password(): void
    {
        // MySQL/MariaDB: SELECT PASSWORD('1234') = '*A4B6157319038724E3560894F7F932C8886EBFCF'
        $this->assertSame('*A4B6157319038724E3560894F7F932C8886EBFCF', SalesMemberRepository::passwordHash('1234'));
    }

    public function test_lists_only_this_company_with_search_and_use_filter(): void
    {
        $this->seedRep(['userid' => 'kim01', 'name' => '김영업', 'mobile' => '010-1234-0001']);
        $this->seedRep(['userid' => 'lee02', 'name' => '이영업', 'is_use' => 0]);
        $this->seedRep(['userid' => 'other1', 'name' => '남의회사', 'fk_micode' => 'OTHER']);
        $this->as('pharm');

        Livewire::test(SalesMember::class)
            ->assertSee(['김영업', '이영업', '총 2명'])->assertDontSee('남의회사')->assertDontSee('pw1234')
            ->set('skey', '1234-0001')->assertSee('김영업')->assertDontSee('이영업')
            ->set('skey', '')->set('useFilter', '0')->assertSee('이영업')->assertDontSee('김영업')
            ->set('useFilter', '1')->assertSee('김영업')->assertDontSee('이영업');
    }

    public function test_register_hashes_password_and_scopes_to_company(): void
    {
        $this->as('pharm');
        Livewire::test(SalesMember::class)
            ->call('create')->assertSet('showForm', true)
            ->set('form.userid', 'park03')->set('form.passwd', 'secret1')->set('form.name', ' 박영업 ')
            ->set('form.mobile', '010-5555-6666')->set('form.email', 'park@example.com')->set('form.memo', '서울 담당')
            ->call('save')
            ->assertHasNoErrors()->assertSet('showForm', false)
            ->assertDispatched('sales-member-alert', message: '영업사원 박영업(park03)을(를) 등록했습니다.')->assertDontSee('등록했습니다.')->assertSee('서울 담당');

        $row = DB::table('herb_pharm_sales_member')->where('userid', 'park03')->first();
        $this->assertSame('PH1', $row['fk_micode']);
        $this->assertSame('박영업', $row['name']);
        $this->assertSame(SalesMemberRepository::passwordHash('secret1'), $row['passwd']);
        $this->assertSame(1, (int) $row['is_use']);
    }

    public function test_register_validation(): void
    {
        $this->seedRep(['userid' => 'taken1', 'fk_micode' => 'OTHER']);
        $this->as('pharm');
        Livewire::test(SalesMember::class)
            ->call('create')
            ->set('form.userid', 'taken1')->set('form.mobile', 'abc')->set('form.email', 'nope')
            ->call('save')
            ->assertHasErrors(['form.userid' => 'unique', 'form.passwd' => 'required', 'form.name' => 'required', 'form.mobile' => 'regex', 'form.email' => 'email'])
            ->assertSee('이미 사용 중인 아이디입니다.')
            ->set('form.userid', 'a b')->call('save')->assertHasErrors(['form.userid' => 'regex']);
        $this->assertSame(1, DB::table('herb_pharm_sales_member')->count());
    }

    public function test_edit_keeps_userid_and_password_unless_given(): void
    {
        $uid = $this->seedRep(['userid' => 'kim01', 'name' => '김영업']);
        $this->as('pharm');
        $t = Livewire::test(SalesMember::class)
            ->call('edit', $uid)->assertSet('editUid', $uid)->assertSet('form.name', '김영업')->assertSet('form.passwd', '')
            ->set('form.userid', 'hacked')->set('form.name', '김수정')->set('form.is_use', false)
            ->call('save')->assertHasNoErrors()->assertDispatched('sales-member-alert', message: '영업사원 김수정 정보를 수정했습니다.');

        $row = DB::table('herb_pharm_sales_member')->where('uid', $uid)->first();
        $this->assertSame(['kim01', '김수정', 0], [$row['userid'], $row['name'], (int) $row['is_use']]);
        $this->assertSame(SalesMemberRepository::passwordHash('pw1234'), $row['passwd']);

        $t->call('edit', $uid)->set('form.passwd', 'newpass')->call('save')->assertHasNoErrors();
        $this->assertSame(SalesMemberRepository::passwordHash('newpass'), DB::table('herb_pharm_sales_member')->where('uid', $uid)->value('passwd'));
    }

    public function test_cannot_touch_another_companys_rep(): void
    {
        $other = $this->seedRep(['userid' => 'other1', 'name' => '남의회사', 'fk_micode' => 'OTHER']);
        $this->as('pharm');
        Livewire::test(SalesMember::class)->call('edit', $other)->assertStatus(404);
        Livewire::test(SalesMember::class)->call('toggleUse', $other)->assertStatus(404);
        $this->assertSame(1, (int) DB::table('herb_pharm_sales_member')->where('uid', $other)->value('is_use'));
    }

    public function test_toggle_use(): void
    {
        $uid = $this->seedRep(['name' => '김영업']);
        $this->as('pharm');
        Livewire::test(SalesMember::class)
            ->assertSee('승인취소')
            ->call('toggleUse', $uid)->assertDispatched('sales-member-alert', message: '영업사원 김영업의 승인을 취소했습니다.')->assertSee('미승인');
        $this->assertSame(0, (int) DB::table('herb_pharm_sales_member')->where('uid', $uid)->value('is_use'));
        Livewire::test(SalesMember::class)->call('toggleUse', $uid)->assertDispatched('sales-member-alert', message: '영업사원 김영업을(를) 승인했습니다.');
        $this->assertSame(1, (int) DB::table('herb_pharm_sales_member')->where('uid', $uid)->value('is_use'));
    }

    public function test_screen_route_and_menu(): void
    {
        Schema::create('V_CART_INFO', function ($t) { // header cart count (see Tests\Concerns\ScreenTables)
            $t->increments('sn');
            $t->string('cfcode')->nullable();
            $t->integer('is_del')->default(0);
        });
        $this->get('/Mypharm/salesMember')->assertRedirect();
        $this->as('pharm');
        $this->get('/Mypharm/salesMember')->assertOk()->assertSeeLivewire(SalesMember::class)
            ->assertSee('go_salesMember()', false)->assertSee('영업사원관리');
        $this->as('decoc');
        // role middleware answers like CI4 Check_Auth: an alert page, not the screen
        $this->get('/Mypharm/salesMember')->assertSee('접근 권한이 없는 기능입니다', false)->assertDontSeeLivewire(SalesMember::class);
    }
}
