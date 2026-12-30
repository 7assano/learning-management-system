<?php

namespace App\Repositories;

use App\Enums\EnrollmentStatus;
use App\Models\Course;
use App\Models\User;

class EnrollmentRepository
{
    public function hasActive(User $user, Course $course): bool
    {
        return $user->enrollments()
            ->where('course_id', $course->id)
            ->where('status', EnrollmentStatus::Active)
            ->exists();
    }
}
