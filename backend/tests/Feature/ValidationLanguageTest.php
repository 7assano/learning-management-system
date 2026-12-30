<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Section;
use App\Support\ValidationMessage;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Lang;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Auth\AuthTestCase;

/**
 * Validation messages in Arabic and English.
 */
class ValidationLanguageTest extends AuthTestCase
{
    #[DataProvider('languages')]
    public function test_the_request_chooses_the_language(?string $header, string $expected): void
    {
        $headers = $header === null ? [] : ['Accept-Language' => $header];
        // Symfony's test requests ask for English by default.
        $server = $header === null ? ['HTTP_ACCEPT_LANGUAGE' => null] : [];

        $this->withServerVariables($server)->getJson('/api/v1/courses?page=0', $headers)
            ->assertStatus(422)
            ->assertExactJson([
                'message' => 'The given data was invalid.',
                'code' => 'validation_failed',
                'errors' => ['page' => [$expected]],
            ]);
    }

    public static function languages(): array
    {
        $english = 'The page field must be between 1 and 100000.';
        $arabic = 'يجب أن تكون قيمة حقل رقم الصفحة بين 1 و100000.';

        return [
            'none' => [null, $english],
            'Arabic' => ['ar', $arabic],
            'Arabic of a country' => ['ar-EG,ar;q=0.9,en;q=0.8', $arabic],
            'English first' => ['en-US,en;q=0.9,ar;q=0.8', $english],
            'Arabic refused' => ['ar;q=0', $english],
            'unknown first, then Arabic' => ['fr,ar;q=0.5', $arabic],
            'unknown' => ['fr', $english],
            'any' => ['*', $english],
            'nonsense' => ['../../ar', $english],
        ];
    }

    public function test_a_request_does_not_keep_the_language_of_the_last_one(): void
    {
        $error = fn (array $headers) => $this->getJson('/api/v1/courses?page=0', $headers)->json('errors.page.0');

        $english = $error([]);
        $this->assertNotSame($english, $error(['Accept-Language' => 'ar']));
        $this->assertSame($english, $error([]));
    }

    public function test_only_the_validation_messages_are_translated(): void
    {
        foreach (['/api/v1/courses/missing', '/api/v1/auth/me'] as $url) {
            $this->assertSame(
                $this->getJson($url)->json(),
                $this->getJson($url, ['Accept-Language' => 'ar'])->json(),
            );
        }
    }

