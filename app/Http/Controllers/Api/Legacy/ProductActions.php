<?php

namespace App\Http\Controllers\Api\Legacy;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ApiController group F: product info/search, approval (isOk / reject / re-approval),
 * sale on/off, product events, file uploads (product files, CKEditor images).
 * Most product reads use v_product_info_all, which is missing on the dev DB (§6-30).
 */
trait ProductActions
{
    /** Product rows + prices (no login check in CI4). */
    public function Load_Product_Info(): JsonResponse
    {
        $hncode = $this->post('hncode');
        if ($hncode == '') {
            return $this->out('type101', '', 'NotInputParameter');
        }
        $Rs = $this->herbs->Load_Product_Code($hncode);
        if (fn_ArrayCnt($Rs) <= 0) {
            return $this->out('type102', '', 'NotFound');
        }
        return $this->out('ok', ['info' => $Rs, 'price' => $this->LoadPrice($hncode)], 'success');
    }

    /** Approved products by name (no login check in CI4). */
    public function Load_Medicine2(): JsonResponse
    {
        $word = $this->post('name');
        if ($word == '') {
            return $this->out('type101', '', '잘못된 접근입니다. 다시 시도 하여주세요.(Error 101)');
        }
        $Rs = $this->herbs->Load_Product_Like($word);
        if (fn_ArrayCnt($Rs) <= 0) {
            return $this->out('ok', '', '검색된 약재가 없습니다.');
        }
        return $this->out('ok', ['list' => $Rs], 'success');
    }

    /** Master: set hn_isok (hntype) on comma-separated hncodes. Routed as Update_Product_isOk and Update_Product_IsOk. */
    public function Update_Product_IsOk(): JsonResponse
    {
        $user = $this->sessionUser();
        if (! $user) {
            return $this->respond(['result' => 'NoLogin', 'message' => '로그인을 하셔야 합니다.']);
        }
        if ($user['mi_type'] != AUTH_MASTER) {
            return $this->respond(['result' => 'type101', 'message' => '권한이외의 접근입니다.']);
        }
        $hncode = $this->post('hncode');
        $hntype = $this->post('hntype');
        if (empty($hncode) || $hntype == '') {
            return $this->respond(['result' => 'type102', 'message' => '잘못된 접근입니다.']);
        }
        if ($this->herbs->Update_Product_Info_Wherein(explode(',', $hncode), ['hn_isok' => $hntype]) > 0) {
            return $this->respond(['result' => 'ok', 'message' => 'success']);
        }
        return $this->respond(['result' => 'error', 'message' => '적용된 약재가 없습니다.']);
    }

    /** Master: reject a product (hn_isok = 1) + reason row. The two writes now run in one transaction. */
    public function Update_Product_Reject(): JsonResponse
    {
        $user = $this->sessionUser();
        if (! $user) {
            return $this->respond(['result' => 'NoLogin', 'message' => '로그인을 하셔야 합니다.']);
        }
        if ($user['mi_type'] != AUTH_MASTER) {
            return $this->respond(['result' => 'type101', 'message' => '권한이외의 접근입니다.']);
        }
        $post = request()->post();
        if (empty($post)) {
            return $this->respond(['result' => 'type102', 'message' => '잘못된 접근입니다.']);
        }
        $hncode = $post['hncode'];
        $hntype = $post['hntype'];
        $hnmemo = $post['hnmemo'];
        if (fn_ArrayCnt($this->herbs->Load_Product_Code($hncode)) <= 0) {
            return $this->respond(['result' => 'type102', 'message' => '입력하신 약재는 존재하지 않습니다.']);
        }
        [$result, $message] = DB::transaction(function () use ($hncode, $hntype, $hnmemo) {
            if ($this->herbs->Update_Product_Info($hncode, ['hn_isok' => 1]) <= 0) {
                return ['type103', '반려처리에 실패 하였습니다.'];
            }
            if ($this->herbs->Insert_Reject_Data(['fk_hncode' => $hncode, 'hn_type' => $hntype, 'hn_memo' => $hnmemo]) <= 0) {
                return ['type104', '반려 사유 등록에 실패 하였습니다'];
            }
            return ['ok', 'success'];
        });
        return $this->respond(['result' => $result, 'message' => $message]);
    }

