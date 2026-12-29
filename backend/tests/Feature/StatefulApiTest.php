<?php

namespace Tests\Feature;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class StatefulApiTest extends TestCase
{
    private const FRONTEND = 'http://localhost:5173';

    private const OTHER_ORIGIN = 'http://evil.example';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'cors.allowed_origins' => [self::FRONTEND],
            'sanctum.stateful' => ['localhost:5173'],
            'sanctum.middleware.validate_csrf_token' => EnforcedCsrfToken::class,
        ]);

        // Exists only during these tests; it is not part of the API.
        Route::middleware('api')->any('/api/_test', fn (Request $request) => [
            'stateful' => $request->hasSession(),
        ]);
    }

    public function test_requests_from_the_frontend_use_a_session(): void
    {
        $this->getJson('/api/_test', ['Origin' => self::FRONTEND])
            ->assertOk()
            ->assertExactJson(['stateful' => true]);
    }

    public function test_requests_from_other_origins_do_not_use_a_session(): void
    {
        $this->getJson('/api/_test', ['Origin' => self::OTHER_ORIGIN])
            ->assertOk()
            ->assertExactJson(['stateful' => false]);
    }

    public function test_frontend_writes_without_a_csrf_token_are_rejected(): void
    {
        $this->postJson('/api/_test', [], ['Origin' => self::FRONTEND])
            ->assertStatus(419);
    }

    public function test_frontend_writes_with_the_csrf_cookie_token_are_accepted(): void
    {
        $response = $this->get('/sanctum/csrf-cookie', ['Origin' => self::FRONTEND])
            ->assertNoContent();

        $session = config('session.cookie');

        $this->withCredentials()
            ->withUnencryptedCookie($session, $response->getCookie($session, false)->getValue())
            ->postJson('/api/_test', [], [
                'Origin' => self::FRONTEND,
                'X-XSRF-TOKEN' => $response->getCookie('XSRF-TOKEN', false)->getValue(),
            ])
            ->assertOk()
            ->assertExactJson(['stateful' => true]);
    }

    public function test_cors_allows_the_frontend_with_credentials(): void
    {
        $this->preflight(self::FRONTEND)
            ->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', self::FRONTEND)
            ->assertHeader('Access-Control-Allow-Credentials', 'true');
    }

    public function test_cors_does_not_allow_other_origins(): void
    {
        $allowed = $this->preflight(self::OTHER_ORIGIN)
            ->headers->get('Access-Control-Allow-Origin');

        $this->assertNotContains($allowed, ['*', self::OTHER_ORIGIN]);
    }

    private function preflight(string $origin)
    {
        return $this->options('/api/_test', [], [
            'Origin' => $origin,
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'content-type,x-xsrf-token',
        ]);
    }
}

/**
 * Laravel skips CSRF checks while running tests. This keeps them on.
 */
class EnforcedCsrfToken extends ValidateCsrfToken
{
    protected function runningUnitTests(): bool
    {
        return false;
    }
}
