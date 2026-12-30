<?php

namespace App\Enums;

/**
 * Values are stored in "enrollments.status".
 */
enum EnrollmentStatus: string
{
    case Active = 'active';
    case Cancelled = 'cancelled';
}
