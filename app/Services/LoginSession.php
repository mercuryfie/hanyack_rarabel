<?php

namespace App\Services;

use App\Models\Member;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Bridges Laravel Auth to the array shape the ported CI4 code expects from
 * BaseController::GetSessionData():
 *   ['islogin' => bool, 'user' => ['uid', 'userid', 'grade', 'name', 'mi_code',
 *                                   'mi_name', 'mi_type', 'mi_cf', 'token'] | '']
 *
 * The source of truth is Auth::user() (App\Models\Member). New code should use
 * Auth::user() directly; this exists so controllers can be ported without rewrites.
 *
 * 'token' is the session's CSRF token. It fills the hidden #token input that
 * Fetch_API() sends as "Authorization: Bearer", and Check_Token() compares it to the
 * session — replacing CI4's encrypted herb_member.token.
 */
class LoginSession
{
    public function __construct(private Request $request)
    {
    }

    public function get(): array
    {
        /** @var Member|null $member */
        $member = Auth::user();
        if (! $member) {
            return ['user' => '', 'islogin' => false];
        }

        return [
            'user' => [
                'uid' => $member->uid,
                'userid' => $member->userid,
                'grade' => $member->grade,
                'name' => $member->name,
                'mi_code' => $member->mi_code,
                'mi_name' => $member->mi_name,
                'mi_type' => $member->mi_type,
                'mi_cf' => $member->mi_cfcode,
                'token' => $this->request->hasSession() ? $this->request->session()->token() : '',
            ],
            'islogin' => true,
        ];
    }

    public function isLoggedIn(): bool
    {
        return Auth::check();
    }

    public function user(): array
    {
        return $this->isLoggedIn() ? $this->get()['user'] : [];
    }

    public function role(): string
    {
        return (string) (Auth::user()?->mi_type ?? '');
    }
}
