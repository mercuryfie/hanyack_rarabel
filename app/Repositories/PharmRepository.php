<?php

namespace App\Repositories;

/**
 * Port of CI4 App\Models\Pharm_m (pharmacy/maker side: products, prices, stock logs,
 * materials, vendors, trade logs). Method names and queries are kept 1:1, including the
 * mixed-case table names (MySQL on the dev/prod server is case-insensitive for them).
 *
 * Known CI4 issues kept as-is (MIGRATION §6): Update_Pharm_Vendor_Info ignores $micode,
 * Cnt/Load_Pharm_Material_LogAll compare skey with === 2/3 (never true for posted strings).
 */
class PharmRepository extends Repository
{
    /* ---------------- products / prices ---------------- */

    /* ---- 약재 수정 (herb_Edit / Herb_Edit_Do / Upload_file) on herb_medicine_pharm ---- */

    /** Files of a pharm medicine (typ 1 = 대표이미지, 2 = 첨부/시험성적서), not deleted, oldest first. */
    public function Load_Pharm_Medicine_File($hncode, $fields = ['ALL'])
    {
        return $this->rows($this->table('herb_medicine_pharm_file')->selectRaw(fn_Make_Fields($fields))
            ->where('fk_fncode', $hncode)->where('is_del', 0)->orderBy('sn'));
    }

    public function Exists_Pharm_Medicine($hncode): bool
    {
        return $hncode !== '' && $hncode !== null && $this->table('herb_medicine_pharm')->where('hn_code', $hncode)->exists();
    }

    /** Updates the medicine row (base table of v_pharm_medicine). Returns affected rows. */
    public function Update_Pharm_Medicine_Info($hncode, array $data): int
    {
        return $this->db()->transaction(fn () => $this->table('herb_medicine_pharm')->where('hn_code', $hncode)->update($data));
    }

    /** New file row, then the older files of the same typ is_del = 1 (like Upload_file method=edit). */
    public function Replace_Pharm_Medicine_File($hncode, $typ, string $fname): int
    {
        return $this->db()->transaction(function () use ($hncode, $typ, $fname) {
            $sn = $this->table('herb_medicine_pharm_file')->insertGetId([
                'fk_fncode' => $hncode, 'fname' => $fname, 'typ' => $typ, 'is_del' => 0, 'regidate' => date('Y-m-d H:i:s'),
            ]);
            $this->table('herb_medicine_pharm_file')->where('fk_fncode', $hncode)->where('typ', $typ)
                ->where('sn', '<>', $sn)->update(['is_del' => 1]);
            return (int) $sn;
        });
    }

    public function Load_Pharm_Medicine_InfoByHncode($hncode, $fields = ['ALL'])
    {
        return $this->rows($this->table('v_pharm_medicine')->selectRaw(fn_Make_Fields($fields))->where('hn_code', $hncode));
    }

    public function Load_Pharm_Medicine_Price($hpcode, $fields = ['ALL'])
    {
        return $this->rows($this->table('herb_medicine_pharm_price')->selectRaw(fn_Make_Fields($fields))->where('fk_hpcode', $hpcode));
    }

    public function Insert_Pharm_Medicine_Price($param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_medicine_pharm_price')->insertGetId($param));
    }

    public function Batch_Pharm_Medicine_Price($hnarr, $params)
    {
        return $this->db()->transaction(fn () => $this->table('herb_medicine_pharm_price')->whereIn('fk_hpcode', $hnarr)->update($params));
    }

    public function Update_Pharm_Medicine_Price($hncode, $params)
    {
        return $this->db()->transaction(fn () => $this->table('herb_medicine_pharm_price')->where('fk_hncode', $hncode)->update($params));
    }

    public function Load_Pharm_Medicine_ProductByHpcode($hpcode, $fields = ['ALL'])
    {
        return $this->rows($this->table('v_Pharm_medicine_product')->selectRaw(fn_Make_Fields($fields))->where('hp_code', $hpcode));
    }

    public function Update_Pharm_Medicine_Product($hncode, $params)
    {
        return $this->db()->transaction(fn () => $this->table('herb_medicine_pharm_product')->where('fk_hncode', $hncode)->update($params));
    }

    public function Insert_Pharm_Medicine_Product($param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_medicine_pharm_product')->insertGetId($param));
    }

    public function Insert_Pharm_Medicine_GPrice($param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_pharm_medicine_price_group')->insertGetId($param));
    }

    public function Delete_Pharm_Medicine_GPrice($micode, $nowseq)
    {
        return $this->db()->transaction(fn () => $this->table('herb_pharm_medicine_price_group')
            ->where('fk_micode', $micode)->where('seq', '!=', $nowseq)->update(['is_del' => 1]));
    }

    public function Load_Pharm_Medicine_GPrice($micode, $fields = ['ALL'])
    {
        return $this->rows($this->table('herb_pharm_medicine_price_group')->selectRaw(fn_Make_Fields($fields))
            ->where('fk_micode', $micode)->where('is_del', 0)->limit(1)->orderBy('seq', 'DESC'));
    }

