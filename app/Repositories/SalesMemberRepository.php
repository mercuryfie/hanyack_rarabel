<?php

namespace App\Repositories;

/**
 * 약재상 영업사원 (herb_pharm_sales_member, schema in database/sql/herb_pharm_sales_member.sql).
 *
 * Every read/write is scoped to the pharm's mi_code (fk_micode), so one company never sees
 * or changes another company's sales reps. passwd is never selected for the list.
 */
class SalesMemberRepository extends Repository
{
    public const TABLE = 'herb_pharm_sales_member';

    private const LIST_FIELDS = ['uid', 'userid', 'name', 'mobile', 'email', 'memo', 'is_use', 'indate'];

    /**
     * @param  string  $use  '' = all, '1' = 사용, '0' = 미사용
     */
    public function List_Sales_Member(string $micode, string $skey = '', string $use = ''): array
    {
        $q = $this->table(self::TABLE)->select(self::LIST_FIELDS)->where('fk_micode', $micode);
        $skey = trim($skey);
        if ($skey !== '') {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$skey}%")
                ->orWhere('userid', 'like', "%{$skey}%")
                ->orWhere('mobile', 'like', "%{$skey}%"));
        }
        if ($use === '0' || $use === '1') {
            $q->where('is_use', (int) $use);
        }
        return $this->rows($q->orderByDesc('is_use')->orderByDesc('uid'));
    }

    public function Find_Sales_Member(string $micode, int $uid): ?array
    {
        $row = $this->table(self::TABLE)->select(self::LIST_FIELDS)
            ->where('fk_micode', $micode)->where('uid', $uid)->first();
        return $row ?: null;
    }

    public function Exists_Sales_Userid(string $userid): bool
    {
        return $this->table(self::TABLE)->where('userid', $userid)->exists();
    }

    /** $data: userid, passwd (plain), name, mobile, email, memo, is_use. Returns the new uid. */
    public function Insert_Sales_Member(string $micode, array $data): int
    {
        $now = date('Y-m-d H:i:s');
        return (int) $this->table(self::TABLE)->insertGetId([
            'userid' => $data['userid'],
            'passwd' => self::passwordHash($data['passwd']),
            'name' => $data['name'],
            'fk_micode' => $micode,
            'mobile' => $data['mobile'] ?? '',
            'email' => $data['email'] ?? '',
            'memo' => $data['memo'] ?? '',
            'is_use' => (int) ($data['is_use'] ?? 1),
            'indate' => $now,
            'update_date' => $now,
        ]);
    }

    /** userid is not changed. passwd changes only when a non-empty one is given. Returns affected rows. */
    public function Update_Sales_Member(string $micode, int $uid, array $data): int
    {
        $row = [
            'name' => $data['name'],
            'mobile' => $data['mobile'] ?? '',
            'email' => $data['email'] ?? '',
            'memo' => $data['memo'] ?? '',
            'is_use' => (int) ($data['is_use'] ?? 1),
            'update_date' => date('Y-m-d H:i:s'),
        ];
        if (($data['passwd'] ?? '') !== '') {
            $row['passwd'] = self::passwordHash($data['passwd']);
        }
        return $this->table(self::TABLE)->where('fk_micode', $micode)->where('uid', $uid)->update($row);
    }

    public function Set_Sales_Member_Use(string $micode, int $uid, bool $use): int
    {
        return $this->table(self::TABLE)->where('fk_micode', $micode)->where('uid', $uid)
            ->update(['is_use' => $use ? 1 : 0, 'update_date' => date('Y-m-d H:i:s')]);
    }

    /**
     * Same value as MySQL PASSWORD() (the format of herb_member.passwd), computed in PHP so
     * it works on any DB: '*' . UPPER(SHA1(UNHEX(SHA1(pw)))).
     */
    public static function passwordHash(string $plain): string
    {
        return '*' . strtoupper(sha1(sha1($plain, true)));
    }
}
