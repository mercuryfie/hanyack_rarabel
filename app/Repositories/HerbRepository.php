<?php

namespace App\Repositories;

/**
 * Port of CI4 App\Models\Herb_m.
 *
 * PARTIAL: methods are ported together with the controllers that use them.
 * Ported so far: header (Cnt_MyCart_Item), ApiCommonController, ApiDecocController, ApiPharmController.
 */
class HerbRepository extends Repository
{
    public function Cnt_MyCart_Item($cfcode)
    {
        return $this->table('V_CART_INFO')
            ->where('cfcode', $cfcode)
            ->where('is_del', 0)
            ->count();
    }

    public function Cnt_Product_Like($hncode, $cfcode)
    {
        return $this->table('herb_medicine_like')
            ->where('fk_hncode', $hncode)
            ->where('cfcode', $cfcode)
            ->count();
    }

    /**
     * Batch version of Cnt_Product_Like for list endpoints (one query instead of one per row).
     * Returns [hn_code => like count]; codes without likes are absent (treat as 0).
     */
    public function Cnt_Product_Like_Map(array $hncodes, $cfcode): array
    {
        if (empty($hncodes)) {
            return [];
        }

        return $this->table('herb_medicine_like')
            ->selectRaw('fk_hncode, COUNT(*) AS cnt')
            ->whereIn('fk_hncode', array_values(array_unique($hncodes)))
            ->where('cfcode', $cfcode)
            ->groupBy('fk_hncode')
            ->pluck('cnt', 'fk_hncode')
            ->map(fn ($c) => (int) $c)
            ->all();
    }

    public function Load_Herb_ListAll($params, $fields = ['ALL'])
    {
        $builder = $this->table('v_pharm_medicine')
            ->selectRaw(fn_Make_Fields($fields))
            ->where('hn_isok', 100);
        if (! empty($params['skey'])) {
            $builder->where('hn_name', 'like', '%' . $params['skey'] . '%');
        }

        return $this->rows(
            $builder->orderBy('sn', 'DESC')
                ->limit($params['pcnt'])
                ->offset(($params['page'] - 1) * $params['pcnt'])
        );
    }

    public function Cnt_Herb_CountAll($params)
    {
        $builder = $this->table('v_pharm_medicine')->where('hn_isok', 100);
        if (! empty($params['skey'])) {
            $builder->where('hn_name', 'like', '%' . $params['skey'] . '%');
        }
        return $builder->count();
    }

    public function Load_Herb_MainAll($fields = ['ALL'])
    {
        return $this->rows(
            $this->table('herb_medicine_event as a')
                ->selectRaw(fn_Make_Fields($fields))
                ->join('v_pharm_medicine as b', 'a.fk_hncode', '=', 'b.hn_code')
                ->where('b.hn_isok', 100)
        );
    }

    /* ---------------- likes ---------------- */

    public function Insert_Product_Like($param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_medicine_like')->insertGetId($param));
    }

