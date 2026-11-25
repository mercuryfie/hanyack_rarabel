<?php

namespace App\Repositories;

use Illuminate\Database\Query\Builder;

/**
 * Port of CI4 App\Models\Order_m.
 *
 * PARTIAL: ported together with the controllers that use them.
 * Ported so far: ApiDecocController + BaseController::CancelorReturn, ApiPharmController.
 */
class OrderRepository extends Repository
{
    public function Load_Order_Goods($sn, $fields = ['ALL'])
    {
        return $this->rows(
            $this->table('v_order_goods_info')->selectRaw(fn_Make_Fields($fields))->where('primarysn', $sn)
        );
    }

    /** decoc -> own returns (micode), pharm -> as maker (wicode), master -> all. Other roles: CI4 500 (undefined $sql). */
    public function Load_Order_Return($mitype, $code, $fields = ['ALL'])
    {
        $f = fn_Make_Fields($fields);
        if ($mitype == AUTH_DECOC) {
            return $this->select("SELECT {$f} from v_order_goods_return WHERE micode=:MICODE: order by sn desc", ['MICODE' => $code]);
        } elseif ($mitype == AUTH_PHARM) {
            return $this->select("SELECT {$f} from v_order_goods_return WHERE wicode=:WICODE: order by sn desc", ['WICODE' => $code]);
        } elseif ($mitype == AUTH_MASTER) {
            return $this->select("SELECT {$f} from v_order_goods_return order by sn desc");
        }
        throw new \RuntimeException('Load_Order_Return: unknown mi_type');
    }

    /** Master order list. decoc = od_wcode, pharm = fk_micode (each optional). */
    public function Load_Order_Master($param, $fields = ['ALL'])
    {
        $builder = $this->table('v_order_goods_info')->selectRaw(fn_Make_Fields($fields));
        if ($param['decoc'] != '') {
            $builder->where('od_wcode', $param['decoc']);
        }
        if ($param['pharm'] != '') {
            $builder->where('fk_micode', $param['pharm']);
        }
        return $this->rows($builder->orderByDesc('sn')->limit((int) $param['limit'])->offset((int) $param['offset']));
    }

    public function Update_Order_Goods($sn, $param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_order_goods')->where('sn', $sn)->update($param));
    }

    public function Insert_order_return($param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_order_return')->insertGetId($param));
    }

    public function Load_Decoc_Goods_Match($hncode, $cfcode, $fields = ['ALL'])
    {
        return $this->rows(
            $this->table('herb_medicine_decoc_match')->selectRaw(fn_Make_Fields($fields))
                ->where('cfcode', $cfcode)->where('fk_hncode', $hncode)->where('is_use', 1)
        );
    }

    public function Load_Order_Decoc_Goods($cfcode, $odcode, $fields = ['ALL'])
    {
        return $this->rows(
            $this->table('V_ORDER_GOODS_INFO')->selectRaw(fn_Make_Fields($fields))
                ->where('fk_odcode', $odcode)->where('fk_cfcode', $cfcode)->where('gd_isdel', 0)
        );
    }

    public function Distinct_Order_Decoc($params)
    {
        $builder = $this->table('v_order_goods_info')->distinct()->select('fk_odcode')
            ->where('hn_name', 'like', '%' . $params['name'] . '%')
            ->where('fk_cfcode', $params['cfcode']);
        // Fix (MIGRATION §6-2): CI4 searched only TODAY's goods when no range was given,
        // so a name search missed older open orders. With no range the list's
        // od_status < 3 filter (applied in Load/Cnt_Order_Decoc_All) decides instead.
        if ($this->hasDateRange($params)) {
            $this->whereDateRange($builder, $params);
        }
        return $this->rows($builder);
    }

    /** Date range from params, or open orders (od_status < 3, any date) when none is given. */
    public function Load_Order_Decoc_All($params, $distinct, $fields = ['ALL'])
    {
        $builder = $this->table('v_order_info')->selectRaw(fn_Make_Fields($fields))
            ->where('od_cfcode', $params['cfcode']);
        $this->whereDecocListPeriod($builder, $params);
        if (! empty($distinct)) {
            $builder->whereIn('od_code', $distinct);
        }

        return $this->rows(
            $builder->orderBy('sn', 'DESC')->limit($params['pcnt'])->offset(($params['page'] - 1) * $params['pcnt'])
        );
    }

