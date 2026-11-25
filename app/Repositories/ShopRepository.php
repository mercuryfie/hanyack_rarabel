<?php

namespace App\Repositories;

/** Port of CI4 App\Models\Shop_m (complete). */
class ShopRepository extends Repository
{
    public function Load_Shop_Medicine($params, $fields = ['ALL'])
    {
        $builder = $this->table('v_pharm_medicine as a')
            ->selectRaw(fn_Make_Fields($fields))
            ->where('fk_micode', $params['micode'])
            ->where('is_del', 0);

        $sort = (($params['sorting2'] ?? 1) == 2) ? 'ASC' : 'DESC';
        if ($params['sorting1'] == 1) {
            $builder->orderBy('sn', $sort);
        } elseif ($params['sorting1'] == 2) {
            $builder->orderBy('hn_name', $sort);
        }

        return $this->rows(
            $builder->limit($params['pcnt'])->offset(($params['page'] - 1) * $params['pcnt'])
        );
    }

    public function Cnt_Shop_Medicine($micode)
    {
        return $this->table('v_pharm_medicine as a')
            ->where('fk_micode', $micode)
            ->where('is_del', 0)
            ->count();
    }
}
