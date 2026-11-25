<?php

namespace App\Repositories;

/**
 * 수기주문등록 (Mypharm/orderList pop-up, App\Livewire\Pharm\ManualOrder).
 *
 * Reads the choices (탕전실, the pharm's medicines) and writes one order the same way the
 * 탕전실 주문하기 does (ApiDecocController::Add_Decoc_OrderByCart): herb_order_goods rows +
 * one herb_order row, plus the sales rep in herb_order_sales (database/sql/herb_order_sales.sql).
 *
 * Medicines come from herb_medicine_pharm itself (not the v_pharm_medicine view), with
 * 규격 from herb_option_weight (fk_wcode) and 원산지 from herb_option_nation (fk_ncode). The
 * production code and price are looked up like the view does: the newest product
 * (herb_medicine_pharm_product, is_del = 0) and that product's newest price row. A medicine
 * without them is still listed; ManualOrder refuses to order it.
 */
class ManualOrderRepository extends Repository
{
    /** herb_order.od_ortype (주문방식): 1 = 일반 (default, every order before this), 2 = 수기주문 */
    public const ORTYPE_NORMAL = 1;

    public const ORTYPE_MANUAL = 2;

    /** 수기주문 with no sales rep (herb_order_sales.fk_sales_uid = 0) */
    public const ADMIN_LABEL = '관리자';

    /**
     * 주문 구분 for the 주문내역 list: od_code => ['manual' => bool, 'sales_name' => string].
     * 수기 = od_ortype 2 or a herb_order_sales row (the rep's name comes from there).
     * fk_sales_uid = 0 means no rep was chosen: the logged-in admin entered it -> '관리자'.
     */
    public function Order_Kinds(array $odcodes): array
    {
        $odcodes = array_values(array_unique(array_filter($odcodes, fn ($c) => $c !== null && $c !== '')));
        if ($odcodes === []) {
            return [];
        }
        $rows = $this->rows($this->table('herb_order as o')
            ->leftJoin('herb_order_sales as s', 's.fk_odcode', '=', 'o.od_code')
            ->leftJoin('herb_pharm_sales_member as m', 'm.uid', '=', 's.fk_sales_uid')
            ->select(['o.od_code', 'o.od_ortype', 's.seq', 's.fk_sales_uid', 'm.name'])
            ->whereIn('o.od_code', $odcodes));
        $out = [];
        foreach ($rows as $r) {
            $byAdmin = $r['seq'] !== null && (int) $r['fk_sales_uid'] === 0;
            $out[$r['od_code']] = [
                'manual' => (int) $r['od_ortype'] === self::ORTYPE_MANUAL || $r['seq'] !== null,
                'sales_name' => $byAdmin ? self::ADMIN_LABEL : (string) ($r['name'] ?? ''),
            ];
        }
        return $out;
    }

    /** 주문하는 탕전실: herb_company decoc in use with a cfcode (herb_order.od_cfcode). */
    public function Decoc_Companies(): array
    {
        return $this->rows($this->table('herb_company')->select(['mi_code', 'mi_name', 'mi_cfcode'])
            ->where('mi_type', AUTH_DECOC)->where('mi_use', 'Y')
            ->whereNotNull('mi_cfcode')->where('mi_cfcode', '<>', '')->orderBy('mi_name'));
    }

    public function Find_Decoc_Cfcode(string $cfcode): ?array
    {
        if ($cfcode === '') {
            return null;
        }
        $row = $this->table('herb_company')->select(['mi_code', 'mi_name', 'mi_cfcode'])
            ->where('mi_type', AUTH_DECOC)->where('mi_use', 'Y')->where('mi_cfcode', $cfcode)->first();
        return $row ?: null;
    }

    /** The pharm's medicines (herb_medicine_pharm, not deleted) whose name matches $skey. */
    public function Search_Medicines(string $micode, string $skey, int $limit = 30): array
    {
        $q = $this->medicineQuery($micode);
        $skey = trim($skey);
        if ($skey !== '') {
            $q->where('a.hn_name', 'like', "%{$skey}%");
        }
        return $this->withPrice($this->rows($q->orderBy('a.hn_name')->limit($limit)));
    }

    /** @return array<string, array> hn_code => medicine row, only the pharm's own, not deleted. */
    public function Medicines_By_Code(string $micode, array $hncodes): array
    {
        $hncodes = array_values(array_unique(array_filter($hncodes, fn ($c) => $c !== '')));
        if ($hncodes === []) {
            return [];
        }
        $out = [];
        foreach ($this->withPrice($this->rows($this->medicineQuery($micode)->whereIn('a.hn_code', $hncodes))) as $r) {
            $out[$r['hn_code']] = $r;
        }
        return $out;
    }

    private function medicineQuery(string $micode)
    {
        return $this->table('herb_medicine_pharm as a')
            ->leftJoin('herb_option_weight as w', 'w.w_code', '=', 'a.fk_wcode')
            ->leftJoin('herb_option_nation as n', 'n.n_key', '=', 'a.fk_ncode')
            ->select(['a.hn_code', 'a.hn_name', 'a.hn_package_type', 'a.hn_package_cnt', 'w.w_name', 'w.w_value', 'n.n_value'])
            ->where('a.fk_micode', $micode)
            ->where(fn ($q) => $q->where('a.is_del', 0)->orWhereNull('a.is_del'));
    }

    /** Adds hp_code (newest product, is_del = 0) and price (that product's newest price row). */
    private function withPrice(array $meds): array
    {
        if ($meds === []) {
            return [];
        }
        $hpByHn = [];
        $products = $this->rows($this->table('herb_medicine_pharm_product')->select(['fk_hncode', 'hp_code'])
            ->whereIn('fk_hncode', array_column($meds, 'hn_code'))->where('is_del', 0)->orderByDesc('sn'));
        foreach ($products as $p) {
            $hpByHn[$p['fk_hncode']] ??= $p['hp_code'];
        }
        $priceByHp = [];
        if ($hpByHn !== []) {
            $prices = $this->rows($this->table('herb_medicine_pharm_price')->select(['fk_hpcode', 'price'])
                ->whereIn('fk_hpcode', array_values($hpByHn))->orderByDesc('sn'));
            foreach ($prices as $p) {
                $priceByHp[$p['fk_hpcode']] ??= (int) $p['price'];
            }
        }
        foreach ($meds as &$m) {
            $m['hp_code'] = $hpByHn[$m['hn_code']] ?? null;
            $m['price'] = $m['hp_code'] !== null ? ($priceByHp[$m['hp_code']] ?? null) : null;
        }
        return $meds;
    }

    /**
     * One order in one transaction.
     *
     * @param  array  $order  od_code, od_cfcode, od_price
     * @param  array  $goods  herb_order_goods rows
     * @param  array  $sales  fk_sales_uid, fk_micode, reg_uid
     */
    public function Insert_Manual_Order(array $order, array $goods, array $sales): int
    {
        return $this->db()->transaction(function () use ($order, $goods, $sales) {
            foreach ($goods as $g) {
                $this->table('herb_order_goods')->insertGetId($g);
            }
            $sn = (int) $this->table('herb_order')->insertGetId($order);
            $this->table('herb_order_sales')->insert($sales + ['fk_odcode' => $order['od_code'], 'reg_date' => date('Y-m-d H:i:s')]);
            return $sn;
        });
    }
}
