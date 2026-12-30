<?php

namespace App\Http\Requests\Enrollments;

use App\Enums\EnrollmentStatus;
use App\Models\Course;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListEnrollmentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('enroll', Course::class);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(EnrollmentStatus::class)],
            'page' => ['integer', 'between:1,100000'],
            'per_page' => ['integer', 'between:1,100'],
        ];
    }
}
