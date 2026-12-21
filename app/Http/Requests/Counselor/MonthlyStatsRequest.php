<?php

namespace App\Http\Requests\Counselor;

use App\Http\Requests\ApiRequest;

class MonthlyStatsRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'year' => ['nullable', 'integer', 'digits:4'],
        ];
    }
}
