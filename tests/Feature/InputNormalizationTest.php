<?php

namespace Tests\Feature;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Laravel's default input middleware stays on (MIGRATION §2): values are trimmed and ''
 * becomes null — except the legacy login field `passwd`, which CI4 never trimmed.
 */
class InputNormalizationTest extends TestCase
{
    public function test_defaults_apply_but_passwd_is_not_trimmed(): void
    {
        Route::middleware('web')->post('/_test/echo', fn () => response()->json(request()->post()));

        $this->withoutMiddleware(ValidateCsrfToken::class)
            ->post('/_test/echo', ['userid' => ' kim ', 'memo' => '', 'passwd' => ' p w ', 'params' => ['x' => ' a ', 'y' => '']])
            ->assertExactJson(['userid' => 'kim', 'memo' => null, 'passwd' => ' p w ', 'params' => ['x' => 'a', 'y' => null]]);
    }
}
