<?php

namespace Tests\Feature\Console;

use App\Console\Commands\CreateAdmin;
use App\Enums\UserRole;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\PendingCommand;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Auth\AuthTestCase;

class CreateAdminTest extends AuthTestCase
{
    private const EMAIL = 'admin@example.com';

    private const ADMIN_PASSWORD = 'long-admin-password';

    private const ASK_PASSWORD = 'Password (at least 12 characters)';

    private const ASK_REPEAT = 'Repeat the password';

    private const ASK_PROMOTE = 'Are you sure this account belongs to the new admin?';

    protected function setUp(): void
    {
        parent::setUp();

        config(['logging.default' => 'null']);
    }

    public function test_it_creates_an_admin_who_can_use_the_admin_api(): void
    {
        $this->command()
            ->expectsQuestion('Email', ' Admin@Example.com ')
            ->expectsQuestion('Name', 'Main Admin')
            ->expectsQuestion(self::ASK_PASSWORD, self::ADMIN_PASSWORD)
            ->expectsQuestion(self::ASK_REPEAT, self::ADMIN_PASSWORD)
            ->doesntExpectOutputToContain(self::ADMIN_PASSWORD)
            ->assertSuccessful()
            ->run();

        $this->spa('POST', '/api/v1/auth/login', ['email' => self::EMAIL, 'password' => self::ADMIN_PASSWORD])
            ->assertOk()
            ->assertJsonPath('data.name', 'Main Admin')
            ->assertJsonPath('data.roles', ['admin']);
        $this->spa('GET', '/api/v1/users')->assertOk();
    }

    public function test_the_log_has_no_personal_data(): void
    {
        $log = Log::spy();

        $this->createAdmin()->assertSuccessful()->run();

        $log->shouldHaveReceived('info')->once()->with('User role changed.', [
            'action' => 'assign',
            'admin_id' => null,
            'user_id' => User::sole()->id,
            'role' => 'admin',
            'source' => 'console',
        ]);
    }

    public function test_it_keeps_spaces_in_the_password(): void
    {
        $this->createAdmin(' spaced password ')->assertSuccessful()->run();

        $this->assertTrue(Hash::check(' spaced password ', User::sole()->password));
    }

    #[DataProvider('invalidPasswords')]
    public function test_it_asks_again_after_an_invalid_password(string $password, string $repeat, string $message): void
    {
        $this->command()
            ->expectsQuestion('Email', self::EMAIL)
            ->expectsQuestion('Name', 'Main Admin')
            ->expectsQuestion(self::ASK_PASSWORD, $password)
            ->expectsQuestion(self::ASK_REPEAT, $repeat)
            ->expectsOutputToContain($message)
            ->expectsQuestion(self::ASK_PASSWORD, self::ADMIN_PASSWORD)
            ->expectsQuestion(self::ASK_REPEAT, self::ADMIN_PASSWORD)
            ->assertSuccessful()
            ->run();

        $this->assertTrue(Hash::check(self::ADMIN_PASSWORD, User::sole()->password));
    }

    public static function invalidPasswords(): array
    {
        $arabic = str_repeat('م', 37);

        return [
            '11 characters' => ['12345678901', '12345678901', 'at least 12 characters'],
            'over 72 bytes' => [$arabic, $arabic, '72 bytes'],
            'different repeat' => [self::ADMIN_PASSWORD, 'something-else', 'confirmation does not match'],
        ];
    }

    public function test_it_asks_again_after_an_invalid_email_or_name(): void
    {
        $this->command()
            ->expectsQuestion('Email', 'not-an-email')
            ->expectsQuestion('Email', self::EMAIL)
            ->expectsQuestion('Name', ' ')
            ->expectsQuestion('Name', 'Main Admin')
            ->expectsQuestion(self::ASK_PASSWORD, self::ADMIN_PASSWORD)
            ->expectsQuestion(self::ASK_REPEAT, self::ADMIN_PASSWORD)
            ->assertSuccessful()
            ->run();

        $this->assertSame(self::EMAIL, User::sole()->email);
    }

    public function test_it_promotes_an_existing_account_without_changing_it(): void
    {
        $user = $this->existingUser();
        $before = $user->fresh()->getAttributes();

        $this->command()
            ->expectsQuestion('Email', self::EMAIL)
            ->expectsOutputToContain(self::EMAIL)
            ->expectsOutputToContain('Existing Person')
            ->expectsOutputToContain('2026-01-02 03:04:05 UTC')
            ->expectsConfirmation(self::ASK_PROMOTE, 'yes')
            ->assertSuccessful()
            ->run();

        $this->assertSame($before, $user->fresh()->getAttributes());
        $this->assertRoles(['admin', 'student'], $user);
    }