    public function Load_Pharm_Medicine_ProductByHncode($hncode, $fields = ['ALL'])
    {
        return $this->rows($this->table('v_Pharm_medicine_product')->selectRaw(fn_Make_Fields($fields))
            ->where('fk_hncode', $hncode)->orderBy('sn', 'DESC'));
    }

    /* ---------------- trade logs ---------------- */

    public function Cnt_Pharm_TradeMaterial_LogAll($params)
    {
        return $this->tradeMaterialQuery($params)->count();
    }

    public function Load_Pharm_TradeMaterial_LogAll($params, $fields = ['ALL'])
    {
        return $this->rows($this->paged($this->tradeMaterialQuery($params)->selectRaw(fn_Make_Fields($fields))->orderBy('seq', 'DESC'), $params));
    }

    public function Cnt_Pharm_TradeMedicine_LogAll($params)
    {
        return $this->tradeMedicineQuery($params)->count();
    }

    public function Load_Pharm_TradeMedicine_LogAll($params, $fields = ['ALL'])
    {
        return $this->rows($this->paged($this->tradeMedicineQuery($params)->selectRaw(fn_Make_Fields($fields))->orderBy('seq', 'DESC'), $params));
    }

    /**
     * 거래명세서 (Mypharm/herbstatement): the checked trade rows (tcodes) of this company, oldest
     * first, no paging. Without tcodes: every row of the list's filters.
     */
    public function Load_Pharm_TradeMedicine_Statement(array $params): array
    {
        $b = $this->tradeMedicineQuery($params);
        if (array_key_exists('tcodes', $params)) {
            $b->whereIn('a.tcode', $params['tcodes'] ?: ['']);
        }
        return $this->rows($b
            ->select(['a.seq', 'a.tcode', 'a.logtype', 'a.quantity', 'a.unit_price', 'a.price', 'a.reg_date',
                'b.ve_name', 'c.hn_name', 'c.n_value', 'c.w_name', 'c.is_taxable'])
            ->orderBy('a.reg_date')->orderBy('a.seq'));
    }

    public function Load_Pharm_Vendor_Name($micode, $vcode): string
    {
        return (string) $this->table('herb_vendor')->where('fk_micode', $micode)->where('ve_code', $vcode)->value('ve_name');
    }

    public function Insert_Pharm_Medicine_TradeLog($param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_pharm_medicine_trade_log')->insertGetId($param));
    }

    public function Insert_Pharm_Material_TradeLog($param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_pharm_material_trade_log')->insertGetId($param));
    }

    private function tradeMaterialQuery(array $params)
    {
        $b = $this->table('herb_pharm_material_trade_log as a')
            ->join('herb_vendor as b', 'a.fk_vcode', '=', 'b.ve_code')
            ->join('herb_pharm_material as c', 'a.fk_mtcode', '=', 'c.mtcode');
        return $this->tradeFilters($b, $params, 'c.mtname');
    }

    private function tradeMedicineQuery(array $params)
    {
        $b = $this->table('herb_pharm_medicine_trade_log as a')
            ->join('herb_vendor as b', 'a.fk_vcode', '=', 'b.ve_code')
            ->join('v_pharm_medicine as c', 'a.fk_hncode', '=', 'c.hn_code');
        return $this->tradeFilters($b, $params, 'c.hn_name');
    }

    private function tradeFilters($b, array $params, string $nameColumn)
    {
        $b->where('a.fk_micode', $params['micode']);
        if (! empty($params['sdate']) && ! empty($params['edate'])) {
            $b->where('a.reg_date', '>=', $params['sdate'] . ' 00:00:00')->where('a.reg_date', '<=', $params['edate'] . ' 23:59:59');
        }
        if (! empty($params['stype'])) {
            $b->where('a.logtype', $params['stype']);
        }
        if (! empty($params['vendor'])) {
            $b->where('a.fk_vcode', $params['vendor']);
        }
        if (! empty($params['skey'])) {
            $b->where($nameColumn, 'like', "%{$params['skey']}%");
        }
        return $b;
    }

    /** CI4: $offset = ($page - 1) * $pcnt; limit($pcnt, $offset) */
    private function paged($b, array $params)
    {
        $offset = ($params['page'] - 1) * $params['pcnt'];
        return $b->limit($params['pcnt'])->offset($offset);
    }

    /* ---------------- stock logs ---------------- */

    public function Insert_Pharm_Material_StockLog($param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_pharm_material_stocklog')->insertGetId($param));
    }

    /** No paging in CI4 (page/pcnt are ignored). */
    public function Load_Pharm_Medicine_StockLog($params, $fields = ['ALL'])
    {
        return $this->rows($this->table('herb_pharm_medicine_stocklog')->selectRaw(fn_Make_Fields($fields))
            ->where('fk_hpcode', $params['prdcode'])->where('fk_micode', $params['micode'])->orderBy('seq', 'DESC'));
    }

    public function Cnt_Pharm_Medicine_StockLog($params, $fields = ['ALL'])
    {
        return $this->table('herb_pharm_medicine_stocklog')
            ->where('fk_hpcode', $params['prdcode'])->where('fk_micode', $params['micode'])->count();
    }

