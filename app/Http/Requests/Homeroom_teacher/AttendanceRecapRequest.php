<?php

namespace App\Http\Requests\Homeroom_teacher;

use App\Enums\AttendanceStatusEnum;
use App\Http\Requests\ApiRequest;
use Illuminate\Validation\Rule;

class AttendanceRecapRequest extends ApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'date' => ['nullable', 'date', 'date_format:Y-m-d', 'before_or_equal:today'],
            'status' => ['nullable', 'string', Rule::in(AttendanceStatusEnum::values())],
        ];
    }

    public function messages(): array
    {
        return [
            'date.date' => 'Format tanggal tidak valid',
            'date.date_format' => 'Format tanggal harus Y-m-d',
            'date.before_or_equal' => 'Tanggal tidak boleh melebihi hari ini',
            'status.string' => 'Status harus berupa teks',
            'status.in' => 'Status harus salah satu dari: ' . implode(', ', AttendanceStatusEnum::values()),
        ];
    }
}
