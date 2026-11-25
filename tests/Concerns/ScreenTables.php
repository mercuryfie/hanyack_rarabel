<?php

namespace Tests\Concerns;

use App\Models\Member;
use Illuminate\Support\Facades\Schema;

/** What every rendered screen needs on SQLite: the header's cart count (Form::fnMake_Header). */
trait ScreenTables
{
    protected function createScreenTables(): void
    {
        Schema::create('V_CART_INFO', function ($t) {
            $t->increments('sn');
            $t->string('cfcode')->nullable();
            $t->integer('is_del')->default(0);
        });
    }

    protected function screenUser(string $role, string $micode, string $cfcode = '', string $uid = '7'): static
    {
        $m = (new Member())->forceFill([
            'uid' => $uid, 'userid' => 't', 'grade' => '1', 'name' => 't', 'is_use' => '1',
            'mi_code' => $micode, 'mi_name' => 'n', 'mi_type' => $role, 'mi_cfcode' => $cfcode,
        ]);
        $m->exists = true;
        return $this->actingAs($m);
    }
}
