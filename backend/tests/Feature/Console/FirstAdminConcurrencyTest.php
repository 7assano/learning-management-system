<?php

namespace Tests\Feature\Console;

use App\Models\User;
use App\Services\UserRoleService;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Support\AdminConcurrencyTestCase;

/**
 * Runs the real command in its own terminal and database connection.
 */
class FirstAdminConcurrencyTest extends AdminConcurrencyTestCase
{
    private const PASSWORD = 'terminal-password';

    public function test_a_second_command_waits_for_the_first_and_then_refuses(): void
    {
        [$command, $input] = $this->startCommand('second@example.com');

        DB::beginTransaction();
        $first = app(UserRoleService::class)->createAdminFromConsole('First', 'first@example.com', self::PASSWORD);

        $this->write($command, $input, self::PASSWORD."\n");
        $this->waitUntilBlocked($command);
        usleep(500_000);
        $this->assertTrue($command->isRunning(), 'The second command did not wait.');

        DB::commit();
        $command->wait();

        $this->assertSame(1, $command->getExitCode());
        $this->assertStringContainsString('An admin already exists', $command->getOutput());
        $this->assertStringNotContainsString(self::PASSWORD, $command->getOutput());
        $this->assertSame([$first->id], $this->adminIds());
        $this->assertSame(['first@example.com'], User::pluck('email')->all());
    }

    public function test_two_commands_at_once_create_one_admin(): void
    {
        [$commandA, $inputA] = $this->startCommand('a@example.com');
        [$commandB, $inputB] = $this->startCommand('b@example.com');

        $this->write($commandA, $inputA, self::PASSWORD."\n");
        $this->write($commandB, $inputB, self::PASSWORD."\n");
        $commandA->wait();
        $commandB->wait();

        $this->assertEqualsCanonicalizing([0, 1], [$commandA->getExitCode(), $commandB->getExitCode()]);
        $this->assertCount(1, $this->adminIds());
        $this->assertSame(1, User::count());
    }

    public function test_repeated_simultaneous_creations_never_leave_two_admins(): void
    {
        [$workerA, $inputA] = $this->startWorker('create', 'worker-a');
        [$workerB, $inputB] = $this->startWorker('create', 'worker-b');

        for ($round = 1; $round <= self::ROUNDS; $round++) {
            User::query()->delete();

            $start = microtime(true) + 0.05;
            $this->begin($workerA, $inputA, $start);
            $this->begin($workerB, $inputB, $start);
            $answers = [$this->answer($workerA), $this->answer($workerB)];

            $this->assertEqualsCanonicalizing(['done', 'refused'], $answers, "Round {$round}");
            $this->assertCount(1, $this->adminIds(), "Round {$round}");
            $this->assertSame(1, User::count(), "Round {$round}");
        }
    }

    /**
     * Starts the command and answers everything except the password confirmation.
     *
     * @return array{Process, InputStream}
     */
    private function startCommand(string $email): array
    {
        [$command, $input] = $this->start([PHP_BINARY, 'artisan', 'app:create-admin'], terminal: true);

        foreach (['Email' => $email, 'Name' => 'Terminal User', 'Password (' => self::PASSWORD] as $question => $answer) {
            $this->readUntil($command, $question);
            usleep(300_000); // Typing starts after the prompt has turned echo off.
            $this->write($command, $input, $answer."\n");
        }
        $this->readUntil($command, 'Repeat the password');
        usleep(300_000);

        return [$command, $input];
    }
}