    /**
     * Fix (MIGRATION §6-2): CI4 counted only TODAY's orders when no range was given, so
     * totalRs disagreed with the list (10 rows / totalRs 0). Same filter as the list now.
     */
    public function Cnt_Order_Decoc_All($params, $distinct)
    {
        $builder = $this->table('v_order_info')->where('od_cfcode', $params['cfcode']);
        $this->whereDecocListPeriod($builder, $params);
        if (! empty($distinct)) {
            $builder->whereIn('od_code', $distinct);
        }
        return $builder->count();
    }

    /**
     * One order (odcode = order detail, Mydecoc/orderList/{odcode}) regardless of date/status;
     * else the date range; else open orders (od_status < 3, any date).
     * The caller's od_cfcode filter still applies, so another company's order is never shown.
     */
    private function whereDecocListPeriod(Builder $builder, array $params): void
    {
        if (! empty($params['odcode'])) {
            $builder->where('od_code', $params['odcode']);
        } elseif ($this->hasDateRange($params)) {
            $this->whereDateRange($builder, $params);
        } else {
            $builder->where('od_status', '<', 3);
        }
    }

    private function hasDateRange(array $params): bool
    {
        return ! empty($params['sdate']) && ! empty($params['edate']);
    }

    private function whereDateRange(Builder $builder, array $params): void
    {
        $builder->where('od_regdate', '>=', $params['sdate'] . ' 00:00:00')
            ->where('od_regdate', '<=', $params['edate'] . ' 23:59:59');
    }

    /* ======================= ApiPharmController ======================= */

    public function Update_Package_StepInfo($pcode, $param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_order_Package')->where('pcode', $pcode)->update($param));
    }

    /** CI4 updates the VIEW v_order_goods_info (MySQL updatable view). */
    public function Process_Order_StepInfo($in_sql, $params)
    {
        return $this->db()->transaction(fn () => $this->table('v_order_goods_info')->whereIn('gd_code', $in_sql)->update($params));
    }

    public function Load_Order_Package_ListByPacode($pacode, $fields = ['ALL'])
    {
        return $this->rows($this->table('V_ORDER_PACKAGE_LIST')->selectRaw(fn_Make_Fields($fields))
            ->where('pa_code', $pacode)->where('p_isDel', 0)->orderBy('sn', 'DESC'));
    }

    public function Load_Order_PackageByPcode($pcode, $fields = ['ALL'])
    {
        return $this->rows($this->table('V_ORDER_PACKAGE')->selectRaw(fn_Make_Fields($fields))->where('pcode', $pcode));
    }

    public function Load_Company($micode, $fields = ['ALL'])
    {
        return $this->rows($this->table('herb_company')->selectRaw(fn_Make_Fields($fields))->where('mi_code', $micode));
    }

    public function Load_Order_Package_List($pcode, $fields = ['ALL'])
    {
        return $this->rows($this->table('V_ORDER_PACKAGE_LIST')->selectRaw(fn_Make_Fields($fields))
            ->where('fk_pcode', $pcode)->where('p_isDel', 0)->orderBy('sn', 'DESC'));
    }

    public function Cnt_Order_Package_Pharm($params)
    {
        return $this->packagePharmQuery($params)->count();
    }

    public function Load_Order_Package_Pharm($params, $fields = ['ALL'])
    {
        $offset = ($params['page'] - 1) * $params['pcnt'];
        return $this->rows($this->packagePharmQuery($params)->selectRaw(fn_Make_Fields($fields))
            ->orderBy('sn', 'DESC')->limit($params['pcnt'])->offset($offset));
    }

    private function packagePharmQuery(array $params): Builder
    {
        $b = $this->table('V_ORDER_PACKAGE')->where('mi_code', $params['micode']);
        if (! empty($params['cfcode'])) {
            $b->where('cfcode', $params['cfcode']);
        }
        if ($this->hasDateRange($params)) {
            $b->where('pa_regdate', '>=', $params['sdate'] . ' 00:00:00')->where('pa_regdate', '<=', $params['edate'] . ' 23:59:59');
        }
        if (! empty($params['delistatus'])) {
            $b->where('p_type', $params['delistatus']);
        }
        if (! empty($params['skey'])) {
            $b->where('pcode', 'like', "%{$params['skey']}%");
        }
        return $b;
    }

    public function Update_Order_Step($sn, $step)
    {
        return $this->db()->transaction(fn () => $this->table('herb_order_goods')->where('sn', $sn)->update(['gd_status' => $step]));
    }

