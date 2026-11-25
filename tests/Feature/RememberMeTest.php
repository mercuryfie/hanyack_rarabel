<?php

namespace Tests\Feature;

use App\Models\Member;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Remember-me ("자동 로그인") end to end, on an in-memory SQLite copy of
 * herb_member / V_MEMBER_INFO so the shared MySQL DB is never touched.
 */
class RememberMeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Default connection is in-memory SQLite (phpunit.xml + Tests\TestCase guard).
        config(['hanyack.remember_me' => true]);

        Schema::create('herb_member', function ($t) {
            $t->integer('uid')->primary();
            $t->string('userid');
            $t->string('remember_token', 100)->nullable();
        });
        // Stand-in for the view (no remember_token column, like the real one).
        Schema::create('V_MEMBER_INFO', function ($t) {
            $t->integer('uid')->primary();
            $t->string('userid');
            $t->integer('is_use');
            $t->string('mi_type');
            $t->string('mi_cfcode')->nullable();
        });
        DB::table('herb_member')->insert(['uid' => 7, 'userid' => 'tester']);
        DB::table('V_MEMBER_INFO')->insert(['uid' => 7, 'userid' => 'tester', 'is_use' => 1, 'mi_type' => 'pharm']);

        Route::middleware('web')->get('/_test/who', fn () => Auth::id() ?? 'guest');
        Route::middleware('web')->get('/_test/logout', function () {
            Auth::logout();
            return 'out';
        });
    }

    private function recallerCookie(): string
    {
        return Auth::guard()->getRecallerName();
    }

    /** Drop the login from the session so only the remember cookie can authenticate. */
    private function newBrowserSession(): void
    {
        $this->app['session']->flush();
        Auth::forgetGuards();
    }

    public function test_login_with_remember_stores_token_and_restores_session(): void
    {
        Auth::login(Member::find(7), true);
        $token = DB::table('herb_member')->where('uid', 7)->value('remember_token');
        $this->assertNotEmpty($token, 'remember_token written to herb_member');

        // Fresh session, only the remember cookie: user is restored.
        $this->newBrowserSession();
        $this->get('/_test/who')->assertSee('guest');
        $this->withCookie($this->recallerCookie(), '7|' . $token . '|' . Member::find(7)->getAuthPassword())
            ->get('/_test/who')
            ->assertSee('7');
    }

    public function test_wrong_remember_token_is_rejected(): void
    {
        Auth::login(Member::find(7), true);
        $this->newBrowserSession();

        $this->withCookie($this->recallerCookie(), '7|not-the-token|')
            ->get('/_test/who')
            ->assertSee('guest');
    }

    public function test_logout_rotates_token_even_when_user_came_from_the_view(): void
    {
        Auth::login(Member::find(7), true);
        $before = DB::table('herb_member')->where('uid', 7)->value('remember_token');

        // Session-restored user is read from V_MEMBER_INFO (no remember_token attribute).
        $this->newBrowserSession();
        $this->actingAs(Member::find(7))->get('/_test/logout')->assertSee('out');

        $after = DB::table('herb_member')->where('uid', 7)->value('remember_token');
        $this->assertNotEquals($before, $after, 'old remember cookie no longer valid after logout');
    }

    public function test_disabled_flag_never_writes_token(): void
    {
        config(['hanyack.remember_me' => false]);

        Auth::login(Member::find(7), true);
        $this->assertNull(DB::table('herb_member')->where('uid', 7)->value('remember_token'));
    }
}
