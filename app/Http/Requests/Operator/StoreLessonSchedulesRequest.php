<?php

namespace App\Http\Requests\Operator;

use App\Enums\DayEnum;
use App\Enums\RoleEnum;
use App\Http\Requests\ApiRequest;
use App\Models\Employee;
use Illuminate\Validation\Rule;

class StoreLessonSchedulesRequest extends ApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'classroom_id' => 'required|exists:classrooms,id',
            'day' => 'required|in:' . implode(',', DayEnum::values()),
            'subject_id' => 'required|exists:subjects,id',
            'teacher_id' => [
                'required',
                'exists:employees,id',
                function ($attribute, $value, $fail) {
                    if (!Employee::find($value)?->user?->hasRole(RoleEnum::TEACHER->value)) {
                        $fail('Pegawai yang dipilih bukan guru.');
                    }
                },
            ],
            'lesson_hour_id' => [
                'required',
                Rule::exists('lesson_hours', 'id')
                    ->whereNull('deleted_at')
                    ->where('is_lesson', 1)
                    ->where('day', $this->input('day')),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'classroom_id.required' => 'Kelas wajib dipilih.',
            'classroom_id.exists' => 'Kelas tidak ditemukan.',
            'day.required' => 'Hari wajib dipilih.',
            'day.in' => 'Hari tidak valid.',
            'subject_id.required' => 'Mata pelajaran wajib dipilih.',
            'subject_id.exists' => 'Mata pelajaran tidak ditemukan.',
            'teacher_id.required' => 'Guru wajib dipilih.',
            'teacher_id.exists' => 'Guru tidak ditemukan.',
            'lesson_hour_id.required' => 'Jam pelajaran wajib dipilih.',
            'lesson_hour_id.exists' => 'Jam pelajaran tidak ditemukan.',
        ];
    }
    
    public function attributes(): array
    {
        return [
            'classroom_id' => 'kelas',
            'day' => 'hari',
            'subject_id' => 'mata pelajaran',
            'teacher_id' => 'guru pengajar',
            'lesson_hour_id' => 'jam pelajaran',
        ];
    }
}