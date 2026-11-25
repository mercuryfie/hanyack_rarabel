<?php

namespace App\Repositories;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Base for the ported CI4 models (App\Models\*_m).
 *
 * Rows come back as associative arrays (PDO::FETCH_ASSOC is set globally in
 * AppServiceProvider), so `$rows = $repo->Load_X(...)` + `$rows[0]['col']` works exactly
 * like CI4's getResultArray().
 *
 * Porting cheat sheet (CI4 -> Laravel):
 *   $this->db->table('t')                 -> $this->table('t')
 *   ->select($fields)                     -> ->selectRaw($fields)   (fn_Make_Fields string)
 *   ->groupStart()->like()->orLike()...   -> ->where(fn ($q) => $q->where(c,'like',"%v%")->orWhere(...))
 *   ->like('c', $v)                       -> ->where('c', 'like', "%{$v}%")
 *   ->limit($n, $offset)                  -> ->limit($n)->offset($offset)
 *   ->get()->getResultArray()             -> $this->rows($builder)
 *   ->countAllResults()                   -> ->count()
 *   ->insert($d); insertID()              -> ->insertGetId($d)
 *   ->update($d) / affectedRows()         -> ->update($d) (returns affected rows)
 *   query($sql, ['UID'=>$x]) with :UID:   -> $this->select($sql, ['UID'=>$x]) — :UID: is converted
 *   transStart()/transComplete()          -> $this->db()->transaction(fn () => ...)
 */
abstract class Repository
{
    /** null = the default connection (config database.default), so tests can swap it. */
    protected ?string $connection = null;

    protected function db(): ConnectionInterface
    {
        return DB::connection($this->connection);
    }

    protected function table(string $table): Builder
    {
        return $this->db()->table($table);
    }

    /** CI4 getResultArray() equivalent. */
    protected function rows(Builder $builder): array
    {
        return $builder->get()->all();
    }

    /**
     * Run a raw SELECT written with CI4-style named binds (:NAME:).
     * Returns a list of associative arrays.
     */
    protected function select(string $sql, array $binds = []): array
    {
        [$sql, $binds] = $this->convertCiBinds($sql, $binds);
        return $this->db()->select($sql, $binds);
    }

    /** Raw INSERT/UPDATE/DELETE with CI4-style binds. Returns affected rows. */
    protected function statement(string $sql, array $binds = []): int
    {
        [$sql, $binds] = $this->convertCiBinds($sql, $binds);
        return $this->db()->affectingStatement($sql, $binds);
    }

    /**
     * CI4 named binds -> positional '?' binds.
     * Handles a name used more than once and array values (expanded to "(?, ?, ...)",
     * like CI4 did for `IN :IDS:`). Plain '?' SQL with a list of binds is passed through.
     */
    private function convertCiBinds(string $sql, array $binds): array
    {
        if (array_is_list($binds)) {
            return [$sql, $binds];
        }

        $positional = [];
        $sql = preg_replace_callback('/:([A-Za-z0-9_]+):/', function ($m) use ($binds, &$positional) {
            if (! array_key_exists($m[1], $binds)) {
                return $m[0];
            }
            $value = $binds[$m[1]];
            if (is_array($value)) {
                array_push($positional, ...array_values($value));
                return '(' . implode(', ', array_fill(0, max(count($value), 1), '?')) . ')';
            }
            $positional[] = $value;
            return '?';
        }, $sql);

        return [$sql, $positional];
    }
}