    public function Delete_Product_Like($param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_medicine_like')
            ->where('fk_hncode', $param['fk_hncode'])
            ->where('cfcode', $param['cfcode'])
            ->where('ptype', 1)
            ->delete());
    }

    /* ---------------- order status (ApiController) ---------------- */

    /** CI4 updates the VIEW v_order_goods_info (MySQL allows it for a single-table update). */
    public function Update_Order_Step3($sn, $step)
    {
        return $this->db()->transaction(fn () => $this->table('v_order_goods_info')
            ->where('sn', $sn)
            ->update(['gd_status' => $step, 'gd_delicomplete' => date('Y-m-d H:i:s')]));
    }

    /* ---------------- product <-> decoc medicine matching (ApiController) ---------------- */

    public function Load_Medicine_info($hncode, $fields = ['ALL'])
    {
        return $this->rows($this->table('v_pharm_medicine')->selectRaw(fn_Make_Fields($fields))->where('hn_code', $hncode));
    }

    public function Load_Product_mdMedi2($mdMedi, $nation, $notin, $fields = ['ALL'])
    {
        $b = $this->table('v_product_info_all')->selectRaw(fn_Make_Fields($fields))
            ->where('fk_medicode', $mdMedi)->where('n_key', $nation);
        if (fn_ArrayCnt($notin) > 0) {
            $b->whereNotIn('hn_code', $notin);
        }
        return $this->rows($b->where('hn_isok', 100)->orderByDesc('sn'));
    }

    public function Load_Product_Match1($mm_medicine, $chcode, $fields = ['ALL'])
    {
        $f = fn_Make_Fields($fields);
        return $this->select("SELECT {$f} from herb_Product_Match a,v_product_info_all b WHERE a.fk_Hncode=b.hn_code and a.fk_cfcode=:CFCODE: and a.mm_medicine=:MDMEDI: order by a.sn desc", ['CFCODE' => $chcode, 'MDMEDI' => $mm_medicine]);
    }

    /** COUNT as a string (CI4 $row->Cnt from MySQL), 0 if no row. */
    public function Cnt_Product_Match($mdmedi, $chcode, $mm_code)
    {
        $r = $this->select('SELECT COUNT(*) AS Cnt from herb_Product_Match WHERE fk_cfcode = :CFCODE: AND fk_mdMedi = :MDMEDI: AND mm_medicine=:MMMEDI:', ['CFCODE' => $chcode, 'MDMEDI' => $mdmedi, 'MMMEDI' => $mm_code]);
        return $r ? $r[0]['Cnt'] : 0;
    }

    public function Cnt_Product_Match2($hncode, $chcode)
    {
        $r = $this->select('SELECT COUNT(*) AS Cnt from herb_Product_Match WHERE fk_cfcode = :CFCODE: AND fk_hncode=:HNCODE:', ['CFCODE' => $chcode, 'HNCODE' => $hncode]);
        return $r ? $r[0]['Cnt'] : 0;
    }

    public function Load_Product_MatchedForPharm($hncode, $cfCode, $fields = ['ALL'])
    {
        return $this->rows($this->table('herb_Product_Match')->selectRaw(fn_Make_Fields($fields))->where('fk_hncode', $hncode)->where('fk_cfcode', $cfCode));
    }

    public function Insert_Product_Matches($param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_product_match')->insert($param) ? count($param) : 0);
    }

    public function Delete_Product_Matches($chcode, $mdMedi, $sn)
    {
        return $this->db()->transaction(fn () => $this->table('herb_product_match')->whereIn('sn', (array) $sn)->where('fk_cfcode', $chcode)->where('fk_mdMedi', $mdMedi)->delete());
    }

    public function Delete_Product_Matches2($chcode, $sn)
    {
        return $this->db()->transaction(fn () => $this->table('herb_product_match')->whereIn('sn', (array) $sn)->where('fk_cfcode', $chcode)->delete());
    }

    public function Insert_Product_Match($param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_product_match')->insertGetId($param));
    }

    public function Update_Product_Info($hncode, $param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_product')->where('hn_code', $hncode)->update($param));
    }

    public function Update_Product_Match($fk_mmsn, $param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_product_match')->where('sn', $fk_mmsn)->update($param));
    }

    public function Decoc_Match_Load($micode, $mmcode, $fields = ['ALL'])
    {
        return $this->rows($this->table('herb_product_match')->selectRaw(fn_Make_Fields($fields))->where('fk_micode', $micode)->where('mm_medicine', $mmcode));
    }

    /* ---------------- product approval / events / files (ApiController) ---------------- */

    public function Load_Product_Like($hnname, $fields = ['ALL'])
    {
        $f = fn_Make_Fields($fields);
        return $this->select("SELECT {$f} from v_product_info_all a WHERE a.hn_name LIKE :HNNAME: and hn_isok=100", ['HNNAME' => "%{$hnname}%"]);
    }

    public function Update_Product_Info_Wherein($in_hncode, $param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_product')->whereIn('hn_code', $in_hncode)->update($param));
    }

    public function Insert_Reject_Data($param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_product_reject')->insertGetId($param));
    }

    public function Load_ProductEvent($fk_hncode, $fields = ['ALL'])
    {
        $f = fn_Make_Fields($fields);
        return $this->select("SELECT {$f} FROM herb_product_event a , herb_product b WHERE a.fk_hncode = b.hn_code AND a.fk_hncode = :FK_HNCODE:", ['FK_HNCODE' => $fk_hncode]);
    }

    public function Load_ProductEvent_Only($hncode, $typ, $fields = ['ALL'])
    {
        return $this->rows($this->table('herb_product_event')->selectRaw(fn_Make_Fields($fields))->where('fk_hncode', $hncode)->where('f_type', $typ));
    }

    public function Insert_ProductEvent($param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_product_event')->insertGetId($param));
    }

    public function Insert_Attach_File($param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_Product_file')->insertGetId($param));
    }

    /** Soft-delete the other files of the same type (all but $sn). */
    public function Update_Product_File2($hncode, $typ, $sn, $param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_product_file')
            ->where('fk_fncode', $hncode)->where('typ', $typ)->where('sn', '<>', $sn)->update($param));
    }

    /* ---------------- smart order lists (ApiController) ---------------- */

    /** Products on sale joined with their prices. No LIMIT when offset == '' (CI4: search mode). */
    public function Load_Product_Page_Sale($param, $fields = ['ALL'])
    {
        [$where, $binds] = $this->productSaleWhere($param);
        $sql = 'SELECT ' . fn_Make_Fields($fields) . ' FROM v_product_info_all a, herb_product_price b WHERE a.hn_code = b.fk_hncode and a.hn_isSell=1 and a.hn_isok=100 ' . $where . 'order by a.hn_code DESC ';
        if ($param['offset'] != '') {
            $sql .= 'LIMIT ? OFFSET ?';
            array_push($binds, (int) $param['limit'], (int) $param['offset']);
        }
        return $this->db()->select($sql, $binds);
    }

    public function Cnt_Product_Page_Sale($param)
    {
        [$where, $binds] = $this->productSaleWhere($param);
        $r = $this->db()->select('SELECT COUNT(*) AS Cnt FROM v_product_info_all a, herb_product_price b WHERE a.hn_code = b.fk_hncode and a.hn_isSell=1 and a.hn_isok=100 ' . $where, $binds);
        return $r ? $r[0]['Cnt'] : 0;
    }

    private function productSaleWhere(array $param): array
    {
        $where = '';
        $binds = [];
        if ($param['ptyp'] == 1 || $param['ptyp'] == 2) {
            $where .= 'and b.hn_method=? ';
            $binds[] = $param['ptyp'];
        }
        if ($param['micode'] != '') {
            $where .= 'and a.fk_micode=? ';
            $binds[] = $param['micode'];
        }
        if ($param['skey'] != '') {
            $where .= 'and a.hn_name like ? ';
            $binds[] = "%{$param['skey']}%";
        }
        return [$where, $binds];
    }

    public function GetMyDecocPharmList($params, $fields = ['ALL'])
    {
        $b = $this->decocPharmListQuery($params)->selectRaw(fn_Make_Fields($fields));
        if ($params['sort_sell'] == '1') {
            $b->orderByDesc('SellCnt');
        }
        return $this->rows($b->limit((int) $params['limit'])->offset((int) $params['offset']));
    }

    public function GetMyDecocPharmListCount($params)
    {
        return $this->decocPharmListQuery($params)->count();
    }

    private function decocPharmListQuery(array $params)
    {
        $b = $this->table('v_product_info_all');
        if ($params['search_maker'] != '') {
            $b->where('fk_micode', $params['search_maker']);
        }
        if ($params['search_title'] != '') {
            $b->where('hn_name', 'like', '%' . $params['search_title'] . '%');
        }
        if ($params['searh_origin'] == 'kr') {
            $b->where('n_key', 'kr');
        } elseif ($params['searh_origin'] == 'except') {
            $b->where('n_key', '<>', 'kr');
        }
        return $b;
    }

    public function Cnt_Product_MatchedForPharm($hncode)
    {
        $r = $this->select('SELECT COUNT(*) AS Cnt FROM herb_Product_Match WHERE fk_hncode = :HNCODE:', ['HNCODE' => $hncode]);
        return $r ? $r[0]['Cnt'] : 0;
    }

    public function Load_Product_File_Code($hncode, $fields = ['ALL'])
    {
        return $this->rows($this->table('herb_Product_file')->selectRaw(fn_Make_Fields($fields))->where('fk_fncode', $hncode)->where('isDel', 0));
    }

    /* ---------------- products ---------------- */

    public function Load_Product_Code($hncode, $fields = ['ALL'])
    {
        return $this->rows($this->table('v_product_info_all')->selectRaw(fn_Make_Fields($fields))->where('hn_code', $hncode));
    }

    public function Load_Product_Price($hncode, $fields = ['ALL'])
    {
        return $this->rows($this->table('herb_product_price')->selectRaw(fn_Make_Fields($fields))
            ->where('fk_hncode', $hncode)->where('hn_isDel', 0)->orderBy('hn_method'));
    }

    /* ---------------- master 전체 약재 목록 (Mypage/herbList, Livewire HerbListMaster) ---------------- */

    /**
     * Not from CI4 (there Api/Load_herbList was a 404, §6-22). Joins herb_product to its option
     * tables directly instead of v_product_info_all, which is missing on the dev DB (§6-30).
     * Left joins so a product with an unknown option still shows.
     */
    public function Load_Product_ListMaster(array $params): array
    {
        return $this->rows($this->productListMasterQuery($params)
            ->select(['p.sn', 'p.hn_code', 'p.hn_name', 'p.fk_mdname', 'p.hn_isok', 'p.hn_isSell',
                'c.mi_name', 'n.n_value', 't1.t1_value', 't2.t2_value', 'w.w_name'])
            ->orderByDesc('p.sn')
            ->limit((int) $params['limit'])
            ->offset((int) ($params['offset'] ?? 0)));
    }

    public function Cnt_Product_ListMaster(array $params): int
    {
        return $this->productListMasterQuery($params)->count();
    }

    private function productListMasterQuery(array $params)
    {
        $b = $this->table('herb_product as p')
            ->leftJoin('herb_company as c', 'c.mi_code', '=', 'p.fk_micode')
            ->leftJoin('herb_option_nation as n', 'n.n_key', '=', 'p.fk_ncode')
            ->leftJoin('herb_option_type1 as t1', 't1.t1_code', '=', 'p.fk_t1code')
            ->leftJoin('herb_option_type2 as t2', 't2.t2_code', '=', 'p.fk_t2code')
            ->leftJoin('herb_option_weight as w', 'w.w_code', '=', 'p.fk_wcode');
        if (($params['skey'] ?? '') !== '') {
            $b->where('p.hn_name', 'like', '%' . $params['skey'] . '%');
        }
        return $b;
    }

    /** herb_product_price rows (not deleted) of many products, ordered like Load_Product_Price. */
    public function Load_Product_Price_In(array $hncodes): array
    {
        if ($hncodes === []) {
            return [];
        }
        return $this->rows($this->table('herb_product_price')
            ->select(['fk_hncode', 'hn_method', 'hn_gPrice', 'hn_pPrice', 'hn_period'])
            ->whereIn('fk_hncode', $hncodes)->where('hn_isDel', 0)
            ->orderBy('fk_hncode')->orderBy('hn_method'));
    }

    /** herb_Product_file rows (not deleted) of many products, like Load_Product_File_Code. */
    public function Load_Product_File_In(array $hncodes): array
    {
        if ($hncodes === []) {
            return [];
        }
        return $this->rows($this->table('herb_Product_file')
            ->select(['fk_fncode', 'typ', 'fname'])
            ->whereIn('fk_fncode', $hncodes)->where('isDel', 0));
    }

    /** CI4 insertBatch — accepts one row (assoc array) or a list of rows. Returns rows inserted. */
    public function Insert_Order_Goods2($param)
    {
        $rows = array_is_list($param) ? $param : [$param];
        return $this->db()->transaction(fn () => $this->table('herb_order_goods')->insert($rows) ? count($rows) : 0);
    }

    /* ---------------- delivery addresses (herb_company_address) ---------------- */

    public function Load_DelInfo($param, $fields = ['ALL'])
    {
        return $this->rows($this->table('herb_company_address')->selectRaw(fn_Make_Fields($fields))
            ->where('fk_micode', $param['fk_micode'])->orderByDesc('isDefault')->orderByDesc('sn'));
    }

    public function Load_DelInfo_Sn($param, $fields = ['ALL'])
    {
        return $this->rows($this->table('herb_company_address')->selectRaw(fn_Make_Fields($fields))->where('sn', $param['sn']));
    }

    public function Update_DeliInfo_SetAllAsZero($mi_code, $isZero)
    {
        return $this->db()->transaction(fn () => $this->table('herb_company_address')
            ->where('fk_micode', $mi_code)->where('isDefault', 1)->update(['isDefault' => $isZero]));
    }

    public function Update_DelInfo($param)
    {
        $set = array_intersect_key($param, array_flip(['fk_micode', 'mi_zip', 'mi_Address1', 'mi_Address2', 'mi_name', 'mi_tel', 'isDefault']));
        return $this->db()->transaction(fn () => $this->table('herb_company_address')->where('sn', $param['sn'])->update($set));
    }

    public function Insert_DelInfo($param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_company_address')->insertGetId($param));
    }

    public function Delete_DelInfo($sn)
    {
        return $this->db()->transaction(fn () => $this->table('herb_company_address')->where('sn', $sn)->delete());
    }

    public function Load_Product_Sn($sn, $fields = ['ALL'])
    {
        return $this->rows($this->table('v_product_info_all')->selectRaw(fn_Make_Fields($fields))->where('sn', $sn));
    }

    public function Update_Product_Info_Sn($sn, $param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_product')->where('sn', $sn)->update($param));
    }

    public function Load_Pharm_Info($hncode, $fields = ['ALL'])
    {
        return $this->rows(
            $this->table('v_pharm_medicine')->selectRaw(fn_Make_Fields($fields))->where('hn_code', $hncode)
        );
    }

    /** Number of cheaper offers for the same medicine (CI4 raw SQL kept). */
    public function Load_LowPrice($medicode, $price, $ptype)
    {
        $rows = $this->select(
            'SELECT COUNT(*) AS Cnt FROM herb_product_price WHERE fk_medicode = :MEDICODE: AND hn_gPrice < :PRICE: AND hn_method = :PTYPE:',
            ['MEDICODE' => $medicode, 'PRICE' => $price, 'PTYPE' => $ptype]
        );
        return $rows[0]['Cnt'] ?? 0;
    }

    /* ---------------- cart ---------------- */

    public function distinct_Cart($cfcode)
    {
        return $this->rows(
            $this->table('V_CART_INFO')->distinct()->select('fk_macode as maker')
                ->where('cfcode', $cfcode)->where('is_del', 0)
        );
    }

    public function Load_Cart_InfoByMaker($cfcode, $macode, $fields = ['ALL'])
    {
        return $this->rows(
            $this->table('v_cart_info')->selectRaw(fn_Make_Fields($fields))
                ->where('cfcode', $cfcode)->where('fk_macode', $macode)->where('is_del', 0)
        );
    }

    public function Load_Cart_InfoByHncode($cfcode, $hncode, $fields = ['ALL'])
    {
        return $this->rows(
            $this->table('v_cart_info')->selectRaw(fn_Make_Fields($fields))
                ->where('cfcode', $cfcode)->where('fk_hncode', $hncode)->where('is_del', 0)
        );
    }

    public function Insert_Cart($param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_cart')->insertGetId($param));
    }

    public function Update_Cart($sn, $param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_cart')->where('sn', $sn)->update($param));
    }

    /** Soft delete (is_del = 1). Returns affected rows. */
    public function Delete_Cart($sn)
    {
        return $this->db()->transaction(fn () => $this->table('herb_cart')->where('sn', $sn)->update(['is_del' => 1]));
    }

    /* ---------------- orders ---------------- */

    public function Insert_Order_Single_Goods($param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_order_goods')->insertGetId($param));
    }

    public function Insert_Order($param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_order')->insertGetId($param));
    }

    /* ---------------- decoction-room medicines & matching ---------------- */

    /** $cfcode: when given, only that decoction room's row is updated (ownership check). */
    public function Update_Decoc_Medicine_Info($sn, $datas, $cfcode = null)
    {
        return $this->db()->transaction(fn () => $this->table('herb_medicine_decoc')
            ->where('sn', $sn)
            ->when($cfcode !== null, fn ($q) => $q->where('cfcode', $cfcode))
            ->update($datas));
    }

    /* ---- djmedi stock sync (ApiDjmediController) ---- */

    /** Returns affected rows (CI4: affectedRows(), no transaction). */
    public function Update_Medicine_Stock($cfcode, $mm_medicine, $params)
    {
        return $this->table('herb_medicine_decoc')
            ->where(['cfcode' => $cfcode, 'mm_medicine' => $mm_medicine])
            ->update($params);
    }

    public function Chk_Medicine_Info($cfcode, $mm_medicine)
    {
        return $this->table('herb_medicine_decoc')
            ->where('cfcode', $cfcode)
            ->where('mm_medicine', $mm_medicine)
            ->count();
    }

    public function Insert_Medicine_Info($param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_medicine_decoc')->insertGetId($param));
    }

    public function Load_Decoc_Match_Product($cfcode, $mm_medicine, $fields = ['ALL'])
    {
        return $this->rows(
            $this->table('herb_medicine_decoc_match as a')
                ->selectRaw(fn_Make_Fields($fields))
                ->join('herb_medicine_decoc as b', function ($j) {
                    $j->on('a.mm_medicine', '=', 'b.mm_medicine')->on('a.cfcode', '=', 'b.cfcode');
                })
                ->join('v_pharm_medicine as c', 'a.fk_hncode', '=', 'c.hn_code')
                ->where('a.cfcode', $cfcode)
                ->where('a.mm_medicine', $mm_medicine)
                ->orderBy('price', 'ASC')
        );
    }

    public function Insert_Medicine_Decoc_Match($data)
    {
        return $this->db()->transaction(fn () => $this->table('herb_medicine_decoc_match')->insert($data) ? 1 : 0);
    }

    public function Count_Medicine_Decoc_Match($cfcode, $Matchsn)
    {
        return $this->table('herb_medicine_decoc_match')->where('cfcode', $cfcode)->where('sn', $Matchsn)->count();
    }

    public function Count_Medicine_Decoc_Match2($cfcode, $hncode)
    {
        return $this->table('herb_medicine_decoc_match')->where('cfcode', $cfcode)->where('fk_hncode', $hncode)->count();
    }

    public function Count_Medicine_Decoc_Match3($cfcode, $mm_medicine)
    {
        return $this->table('herb_medicine_decoc_match')
            ->where('cfcode', $cfcode)->where('mm_medicine', $mm_medicine)
            ->where('is_del', 0)->where('is_use', 1)
            ->count();
    }

    /** Hard delete, like CI4. */
    public function Delete_Medicine_Decoc_Match($cfcode, $Matchsn)
    {
        return $this->db()->transaction(fn () => $this->table('herb_medicine_decoc_match')
            ->where('cfcode', $cfcode)->where('sn', $Matchsn)->delete());
    }

    /** Products of this medicine that this decoction room has not matched yet. */
    public function Load_Madicine_Decoc_Matching($cfcode, $medicode, $fields = ['ALL'])
    {
        return $this->rows(
            $this->table('v_pharm_medicine as a')
                ->selectRaw(fn_Make_Fields($fields))
                ->where('a.fk_medicode', $medicode)
                ->where('a.is_del', 0)
                ->whereRaw('(SELECT COUNT(*) FROM herb_medicine_decoc_match WHERE cfcode = ? AND fk_hncode = a.hn_code) <= 0', [$cfcode])
        );
    }

    public function Load_Medicine_Decoc_Matched($cfcode, $mmcode, $fields = ['ALL'])
    {
        return $this->rows(
            $this->table('herb_medicine_decoc_match as a')
                ->selectRaw(fn_Make_Fields($fields))
                ->join('v_pharm_medicine as b', 'a.fk_hncode', '=', 'b.hn_code')
                ->where('a.cfcode', $cfcode)
                ->where('a.mm_medicine', $mmcode)
                ->where('a.is_del', 0)
                ->where('a.is_use', 1)
        );
    }

    public function Cnt_Medicine_Decoc_All($cfcode, $searchStr)
    {
        return $this->decocMedicineQuery($cfcode, $searchStr)->count();
    }

    public function Load_Medicine_Decoc_All($cfcode, $params, $fields = ['ALL'])
    {
        $builder = $this->decocMedicineQuery($cfcode, $params['sStr'] ?? '', 'herb_medicine_decoc as a')
            ->selectRaw(fn_Make_Fields($fields));

        $level = (float) STOCK_LEVEL;
        switch ((int) $params['opt']) {
            case 1:
            case 2:
                $dir = $params['opt'] == 1 ? 'ASC' : 'DESC';
                $builder->orderByRaw('is_manage = 1 DESC')
                    ->orderByRaw("(IFNULL(stock, 0) - (IFNULL(stock_month, 0) * {$level})) {$dir}")
                    ->orderByRaw("(IFNULL(stock + stock_ware, 0) - IFNULL(optimal_stock, 0)) {$dir}");
                break;
            case 3:
                $builder->orderBy('mm_title', 'DESC');
                break;
            case 4:
                $builder->orderBy('mm_title', 'ASC');
                break;
            case 5:
                $builder->orderByRaw('(stock + stock_ware) DESC');
                break;
            case 6:
                $builder->orderByRaw('(stock + stock_ware) ASC');
                break;
            case 7:
                $builder->where('is_manage', 1)->orderByRaw('(stock + stock_ware) DESC');
                break;
            case 8:
                $builder->where('is_manage', 0)->orderByRaw('(stock + stock_ware) DESC');
                break;
        }

        return $this->rows(
            $builder->limit($params['pCnt'])->offset(($params['page'] - 1) * $params['pCnt'])
        );
    }

    private function decocMedicineQuery($cfcode, $searchStr, string $table = 'herb_medicine_decoc')
    {
        $builder = $this->table($table)->where('cfcode', $cfcode);
        if (! empty($searchStr)) {
            $builder->where(fn ($q) => $q->where('mm_title', 'like', "%{$searchStr}%")
                ->orWhere('mm_medicine', 'like', "%{$searchStr}%"));
        }
        return $builder;
    }

    public function Load_option1($medicode, $fields = ['ALL'])
    {
        return $this->rows(
            $this->table('herb_option_type1')
                ->selectRaw(fn_Make_Fields($fields))
                ->where('fk_medicode', $medicode)
                ->where('t1_isuse', 1)
        );
    }

    /* ---------------- ApiPharmController ---------------- */

    public function Load_Medicine_infoByMdcode($params, $fields = ['ALL'])
    {
        return $this->rows($this->table('v_pharm_medicine')->selectRaw(fn_Make_Fields($fields))
            ->where('fk_micode', $params['micode'])->where('fk_mdcode', $params['mdcode']));
    }

    public function Load_Pharm_Medicine_All($params, $fields = ['ALL'])
    {
        $offset = ($params['page'] - 1) * $params['pcnt'];
        return $this->rows($this->pharmMedicineQuery($params)->selectRaw(fn_Make_Fields($fields))
            ->orderBy('sn', 'DESC')->orderBy('is_del', 'DESC')->limit($params['pcnt'])->offset($offset));
    }

    public function Cnt_Pharm_Medicine_All($params)
    {
        return $this->pharmMedicineQuery($params)->count();
    }

    private function pharmMedicineQuery(array $params)
    {
        $b = $this->table('v_pharm_medicine')->where('fk_micode', $params['micode']);
        if (! empty($params['skey'])) {
            $skey = $params['skey'];
            $b->where(fn ($q) => $q->where('hn_code', 'like', "%{$skey}%")->orWhere('hn_name', 'like', "%{$skey}%"));
        }
        return $b;
    }

    public function Search_Medicine_Pharm($skey, $fields = ['ALL'])
    {
        return $this->rows($this->table('v_pharm_medicine')->selectRaw(fn_Make_Fields($fields))
            ->where('hn_name', 'like', "%{$skey}%")->where('is_del', 0));
    }

    /* ---- screen controllers (HerbPharm / Herb / Common) ---- */

    public function Load_option2($fields = ['ALL'])
    {
        return $this->rows($this->table('herb_option_type2')->selectRaw(fn_Make_Fields($fields))->where('t2_isuse', 1));
    }

    public function Load_option3($fields = ['ALL'])
    {
        return $this->rows($this->table('herb_option_weight')->selectRaw(fn_Make_Fields($fields))->where('w_isuse', 1));
    }

    public function Load_option_nation($fields = ['ALL'])
    {
        return $this->rows($this->table('herb_option_nation')->selectRaw(fn_Make_Fields($fields))->where('n_isuse', 1)->orderBy('n_value', 'asc'));
    }

    /** CI4 writes to `herb_Product` (capital P) — kept as-is. Returns the insert id. */
    public function Insert_Product($param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_Product')->insertGetId($param));
    }

    /** CI4 insertBatch -> row count. */
    public function Insert_Product_price($param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_product_price')->insert($param) ? count($param) : 0);
    }

    /** CI4 updates the VIEW v_product_info_all (missing in dev DB, §6-30). */
    public function Update_Product_isSell($fk_mdcode, $hn_code, $hn_isok)
    {
        return $this->db()->transaction(fn () => $this->table('v_product_info_all')
            ->where('fk_mdcode', $fk_mdcode)->where('hn_code', '<>', $hn_code)->update(['hn_isSell' => $hn_isok]));
    }

    public function Update_Product_Price_All($hncode, $param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_product_price')->where('fk_hncode', $hncode)->update($param));
    }

    public function Load_Product_PrdInfo($hncode, $hpcode, $fields = ['ALL'])
    {
        return $this->rows($this->table('v_pharm_medicine as a')->join('herb_company as b', 'a.fk_micode', '=', 'b.mi_code')
            ->selectRaw(fn_Make_Fields($fields))->where('hn_code', $hncode)->where('hp_code', $hpcode));
    }

    public function Load_Medicine_infoByHpcode($hpcode, $fields = ['ALL'])
    {
        return $this->rows($this->table('herb_medicine_pharm_product as a')->selectRaw(fn_Make_Fields($fields))
            ->join('v_pharm_medicine as b', 'a.fk_hncode', '=', 'b.hn_code')
            ->join('herb_company as c', 'b.fk_micode', '=', 'c.mi_code')
            ->where('a.hp_code', $hpcode));
    }

    public function Load_Company_Address($micode, $fields = ['ALL'])
    {
        $f = fn_Make_Fields($fields);
        return $this->select("SELECT {$f} FROM herb_company_address WHERE fk_micode=:FK_MICODE: and isDefault=1 ORDER BY sn DESC limit 1;", ['FK_MICODE' => $micode]);
    }

    public function Load_Decoc_List($my_type, $fields = ['ALL'])
    {
        $f = fn_Make_Fields($fields);
        return $this->select("SELECT {$f} from herb_company WHERE mi_type=:MITYPE: and mi_use='Y'", ['MITYPE' => $my_type]);
    }

    public function Load_Product_Match_info2($cfcode, $hncode, $fields = ['ALL'])
    {
        $f = fn_Make_Fields($fields);
        return $this->select("SELECT {$f} from herb_product_match WHERE fk_hncode=:ID: AND fk_cfcode=:CFCODE:;", ['ID' => $hncode, 'CFCODE' => $cfcode]);
    }
}
