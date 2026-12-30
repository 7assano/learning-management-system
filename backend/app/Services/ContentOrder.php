<?php

namespace App\Services;

use App\Models\Lesson;
use App\Models\Section;
use App\Support\ValidationMessage;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

/**
 * Keeps the sections of a course, or the lessons of a section, at positions
 * 1, 2, 3 and so on. Callers must hold the lock on the course.
 */
class ContentOrder
{
    /**
     * @param  HasMany<Section|Lesson, covariant mixed>  $siblings
     */
    public function next(HasMany $siblings): int
    {
        return $siblings->max('position') + 1;
    }

    /**
     * @param  HasMany<Section|Lesson, covariant mixed>  $siblings
     * @param  list<int>  $ids
     *
     * @throws ValidationException unless $ids holds every sibling exactly once
     */
    public function reorder(HasMany $siblings, array $ids): void
    {
        $items = $siblings->get(['id', 'position'])->keyBy('id');

        if (count($ids) !== $items->count() || $items->except($ids)->isNotEmpty()) {
            throw ValidationException::withMessages([
                'ids' => ValidationMessage::for('current_items', 'ids'),
            ]);
        }

        foreach ($ids as $index => $id) {
            $item = $items[$id];
            $item->position = $index + 1;
            $item->save();
        }
    }

    /**
     * Closes the gap left by an item that was moved or deleted.
     *
     * @param  HasMany<Section|Lesson, covariant mixed>  $siblings
     */
    public function closeGaps(HasMany $siblings): void
    {
        foreach ($siblings->get(['id', 'position']) as $index => $item) {
            $item->position = $index + 1;
            $item->save();
        }
    }
}
