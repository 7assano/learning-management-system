<?php

namespace App\Http\Requests\Courses;

class ReorderRequest extends TaughtContentRequest
{
    protected function fields(): array
    {
        return [
            'ids' => ['present', 'array', 'list'],
            'ids.*' => ['integer'],
        ];
    }

    /**
     * @return list<int>
     */
    public function ids(): array
    {
        return array_map(intval(...), $this->validated('ids'));
    }
}