    public function test_every_message_is_translated_with_the_same_placeholders(): void
    {
        // Laravel's own messages together with those in lang/en.
        $messages = fn (string $locale): array => Arr::dot(Arr::except(
            Lang::getLoader()->load($locale, 'validation'), ['custom', 'attributes', 'values'],
        ));
        $placeholders = function (string $message): array {
            preg_match_all('/:[a-z]+/', $message, $matches);

            return array_values(array_unique(Arr::sort($matches[0])));
        };
        $english = $messages('en');
        $arabic = $messages('ar');

        $this->assertArrayHasKey('max_bytes', $english);
        $this->assertArrayHasKey('required', $english);
        $this->assertEqualsCanonicalizing(array_keys($english), array_keys($arabic));

        foreach ($english as $key => $message) {
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $arabic[$key], $key);
            $this->assertSame($placeholders($message), $placeholders($arabic[$key]), $key);
        }
    }

    /**
     * Sends invalid input to every form. A field without an Arabic name would
     * show in English letters.
     */
    public function test_no_form_shows_english_in_arabic_messages(): void
    {
        $user = $this->userWithRoles(...UserRole::cases());
        Category::factory()->create(['name' => 'Taken', 'slug' => 'taken']);
        $course = Course::factory()->for($user, 'instructor')->create(['slug' => 'taken']);
        $lesson = Lesson::factory()->for(Section::factory()->for($course))->create();
        $long = str_repeat('a', 60000);

        // Every value has the wrong type, then every value is too long or out of range.
        $lists = fn (string ...$fields): array => array_fill_keys($fields, [[]]);
        $limits = ['page' => 0, 'per_page' => 101, 'search' => $long, 'category' => $long, 'status' => 'x'];
        $details = ['content', 'video_url', 'duration_seconds', 'is_preview'];

        $guest = [
            ['POST', 'auth/register', []],
            ['POST', 'auth/register', $lists('name', 'email', 'password')],
            ['POST', 'auth/register', ['name' => $long, 'email' => $user->email, 'password' => 'short']],
            ['POST', 'auth/register', ['name' => 'A', 'email' => 'x', 'password' => $long."\0"]],
            ['POST', 'auth/login', []],
            ['POST', 'auth/login', ['email' => 'x', 'password' => []]],
            ['GET', 'courses?'.http_build_query($limits), []],
        ];
        $signedIn = [
            ['GET', 'me/enrollments?'.http_build_query($limits), []],
            ['GET', 'instructor/courses?'.http_build_query($limits), []],
            ['GET', 'admin/courses?'.http_build_query($limits), []],
            ['GET', 'users?'.http_build_query($limits), []],
            ['POST', 'admin/categories', []],
            ['POST', 'admin/categories', ['name' => 'Taken', 'slug' => 'taken']],
            ['POST', 'admin/categories', ['name' => $long, 'slug' => 'Not Valid']],
            ['POST', 'instructor/courses', []],
            ['POST', 'instructor/courses', ['slug' => 'taken', 'category_id' => 999999, 'description' => $long]],
            ['PATCH', "instructor/courses/{$course->id}", $lists('title', 'slug', 'category_id', 'description')],
            ['POST', "instructor/courses/{$course->id}/sections", []],
            ['PUT', "instructor/courses/{$course->id}/sections/order", []],
            ['PUT', "instructor/courses/{$course->id}/sections/order", ['ids' => ['x']]],
            ['PUT', "instructor/courses/{$course->id}/sections/order", ['ids' => [999999]]],
            ['POST', "instructor/sections/{$lesson->section_id}/lessons", []],
            ['POST', "instructor/sections/{$lesson->section_id}/lessons", ['title' => 'A', 'type' => 'text']],
            ['POST', "instructor/sections/{$lesson->section_id}/lessons", ['title' => 'A', 'type' => 'video']],
            ['POST', "instructor/sections/{$lesson->section_id}/lessons", [
                'title' => 'A', 'type' => 'text', 'video_url' => 'https://example.com', 'duration_seconds' => 5,
            ]],
            ['PATCH', "instructor/lessons/{$lesson->id}", $lists('title', 'type', 'section_id', ...$details)],
            ['PATCH', "instructor/lessons/{$lesson->id}", [
                'content' => $long, 'video_url' => 'http://example.com', 'duration_seconds' => 0, 'is_preview' => 'x',
            ]],
            ['PATCH', "instructor/lessons/{$lesson->id}", ['section_id' => 999999]],
        ];

        $seen = $this->assertArabicErrors($guest);
        $this->actAs($user);
        $seen = [...$seen, ...$this->assertArabicErrors($signedIn)];

        // Each name in the language file was needed, and none is missing from these requests.
        $names = array_keys(Lang::getLoader()->load('ar', 'validation')['attributes']);
        $this->assertEqualsCanonicalizing($names, array_values(array_unique($seen)));
    }

    /**
     * Two requests can pass validation together, so the services check again.
     */
    public function test_messages_from_outside_the_validator_match_it(): void
    {
        $this->assertSame('The category id field is required.', ValidationMessage::for('required', 'category_id'));
        $this->assertSame(
            'The video url field is required when type is video.',
            ValidationMessage::for('required_if', 'video_url', 'type', 'video'),
        );
        $this->assertSame(
            'The ids field must hold every current item exactly once.', ValidationMessage::for('current_items', 'ids'),
        );

        App::setLocale('ar');

        $this->assertSame('حقل التصنيف مطلوب.', ValidationMessage::for('required', 'category_id'));
        $this->assertSame(
            'حقل رابط الفيديو مطلوب عندما تكون قيمة النوع هي فيديو.',
            ValidationMessage::for('required_if', 'video_url', 'type', 'video'),
        );
    }

    /**
     * @param  list<array{string, string, array<string, mixed>}>  $requests
     * @return list<string> The fields with errors.
     */
    private function assertArabicErrors(array $requests): array
    {
        $fields = [];

        foreach ($requests as [$method, $path, $data]) {
            $case = "{$method} {$path}";
            $response = $this->spaInArabic($method, "/api/v1/{$path}", $data);
            $this->assertSame(422, $response->status(), $case);
            $this->assertSame('validation_failed', $response->json('code'), $case);
            $this->assertSame('The given data was invalid.', $response->json('message'), $case);

            foreach ($response->json('errors') as $field => $messages) {
                $fields[] = preg_replace('/\.\d+/', '.*', $field);

                foreach ($messages as $message) {
                    $this->assertDoesNotMatchRegularExpression('/[A-Za-z_]|:\w/', $message, "{$case}: {$field}");
                }
            }
        }

        return $fields;
    }

    private function spaInArabic(string $method, string $uri, array $data): TestResponse
    {
        return $this->withHeader('Accept-Language', 'ar')->spa($method, $uri, $data);
    }
}
