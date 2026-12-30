<?php

namespace App\Enums;

/**
 * Values are stored in "lessons.type".
 */
enum LessonType: string
{
    case Text = 'text';
    case Video = 'video';
}
