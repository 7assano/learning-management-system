<?php

namespace Tests\Feature\Auth;

use App\Http\Middleware\EnsureGuestSession;
use App\Models\User;
use Illuminate\Hashing\HashManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;

class LoginTest extends AuthTestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'email' => 'sara@example.com',
            'password' => self::PASSWORD,
        ]);
    }

    public function test_a_user_logs_in_whatever_the_case_of_the_email(): void
    {
        $this->login(['email' => 'SARA@example.com'])->assertOk()->assertExactJson(['data' => [
            'id' => $this->user->id,
            'name' => $this->user->name,
            'email' => 'sara@example.com',
            'roles' => [],
        ]]);

        $this->spa('GET', '/api/v1/auth/me')->assertOk();
    }

    public function test_logging_in_replaces_the_session_id(): void
    {
        $this->send('GET', '/sanctum/csrf-cookie');
        $before = $this->sessionCookie();

        $this->login()->assertOk();
        $this->assertDatabaseCount('sessions', 1);

        $this->cookies[config('session.cookie')] = $before;
        $this->assertApiError($this->spa('GET', '/api/v1/auth/me'), 401, 'unauthenticated');
    }

    public function test_a_wrong_email_and_a_wrong_password_get_the_same_answer(): void
    {
        $wrongPassword = $this->assertApiError($this->login(['password' => 'wrong']), 401, 'invalid_credentials');
        $wrongEmail = $this->assertApiError($this->login(['email' => 'nobody@example.com']), 401, 'invalid_credentials');

        $this->assertSame($wrongPassword->getContent(), $wrongEmail->getContent());
        $this->assertApiError($this->spa('GET', '/api/v1/auth/me'), 401, 'unauthenticated');
    }

    public function test_an_unknown_email_costs_the_same_password_check(): void
    {
        $hasher = new class($this->app) extends HashManager
        {
            public array $checked = [];

            public function check($value, $hashedValue, array $options = [])
            {
                $this->checked[] = $this->info($hashedValue);

                return parent::check($value, $hashedValue, $options);
            }
        };
        Hash::swap($hasher);

        $this->login(['password' => 'wrong']);
        $this->login(['email' => 'nobody@example.com']);

        $this->assertCount(2, $hasher->checked);
        $this->assertSame('bcrypt', $hasher->checked[0]['algoName']);
        $this->assertSame($hasher->checked[0], $hasher->checked[1]);
    }

    public function test_the_email_and_password_are_required(): void
    {
        $response = $this->assertApiError($this->spa('POST', '/api/v1/auth/login'), 422, 'validation_failed');

        $this->assertSame(['email', 'password'], array_keys($response->json('errors')));
    }

    public function test_values_of_the_wrong_type_are_rejected(): void
    {
        $this->assertApiError($this->login(['email' => ['a'], 'password' => ['b']]), 422, 'validation_failed');
    }

    public function test_a_logged_in_user_cannot_log_in_again(): void
    {
        $this->login()->assertOk();

        $this->assertApiError($this->login(), 409, 'conflict');
    }

    public function test_it_needs_a_session(): void
    {
        $this->assertApiError(
            $this->postJson('/api/v1/auth/login', $this->credentials()), 400, 'session_required',
        );
    }

    public function test_the_session_check_does_not_look_at_the_origin(): void
    {
        $request = Request::create('/api/v1/auth/login', 'POST');
        $request->setLaravelSession($this->app['session.store']);
        $this->assertNull($request->headers->get('Origin'));

        $response = (new EnsureGuestSession)->handle($request, fn () => response('passed'));

        $this->assertSame('passed', $response->getContent());
    }

    public function test_it_needs_a_csrf_token(): void
    {
        $this->assertApiError(
            $this->send('POST', '/api/v1/auth/login', $this->credentials()), 419, 'csrf_token_mismatch',
        );
    }

    public function test_five_wrong_passwords_block_that_account_for_a_minute(): void
    {
        $other = User::factory()->create(['password' => self::PASSWORD]);

        for ($i = 0; $i < 5; $i++) {
            $this->login(['password' => 'wrong'])->assertStatus(401);
        }

        $this->assertApiError($this->login(), 429, 'too_many_requests')->assertHeader('Retry-After');
        $this->assertApiError($this->login(['email' => 'SARA@example.com']), 429, 'too_many_requests');

        $this->login(['email' => $other->email])->assertOk();
        $this->spa('POST', '/api/v1/auth/logout')->assertNoContent();

        $this->travel(61)->seconds();
        $this->login()->assertOk();
    }

    public function test_successful_logins_do_not_count_as_failures(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->login()->assertOk();
            $this->spa('POST', '/api/v1/auth/logout')->assertNoContent();
        }
    }

    /**
     * Also guards the counter key in AppServiceProvider, which depends on Laravel internals.
     */
    public function test_logging_in_clears_the_wrong_password_count(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->login(['password' => 'wrong'])->assertStatus(401);
        }

        $this->login()->assertOk();
        $this->spa('POST', '/api/v1/auth/logout')->assertNoContent();

        // A full new set of five attempts, then the block.
        for ($i = 0; $i < 5; $i++) {
            $this->login(['password' => 'wrong'])->assertStatus(401);
        }

        $this->assertApiError($this->login(), 429, 'too_many_requests');
    }

    public function test_logging_in_does_not_unblock_another_account(): void
    {
        $other = User::factory()->create(['password' => self::PASSWORD]);

        for ($i = 0; $i < 5; $i++) {
            $this->login(['email' => $other->email, 'password' => 'wrong'])->assertStatus(401);
        }

        $this->login()->assertOk();
        $this->spa('POST', '/api/v1/auth/logout')->assertNoContent();

        $this->assertApiError($this->login(['email' => $other->email]), 429, 'too_many_requests');
    }

    public function test_logging_in_does_not_clear_the_address_limit(): void
    {
        for ($i = 0; $i < 9; $i++) {
            $this->login(['email' => "user{$i}@example.com"])->assertStatus(401);
        }

        $this->login()->assertOk();
        $this->spa('POST', '/api/v1/auth/logout')->assertNoContent();

        for ($i = 9; $i < 19; $i++) {
            $this->login(['email' => "user{$i}@example.com"])->assertStatus(401);
        }

        // Twenty requests so far, so even correct credentials are blocked.
        $this->assertApiError($this->login(), 429, 'too_many_requests');
    }

    public function test_an_address_can_send_twenty_requests_a_minute(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->login(['email' => "user{$i}@example.com"])->assertStatus(401);
        }

        $this->assertApiError($this->login(), 429, 'too_many_requests');
    }

    private function login(array $overrides = []): TestResponse
    {
        return $this->spa('POST', '/api/v1/auth/login', $this->credentials($overrides));
    }

    private function credentials(array $overrides = []): array
    {
        return ['email' => 'sara@example.com', 'password' => self::PASSWORD, ...$overrides];
    }
}
