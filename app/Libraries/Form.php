<?php

namespace App\Libraries;

use App\Repositories\HerbRepository;

/** Port of CI4 App\Libraries\Form — builds the meta/header/left arrays every layout expects. */
class Form
{
    public function fnMake_Meta($data)
    {
        return [
            'title' => $data['h_title'],
            'h_type' => $data['h_type'],
        ];
    }

    public function fnMake_Header($sessionarr, $param = [])
    {
        if ($sessionarr['islogin'] == 'true') {
            $user = $sessionarr['user'];
            $header = [
                'islogin' => 'true',
                'uid' => $user['uid'],
                'userid' => $user['userid'],
                'micode' => $user['mi_code'],
                'mitype' => $user['mi_type'],
                'target' => $this->homeUrl($user['mi_type']),
                'cartCnt' => app(HerbRepository::class)->Cnt_MyCart_Item($user['mi_cf']),
                'token' => $user['token'],
            ];
        } else {
            $header = [
                'islogin' => 'false',
                'uid' => '',
                'userid' => '',
                'micode' => '',
                'mitype' => '',
                'target' => '',
                'cartCnt' => 0,
                'token' => '',
            ];
        }

        $header['h_key'] = fn_ArrayCnt($param) > 0 ? $param['skey'] : '';
        return $header;
    }

    /** CI4 fnMake_CHeader was an exact copy of fnMake_Header. */
    public function fnMake_CHeader($sessionarr, $param = [])
    {
        return $this->fnMake_Header($sessionarr, $param);
    }

    public function fnMake_Search($s_data)
    {
        return '';
    }

    public function fnMake_Left($sessionarr)
    {
        if ($sessionarr['islogin'] == 'true') {
            return [
                'type' => $sessionarr['user']['mi_type'],
                'name' => $sessionarr['user']['mi_name'],
            ];
        }
        return ['type' => '', 'name' => ''];
    }

    private function homeUrl(string $miType): string
    {
        return match ($miType) {
            AUTH_PHARM => URL_PHARM,
            AUTH_DECOC => URL_Decoc,
            AUTH_MASTER => URL_MASTER,
            default => '',
        };
    }
}
