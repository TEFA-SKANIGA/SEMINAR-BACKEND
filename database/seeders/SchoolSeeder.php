<?php

namespace Database\Seeders;

use App\Models\School;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use App\Enums\SchoolTypeEnum;
use App\Enums\AccreditationEnum;

class SchoolSeeder extends Seeder
{
    public function run(): void
    {
        School::firstOrCreate(
            ['npsn' => '20527275'],
            [
                'id' => (string) Str::uuid(),
                'logo' => 'logo/SMKN_3_PAMEKASAN_LOGO.svg',
                'name' => 'SMK NEGERI 3 PAMEKASAN',
                'principal_name' => 'Hj. Sri Indrawati S.Pd M.M',
                'phone' => '(0324) 322576',
                'email' => 'smkn3pmk@yahoo.com',
                'school_type' => SchoolTypeEnum::SMK->value,
                'accreditation' => AccreditationEnum::A->value,
                'address' => 'Jl. Kabupaten No.103, Bugih, Pamekasan, Jawa Timur 69317',
            ]
        );
    }
}