    /** Pharm: ask for approval again (hn_isok = 0). No ownership check (CI4). Response key 'data'. */
    public function Re_Approval(): JsonResponse
    {
        $user = $this->sessionUser();
        if (! $user) {
            [$result, $message] = ['NoLogin', '로그인을 하셔야 합니다.'];
        } elseif ($user['mi_type'] != AUTH_PHARM) {
            [$result, $message] = ['type101', '권한이외의 접근입니다.'];
        } elseif (($hncode = $this->post('hncode')) == '') {
            [$result, $message] = ['type102', '잘못된 접근입니다.'];
        } elseif ($this->herbs->Update_Product_Info($hncode, ['hn_isok' => 0]) <= 0) {
            [$result, $message] = ['type104', '반려 사유 등록에 실패 하였습니다'];
        } else {
            [$result, $message] = ['ok', 'success'];
        }
        return $this->respond(['result' => $result, 'data' => '', 'message' => $message]);
    }

    /** Toggle sale: issale 100 -> 0, anything else -> 100 (any role but decoc; no ownership check — CI4). */
    public function Update_Product_isSale(): JsonResponse
    {
        $sn = $this->post('sn');
        $issale = $this->post('issale');
        if ($sn == '' || $issale == '') {
            return $this->out('type101', '', '삭제하실 약재 정보를 확인하여주세요.');
        }
        $user = $this->sessionUser();
        if (! $user) {
            return $this->noLogin();
        }
        if ($user['mi_type'] == AUTH_DECOC) {
            return $this->authFail();
        }
        if (fn_ArrayCnt($this->herbs->Load_Product_Sn($sn)) <= 0) {
            return $this->out('type103', '', '존재하지 않는 약재입니다.');
        }
        $isval = ($issale == 100) ? 0 : 100;
        if ($this->herbs->Update_Product_Info_Sn($sn, ['hn_isok' => $isval]) <= 0) {
            return $this->out('type104', '', '약재정보 수정에 실패하였습니다.');
        }
        return $this->out('ok', ['chk' => $isval], '');
    }

    /** Master: events (인기/추천/신규) of a product. */
    public function Load_ProductEvent(): JsonResponse
    {
        $hncode = $this->post('code');
        if ($hncode == '') {
            return $this->out('error', '', '잘못된 접근입니다.');
        }
        $user = $this->sessionUser();
        if (! $user) {
            return $this->noLogin();
        }
        if ($user['mi_type'] != AUTH_MASTER) {
            return $this->out('AUTH_FAIL', '', '접근 권한이 없습니다.1');
        }
        $Rs = $this->herbs->Load_ProductEvent($hncode, ['a.sn', 'a.fk_hncode', 'a.f_type', 'b.fk_mdname', 'b.hn_name']);
        if (fn_ArrayCnt($Rs) <= 0) {
            return $this->out('ok', '', '');
        }
        $list = array_map(fn ($d) => [
            'sn' => $d['sn'], 'fk_hncode' => $d['fk_hncode'], 'f_type' => $d['f_type'], 'fk_mdname' => $d['fk_mdname'], 'hn_name' => $d['hn_name'],
        ], $Rs);
        return $this->out('ok', ['list' => $list], 'success');
    }

    /** Master: add an event type to a product (etype is not validated — CI4 checks code twice). */
    public function Insert_Product_Event(): JsonResponse
    {
        $hncode = $this->post('code');
        $etype = $this->post('etype');
        if ($hncode == '') {
            return $this->out('error', '', '잘못된 접근입니다.');
        }
        $user = $this->sessionUser();
        if (! $user) {
            return $this->noLogin();
        }
        if ($user['mi_type'] != AUTH_MASTER) {
            return $this->out('type111', '', '권한이외의 접근입니다.');
        }
        $type_str = match (true) {
            $etype == 1 => '인기 약재',
            $etype == 2 => '추천 약재',
            $etype == 3 => '신규 약재',
            default => '',
        };
        if (fn_ArrayCnt($this->herbs->Load_ProductEvent_Only($hncode, $etype)) > 0) {
            return $this->out('error', '', "이미 {$type_str} 로 등록되어 있는 약재입니다.");
        }
        $sn = $this->herbs->Insert_ProductEvent(['fk_hncode' => $hncode, 'f_type' => $etype]);
        return $this->out('ok', ['sn' => $sn], '');
    }

    /* ----------------------------- uploads ----------------------------- */

