<?php

namespace App\Repositories;

/** Port of CI4 App\Models\Member_m (complete). */
class MemberRepository extends Repository
{
    public function Load_Company_micode($micode, $fields = ['ALL'])
    {
        return $this->rows(
            $this->table('herb_company')
                ->selectRaw(fn_Make_Fields($fields))
                ->where('mi_code', $micode)
        );
    }

    public function Load_Company_miType($mitype, $fields = ['ALL'])
    {
        return $this->rows(
            $this->table('herb_company')
                ->selectRaw(fn_Make_Fields($fields))
                ->where('mi_type', $mitype)
                ->where('mi_use', 'Y')
        );
    }

    public function Load_Member_Uid($uid, $fields = ['ALL'])
    {
        $sql = 'SELECT ' . fn_Make_Fields($fields) . ' FROM herb_member WHERE uid = :UID:';
        return $this->select($sql, ['UID' => $uid]);
    }

    public function Load_UserID_Info($Param, $fields = ['ALL'])
    {
        $sql = 'SELECT ' . fn_Make_Fields($fields) . ' FROM V_MEMBER_INFO WHERE is_use = :ISUSE: AND userid = :USERID:';
        return $this->select($sql, [
            'USERID' => $Param['userid'],
            'ISUSE' => 1,
        ]);
    }

    /** Uses MySQL PASSWORD() exactly like CI4 (not available on MySQL 8 — see notes). */
    public function Load_UserIDAPWD_Info($Param, $fields = ['ALL'])
    {
        $sql = 'SELECT ' . fn_Make_Fields($fields) . ' FROM V_MEMBER_INFO WHERE is_use = :ISUSE: AND userid = :USERID: AND passwd = PASSWORD(:PWD:)';
        return $this->select($sql, [
            'USERID' => $Param['userid'],
            'PWD' => $Param['passwd'],
            'ISUSE' => 1,
        ]);
    }
}
