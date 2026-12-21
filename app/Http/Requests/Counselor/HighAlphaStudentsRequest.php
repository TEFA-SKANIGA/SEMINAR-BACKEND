<?php

namespace App\Http\Requests\Counselor;

use App\Http\Requests\ApiRequest;

class HighAlphaStudentsRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'limit' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
