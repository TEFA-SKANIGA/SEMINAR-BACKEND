<?php

namespace App\Http\Requests\Operator;

use App\Http\Requests\ApiRequest;

class IndexClassroomRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'major' => ['nullable', 'string', 'max:255'],
            'level_class' => ['nullable', 'string', 'max:255'],
            'school_year' => ['nullable', 'string', 'max:255'],
        ];
    }
}
