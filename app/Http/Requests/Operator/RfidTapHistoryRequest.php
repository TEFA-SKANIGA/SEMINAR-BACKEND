<?php

namespace App\Http\Requests\Operator;

use App\Http\Requests\ApiRequest;

class RfidTapHistoryRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'per_page' => ['nullable', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', 'max:255'],
        ];
    }
}
