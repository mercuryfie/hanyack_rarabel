<?php

namespace Tests\Feature;

use App\Models\Member;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RequireRoleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['web', 'role:pharm'])->get('/_test/pharm-only', fn () => 'ok');
        Route::middleware(['web', 'role:pharm'])->post('/_test/pharm-api', fn () => response()->json(['result' => 'ok']));
        Route::middleware('web')->post('/_test/check-token', fn () => response()->json(['ok' => Check_Token()]));
        Route::middleware('web')->get('/_test/session-data', fn () => response()->json(app(\App\Services\LoginSession::class)->get()));
    }

    /** An in-memory member (no DB): Auth::user() for the session guard. */
    private function member(string $role): Member
    {
        $member = (new Member())->forceFill([
            'uid' => '1', 'userid' => 'tester', 'grade' => '1', 'name' => 't', 'is_use' => '1',
            'mi_code' => 'MI', 'mi_name' => 'n', 'mi_type' => $role, 'mi_cfcode' => 'CF',
        ]);
        $member->exists = true;
        return $member;
    }

    public function test_guest_page_request_redirects_to_login(): void
    {
        $this->get('/_test/pharm-only')->assertRedirect('/Member/Login');
    }

    public function test_matching_role_passes(): void
    {
        $this->actingAs($this->member('pharm'))
            ->get('/_test/pharm-only')
            ->assertOk()
            ->assertSee('ok');
    }

    public function test_wrong_role_page_request_gets_alert(): void
    {
        $this->actingAs($this->member('decoc'))
            ->get('/_test/pharm-only')
            ->assertOk()
            ->assertSee('접근 권한이 없는 기능입니다', false)
            ->assertDontSee('>ok<', false);
    }

    public function test_wrong_role_api_passes_when_not_enforced(): void
    {
        config(['hanyack.enforce_api_roles' => false]);

        $this->actingAs($this->member('decoc'))
            ->withoutMiddleware(ValidateCsrfToken::class)
            ->postJson('/_test/pharm-api')
            ->assertJson(['result' => 'ok']);
    }

    public function test_wrong_role_api_blocked_when_enforced(): void
    {
        config(['hanyack.enforce_api_roles' => true]);

        $this->actingAs($this->member('decoc'))
            ->withoutMiddleware(ValidateCsrfToken::class)
            ->postJson('/_test/pharm-api')
            ->assertJson(['result' => 'NoAuth']);
    }

    public function test_guest_api_request_passes_through_like_ci4(): void
    {
        // CI4 let unauthenticated AJAX through; the action itself answers {"result":"NoLogin"}.
        $this->withoutMiddleware(ValidateCsrfToken::class)
            ->postJson('/_test/pharm-api')
            ->assertJson(['result' => 'ok']);
    }

    public function test_session_data_keeps_ci4_shape(): void
    {
        $this->actingAs($this->member('pharm'))
            ->withSession(['_token' => 'session-token'])
            ->getJson('/_test/session-data')
            ->assertExactJson([
                'islogin' => true,
                'user' => [
                    'uid' => '1', 'userid' => 'tester', 'grade' => '1', 'name' => 't',
                    'mi_code' => 'MI', 'mi_name' => 'n', 'mi_type' => 'pharm', 'mi_cf' => 'CF',
                    'token' => 'session-token',
                ],
            ]);
    }

    public function test_check_token_accepts_only_this_sessions_token(): void
    {
        $this->actingAs($this->member('pharm'))
            ->withSession(['_token' => 'session-token'])
            ->withoutMiddleware(ValidateCsrfToken::class)
            ->withHeader('Authorization', 'Bearer session-token')
            ->postJson('/_test/check-token')
            ->assertJson(['ok' => true]);

        $this->actingAs($this->member('pharm'))
            ->withSession(['_token' => 'session-token'])
            ->withoutMiddleware(ValidateCsrfToken::class)
            ->withHeader('Authorization', 'Bearer something-else')
            ->postJson('/_test/check-token')
            ->assertJson(['ok' => false]);
    }

    public function test_check_token_fails_for_guest(): void
    {
        $this->withSession(['_token' => 'session-token'])
            ->withoutMiddleware(ValidateCsrfToken::class)
            ->withHeader('Authorization', 'Bearer session-token')
            ->postJson('/_test/check-token')
            ->assertJson(['ok' => false]);
    }
}
