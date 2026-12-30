<?php

namespace Tests\Unit;

use App\Support\CourseProgress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CourseProgressTest extends TestCase
{
    #[DataProvider('cases')]
    public function test_it_rounds_down_and_needs_every_lesson(
        int $completed, int $total, int $percentage, bool $complete,
    ): void {
        $progress = new CourseProgress($completed, $total);

        $this->assertSame($percentage, $progress->percentage());
        $this->assertSame($complete, $progress->isComplete());
        $this->assertSame([
            'completed_lessons' => $completed,
            'total_lessons' => $total,
            'percentage' => $percentage,
        ], $progress->toArray());
    }

    public static function cases(): array
    {
        return [
            'no lessons' => [0, 0, 0, false],
            'nothing completed' => [0, 3, 0, false],
            'one of three' => [1, 3, 33, false],
            'two of three' => [2, 3, 66, false],
            'less than one percent' => [1, 200, 0, false],
            'all but one of many' => [999, 1000, 99, false],
            'the only lesson' => [1, 1, 100, true],
            'all of three' => [3, 3, 100, true],
        ];
    }
}
