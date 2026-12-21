<?php

namespace App\Http\Requests\Counselor;

use App\Http\Requests\ApiRequest;

class GlobalAttendanceRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'date' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