    public function Load_Pharm_Medicine_StockLog_Limit($micode, $hpcode, $fields = ['ALL'])
    {
        return $this->rows($this->table('herb_pharm_medicine_stocklog')->selectRaw(fn_Make_Fields($fields))
            ->where('fk_micode', $micode)->where('fk_hpcode', $hpcode)->orderBy('seq', 'DESC')->limit(1));
    }

    public function Insert_Pharm_Medicine_StockLog($param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_pharm_medicine_stocklog')->insertGetId($param));
    }

    public function Load_Pharm_MaterialStockLog_Limit($micode, $mtcode, $fields = ['ALL'])
    {
        return $this->rows($this->table('herb_pharm_material_stocklog')->selectRaw(fn_Make_Fields($fields))
            ->where('fk_micode', $micode)->where('fk_mtcode', $mtcode)->orderBy('seq', 'DESC')->limit(1));
    }

    public function Cnt_Pharm_Material_LogAll($params)
    {
        return $this->materialLogQuery($params)->count();
    }

    public function Load_Pharm_Material_LogAll($params, $fields = ['ALL'])
    {
        return $this->rows($this->paged($this->materialLogQuery($params)->selectRaw(fn_Make_Fields($fields))->orderBy('seq', 'DESC'), $params));
    }

    private function materialLogQuery(array $params)
    {
        $b = $this->table('herb_Pharm_Material_StockLog')
            ->where('fk_mtcode', $params['mtcode'])->where('fk_micode', $params['micode']);
        if (! empty($params['sdate']) && ! empty($params['edate'])) {
            $b->where('regdate', '>=', $params['sdate'] . ' 00:00:00')->where('regdate', '<=', $params['edate'] . ' 23:59:59');
        }
        // CI4 compares strictly with ints; a posted value is a string, so neither branch runs (§6).
        if ($params['skey'] === 2) {
            $b->where('m_input', '>', 0);
        } elseif ($params['skey'] === 3) {
            $b->where('m_output', '>', 0);
        }
        return $b;
    }

    /* ---------------- materials ---------------- */

    public function Update_Pharm_Material($mtcode, $micode, $params)
    {
        return $this->db()->transaction(fn () => $this->table('herb_pharm_material')
            ->where('mtcode', $mtcode)->where('fk_micode', $micode)->update($params));
    }

    public function Insert_Pharm_Material($param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_pharm_material')->insertGetId($param));
    }

    public function Load_Pharm_Material_All($params, $fields = ['ALL'])
    {
        return $this->rows($this->paged($this->materialQuery($params)->selectRaw(fn_Make_Fields($fields))->orderBy('seq', 'DESC'), $params));
    }

    public function Cnt_Pharm_Material_All($params)
    {
        return $this->materialQuery($params)->count();
    }

    private function materialQuery(array $params)
    {
        $b = $this->table('v_Pharm_Material')->where('fk_micode', $params['micode'])->where('is_del', 0);
        if (! empty($params['skey'])) {
            $b->where('mtname', 'like', "%{$params['skey']}%");
        }
        return $b;
    }

    /* ---------------- vendors ---------------- */

    public function Load_Pharm_Vendor_Search($params, $fields = ['ALL'])
    {
        $b = $this->table('herb_vendor')->selectRaw(fn_Make_Fields($fields))
            ->where('fk_micode', $params['micode'])->where('ve_isdel', 0);
        if (! empty($params['ve_code'])) {
            $b->where('ve_code', $params['ve_code']);
        }
        if (! empty($params['skey'])) {
            $b->where('ve_name', 'like', "%{$params['skey']}%");
        }
        return $this->rows($b);
    }

    public function Load_Pharm_Vendor_All($params, $fields = ['ALL'])
    {
        return $this->rows($this->paged($this->vendorQuery($params)->selectRaw(fn_Make_Fields($fields))->orderBy('ve_code', 'DESC'), $params));
    }

    public function Load_Pharm_Vendor($micode, $fields = ['ALL'])
    {
        return $this->rows($this->table('herb_vendor')->selectRaw(fn_Make_Fields($fields))
            ->where('fk_micode', $micode)->where('ve_isdel', 0)->orderBy('ve_name', 'DESC'));
    }

    public function Cnt_Pharm_Vendor_All($params)
    {
        return $this->vendorQuery($params)->count();
    }

    private function vendorQuery(array $params)
    {
        $b = $this->table('herb_vendor')->where('fk_micode', $params['micode'])->where('ve_isdel', 0);
        if (! empty($params['skey'])) {
            $b->where('ve_name', 'like', "%{$params['skey']}%");
        }
        return $b;
    }

    public function Insert_Pharm_Vendor_Info($param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_vendor')->insertGetId($param));
    }

    /** CI4 ignores $micode here — any account can change any vendor by ve_code (§6). Kept 1:1. */
    public function Update_Pharm_Vendor_Info($vecode, $micode, $params)
    {
        return $this->db()->transaction(fn () => $this->table('herb_vendor')->where('ve_code', $vecode)->update($params));
    }
}
