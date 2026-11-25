<?php

namespace App\Auth;

use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;

/**
 * Eloquent user provider for the existing member data.
 *
 * Passwords in herb_member.passwd are MySQL PASSWORD() hashes, which Laravel's Hash
 * cannot verify, so the check is done by MySQL itself — the same query CI4 ran.
 * Credentials: ['userid' => ..., 'password' => ...]
 */
class LegacyMemberProvider extends EloquentUserProvider
{
    public function retrieveByCredentials(array $credentials)
    {
        if (empty($credentials['userid'])) {
            return null;
        }

        return $this->newModelQuery()
            ->where('userid', $credentials['userid'])
            ->where('is_use', 1)
            ->first();
    }

    public function validateCredentials(Authenticatable $user, array $credentials)
    {
        $password = $credentials['password'] ?? '';
        if ($password === '') {
            return false;
        }

        return DB::table('herb_member')
            ->where('uid', $user->getAuthIdentifier())
            ->whereRaw('passwd = PASSWORD(?)', [$password])
            ->exists();
    }

    /** Never rewrite herb_member.passwd: the CI4 app and MySQL PASSWORD() checks depend on it. */
    public function rehashPasswordIfRequired(Authenticatable $user, array $credentials, bool $force = false)
    {
    }

    /**
     * Remember-me ("자동 로그인"). Needs herb_member.remember_token — see config hanyack.remember_me.
     */
    public function retrieveByToken($identifier, #[\SensitiveParameter] $token)
    {
        if (! config('hanyack.remember_me') || ! $token) {
            return null;
        }

        $stored = DB::table('herb_member')->where('uid', $identifier)->value('remember_token');
        if (! $stored || ! hash_equals($stored, $token)) {
            return null;
        }

        $user = $this->retrieveById($identifier);
        $user?->setRememberToken($stored);
        return $user;
    }

    public function updateRememberToken(Authenticatable $user, #[\SensitiveParameter] $token)
    {
        if (! config('hanyack.remember_me')) {
            return;
        }

        DB::table('herb_member')->where('uid', $user->getAuthIdentifier())->update(['remember_token' => $token]);
        $user->setRememberToken($token);
    }
}
