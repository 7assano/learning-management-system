<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Http\Middleware\EnsureSameUser;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Section;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A tab that still shows Sara, after Omar logged in from another tab.
 */
class SameUserTest extends AuthTestCase
{
    /** Routes that must work whoever is shown. */
    private const EXEMPT = ['api.v1.auth.register', 'api.v1.auth.login', 'api.v1.auth.me'];

    private User $sara;

    private User $omar;

    private Course $course;

    private Lesson $lesson;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sara = $this->userWithRoles(UserRole::Student);
        $this->omar = $this->userWithRoles(UserRole::Student, UserRole::Instructor, UserRole::Admin);
        $this->course = Course::factory()->published()->create();
        $this->lesson = Lesson::factory()->for(Section::factory()->for($this->course))->create();
    }

    /**
     * Omar could do each of these himself, so only the header stops them.
     */
    #[DataProvider('changes')]
    public function test_an_old_tab_cannot_change_anything_for_the_new_user(
        string $method, string $uri, bool $isEnrolled, bool $isCompleted,
    ): void {
        if ($isEnrolled) {
            $enrollment = Enrollment::factory()->for($this->omar)->for($this->course)->create();

            if ($isCompleted) {
                LessonProgress::factory()->for($enrollment)->for($this->lesson)->create();
            }
        }

        $uri = str_replace(['{slug}', '{lesson}'], [$this->course->slug, $this->lesson->id], $uri);
        $this->actAs($this->omar);
        $before = $this->data();

        [$response, $writes] = $this->recordWrites(fn () => $this->showing($this->sara->id, $method, $uri));

        $this->assertApiError($response, 409, 'user_changed');
        $this->assertSame([], $writes);
        $this->assertSame($before, $this->data());

        // It is Omar's own tab that can do it.
        $this->showing($this->omar->id, $method, $uri)->assertSuccessful();
        $this->assertNotSame($before, $this->data());
    }

    public static function changes(): array
    {
        return [
            'enrolling' => ['POST', '/api/v1/courses/{slug}/enrollment', false, false],
            'cancelling' => ['DELETE', '/api/v1/courses/{slug}/enrollment', true, false],
            'completing' => ['PUT', '/api/v1/lessons/{lesson}/completion', true, false],
            'undoing' => ['DELETE', '/api/v1/lessons/{lesson}/completion', true, true],
        ];
    }

    public function test_an_old_tab_cannot_log_the_new_user_out(): void
    {
        $this->actAs($this->omar);
        $session = DB::table('sessions')->sole()->id;

        $this->assertApiError($this->showing($this->sara->id, 'POST', '/api/v1/auth/logout'), 409, 'user_changed');
        $this->assertSame($session, DB::table('sessions')->sole()->id);
        $this->spa('GET', '/api/v1/auth/me')->assertOk()->assertJsonPath('data.id', $this->omar->id);

        $this->showing($this->omar->id, 'POST', '/api/v1/auth/logout')->assertNoContent();
        $this->assertDatabaseMissing('sessions', ['id' => $session]);
        $this->assertApiError($this->spa('GET', '/api/v1/auth/me'), 401, 'unauthenticated');
    }

    #[DataProvider('reads')]
    public function test_an_old_tab_gets_no_data_of_the_new_user(string $uri): void
    {
        $enrollment = Enrollment::factory()->for($this->omar)->for($this->course)->create();
        $uri = str_replace(
            ['{slug}', '{lesson}', '{enrollment}'],
            [$this->course->slug, $this->lesson->id, $enrollment->id],
            $uri,
        );
        $this->actAs($this->omar);

        // Also a tab in which nobody was logged in.
        foreach ([$this->sara->id, 'guest'] as $shown) {
            $this->assertApiError($this->showing($shown, 'GET', $uri), 409, 'user_changed');
        }

        $this->showing($this->omar->id, 'GET', $uri)->assertOk();
    }

    public static function reads(): array
    {
        return array_map(fn (string $uri): array => [$uri], [
            'enrollment' => '/api/v1/courses/{slug}/enrollment',
            'enrollments' => '/api/v1/me/enrollments',
            'details' => '/api/v1/me/enrollments/{enrollment}',
            'lesson' => '/api/v1/lessons/{lesson}',
            'course' => '/api/v1/courses/{slug}',
            'instructor' => '/api/v1/instructor/courses',
            'users' => '/api/v1/users',
        ]);
    }

    public function test_the_session_can_always_be_read(): void
    {
        $this->actAs($this->omar);

        foreach ([$this->sara->id, 'guest', 'x'] as $shown) {
            $this->showing($shown, 'GET', '/api/v1/auth/me')->assertOk()
                ->assertJsonPath('data.id', $this->omar->id);
        }

        $this->send('GET', '/sanctum/csrf-cookie', headers: ['X-User-Id' => (string) $this->sara->id])
            ->assertNoContent();
    }

    public function test_logging_in_and_registering_answer_as_before(): void
    {
        $login = ['email' => $this->omar->email, 'password' => self::PASSWORD];

        $this->showing($this->sara->id, 'POST', '/api/v1/auth/login', $login)->assertOk();
        $this->assertApiError($this->showing('guest', 'POST', '/api/v1/auth/login', $login), 409, 'conflict');
        $this->assertApiError($this->showing('guest', 'POST', '/api/v1/auth/register', []), 409, 'conflict');
    }

    /**
     * The header only stops requests. It never lets one through.
     */
    public function test_the_header_gives_no_access(): void
    {
        $admin = $this->userWithRoles(UserRole::Admin);

        // Nobody is logged in.
        $this->assertApiError($this->showing($admin->id, 'GET', '/api/v1/users'), 401, 'unauthenticated');
        $this->assertApiError(
            $this->showing($this->sara->id, 'GET', "/api/v1/lessons/{$this->lesson->id}"), 401, 'unauthenticated',
        );
        $this->showing($this->sara->id, 'GET', '/api/v1/courses')->assertOk();

        // A student who names an admin, and then herself.
        $this->actAs($this->sara);
        $this->assertApiError($this->showing($admin->id, 'GET', '/api/v1/users'), 409, 'user_changed');
        $this->assertApiError($this->showing($this->sara->id, 'GET', '/api/v1/users'), 403, 'forbidden');
    }

    #[DataProvider('wrongValues')]
    public function test_only_the_exact_id_is_accepted(string $value): void
    {
        $this->actAs($this->omar);

        $this->assertApiError(
            $this->showing(str_replace('ID', (string) $this->omar->id, $value), 'GET', '/api/v1/me/enrollments'),
            409, 'user_changed',
        );
    }

    public static function wrongValues(): array
    {
        return array_map(fn (string $value): array => [$value], ['', '0ID', 'ID.0', '+ID', 'ID, ID', 'ID x', 'null']);
    }

    public function test_the_header_can_be_left_out(): void
    {
        $this->actAs($this->omar);

        $this->spa('GET', '/api/v1/me/enrollments')->assertOk();
        $this->spa('POST', "/api/v1/courses/{$this->course->slug}/enrollment")->assertCreated();
    }

    public function test_nothing_is_said_about_what_the_request_asked_for(): void
    {
        $this->actAs($this->omar);

        $this->assertApiError($this->showing($this->sara->id, 'PUT', '/api/v1/lessons/999999/completion'), 409, 'user_changed');
        $this->assertApiError($this->showing($this->sara->id, 'PUT', '/api/v1/users/999999/roles/admin'), 409, 'user_changed');
    }

    /**
     * New routes are covered too, unless somebody leaves them out on purpose.
     */
    public function test_every_other_route_checks_the_user(): void
    {
        $routes = collect(Route::getRoutes())->filter(
            fn (RoutingRoute $route): bool => str_starts_with($route->uri(), 'api/v1/'),
        );
        $unchecked = $routes->reject(fn (RoutingRoute $route): bool => in_array(
            EnsureSameUser::class, app('router')->gatherRouteMiddleware($route), true,
        ));

        $this->assertGreaterThan(30, $routes->count());
        $this->assertEqualsCanonicalizing(self::EXEMPT, $unchecked->map->getName()->values()->all());
    }

    private function showing(int|string $user, string $method, string $uri, array $data = []): TestResponse
    {
        if (! isset($this->cookies['XSRF-TOKEN'])) {
            $this->spa('GET', '/api/v1/categories');
        }

        return $this->send($method, $uri, $data, [
            'X-XSRF-TOKEN' => $this->cookies['XSRF-TOKEN'],
            'X-User-Id' => (string) $user,
        ]);
    }

    /**
     * Everything that these requests could change.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function data(): array
    {
        return collect(['enrollments', 'lesson_progress'])->mapWithKeys(fn (string $table): array => [
            $table => DB::table($table)->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all(),
        ])->all();
    }

    /**
     * The queries that change data, also those that were rolled back. The session
     * itself is saved with every request.
     *
     * @param  callable(): TestResponse  $request
     * @return array{TestResponse, list<string>}
     */
    private function recordWrites(callable $request): array
    {
        $writes = [];
        DB::listen(function (QueryExecuted $query) use (&$writes): void {
            if (preg_match('/^\s*(insert|update|delete|replace)\b/i', $query->sql) && ! str_contains($query->sql, 'sessions')) {
                $writes[] = $query->sql;
            }
        });
        $response = $request();
        $recorded = $writes;

        return [$response, $recorded];
    }
}
