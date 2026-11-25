<?php

namespace App\Repositories;

/**
 * Port of CI4 App\Models\Board_m (complete) — han_board, han_board_reply, han_board_file,
 * han_board_env. Used by ApiController (board API) and later BoardController.
 */
class BoardRepository extends Repository
{
    public function Load_Board_Env($bid, $fields = ['ALL'])
    {
        return $this->rows($this->table('han_board_env')->selectRaw(fn_Make_Fields($fields))->where('bid', $bid)->where('isOpen', 1));
    }

    public function Load_Board($bid, $fields = ['ALL'])
    {
        $f = fn_Make_Fields($fields);
        return $this->select("SELECT {$f},(select userid from herb_member where uid=a.uid) as userid FROM han_board a WHERE bid=:BID: and isDel=0 order by bcode DESC", ['BID' => $bid]);
    }

    public function Load_Board_Page($param, $fields = ['ALL'])
    {
        $f = fn_Make_Fields($fields);
        return $this->select(
            "SELECT {$f},(select userid from herb_member where uid=a.uid) as userid FROM han_board a WHERE bid=:BID: and isDel=0 order by bcode DESC LIMIT :LIMIT: OFFSET :OFFSET:",
            ['BID' => $param['bid'], 'LIMIT' => (int) $param['limit'], 'OFFSET' => (int) $param['offset']]
        );
    }

    public function Load_Board_Contents($bcode, $fields = ['ALL'])
    {
        return $this->rows($this->table('han_board')->selectRaw(fn_Make_Fields($fields))->where('bcode', $bcode)->where('isDel', 0));
    }

    public function Load_Board_RContent($bcode, $fields = ['ALL'])
    {
        return $this->rows($this->table('han_board_reply')->selectRaw(fn_Make_Fields($fields))->where('fk_bcode', $bcode)->where('isDel', 0));
    }

    /** CI4 ignores $bcode here (the bind is unused): all live replies. */
    public function Load_Board_Reply($bcode, $fields = ['ALL'])
    {
        return $this->rows($this->table('han_board_reply')->selectRaw(fn_Make_Fields($fields))->where('isDel', 0));
    }

    public function Insert_Board($param)
    {
        return $this->db()->transaction(fn () => $this->table('han_board')->insertGetId($param));
    }

    public function Update_Board($bcode, $param)
    {
        return $this->db()->transaction(fn () => $this->table('han_board')->where('bcode', $bcode)->update($param));
    }

    public function Insert_Board_Reply($param)
    {
        return $this->db()->transaction(fn () => $this->table('han_board_reply')->insertGetId($param));
    }

    public function Update_Board_Reply($bcode, $param)
    {
        return $this->db()->transaction(fn () => $this->table('han_board_reply')->where('fk_bcode', $bcode)->update($param));
    }

    public function Load_Board_Attachment($fk_bcode, $fields = ['ALL'])
    {
        return $this->rows($this->table('han_board_file')->selectRaw(fn_Make_Fields($fields))->where('isDel', 0)->where('fk_bcode', $fk_bcode));
    }

    public function Insert_Board_AttachedImg($param)
    {
        return $this->db()->transaction(fn () => $this->table('han_board_file')->insertGetId($param));
    }

    public function Update_Board_AttachedImg($fk_bcode, $param)
    {
        return $this->db()->transaction(fn () => $this->table('han_board_file')->where('fk_bcode', $fk_bcode)->update($param));
    }

    /** CI4 filters on fk_fncode / typ, which han_board_file does not seem to have (copied from herb_product_file). */
    public function Update_Board_AttachedImg2($bcode, $typ, $param)
    {
        return $this->db()->transaction(fn () => $this->table('han_board_file')->where('fk_fncode', '<>', $bcode)->where('typ', $typ)->update($param));
    }

    public function Update_Board_AttachedFile($fk_bcode, $param)
    {
        return $this->db()->transaction(fn () => $this->table('han_board_file')->where('fk_bcode', $fk_bcode)->update($param));
    }

    /** Soft delete (isDel = 1). */
    public function Delete_bContent($bcode)
    {
        return $this->db()->transaction(fn () => $this->table('han_board')->where('bcode', $bcode)->update(['isDel' => 1]));
    }

    /** CI4 started a transaction it never completed and returned nothing; here: plain update, no return value. */
    public function Del_Attachment($bcode)
    {
        $this->table('han_board_file')->where('fk_bcode', $bcode)->update(['isDel' => 1]);
    }

    public function Del_Reply($bcode)
    {
        return $this->db()->transaction(fn () => $this->table('han_board_reply')->where('fk_bcode', $bcode)->update(['isDel' => 1]));
    }
}
