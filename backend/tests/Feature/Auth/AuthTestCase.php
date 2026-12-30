<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Tests\Support\EnforcedCsrfToken;
use Tests\TestCase;

/**
 * Talks to the API the way the frontend does: real cookies, CSRF checks on
 * and sessions in the database.
 */
abstract class AuthTestCase extends TestCase
{
    use RefreshDatabase;

    protected const FRONTEND = 'http://localhost:5173';

    protected const PASSWORD = 'correct-password';

    /** @var array<string, string> Encrypted cookies, as a browser stores them. */
    protected array $cookies = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'sanctum.stateful' => ['localhost:5173'],
            'sanctum.middleware.validate_csrf_token' => EnforcedCsrfToken::class,
            'session.driver' => 'database',
            'session.lottery' => [0, 100], // Random cleanup would change query counts.
        ]);

        $this->seed(RoleSeeder::class);
    }

    /**
     * Send a request from the frontend, fetching the CSRF cookie first if needed.
     */
    protected function spa(string $method, string $uri, array $data = []): TestResponse
    {
        if (! isset($this->cookies['XSRF-TOKEN'])) {
            $this->send('GET', '/sanctum/csrf-cookie')->assertNoContent();
        }

        return $this->send($method, $uri, $data, ['X-XSRF-TOKEN' => $this->cookies['XSRF-TOKEN']]);
    }

    protected function send(string $method, string $uri, array $data = [], array $headers = []): TestResponse
    {
        // Each request must rely on its cookies, not on objects left from the last one.
        Auth::forgetGuards();
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');

        $response = $this->withCredentials()
            ->withUnencryptedCookies($this->cookies)
            ->json($method, $uri, $data, ['Origin' => self::FRONTEND, ...$headers]);

        foreach ($response->headers->getCookies() as $cookie) {
            $this->cookies[$cookie->getName()] = $cookie->getValue();
        }

        return $response;
    }

    protected function userWithRoles(UserRole ...$roles): User
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $user->roles()->attach(Role::whereIn('name', $roles)->get());

        return $user;
    }

    protected function actAs(User $user): void
    {
        $this->spa('POST', '/api/v1/auth/login', [
            'email' => $user->email,
            'password' => self::PASSWORD,
        ])->assertOk();
    }

    protected function sessionCookie(): string
    {
        return $this->cookies[config('session.cookie')];
    }

    protected function assertApiError(TestResponse $response, int $status, string $code): TestResponse
    {
        return $response->assertStatus($status)
            ->assertJsonPath('code', $code)
            ->assertJsonMissingPath('data');
    }
}
