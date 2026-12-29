<?php

namespace Tests\Feature\Auth;

use App\Models\Role;
use App\Models\User;
use App\Services\AuthService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;

class RegisterTest extends AuthTestCase
{
    public function test_a_visitor_registers_as_a_student_and_is_logged_in(): void
    {
        $response = $this->spa('POST', '/api/v1/auth/register', $this->input())->assertCreated();

        $user = User::sole();
        $response->assertExactJson(['data' => [
            'id' => $user->id,
            'name' => 'Sara',
            'email' => 'sara@example.com',
            'roles' => ['student'],
        ]]);
        $this->assertTrue(Hash::check(self::PASSWORD, $user->password));

        $this->spa('GET', '/api/v1/auth/me')->assertOk()->assertJsonPath('data.id', $user->id);
    }

    public function test_registering_replaces_the_session_id(): void
    {
        $this->send('GET', '/sanctum/csrf-cookie');
        $before = $this->sessionCookie();

        $this->spa('POST', '/api/v1/auth/register', $this->input())->assertCreated();
        $this->assertDatabaseCount('sessions', 1);

        // The old cookie must not lead to the logged-in session.
        $this->cookies[config('session.cookie')] = $before;
        $this->assertApiError($this->spa('GET', '/api/v1/auth/me'), 401, 'unauthenticated');
    }

    public function test_the_client_cannot_choose_a_role(): void
    {
        $this->spa('POST', '/api/v1/auth/register', $this->input([
            'role' => 'admin',
            'roles' => ['admin'],
        ]))->assertCreated()->assertJsonPath('data.roles', ['student']);
    }

    public function test_the_email_is_unique_whatever_its_case(): void
    {
        User::factory()->create(['email' => 'sara@example.com']);

        $this->assertInvalid(['email' => 'SARA@Example.com'], 'email');
    }

    public function test_an_email_taken_after_validation_is_a_validation_error(): void
    {
        User::factory()->create(['email' => 'sara@example.com']);

        $this->expectException(ValidationException::class);

        app(AuthService::class)->register('Sara', 'sara@example.com', self::PASSWORD);
    }

    #[DataProvider('invalidInput')]
    public function test_invalid_input_is_rejected(array $input, string $field): void
    {
        $this->assertInvalid($input, $field);
    }

    public static function invalidInput(): array
    {
        return [
            'no name' => [['name' => ''], 'name'],
            'long name' => [['name' => str_repeat('a', 256)], 'name'],
            'no email' => [['email' => null], 'email'],
            'malformed email' => [['email' => 'sara'], 'email'],
            'email is a list' => [['email' => ['sara@example.com']], 'email'],
            'long email' => [['email' => str_repeat('a', 250).'@example.com'], 'email'],
            'no password' => [['password' => ''], 'password'],
            'short password' => [self::passwords('1234567'), 'password'],
            'unconfirmed password' => [['password_confirmation' => 'different'], 'password'],
            'password over 72 bytes' => [self::passwords(str_repeat('a', 73)), 'password'],
            'password with a null character' => [self::passwords("password\0suffix"), 'password'],
        ];
    }

    public function test_the_password_limit_counts_bytes_not_characters(): void
    {
        $tooLong = str_repeat('م', 37);
        $this->assertLessThan(72, mb_strlen($tooLong));
        $this->assertSame(74, strlen($tooLong));

        $this->assertInvalid(self::passwords($tooLong), 'password')
            ->assertJsonPath('errors.password.0', 'The password field must not be greater than 72 bytes.');

        $longest = str_repeat('م', 36);
        $this->assertSame(72, strlen($longest));

        $this->spa('POST', '/api/v1/auth/register', $this->input(self::passwords($longest)))->assertCreated();
        $this->spa('POST', '/api/v1/auth/logout')->assertNoContent();
        $this->spa('POST', '/api/v1/auth/login', ['email' => 'sara@example.com', 'password' => $longest])->assertOk();
    }

    public function test_no_user_is_saved_when_the_role_cannot_be_assigned(): void
    {
        Role::query()->delete();

        $this->assertApiError(
            $this->spa('POST', '/api/v1/auth/register', $this->input()), 500, 'server_error',
        );

        $this->assertDatabaseCount('users', 0);
    }

    public function test_a_logged_in_user_cannot_register(): void
    {
        $this->spa('POST', '/api/v1/auth/register', $this->input())->assertCreated();

        $this->assertApiError(
            $this->spa('POST', '/api/v1/auth/register', $this->input(['email' => 'other@example.com'])),
            409, 'conflict',
        );
        $this->assertDatabaseCount('users', 1);
    }

    public function test_it_needs_a_session(): void
    {
        $this->assertApiError(
            $this->postJson('/api/v1/auth/register', $this->input()), 400, 'session_required',
        );
        $this->assertDatabaseCount('users', 0);
    }

    public function test_it_needs_a_csrf_token(): void
    {
        $this->assertApiError(
            $this->send('POST', '/api/v1/auth/register', $this->input()), 419, 'csrf_token_mismatch',
        );
        $this->assertDatabaseCount('users', 0);
    }

    public function test_an_address_can_try_ten_times_an_hour(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->spa('POST', '/api/v1/auth/register')->assertStatus(422);
        }

        $this->assertApiError(
            $this->spa('POST', '/api/v1/auth/register', $this->input()), 429, 'too_many_requests',
        )->assertHeader('Retry-After');

        $this->travel(61)->minutes();
        $this->spa('POST', '/api/v1/auth/register', $this->input())->assertCreated();
    }

    private function assertInvalid(array $input, string $field)
    {
        $users = User::count();

        $response = $this->assertApiError(
            $this->spa('POST', '/api/v1/auth/register', $this->input($input)), 422, 'validation_failed',
        );

        $this->assertSame([$field], array_keys($response->json('errors')));
        $this->assertDatabaseCount('users', $users);

        return $response;
    }

    private function input(array $overrides = []): array
    {
        return [
            'name' => 'Sara',
            'email' => 'sara@example.com',
            ...self::passwords(self::PASSWORD),
            ...$overrides,
        ];
    }

    private static function passwords(string $password): array
    {
        return ['password' => $password, 'password_confirmation' => $password];
    }
}
