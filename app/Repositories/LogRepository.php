<?php

namespace App\Repositories;

/** Port of CI4 App\Models\Log_m (complete). */
class LogRepository extends Repository
{
    protected ?string $connection = 'djmedi4';

    public function Insert_Log($param)
    {
        return $this->db()->transaction(fn () => $this->table('herb_Log')->insertGetId($param));
    }
}
