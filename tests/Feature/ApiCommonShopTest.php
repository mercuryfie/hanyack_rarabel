<?php

namespace Tests\Feature;

use App\Models\Member;
use Tests\TestCase;

/**
 * Guard branches of the ported ApiCommonController / ApiShopController.
 * None of these reach the database. Data paths are compared against CI4 separately.
 */
class ApiCommonShopTest extends TestCase
{
    private const TOKEN = 'session-token';

    private function member(string $role): Member
    {
        $m = (new Member())->forceFill([
            'uid' => '1', 'userid' => 't', 'grade' => '1', 'name' => 't', 'is_use' => '1',
            'mi_code' => 'MI', 'mi_name' => 'n', 'mi_type' => $role, 'mi_cfcode' => 'CF',
        ]);
        $m->exists = true;
        return $m;
    }

    /** Logged in, CSRF + Bearer = session token, like Fetch_API() sends. */
    private function asUser(string $role = 'pharm', string $bearer = self::TOKEN): static
    {
        return $this->actingAs($this->member($role))
            ->withSession(['_token' => self::TOKEN])
            ->withHeaders(['X-CSRF-TOKEN' => self::TOKEN, 'Authorization' => "Bearer {$bearer}"]);
    }

    public function test_option1_requires_login(): void
    {
        $this->withSession(['_token' => self::TOKEN])
            ->withHeader('X-CSRF-TOKEN', self::TOKEN)
            ->post('/Api/Load_Medicine_Option1', ['params' => ['mdcode' => 'x']])
            ->assertExactJson(['result' => 'NoLogin', 'info' => [], 'message' => '로그인이 필요합니다.']);
    }

    public function test_option1_rejects_wrong_bearer_token(): void
    {
        $this->asUser('pharm', 'stolen')
            ->post('/Api/Load_Medicine_Option1', ['params' => ['mdcode' => 'x']])
            ->assertJson(['result' => 'Error001']);
    }

    public function test_option1_validates_params(): void
    {
        $this->asUser()->post('/Api/Load_Medicine_Option1', [])->assertJson(['result' => 'Error003']);
        $this->asUser()->post('/Api/Load_Medicine_Option1', ['params' => ['other' => 1]])->assertJson(['result' => 'Error004']);
    }

    public function test_herb_info_validates_params_before_calling_external_api(): void
    {
        $this->asUser()->post('/Api/Load_Herb_Info', ['params' => ['word' => 'a']])->assertJson(['result' => 'Error004']);
    }

    public function test_herb_list_all_requires_params(): void
    {
        $this->withSession(['_token' => self::TOKEN])
            ->withHeader('X-CSRF-TOKEN', self::TOKEN)
            ->post('/Api/Load_Herb_ListAll', [])
            ->assertJson(['result' => 'Error001']);
    }

    public function test_shop_rejects_roles_ci4_did_not_allow(): void
    {
        $this->asUser('decoc')->post('/Api/Load_Shop_Medicine', ['params' => ['page' => 1]])
            ->assertJson(['result' => 'Error002', 'message' => '접근권한이 없습니다.']);
    }

    public function test_shop_without_configured_shop_code_returns_error_instead_of_500(): void
    {
        // MAIN_COM_CODE is '' unless .env sets it (CI4 never defined it at all).
        $this->asUser('pharm')->post('/Api/Load_Shop_Medicine', ['params' => ['page' => 1]])
            ->assertOk()
            ->assertJson(['result' => 'Error003']);
    }

    // CSRF (419 without a token) is not testable here: Laravel skips the check while
    // running unit tests. It is covered by real HTTP requests against the dev server.
}
