<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

/**
 * API requests here use get() and post() rather than getJson() and postJson(),
 * so they do not ask for JSON in the Accept header.
 */
class ApiErrorResponseTest extends TestCase
{
    public function test_unauthenticated(): void
    {
        $this->apiRoute(fn () => 'ok', 'auth:sanctum');

        $this->assertApiError($this->get('/api/_test'), 401, 'unauthenticated');
    }

    public function test_forbidden_keeps_the_given_reason(): void
    {
        $this->apiRoute(fn () => abort(403, 'You are not enrolled in this course.'));

        $this->assertApiError($this->get('/api/_test'), 403, 'forbidden')
            ->assertJsonPath('message', 'You are not enrolled in this course.');
    }

    public function test_unknown_url_is_not_found(): void
    {
        $this->assertApiError($this->get('/api/v1/missing'), 404, 'not_found');
    }

    public function test_missing_model_is_not_found_without_naming_the_model(): void
    {
        $this->apiRoute(fn () => throw (new ModelNotFoundException)->setModel(User::class, [5]));

        $response = $this->assertApiError($this->get('/api/_test'), 404, 'not_found');

        $this->assertStringNotContainsString('User', $response->getContent());
    }

    public function test_method_not_allowed(): void
    {
        Route::middleware('api')->get('/api/_test', fn () => 'ok');

        $this->assertApiError($this->post('/api/_test'), 405, 'method_not_allowed')
            ->assertHeader('Allow');
    }

    public function test_csrf_token_mismatch(): void
    {
        $this->apiRoute(fn () => throw new TokenMismatchException);

        $this->assertApiError($this->post('/api/_test'), 419, 'csrf_token_mismatch');
    }

    public function test_validation_failed_lists_the_errors(): void
    {
        $this->apiRoute(fn (Request $request) => $request->validate(['email' => 'required']));

        $this->post('/api/_test')->assertStatus(422)->assertExactJson([
            'message' => 'The given data was invalid.',
            'code' => 'validation_failed',
            'errors' => ['email' => ['The email field is required.']],
        ]);
    }

    public function test_too_many_requests(): void
    {
        $this->apiRoute(fn () => 'ok', 'throttle:1,1');

        $this->get('/api/_test')->assertOk();

        $this->assertApiError($this->get('/api/_test'), 429, 'too_many_requests')
            ->assertHeader('Retry-After');
    }

    public function test_server_error_is_reported_but_reveals_nothing_even_in_debug_mode(): void
    {
        config(['app.debug' => true]);
        Exceptions::fake();
        $this->apiRoute(fn () => throw new RuntimeException('secret-detail'));

        $this->get('/api/_test')->assertStatus(500)->assertExactJson([
            'message' => 'Something went wrong. Please try again later.',
            'code' => 'server_error',
        ]);

        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_statuses_outside_the_table_use_the_same_shape(): void
    {
        $this->apiRoute(fn () => abort(409, 'Already enrolled.'));

        $this->assertApiError($this->get('/api/_test'), 409, 'conflict')
            ->assertJsonPath('message', 'Already enrolled.');
    }

    public function test_pages_outside_the_api_keep_laravels_error_handling(): void
    {
        Route::middleware('web')->get('/_test/form', fn (Request $request) => $request->validate(['email' => 'required']));
        Route::middleware(['web', 'auth'])->get('/_test/private', fn () => 'ok');
        Route::get('/_test/login', fn () => 'login')->name('login');
        Route::getRoutes()->refreshNameLookups();

        $this->assertStringStartsWith(
            'text/html',
            $this->get('/missing')->assertNotFound()->headers->get('Content-Type'),
        );
        $this->getJson('/missing')->assertNotFound()->assertJsonMissingPath('code');
        $this->get('/_test/form')->assertRedirect()->assertSessionHasErrors('email');
        $this->get('/_test/private')->assertRedirect('/_test/login');
    }

    private function apiRoute(callable $action, string ...$middleware): void
    {
        Route::middleware(['api', ...$middleware])->any('/api/_test', $action);
    }

    private function assertApiError(TestResponse $response, int $status, string $code): TestResponse
    {
        $response->assertStatus($status)
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('code', $code);

        $this->assertSame(['message', 'code'], array_keys($response->json()));
        $this->assertNotEmpty($response->json('message'));

        return $response;
    }
}
