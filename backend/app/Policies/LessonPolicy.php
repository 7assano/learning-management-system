<?php

namespace App\Policies;

use App\Enums\CourseStatus;
use App\Enums\UserRole;
use App\Models\Lesson;
use App\Models\User;
use App\Repositories\EnrollmentRepository;

class LessonPolicy
{
    public function __construct(private readonly EnrollmentRepository $enrollments) {}

    /**
     * Read the content of a lesson. Guests can read preview lessons.
     */
    public function view(?User $user, Lesson $lesson): bool
    {
        $course = $lesson->section->course;

        if ($lesson->is_preview && $course->status === CourseStatus::Published) {
            return true;
        }

        if ($user === null) {
            return false;
        }

        // Each way in needs its role now, whatever the user owned or joined before.
        return ($course->instructor_id === $user->id && $user->hasRole(UserRole::Instructor))
            || ($course->status !== CourseStatus::Draft
                && $this->enrollments->hasActive($user, $course)
                && $user->hasRole(UserRole::Student))
            || $user->hasRole(UserRole::Admin);
    }
}