    public function Cnt_Order_Step_Check($sn, $step, $fk_micode)
    {
        return $this->table('v_order_goods_info')->where('primarysn', $sn)->where('gd_status', '!=', $step)->where('fk_micode', $fk_micode)->count();
    }

    public function Load_Order_Pharm_All($params, $fields = ['ALL'])
    {
        $offset = ($params['page'] - 1) * $params['pcnt'];
        return $this->rows($this->orderPharmQuery($params)->selectRaw(fn_Make_Fields($fields))
            ->orderBy('primarysn', 'DESC')->limit($params['pcnt'])->offset($offset));
    }

    public function Cnt_Order_Pharm_All($params)
    {
        return $this->orderPharmQuery($params)->count();
    }

    /** Without a date range CI4 shows today's orders only. */
    private function orderPharmQuery(array $params): Builder
    {
        $b = $this->table('v_order_goods_info')->where('fk_micode', $params['micode']);
        if (! empty($params['cfcode'])) {
            $b->where('fk_cfcode', $params['cfcode']);
        }
        if ($this->hasDateRange($params)) {
            $this->whereDateRange($b, $params);
        } else {
            $b->where('od_regdate', '>=', now()->startOfDay()->toDateTimeString())
                ->where('od_regdate', '<=', now()->endOfDay()->toDateTimeString());
        }
        if (! empty($params['delistatus'])) {
            $b->where('gd_status', $params['delistatus']);
        }
        if (! empty($params['skey'])) {
            $skey = $params['skey'];
            $b->where(fn ($q) => $q->where('gd_code', 'like', "%{$skey}%")->orWhere('hn_name', 'like', "%{$skey}%"));
        }
        // 영업주문내역: only 수기주문 (rows in herb_order_sales for this pharm), optionally one rep
        // (sales_uid 0 = 관리자, i.e. entered without a rep). The list, the count and paging all use this.
        if (! empty($params['manual_only'])) {
            $salesUid = $params['sales_uid'] ?? null;
            $b->whereIn('fk_odcode', function ($q) use ($params, $salesUid) {
                $q->select('fk_odcode')->from('herb_order_sales')->where('fk_micode', $params['micode']);
                if ($salesUid !== null) {
                    $q->where('fk_sales_uid', $salesUid);
                }
            });
        }
        return $b;
    }

    /* ======================= ApiController (decoc/pharm shipping) ======================= */

    /**
     * Packages sent to one 탕전실. herb_order_package / V_ORDER_PACKAGE: mi_code = the sending pharm,
     * cfcode = the receiving 탕전실 (D:\DB\djherb.sql). CI4 filtered on a `w_code` column the view
     * does not have (with the decoc's mi_code) -> 500 on every call.
     */
    public function Load_Order_Package_Decoc($cfcode, $fields = ['ALL'])
    {
        return $this->rows($this->table('V_ORDER_PACKAGE')->selectRaw(fn_Make_Fields($fields))
            ->where('cfcode', $cfcode)->where('p_type', '>=', 2)->orderByDesc('sn'));
    }

    public function Load_Order_Goods_IN($param, $fields = ['ALL'])
    {
        return $this->rows($this->table('v_order_goods_info')->selectRaw(fn_Make_Fields($fields))->whereIn('sn', $param));
    }

    public function Load_Order_Goods_Pharm_Page($param, $fields = ['ALL'])
    {
        return $this->rows($this->table('V_ORDER_GOODS_INFO')->selectRaw(fn_Make_Fields($fields))
            ->where('fk_micode', $param['micode'])->where('gd_isdel', 0)->orderByDesc('sn')
            ->limit((int) $param['limit'])->offset((int) $param['offset']));
    }

    public function Load_Package_Goods_Active($param, $fields = ['ALL'])
    {
        return $this->rows($this->table('herb_order_Package')->selectRaw(fn_Make_Fields($fields))
            ->where('mi_code', $param['mi_code'])->where('cfcode', $param['cfcode'])->where('p_type', 1));
    }

    public function Insert_Package($param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_order_Package')->insertGetId($param));
    }

    public function Insert_Package_Goods($param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_order_Package_Goods')->insertGetId($param));
    }

    /** CI4 filters on $param['pcode'] (not the $pcode argument) and adds to the totals. */
    public function Update_Package_Info($pcode, $param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_order_Package')->where('pcode', $param['pcode'])->update([
            't_cnt' => $this->db()->raw('t_cnt+' . $param['cnt']),
            't_weight' => $this->db()->raw('t_weight+' . $param['weight']),
        ]));
    }
}
