<?php

namespace Database\Seeders;

use App\Enums\GenderEnum;
use App\Enums\RoleEnum;
use App\Enums\StudentStatusEnum;
use App\Models\Employee;
use App\Models\Religion;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class RoleAccountSeeder extends Seeder
{
    private const DEFAULT_PASSWORD = 'password123';

    public function run(): void
    {
        foreach (RoleEnum::cases() as $role) {
            Role::firstOrCreate(
                ['name' => $role->value],
                ['id' => (string) Str::uuid(), 'guard_name' => 'web']
            );
        }

        $religion = Religion::firstOrCreate(
            ['name' => 'Islam'],
            ['id' => (string) Str::uuid()]
        );

        $employees = [
            [
                'name' => 'Guru Pengajar',
                'email' => 'guru@skaniga.com',
                'nip' => '199001010000000001',
                'nik' => '3528010101900001',
                'gender' => GenderEnum::MALE->value,
                'roles' => [RoleEnum::TEACHER->value],
            ],
            [
                'name' => 'Wali Kelas',
                'email' => 'walikelas@skaniga.com',
                'nip' => '199001010000000002',
                'nik' => '3528010101900002',
                'gender' => GenderEnum::FEMALE->value,
                'roles' => [RoleEnum::HOMEROOM_TEACHER->value],
            ],
            [
                'name' => 'Guru dan Wali Kelas',
                'email' => 'guru.walikelas@skaniga.com',
                'nip' => '199001010000000003',
                'nik' => '3528010101900003',
                'gender' => GenderEnum::MALE->value,
                'roles' => [RoleEnum::TEACHER->value, RoleEnum::HOMEROOM_TEACHER->value],
            ],
            [
                'name' => 'Guru BK',
                'email' => 'bk@skaniga.com',
                'nip' => '199001010000000004',
                'nik' => '3528010101900004',
                'gender' => GenderEnum::FEMALE->value,
                'roles' => [RoleEnum::COUNSELOR->value],
            ],
            [
                'name' => 'Guru dan BK',
                'email' => 'guru.bk@skaniga.com',
                'nip' => '199001010000000005',
                'nik' => '3528010101900005',
                'gender' => GenderEnum::MALE->value,
                'roles' => [RoleEnum::TEACHER->value, RoleEnum::COUNSELOR->value],
            ],
            [
                'name' => 'Wali Kelas dan BK',
                'email' => 'walikelas.bk@skaniga.com',
                'nip' => '199001010000000006',
                'nik' => '3528010101900006',
                'gender' => GenderEnum::FEMALE->value,
                'roles' => [RoleEnum::HOMEROOM_TEACHER->value, RoleEnum::COUNSELOR->value],
            ],
            [
                'name' => 'Staff Tata Usaha',
                'email' => 'tu@skaniga.com',
                'nip' => '199001010000000007',
                'nik' => '3528010101900007',
                'gender' => GenderEnum::MALE->value,
                'roles' => [RoleEnum::STAFF->value],
            ],
            [
                'name' => 'Waka Kurikulum',
                'email' => 'kurikulum@skaniga.com',
                'nip' => '199001010000000008',
                'nik' => '3528010101900008',
                'gender' => GenderEnum::FEMALE->value,
                'roles' => [RoleEnum::CURRICULUM_COORDINATOR->value],
            ],
        ];

        foreach ($employees as $idx => $item) {
            $user = User::firstOrCreate(
                ['email' => $item['email']],
                [
                    'id' => (string) Str::uuid(),
                    'name' => $item['name'],
                    'slug' => Str::slug($item['name']),
                    'password' => Hash::make(self::DEFAULT_PASSWORD),
                    'email_verified_at' => now(),
                ]
            );

            $user->syncRoles($item['roles']);

            Employee::firstOrCreate(
                ['user_id' => $user->id],
                [
                    'id' => (string) Str::uuid(),
                    'image' => $item['gender'] === GenderEnum::MALE->value
                        ? 'default_image/teacher-boy.png'
                        : 'default_image/teacher-girl.png',
                    'nip' => $item['nip'],
                    'nik' => $item['nik'],
                    'religion_id' => $religion->id,
                    'gender' => $item['gender'],
                    'birth_date' => '1990-01-01',
                    'birth_place' => 'Pamekasan',
                    'address' => 'Jl. Kabupaten No. ' . ($idx + 1) . ', Pamekasan',
                    'phone_number' => '08123456700' . ($idx + 1),
                ]
            );
        }

        $students = [
            [
                'name' => 'Siswa Demo 1',
                'email' => 'siswa@skaniga.com',
                'nisn' => '0081000001',
                'gender' => GenderEnum::MALE->value,
            ],
            [
                'name' => 'Siswa Demo 2',
                'email' => 'siswa2@skaniga.com',
                'nisn' => '0081000002',
                'gender' => GenderEnum::FEMALE->value,
            ],
        ];

        foreach ($students as $idx => $item) {
            $user = User::firstOrCreate(
                ['email' => $item['email']],
                [
                    'id' => (string) Str::uuid(),
                    'name' => $item['name'],
                    'slug' => Str::slug($item['name']),
                    'password' => Hash::make(self::DEFAULT_PASSWORD),
                    'email_verified_at' => now(),
                ]
            );

            $user->syncRoles([RoleEnum::STUDENT->value]);

            Student::firstOrCreate(
                ['user_id' => $user->id],
                [
                    'id' => (string) Str::uuid(),
                    'image' => $item['gender'] === GenderEnum::MALE->value
                        ? 'default_image/student-boy.png'
                        : 'default_image/student-girl.png',
                    'nisn' => $item['nisn'],
                    'religion_id' => $religion->id,
                    'gender' => $item['gender'],
                    'birth_date' => '2009-05-12',
                    'birth_place' => 'Pamekasan',
                    'address' => 'Jl. Trunojoyo No. ' . ($idx + 1) . ', Pamekasan',
                    'number_kk' => '352801010100000' . ($idx + 1),
                    'number_akta' => '35280101010000' . ($idx + 1),
                    'order_child' => 1,
                    'count_siblings' => 2,
                    'status' => StudentStatusEnum::ACTIVE->value,
                    'point' => 0,
                ]
            );
        }
    }
}
