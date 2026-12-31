<?php

namespace App\Exceptions;

use App\Enums\CourseStatus;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * An expected API failure with its own error code. The message is shown to the client.
 */
class ApiException extends HttpException
{
    private function __construct(int $status, public readonly string $errorCode, string $message)
    {
        parent::__construct($status, $message);
    }

    /**
     * Does not say whether the email or the password was wrong.
     */
    public static function invalidCredentials(): self
    {
        return new self(401, 'invalid_credentials', 'The email or password is incorrect.');
    }

    public static function sessionRequired(): self
    {
        return new self(400, 'session_required', 'This request needs a session. Send it from the frontend application.');
    }

    public static function userChanged(): self
    {
        return new self(409, 'user_changed', 'Another user is logged in now. Nothing was done.');
    }

    public static function categoryInUse(): self
    {
        return new self(409, 'category_in_use', 'This category has courses and cannot be deleted.');
    }

    public static function courseSlugLocked(): self
    {
        return new self(409, 'course_slug_locked', 'The slug cannot change after the course was published.');
    }

    public static function courseHasEnrollments(): self
    {
        return new self(409, 'course_has_enrollments', 'This course has enrollments and cannot be deleted. Archive it instead.');
    }

    public static function courseNeedsLesson(): self
    {
        return new self(409, 'course_needs_lesson', 'A published or archived course must have at least one lesson.');
    }

    public static function ownCourse(): self
    {
        return new self(409, 'own_course', 'You cannot enroll in your own course.');
    }

    public static function enrollmentRequired(): self
    {
        return new self(403, 'enrollment_required', 'Enroll in the course to view this lesson.');
    }

    public static function courseStatusConflict(CourseStatus $current): self
    {
        return new self(409, 'course_status_conflict', "This is not possible while the course is {$current->value}.");
    }
}
