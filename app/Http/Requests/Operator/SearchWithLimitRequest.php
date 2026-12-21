<?php

namespace App\Http\Requests\Operator;

use App\Http\Requests\ApiRequest;

class SearchWithLimitRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'limit' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
