<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

class CoursePolicy
{
    /**
     * Instructors reach only their own courses: CourseRepository looks up no others.
     */
    public function teach(User $actor): bool
    {
        return $actor->hasRole(UserRole::Instructor);
    }

    /**
     * Enroll, cancel, view their own enrollments and record progress. The
     * services check the course and the enrollment.
     */
    public function enroll(User $actor): bool
    {
        return $actor->hasRole(UserRole::Student);
    }

    /**
     * View every course, archive and restore. Does not include editing.
     */
    public function administer(User $actor): bool
    {
        return $actor->hasRole(UserRole::Admin);
    }
}
