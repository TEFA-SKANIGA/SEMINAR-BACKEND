<?php

namespace App\Http\Requests\Operator;

use App\Http\Requests\ApiRequest;

class IndexStudentRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'classroom' => ['nullable', 'string'],
            'major' => ['nullable', 'string'],
            'school_year' => ['nullable', 'string'],
        ];
    }
}