    /** CI4 wrote under public/ ("././assets/..." with cwd = FCPATH). */
    protected function legacyUploadDir(string $rel): string
    {
        return public_path($rel);
    }

    /**
     * CKEditor image upload (field "upload"). No login check (CI4). Response is CKEditor's
     * {uploaded, fileName, url} / {uploaded: '0', error: {message}}. Nothing is stored in the DB.
     */
    public function Upload_file_editor(): JsonResponse
    {
        $allow = 'jpg,jpeg,gif,png';
        $file = request()->file('upload');
        $fail = fn ($msg) => $this->respond(['uploaded' => '0', 'error' => ['message' => $msg]]);
        if (! $file) {
            return $fail('파일이 선택되지 않았습니다. 다시 시도하여주세요.(Error104)');
        }
        if (! $file->isValid()) {
            return $fail('파일이 선택되지 않았습니다. 다시 시도하여주세요.(Error103)');
        }
        $max = 5242880; // 5M
        $filename = $file->getClientOriginalName();
        $ext = substr($filename, strrpos($filename, '.') + 1);
        if (! in_array($ext, explode(',', $allow))) {
            return $fail('업로드는 [' . $allow . '] 확장자만 가능합니다.');
        }
        if ($file->getSize() >= $max) {
            return $fail('업로드는 [' . fn_Str_File_Sise($max) . '] 까지만 가능합니다.');
        }
        $day = date('Ymd');
        $fileName = Str::random(16);
        try {
            $file->move($this->legacyUploadDir("assets/editor/{$day}"), $fileName . '.' . $ext);
        } catch (\Throwable $e) {
            report($e);
            return $fail('파일 업로드 정보 업데이트에 실패 하였습니다.(Error102)');
        }
        return $this->respond(['uploaded' => '1', 'fileName' => $fileName, 'url' => "/assets/editor/{$day}/{$fileName}.{$ext}"]);
    }

    /**
     * Product file upload (field named by POST "key": attachImg -> assets/product/image,
     * attachFile -> assets/product/data, else assets/upload/Ymd) + herb_Product_file row.
     * method=edit soft-deletes the older files of the same typ. No login check (CI4).
     * For a herb_medicine_pharm code the row goes to herb_medicine_pharm_file instead (older
     * files of the typ always retired — the 약재 수정 screen shows one per typ).
     */
    public function Upload_file(): JsonResponse
    {
        $key = $this->post('key');
        $out = fn ($result, $message) => $this->respond(['result' => $result, 'info' => '', 'message' => $message]);
        if ($key == '') {
            return $out('type101', '잘못된 접근입니다.');
        }
        $allow = (string) request()->post('allow');
        $fn_code = request()->post('hn_code');
        $typ = request()->post('typ');
        $method = request()->post('method');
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
        $dir = match ($key) {
            'attachImg' => 'assets/product/image',
            'attachFile' => 'assets/product/data',
            default => 'assets/upload/' . date('Ymd'),
        };
        $path = Str::random(16) . '.' . $ext;
        try {
            $file->move($this->legacyUploadDir($dir), $path);
        } catch (\Throwable $e) {
            report($e);
            return $out('type105', '파일 업로드 정보 업데이트에 실패 하였습니다.(Error102)');
        }
        // 약재 수정 (herbModifier_View) uploads for a herb_medicine_pharm code (PA...) go to that
        // medicine's file table, which the screen reads; old herb_product codes keep herb_Product_file.
        $pharm = app(\App\Repositories\PharmRepository::class);
        if ($pharm->Exists_Pharm_Medicine($fn_code)) {
            if ($pharm->Replace_Pharm_Medicine_File($fn_code, $typ, $path) <= 0) {
                return $out('type106', '파일 업로드 정보 업데이트에 실패 하였습니다.(Error101)');
            }
            return $out('ok', 'success');
        }
        $insertid = $this->herbs->Insert_Attach_File(['fk_fncode' => $fn_code, 'fname' => $path, 'typ' => $typ]);
        if ($insertid <= 0) {
            return $out('type106', '파일 업로드 정보 업데이트에 실패 하였습니다.(Error101)');
        }
        if ($method == 'edit') {
            $this->herbs->Update_Product_File2($fn_code, $typ, $insertid, ['isDel' => 1]);
        }
        return $out('ok', 'success');
    }
}
