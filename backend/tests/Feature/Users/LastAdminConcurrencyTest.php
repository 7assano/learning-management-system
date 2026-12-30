<?php

namespace Tests\Feature\Users;

use App\Enums\UserRole;
use App\Models\Role;
use App\Models\User;
use App\Services\UserRoleService;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Real row locks between separate connections. SQLite has none, so this runs
 * only on a MariaDB database whose name starts with "lms_test". It commits its
 * data, which other connections must see, and deletes it afterwards.
 */
class LastAdminConcurrencyTest extends TestCase
{
    private const ROUNDS = 25;

    private Role $adminRole;

    /** @var array{User, User} */
    private array $admins;

    /** @var list<Process> */
    private array $workers = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)
            || ! str_starts_with(DB::getDatabaseName(), 'lms_test')) {
            $this->markTestSkipped('Needs an isolated MariaDB database named "lms_test...".');
        }

        config(['logging.default' => 'null']);
        $this->seed(RoleSeeder::class);
        $this->adminRole = Role::where('name', 'admin')->sole();
        $this->assertSame(0, $this->adminRole->users()->count(), 'The test database already has admins.');
        $this->admins = User::factory()->count(2)->create()->all();
        $this->makeBothAdmins();
    }

    protected function tearDown(): void
    {
        foreach ($this->workers as $worker) {
            $worker->stop(0);
        }

        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        if (isset($this->admins)) {
            User::whereKey(array_column($this->admins, 'id'))->delete();
        }

        parent::tearDown();
    }

    public function test_a_second_removal_waits_for_the_first_and_then_sees_its_result(): void
    {
        [$first, $second] = $this->admins;
        [$worker, $input, $connection] = $this->startWorker($second);
        $this->assertNotSame($connection, (int) DB::selectOne('select connection_id() as id')->id);

        DB::beginTransaction();
        app(UserRoleService::class)->remove($first, $first, UserRole::Admin);

        $this->begin($worker, $input, 0);
        $this->waitUntilBlocked($worker, $connection);
        usleep(500_000);
        $this->assertSame('', $worker->getIncrementalOutput(), 'The second removal did not wait.');

        DB::commit();

        $this->assertSame('conflict', $this->answer($worker));
        $this->assertSame([$second->id], $this->adminIds());
    }

    public function test_simultaneous_removals_always_leave_one_admin(): void
    {
        [$workerA, $inputA] = $this->startWorker($this->admins[0]);
        [$workerB, $inputB] = $this->startWorker($this->admins[1]);

        for ($round = 1; $round <= self::ROUNDS; $round++) {
            $this->makeBothAdmins();

            $start = microtime(true) + 0.05;
            $this->begin($workerA, $inputA, $start);
            $this->begin($workerB, $inputB, $start);
            $answers = [$this->answer($workerA), $this->answer($workerB)];

            $this->assertEqualsCanonicalizing(['removed', 'conflict'], $answers, "Round {$round}");
            $this->assertCount(1, $this->adminIds(), "Round {$round}");
        }
    }

    private function makeBothAdmins(): void
    {
        $this->adminRole->users()->sync(array_column($this->admins, 'id'));
    }

    /**
     * @return list<int>
     */
    private function adminIds(): array
    {
        return DB::table('role_user')->where('role_id', $this->adminRole->id)->pluck('user_id')->all();
    }

    /**
     * @return array{Process, InputStream, int} The process, its input and its connection ID.
     */
    private function startWorker(User $user): array
    {
        $input = new InputStream;
        $worker = new Process(
            [PHP_BINARY, base_path('tests/Support/remove-admin-worker.php'), (string) $user->id],
            env: ['LOG_CHANNEL' => 'null'],
            input: $input,
            timeout: 60,
        );
        $worker->start();
        $this->workers[] = $worker;

        $ready = $this->answer($worker);
        $this->assertStringStartsWith('ready ', $ready);

        return [$worker, $input, (int) substr($ready, 6)];
    }

    private function begin(Process $worker, InputStream $input, float $startAt): void
    {
        $input->write(sprintf("%.6f\n", $startAt));

        // Symfony delivers input only while the process is being polled.
        for ($i = 0; $i < 5; $i++) {
            $worker->isRunning();
        }
    }

    private function answer(Process $worker): string
    {
        $output = '';
        $deadline = microtime(true) + 20;

        while (! str_ends_with($output, PHP_EOL)) {
            $running = $worker->isRunning();
            $output .= $worker->getIncrementalOutput();

            if (! $running || microtime(true) > $deadline) {
                $this->fail("No answer from the worker: {$output}{$worker->getErrorOutput()}");
            }

            usleep(500);
        }

        return trim($output);
    }

    private function waitUntilBlocked(Process $worker, int $connection): void
    {
        $deadline = microtime(true) + 10;

        while ($worker->isRunning() && microtime(true) < $deadline) {
            $blocked = DB::selectOne(
                "select 1 as yes from information_schema.innodb_trx where trx_mysql_thread_id = ? and trx_state = 'LOCK WAIT'",
                [$connection],
            );

            if ($blocked !== null) {
                $this->addToAssertionCount(1);

                return;
            }

            // InnoDB refreshes this table only when it has not been read for 0.1 seconds.
            usleep(200_000);
        }

        $this->fail('The second removal never waited for a lock.');
    }
}
