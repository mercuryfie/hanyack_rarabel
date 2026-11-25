<?php

namespace App\Http\Controllers\Api\Legacy;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * ApiController group A: board API (notice / inquiry boards, replies, attachments) on
 * BoardRepository (CI4 Board_m). (Api/Update_Edited_RContent is a CI4 404.)
 *
 * Kept 1:1 (MIGRATION §6-33): most actions have no login check and trust the client —
 * Insert_BContent stores uid from POST p_uid, Update_Edited_BContent / Del_bContent_Data only
 * compare POST b_uid with the session uid (not the post's owner). Not logged in, the
 * session-user reads fail like CI4 (500).
 */
trait BoardActions
{
    /** 15 posts per page with first attachment path and replies. Empty board: ok + []. */
    public function Load_Board_List(): JsonResponse
    {
        $user = $this->sessionUser();
        if (! $user) {
            return $this->out('NoLogin', '', 'NOT LOGIN');
        }
        $bid = $this->post('bid', '1');
        $page = $this->post('page', '1');
        $limit = 15;
        $offset = $limit * ($page - 1);
        $labels = [
            1 => [1 => '일반', 2 => '공지', 3 => '서버관련', 4 => '기타'],
            2 => [1 => '시스템오류', 2 => '주문/배송', 3 => '취소/교환/반품', 4 => '기타'],
            3 => [1 => '시스템오류', 2 => '주문/배송', 3 => '취소/교환/반품', 4 => '기타'],
        ];
        $list = [];
        foreach ($this->boards->Load_Board_Page(['bid' => $bid, 'limit' => $limit, 'offset' => $offset]) as $d) {
            // CI4 if/else chain with loose ==: unknown bid -> '기타', known bid + unknown btyp -> ''
            $btyp = '기타';
            foreach ($labels as $bidKey => $names) {
                if ($d['bid'] == $bidKey) {
                    $btyp = '';
                    foreach ($names as $k => $label) {
                        if ($d['btyp'] == $k) {
                            $btyp = $label;
                        }
                    }
                    break;
                }
            }
            $att = $this->boards->Load_Board_Attachment($d['bcode']);
            $fileInfo = (is_array($att) && count($att) > 0) ? $att[0] : null;
            $list[] = [
                'bcode' => $d['bcode'], 'bid' => $d['bid'], 'bTitle' => $d['bTitle'], 'writer' => $d['writer'],
                'uid' => $d['uid'], 'userid' => $d['userid'], 'mitype' => $user['mi_type'], 'btyp' => $btyp,
                'bHit' => $d['bHit'], 'brecom' => $d['brecom'], 'bReply' => $d['bReply'], 'depth' => $d['depth'],
                'bContent' => $d['bContent'], 'isAgree' => $d['isAgree'], 'isFix' => $d['isFix'], 'isDel' => $d['isDel'],
                'regidate' => $d['regidate'], 'update_date' => $d['update_date'],
                'filePath' => $fileInfo ? $fileInfo['path'] . '/' . $fileInfo['fname'] : '',
                'reply' => array_map(fn ($f) => ['fk_bcode' => $f['fk_bcode'], 'rContent' => $f['rContent'], 'regidate' => $f['regidate']],
                    $this->boards->Load_Board_RContent($d['bcode'])),
            ];
        }
        return $this->out('ok', ['page' => ($page + 1), 'limit' => $limit, 'offset' => $offset, 'list' => $list], 'success');
    }

    /** New post. uid comes from POST p_uid (CI4). Response: result, code (bcode), msg. */
    public function Insert_BContent(): JsonResponse
    {
        $post = request()->post();
        if (empty($post)) {
            return $this->respond(['result' => 'type101', 'code' => '', 'msg' => '필수 입력값을 확인하여주세요.']);
        }
        $userid = $this->GetSessionData()['user']['userid']; // not logged in: 500 (CI4)
        $bcode = $this->boards->Insert_Board([
            'uid' => $this->blank($post['p_uid']),
            'writer' => $userid,
            'bid' => $this->blank($post['bid']),
            'btyp' => $this->blank($post['btyp']),
            'bTitle' => $this->blank($post['bTitle']),
            'bContent' => $this->blank($post['bContent']),
            'isDel' => 0,
            'regidate' => date('Y-m-d H:i:s'),
        ]);
        if ($bcode <= 0) {
            return $this->respond(['result' => 'type102', 'code' => '', 'msg' => '']);
        }
        return $this->respond(['result' => 'ok', 'code' => $bcode, 'msg' => 'success']);
    }

    /** Edit a post if POST b_uid == session uid. Empty POST: empty body (CI4 returned nothing). */
    public function Update_Edited_BContent(): Response
    {
        $uid = $this->GetSessionData()['user']['uid']; // not logged in: 500 (CI4)
        $post = request()->post();
        if (empty($post)) {
            return response('', 200);
        }
        if ($uid != $this->post('b_uid')) {
            return $this->respond(['result' => 'type102', 'msg' => '계정 권한을 확인하여주세요.']);
        }
        $cnt = $this->boards->Update_Board($this->post('bcode'), [
            'btyp' => $this->blank($post['btyp']),
            'bTitle' => $this->blank($post['bTitle']),
            'bContent' => $this->blank($post['bContent']),
            'isDel' => 0,
            'update_date' => date('Y-m-d H:i:s'),
        ]);
        if ($cnt <= 0) {
            return $this->respond(['result' => 'type102', 'msg' => 'nothing updated']);
        }
        return $this->respond(['result' => 'ok', 'msg' => 'success']);
    }

    /** Soft-delete a post if POST b_uid == session uid. Empty POST: empty body (CI4). */
    public function Del_bContent_Data(): Response
    {
        $post = request()->post();
        if (empty($post)) {
            return response('', 200);
        }
        $uid = $this->GetSessionData()['user']['uid']; // not logged in: 500 (CI4)
        if ($uid != $this->post('b_uid')) {
            return $this->respond(['result' => 'type102', 'msg' => '계정 권한을 확인하여주세요.']);
        }
        if ($this->boards->Delete_bContent($this->post('bcode')) <= 0) {
            return $this->respond(['result' => 'type102', 'msg' => 'nothing is updated']);
        }
        return $this->respond(['result' => 'ok', 'msg' => 'success']);
    }

    /** Master: reply to a post. Empty POST: empty body (CI4). */
    public function Insert_RContent(): Response
    {
        $user = $this->GetSessionData()['user'];
        $uid = $user['uid']; // not logged in: 500 (CI4)
        $post = request()->post();
        if (empty($post)) {
            return response('', 200);
        }
        if ($user['mi_type'] != AUTH_MASTER) {
            return $this->respond(['result' => 'type102', 'msg' => '계정 권한을 확인하여 주세요.']);
        }
        $sn = $this->boards->Insert_Board_Reply([
            'fk_bcode' => $this->post('bcode'),
            'rContent' => $this->blank($post['rContent']),
            'isDel' => 0,
            'regidate' => date('Y-m-d H:i:s'),
        ]);
        if ($sn <= 0) {
            return $this->respond(['result' => 'type102', 'msg' => 'nothing inserted']);
        }
        return $this->respond(['result' => 'ok', 'msg' => 'success']);
    }

    /**
     * Master: soft-delete the replies of a post. Response: result + message.
     * CI4: a JSON body (or a logged-in non-master) left $result undefined -> 500; kept (abort 500).
     */
    public function del_Reply(): JsonResponse
    {
        if (request()->isJson() || empty(request()->post())) {
            // CI4: empty form POST -> getJSON(); JSON present -> undefined $result (500), else type101
            if (! empty(request()->json()->all())) {
                abort(500);
            }
            return $this->respond(['result' => 'type101', 'message' => '필수 입력값을 확인하여주세요.']);
        }
        $user = $this->sessionUser();
        if (! $user) {
            return $this->respond(['result' => 'NoLogin', 'message' => '로그인을 하셔야 합니다.']);
        }
        if ($user['mi_type'] != 'master') {
            abort(500); // CI4: undefined $result
        }
        if ($this->boards->Del_Reply(request()->post('bcode')) <= 0) {
            return $this->respond(['result' => 'type103', 'message' => 'nothing is replied']);
        }
        return $this->respond(['result' => 'ok', 'message' => 'success']);
    }

    /**
     * Editor image upload (field "imgs"). CI4 bug (§6-33): `if ($file <= 0)` — with a file the
     * object/int comparison raises a notice (500), without one it calls isValid() on null (500),
     * so it never worked. Here both answer the CI4 "else" branch: uploaded 0 / Error104 (§1-2).
     */
    public function Upload_Board_AttachedImg(): JsonResponse
    {
        return $this->respond(['uploaded' => '0', 'error' => ['message' => '파일이 선택되지 않았습니다. 다시 시도하여주세요.(Error104)']]);
    }

    /** Board attachment upload + han_board_file row. Response: result + msg. No login check (CI4). */
    public function Upload_Board_Attachment(): JsonResponse
    {
        return $this->boardAttachment();
    }

    /** Same code as Upload_Board_Attachment in CI4. */
    public function Update_Board_Attachment(): JsonResponse
    {
        return $this->boardAttachment();
    }

    private function boardAttachment(): JsonResponse
    {
        $out = fn ($result, $msg) => $this->respond(['result' => $result, 'msg' => $msg]);
        $key = $this->post('key');
        if ($key == '') {
            return $out('type101', '잘못된 접근입니다.');
        }
        $allow = (string) request()->post('allow');
        $file = request()->file($key);
        if (! $file) {
            return $out('type111', '파일이 선택되지 않았습니다. 다시 시도하여주세요.(Error104)');
        }
        if (! $file->isValid()) {
            return $out('type104', '파일이 선택되지 않았습니다. 다시 시도하여주세요.(Error103)');
        }
        $max = 5242880;
        $filename = $file->getClientOriginalName();
        $ext = substr($filename, strrpos($filename, '.') + 1);
        if (! in_array($ext, explode(',', $allow))) {
            return $out('type102', '업로드는 [' . $allow . '] 확장자만 가능합니다.');
        }
        if ($file->getSize() >= $max) {
            return $out('type103', '업로드는 [' . fn_Str_File_Sise($max) . '] 까지만 가능합니다.');
        }
        $day = date('Ymd');
        $sub = match ($key) {
            'attachedImg' => "assets/board/img/{$day}",
            'files' => "assets/board/file/{$day}",
            default => null,
        };
        if ($sub === null) {
            // CI4: other keys moved the file to assets/board/Ymd, then hit undefined $path2 -> 500 (§6-33).
            // Here: error before writing anything (§1-2).
            return $out('type105', '파일 업로드 정보 업데이트에 실패 하였습니다.(Error102)');
        }
        $path = Str::random(16) . '.' . $ext;
        try {
            $file->move($this->legacyUploadDir($sub), $path);
        } catch (\Throwable $e) {
            report($e);
            return $out('type105', '파일 업로드 정보 업데이트에 실패 하였습니다.(Error102)');
        }
        $cnt = $this->boards->Insert_Board_AttachedImg([
            'fk_bcode' => request()->post('bcode'),
            'fname' => $path,
            'path' => '/' . $sub,
            'f_type' => request()->post('typ'),
        ]);
        if ($cnt <= 0) {
            return $out('type202', 'DBError');
        }
        return $out('ok', 'success');
    }
}
