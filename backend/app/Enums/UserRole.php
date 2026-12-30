<?php

namespace App\Enums;

/**
 * The fixed set of roles. Values are stored in "roles.name".
 */
enum UserRole: string
{
    case Admin = 'admin';
    case Instructor = 'instructor';
    case Student = 'student';
}
