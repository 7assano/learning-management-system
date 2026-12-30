<?php

namespace App\Enums;

/**
 * Values are stored in "courses.status".
 */
enum CourseStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Archived = 'archived';
}
