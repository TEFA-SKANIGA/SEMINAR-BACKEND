<?php

namespace App\Http\Requests\Counselor;

use App\Http\Requests\ApiRequest;

class CounselorPermissionFilterRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'classroom' => ['nullable', 'string'],
            'type' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', 'max:255'],
        ];
    }
}
