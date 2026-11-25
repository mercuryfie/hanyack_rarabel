<?php

namespace App\Http\Controllers;

use App\Repositories\BoardRepository;

/**
 * Port of CI4 App\Controllers\BoardController (Board/* screens).
 * CI4 constructor Check_Auth([master, pharm, decoc]) -> route middleware role:master,pharm,decoc
 * (so the CI4 "로그인 세션이 만료되었습니다." branch — an un-returned alert followed by an
 * undefined $uid — is never reached here).
 *
 * Kept 1:1 (§6-37): un-returned fn_Alert -> blank page; missing rows are undefined-offset 500s;
 * an unknown bid with an existing board env is an undefined $view_name 500.
 * Routed in CI4 but no method -> 404: Board/board_InqForm, Board/burkOrder (§6-34).
 * Not routed in CI4, not ported: inquiry_Form (its view does not exist).
 */
class BoardController extends Controller
{
    public function __construct(private BoardRepository $board)
    {
    }

    /** CI4 fn_Console_log() echo — CI4 sends echoed output as the body when the action returns nothing. */
    private const BID_CHECK = "<script>console.log( 'PHP_Console: bid check.' );</script>";

    public function bList()
    {
        $s = $this->GetSessionData();
        $bid = $this->get('bid', '1');
        $page = $this->get('page', '1');
        $mi_type = $s['user']['mi_type'];
        $uid = $s['user']['uid'];

        $env_data = $this->board->Load_Board_Env($bid);
        $view_name = match (true) {
            $bid == 1 => 'web.common.board_Notice_View',
            $bid == 2 => 'web.common.board_Faq_View',
            $bid == 3 => 'web.common.board_Inquiry_View',
            default => null, // CI4: fn_Console_log('bid check.') and $view_name stays undefined
        };
        $echoed = $view_name === null ? self::BID_CHECK : '';

        if (fn_ArrayCnt($env_data) <= 0) {
            return $echoed; // CI4: fn_Alert('존재하지 않는 게시판입니다.') lost -> blank (+ the console echo)
        }
        if ($view_name === null) {
            throw new \ErrorException('Undefined variable $view_name'); // CI4 500
        }
        $body = ['mitype' => $mi_type, 'uid' => $uid, 'page' => $page, 'limit' => 15, 'env' => $env_data[0]];
        return view($view_name, $this->mainData($s, '게시판', ['header'], ['body' => $body]));
    }

    public function boardForm()
    {
        $s = $this->GetSessionData();
        $env_data = $this->board->Load_Board_Env($this->get('bid', '1'));
        if (fn_ArrayCnt($env_data) <= 0) {
            return '';
        }
        $body = ['mitype' => $s['user']['mi_type'], 'uid' => $s['user']['uid'], 'env' => $env_data[0]];
        return view('web.common.board_Form_View', $this->mainData($s, '게시판', ['header'], ['body' => $body]));
    }

    /**
     * editForm / replyForm: post + its attachments + replies (of the LAST row, like CI4's loop).
     * No post: CI4 alerts (lost), then indexes $contents_data[0] -> 500 when the board exists.
     */
    private function contentForm(string $view)
    {
        $s = $this->GetSessionData();
        $bid = $this->get('bid', '1');
        $bcode = $this->get('bcode', '1');
        $env_data = $this->board->Load_Board_Env($bid);
        $contents_data = $this->board->Load_Board_Contents($bcode);
        $att = $reply = null;
        $haveRows = fn_ArrayCnt($contents_data) > 0;
        foreach ($contents_data as $d) {
            $att = $this->board->Load_Board_Attachment($d['bcode']);
            $reply = $this->board->Load_Board_RContent($d['bcode']);
        }
        if (fn_ArrayCnt($env_data) <= 0) {
            return '';
        }
        if (! $haveRows) {
            throw new \ErrorException('Undefined array key 0'); // CI4: $contents_data[0] (+ undefined $reply/$att)
        }
        $body = [
            'mitype' => $s['user']['mi_type'],
            'uid' => $s['user']['uid'],
            'env' => $env_data[0],
            'bContent' => $contents_data[0],
            'reply' => $reply,
            'att' => $att,
        ];
        return view($view, $this->mainData($s, '게시판', ['header'], ['body' => $body]));
    }

    public function editForm()
    {
        return $this->contentForm('web.common.board_editForm_View');
    }

    public function replyForm()
    {
        return $this->contentForm('web.common.board_replyForm_View');
    }

    /** CI4: first post of the board + first reply of fk_bcode; either missing -> undefined offset 500. */
    public function InqForm()
    {
        $s = $this->GetSessionData();
        $bid = $this->get('bid', '1');
        $env_data = $this->board->Load_Board_Env($bid);
        $contents_data = $this->board->Load_Board($bid);
        $reply = $this->board->Load_Board_RContent($this->get('fk_bcode', '1'));
        if (fn_ArrayCnt($env_data) <= 0) {
            return '';
        }
        $body = [
            'env' => $env_data[0],
            'mitype' => $s['user']['mi_type'],
            'uid' => $s['user']['uid'],
            'content' => $contents_data[0],
            'reply' => $reply[0],
        ];
        return view('web.common.board_InqForm_View', $this->mainData($s, '게시판', ['header'], ['body' => $body]));
    }

    /**
     * CI4: calls an undefined global NOW() -> every non-empty POST is a 500 before anything is
     * written (§6-37). Here: the same "nothing written" outcome as the type102 failure answer
     * (§1-2). The working board write is Api/Insert_BContent.
     */
    public function boardForm_Do()
    {
        if (empty(request()->post())) {
            return $this->respond(['result' => 'type101', 'code' => '', 'msg' => '필수 입력값을 확인하여주세요.']);
        }
        return $this->respond(['result' => 'type102', 'code' => '', 'msg' => '']);
    }
}
