<?php

namespace Tests\Support;

use App\Models\Role;
use Illuminate\Support\Facades\DB;

abstract class AdminConcurrencyTestCase extends ConcurrencyTestCase
{
    protected const WORKER = 'admin-worker.php';

    protected const ROUNDS = 25;

    protected Role $adminRole;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminRole = Role::where('name', 'admin')->sole();
    }

    /**
     * @return list<int>
     */
    protected function adminIds(): array
    {
        return DB::table('role_user')->where('role_id', $this->adminRole->id)->pluck('user_id')->all();
    }
}
