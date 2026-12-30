<?php

namespace Tests\Support;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Real row locks between separate connections. SQLite has none, so these tests
 * run only on a MariaDB database whose name starts with "lms_test". They commit
 * their data, which other connections must see, and delete it afterwards.
 */
abstract class AdminConcurrencyTestCase extends TestCase
{
    protected const ROUNDS = 25;

    protected Role $adminRole;

    /** @var list<Process> */
    private array $processes = [];

    private bool $ready = false;

    protected function setUp(): void
    {
        parent::setUp();

        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)
            || ! str_starts_with(DB::getDatabaseName(), 'lms_test')) {
            $this->markTestSkipped('Needs an isolated MariaDB database named "lms_test...".');
        }

        config(['logging.default' => 'null']);
        $this->seed(RoleSeeder::class);
        $this->assertSame(0, User::count(), 'The test database already has users.');
        $this->adminRole = Role::where('name', 'admin')->sole();
        $this->ready = true;
    }

    protected function tearDown(): void
    {
        foreach ($this->processes as $process) {
            $process->stop(0);
        }

        if ($this->ready) {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            User::query()->delete();
        }

        parent::tearDown();
    }

    /**
     * @return list<int>
     */
    protected function adminIds(): array
    {
        return DB::table('role_user')->where('role_id', $this->adminRole->id)->pluck('user_id')->all();
    }

    /**
     * @return array{Process, InputStream}
     */
    protected function startWorker(string $action, string $target): array
    {
        [$worker, $input] = $this->start([PHP_BINARY, base_path('tests/Support/admin-worker.php'), $action, $target]);

        $ready = $this->answer($worker);
        $this->assertStringStartsWith('ready ', $ready);
        $this->assertNotSame(
            (int) substr($ready, 6),
            (int) DB::selectOne('select connection_id() as id')->id,
            'The worker must use its own connection.',
        );

        return [$worker, $input];
    }

    /**
     * @param  list<string>  $command
     * @return array{Process, InputStream}
     */
    protected function start(array $command, bool $terminal = false): array
    {
        $input = new InputStream;
        $process = new Process($command, base_path(), ['LOG_CHANNEL' => 'null'], $input, 60);
        $process->setPty($terminal);
        $process->start();
        $this->processes[] = $process;

        return [$process, $input];
    }

    protected function begin(Process $worker, InputStream $input, float $startAt = 0): void
    {
        $this->write($worker, $input, sprintf("%.6f\n", $startAt));
    }

    protected function write(Process $process, InputStream $input, string $text): void
    {
        $input->write($text);

        // Symfony delivers input only while the process is being polled.
        for ($i = 0; $i < 5; $i++) {
            $process->isRunning();
        }
    }

    protected function answer(Process $worker): string
    {
        return trim($this->readUntil($worker, PHP_EOL));
    }

    protected function readUntil(Process $process, string $text): string
    {
        $output = '';
        $deadline = microtime(true) + 20;

        while (! str_contains($output, $text)) {
            $running = $process->isRunning();
            $output .= $process->getIncrementalOutput();

            if (! str_contains($output, $text) && (! $running || microtime(true) > $deadline)) {
                $this->fail("Expected [{$text}] but got: {$output}{$process->getErrorOutput()}");
            }

            usleep(500);
        }

        return $output;
    }

    protected function waitUntilBlocked(Process $process): void
    {
        $deadline = microtime(true) + 10;

        while ($process->isRunning() && microtime(true) < $deadline) {
            $blocked = DB::selectOne(
                "select 1 as found from information_schema.innodb_trx t
                join information_schema.processlist p on p.id = t.trx_mysql_thread_id
                where t.trx_state = 'LOCK WAIT' and p.db = database()",
            );

            if ($blocked !== null) {
                $this->addToAssertionCount(1);

                return;
            }

            // InnoDB refreshes this table only when it has not been read for 0.1 seconds.
            usleep(200_000);
        }

        $this->fail('The second change never waited for a lock.');
    }
}