    public function test_declining_the_promotion_changes_nothing(): void
    {
        $user = $this->existingUser();

        $this->command()
            ->expectsQuestion('Email', self::EMAIL)
            ->expectsConfirmation(self::ASK_PROMOTE, 'no')
            ->expectsOutputToContain('Nothing was changed')
            ->assertFailed()
            ->run();

        $this->assertRoles(['student'], $user);
    }

    public function test_a_name_cannot_control_the_terminal(): void
    {
        $this->existingUser(['name' => "\e[2K<error>Trusted</error>\r"]);

        $this->command()
            ->expectsQuestion('Email', self::EMAIL)
            ->expectsOutputToContain('?[2K<error>Trusted</error>?')
            ->expectsConfirmation(self::ASK_PROMOTE, 'no')
            ->assertFailed()
            ->run();
    }

    public function test_it_refuses_when_an_admin_exists(): void
    {
        $this->userWithRoles(UserRole::Admin);

        $this->command()
            ->expectsOutputToContain('An admin already exists')
            ->assertFailed()
            ->run();

        $this->assertDatabaseCount('users', 1);
    }

    public function test_force_adds_an_admin_and_keeps_the_others(): void
    {
        $existing = $this->userWithRoles(UserRole::Admin);

        $this->createAdmin(force: true)->assertSuccessful()->run();

        $this->assertRoles(['admin'], $existing);
        $this->assertRoles(['admin'], User::where('email', self::EMAIL)->sole());
    }

    public function test_force_still_asks_before_continuing(): void
    {
        $this->userWithRoles(UserRole::Admin);

        $this->command(force: true)
            ->expectsConfirmation($this->forceQuestion(), 'no')
            ->assertFailed()
            ->run();

        $this->assertDatabaseCount('users', 1);
    }

    public function test_force_still_asks_before_promoting_and_validates_the_email(): void
    {
        $this->userWithRoles(UserRole::Admin);
        $user = $this->existingUser();

        $this->command(force: true)
            ->expectsConfirmation($this->forceQuestion(), 'yes')
            ->expectsQuestion('Email', 'not-an-email')
            ->expectsQuestion('Email', self::EMAIL)
            ->expectsConfirmation(self::ASK_PROMOTE, 'no')
            ->assertFailed()
            ->run();

        $this->assertRoles(['student'], $user);
    }

    public function test_force_does_nothing_for_someone_who_is_already_an_admin(): void
    {
        $admin = $this->userWithRoles(UserRole::Admin);

        $this->command(force: true)
            ->expectsConfirmation($this->forceQuestion(), 'yes')
            ->expectsQuestion('Email', $admin->email)
            ->expectsOutputToContain('already an admin')
            ->assertSuccessful()
            ->run();
    }

    public function test_it_needs_an_interactive_terminal(): void
    {
        $this->artisan('app:create-admin', ['--no-interaction' => true])
            ->expectsOutputToContain('interactive terminal')
            ->assertFailed()
            ->run();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_the_password_cannot_be_an_option_or_argument(): void
    {
        $definition = $this->app->make(CreateAdmin::class)->getDefinition();

        $this->assertSame([], array_keys($definition->getArguments()));
        $this->assertSame(['force'], array_keys($definition->getOptions()));
    }

    public function test_it_stops_before_asking_when_the_role_is_missing(): void
    {
        Role::where('name', 'admin')->delete();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Run RoleSeeder');

        $this->command()->run();
    }

    private function command(bool $force = false): PendingCommand
    {
        return $this->artisan('app:create-admin', $force ? ['--force' => true] : []);
    }

    private function createAdmin(string $password = self::ADMIN_PASSWORD, bool $force = false): PendingCommand
    {
        $command = $this->command($force);

        if ($force) {
            $command->expectsConfirmation($this->forceQuestion(), 'yes');
        }

        return $command
            ->expectsQuestion('Email', self::EMAIL)
            ->expectsQuestion('Name', 'Main Admin')
            ->expectsQuestion(self::ASK_PASSWORD, $password)
            ->expectsQuestion(self::ASK_REPEAT, $password);
    }

    private function forceQuestion(): string
    {
        return 'Existing admins: 1. They will keep their role. Add another admin?';
    }

    private function existingUser(array $attributes = []): User
    {
        $user = $this->userWithRoles(UserRole::Student);
        $user->forceFill([
            'name' => 'Existing Person',
            'email' => self::EMAIL,
            'created_at' => '2026-01-02 03:04:05',
            ...$attributes,
        ])->save();

        return $user;
    }

    private function assertRoles(array $expected, User $user): void
    {
        $this->assertEqualsCanonicalizing($expected, $user->roles()->get()->pluck('name.value')->all());
    }
}
