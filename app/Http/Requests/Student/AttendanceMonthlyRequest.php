<?php

namespace App\Http\Requests\Student;

use App\Http\Requests\ApiRequest;

class AttendanceMonthlyRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'year' => ['nullable', 'integer', 'digits:4'],
        ];
    }
}
