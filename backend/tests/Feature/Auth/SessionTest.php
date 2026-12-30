<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Route;

class SessionTest extends AuthTestCase
{
    public function test_me_returns_the_user_with_all_roles_and_no_secrets(): void
    {
        $user = $this->loggedInUser();
        $user->roles()->attach(Role::whereIn('name', [UserRole::Student, UserRole::Instructor])->get());

        $this->spa('GET', '/api/v1/auth/me')->assertOk()->assertExactJson(['data' => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'roles' => ['instructor', 'student'],
        ]]);
    }

    public function test_logging_out_ends_the_session(): void
    {
        $this->loggedInUser();
        $session = $this->sessionCookie();
        $token = $this->cookies['XSRF-TOKEN'];

        $this->spa('POST', '/api/v1/auth/logout')->assertNoContent();
        $this->assertApiError($this->spa('GET', '/api/v1/auth/me'), 401, 'unauthenticated');

        // The old CSRF token no longer works with the new session.
        $this->assertApiError(
            $this->send('POST', '/api/v1/auth/login', [], ['X-XSRF-TOKEN' => $token]), 419, 'csrf_token_mismatch',
        );

        // A copy of the old session cookie is useless too.
        $this->cookies[config('session.cookie')] = $session;
        $this->assertApiError($this->spa('GET', '/api/v1/auth/me'), 401, 'unauthenticated');
    }

    public function test_logging_out_needs_a_csrf_token(): void
    {
        $this->loggedInUser();

        $this->assertApiError($this->send('POST', '/api/v1/auth/logout'), 419, 'csrf_token_mismatch');

        $this->spa('GET', '/api/v1/auth/me')->assertOk();
    }

    public function test_guests_are_unauthenticated(): void
    {
        $this->assertApiError($this->spa('GET', '/api/v1/auth/me'), 401, 'unauthenticated');
        $this->assertApiError($this->spa('POST', '/api/v1/auth/logout'), 401, 'unauthenticated');
    }

    public function test_requests_without_a_session_are_unauthenticated(): void
    {
        $this->assertApiError($this->getJson('/api/v1/auth/me'), 401, 'unauthenticated');
        $this->assertApiError($this->postJson('/api/v1/auth/logout'), 401, 'unauthenticated');
    }

    public function test_routes_have_versioned_names_and_urls(): void
    {
        foreach (['register', 'login', 'logout', 'me'] as $name) {
            $this->assertSame("/api/v1/auth/{$name}", route("api.v1.auth.{$name}", absolute: false));
        }

        $this->assertCount(4, collect(Route::getRoutes())->filter(
            fn ($route) => str_starts_with($route->uri(), 'api/v1/auth/'),
        ));
    }

    private function loggedInUser(): User
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);

        $this->spa('POST', '/api/v1/auth/login', [
            'email' => $user->email,
            'password' => self::PASSWORD,
        ])->assertOk();

        return $user;
    }
}
