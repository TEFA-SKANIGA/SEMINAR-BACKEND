<?php

namespace App\Http\Requests\Student;

use App\Http\Requests\ApiRequest;

class StudentPermissionFilterRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'status' => ['nullable', 'string', 'max:255'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
        ];
    }
}
