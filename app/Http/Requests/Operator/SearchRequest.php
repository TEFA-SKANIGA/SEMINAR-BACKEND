<?php

namespace App\Http\Requests\Operator;

use App\Http\Requests\ApiRequest;

class SearchRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
        ];
    }
}
