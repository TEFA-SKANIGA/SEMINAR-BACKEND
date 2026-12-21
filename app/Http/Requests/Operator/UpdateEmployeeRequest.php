<?php

namespace App\Http\Requests\Operator;

use App\Enums\GenderEnum;
use App\Enums\RoleEnum;
use App\Http\Requests\ApiRequest;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Validation\Rule;

class UpdateEmployeeRequest extends ApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $employeeId = $this->route('employee')?->id ?? $this->route('id');
        $employee = Employee::find($employeeId);
        $userId = $employee?->user_id;

        return [
            'name' => 'required|string|max:255',
            'email' => [
                'required',
                'email',
                'regex:/^[a-zA-Z0-9._%+-]+@skaniga\.com$/',
                Rule::unique(User::class, 'email')->ignore($userId),
            ],
            'image' => 'nullable|mimes:png,jpg,jpeg|max:2048',
            'nip' => [
                'required',
                'string',
                'max:18',
                Rule::unique(Employee::class, 'nip')->ignore($employeeId),
            ],
            'nik' => 'nullable|string|max:16',
            'religion_id' => 'required|exists:religions,id',
            'gender' => 'required|in:'.implode(',', GenderEnum::values()),
            'birth_date' => 'required|date|before:today',
            'birth_place' => 'required|string|max:255',
            'address' => 'required|string|max:500',
            'phone_number' => 'nullable|string|max:20',
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['required', 'string', Rule::in(RoleEnum::values())],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Nama tidak boleh kosong',
            'email.required' => 'Email tidak boleh kosong',
            'email.email' => 'Email tidak valid',
            'email.regex' => 'Email harus menggunakan domain @skaniga.com',
            'email.unique' => 'Email sudah digunakan',
            'image.mimes' => 'Foto harus berekstensi png, jpg, atau jpeg',
            'image.max' => 'Ukuran foto maksimal 2MB',
            'nip.required' => 'nip tidak boleh kosong',
            'nip.unique' => 'nip sudah digunakan',
            'nip.max' => 'nip maksimal 18 karakter',
            'nik.max' => 'nik maksimal 16 karakter',
            'religion_id.exists' => 'Agama tidak ditemukan',
            'gender.required' => 'Jenis kelamin tidak boleh kosong',
            'gender.in' => 'Jenis kelamin tidak valid',
            'birth_date.required' => 'Tanggal lahir tidak boleh kosong',
            'birth_date.date' => 'Tanggal lahir harus valid',
            'birth_date.before' => 'Tanggal lahir harus sebelum hari ini',
            'birth_place.required' => 'Tempat lahir tidak boleh kosong',
            'birth_place.max' => 'Tempat lahir maksimal 255 karakter',
            'address.required' => 'Alamat tidak boleh kosong',
            'address.max' => 'Alamat maksimal 500 karakter',
            'phone_number.max' => 'Nomor telepon maksimal 20 karakter',
            'roles.required' => 'Role tidak boleh kosong',
            'roles.array' => 'Role harus berupa array',
            'roles.min' => 'Pilih minimal 1 role',
            'roles.*.required' => 'Role tidak boleh kosong',
            'roles.*.in' => 'Role yang dipilih tidak valid',
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'nama',
            'email' => 'email',
            'image' => 'foto',
            'nip' => 'nip',
            'nik' => 'nik',
            'religion_id' => 'agama',
            'gender' => 'jenis kelamin',
            'birth_date' => 'tanggal lahir',
            'birth_place' => 'tempat lahir',
            'address' => 'alamat',
            'phone_number' => 'nomor telepon',
            'roles' => 'peran',
        ];
    }
}
