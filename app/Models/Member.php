<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;

/**
 * Logged-in user for Laravel Auth.
 *
 * Reads from the existing V_MEMBER_INFO view (herb_member JOIN herb_company, mi_use='Y'),
 * so Auth::user() carries mi_code / mi_type / mi_name / mi_cfcode without extra queries.
 * The view is read-only from the app's point of view: writes go to herb_member
 * (see LegacyMemberProvider).
 */
class Member extends Authenticatable
{
    protected $table = 'V_MEMBER_INFO';
    protected $primaryKey = 'uid';
    public $incrementing = false;
    public $timestamps = false;

    protected $hidden = ['passwd', 'token', 'remember_token'];

    /** Password hash column (MySQL PASSWORD() format, verified by LegacyMemberProvider). */
    public function getAuthPasswordName()
    {
        return 'passwd';
    }

    /**
     * The view has no remember_token column. Returning null for the name tells
     * Laravel's guard there is no remember token to read or cycle on logout.
     * LegacyMemberProvider handles remember-me against herb_member when enabled.
     */
    public function getRememberTokenName()
    {
        return config('hanyack.remember_me') ? 'remember_token' : '';
    }

    /**
     * V_MEMBER_INFO has no remember_token, so read it from herb_member when it isn't loaded.
     * Laravel only rotates the stored token on logout when this returns a value, so without
     * the lookup a remember cookie would stay valid in the DB after logging out.
     */
    public function getRememberToken()
    {
        if (! config('hanyack.remember_me')) {
            return null;
        }

        if (! array_key_exists('remember_token', $this->attributes) && $this->exists) {
            $this->attributes['remember_token'] = DB::table('herb_member')
                ->where('uid', $this->getKey())
                ->value('remember_token');
        }

        return $this->attributes['remember_token'] ?? null;
    }

    public function setRememberToken($value)
    {
        if (config('hanyack.remember_me')) {
            $this->attributes['remember_token'] = $value;
        }
    }
}
