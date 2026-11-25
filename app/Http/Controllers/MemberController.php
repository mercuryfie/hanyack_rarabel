<?php

namespace App\Http\Controllers;

use App\Libraries\Form;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;

/** Port of CI4 App\Controllers\MemberController, using Laravel Auth (session guard). */
class MemberController extends Controller
{
    public function Customer_Login()
    {
        return view('web.common.customer_login_View', $this->loginPageData(MAIN_COM_TITLE));
    }

    public function Login()
    {
        return view('web.common.login_View', $this->loginPageData('로그인'));
    }

    public function Join()
    {
        return view('web.common.join_View', $this->loginPageData('로그인'));
    }

    public function LogOut(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Drop the old CI4 auto-login cookie if the browser still has one.
        return redirect('/')->withCookie(Cookie::forget('dj_Cstr', '/', ROOT_COOKIE_DOMAIN ?: null));
    }

    /**
     * Response contract unchanged for login_Do.js: {"result": "ok"|"type10x", "message": ...}
     */
    public function Login_Do(Request $request)
    {
        $userid = $this->post('userid');
        $pwd = $this->post('passwd');
        $is_keep = $this->post('iskeep', 0) == 1;
        $is_save = $this->post('issave', 0) == 1;

        if ($userid == '' || $pwd == '') {
            return $this->respond(['result' => 'type101', 'message' => '필수항목 입력이 안되어 있습니다. ']);
        }

        // Two steps (not Auth::attempt) to keep CI4's separate "no such id" / "wrong password" messages.
        $provider = Auth::getProvider();
        $credentials = ['userid' => $userid, 'password' => $pwd];

        $member = $provider->retrieveByCredentials($credentials);
        if (! $member) {
            return $this->respond(['result' => 'type102', 'message' => '존재하지 않는 아이디 입니다.']);
        }
        if (! $provider->validateCredentials($member, $credentials)) {
            return $this->respond(['result' => 'type103', 'message' => '입력된 아이디의 비밀번호가 틀렸습니다.']);
        }

        // "자동 로그인" uses Laravel remember-me only when herb_member.remember_token exists.
        Auth::login($member, $is_keep && config('hanyack.remember_me'));
        $request->session()->regenerate();

        $domain = ROOT_COOKIE_DOMAIN ?: null;
        $saveId = $is_save
            ? Cookie::forever(SAVE_ID_COOKIE, $userid, '/', $domain)
            : Cookie::forget(SAVE_ID_COOKIE, '/', $domain);

        return $this->respond(['result' => 'ok', 'message' => 'success'])->withCookie($saveId);
    }

    private function loginPageData(string $title): array
    {
        $prev_url = url()->previous();
        // url()->previous() falls back to the current URL; treat that (and login pages) as "none".
        $rec_url = ($prev_url == '' || $prev_url === url()->current() || stripos($prev_url, 'login') !== false)
            ? ''
            : $prev_url;

        $form = new Form();
        return [
            'meta' => $form->fnMake_Meta(['h_title' => $title, 'h_type' => 1]),
            'header' => $form->fnMake_Header($this->GetSessionData()),
            'main' => [
                'saveid' => (string) request()->cookie(SAVE_ID_COOKIE, ''),
                'rec_url' => $rec_url,
            ],
        ];
    }
}
