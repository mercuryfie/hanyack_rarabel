<?php

namespace App\Http\Middleware;

use App\Services\LoginSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Replaces CI4's `Check_Auth([...])` call in controller constructors.
 *
 * Usage: Route::middleware('role:pharm,decoc')
 *
 * Page requests:
 *   - not logged in  -> redirect to /Member/Login
 *   - wrong role     -> alert + back to /
 * API requests (AJAX / JSON):
 *   - not logged in  -> passed through; the action returns {"result":"NoLogin"} like CI4 did
 *   - wrong role     -> see config('hanyack.enforce_api_roles')
 *
 * Note: in CI4 Check_Auth built a redirect response but never returned it from the
 * constructor, so it had no effect. Page role checks are enforced here for real.
 */
class RequireRole
{
    public function __construct(private LoginSession $login)
    {
    }

    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $isApi = $request->ajax() || $request->isJson() || $request->wantsJson();

        if (! $this->login->isLoggedIn()) {
            if ($isApi) {
                return $next($request);
            }
            return redirect('/Member/Login')->with('msg', '로그인이 필요합니다.');
        }

        $role = $this->login->role();
        if (in_array($role, $roles, true)) {
            return $next($request);
        }

        if (! $isApi) {
            return fn_Alert('접근 권한이 없는 기능입니다. 다시 시도하여주세요', '/');
        }

        if (config('hanyack.enforce_api_roles')) {
            return response()->json([
                'result' => 'NoAuth',
                'info' => '',
                'message' => '접근 권한이 없는 기능입니다.',
            ]);
        }

        Log::warning('API role mismatch (allowed, enforce_api_roles=false)', [
            'path' => $request->path(),
            'role' => $role,
            'allowed' => $roles,
            'uid' => $this->login->user()['uid'] ?? null,
        ]);

        return $next($request);
    }
}
