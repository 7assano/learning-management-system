<?php

namespace Tests\Feature\Users;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\UserRoleService;
use Illuminate\Support\Facades\DB;
use Tests\Support\AdminConcurrencyTestCase;

class LastAdminConcurrencyTest extends AdminConcurrencyTestCase
{
    /** @var array{User, User} */
    private array $admins;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admins = User::factory()->count(2)->create()->all();
        $this->makeBothAdmins();
    }

    public function test_a_second_removal_waits_for_the_first_and_then_sees_its_result(): void
    {
        [$first, $second] = $this->admins;
        [$worker, $input] = $this->startWorker('remove', $second->id);

        DB::beginTransaction();
        app(UserRoleService::class)->remove($first, $first, UserRole::Admin);

        $this->begin($worker, $input);
        $this->waitUntilBlocked($worker);
        usleep(500_000);
        $this->assertSame('', $worker->getIncrementalOutput(), 'The second removal did not wait.');

        DB::commit();

        $this->assertSame('refused', $this->answer($worker));
        $this->assertSame([$second->id], $this->adminIds());
    }

    public function test_simultaneous_removals_always_leave_one_admin(): void
    {
        [$workerA, $inputA] = $this->startWorker('remove', $this->admins[0]->id);
        [$workerB, $inputB] = $this->startWorker('remove', $this->admins[1]->id);

        for ($round = 1; $round <= self::ROUNDS; $round++) {
            $this->makeBothAdmins();

            $start = microtime(true) + 0.05;
            $this->begin($workerA, $inputA, $start);
            $this->begin($workerB, $inputB, $start);
            $answers = [$this->answer($workerA), $this->answer($workerB)];

            $this->assertEqualsCanonicalizing(['done', 'refused'], $answers, "Round {$round}");
            $this->assertCount(1, $this->adminIds(), "Round {$round}");
        }
    }

    private function makeBothAdmins(): void
    {
        $this->adminRole->users()->sync(array_column($this->admins, 'id'));
    }
}
