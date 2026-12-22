<?php

namespace Tests\Feature;

use App\Enums\RoleEnum;
use App\Enums\SchoolTypeEnum;
use App\Models\Religion;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Laravel12CompatibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUpTraits()
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        return parent::setUpTraits();
    }

    public function test_application_is_running_laravel_12_and_generates_valid_uuids(): void
    {
        $this->assertTrue(str_starts_with(app()->version(), '12.'));

        $religion = Religion::create(['name' => 'Islam']);
        $this->assertTrue(Str::isUuid($religion->id));
    }

    public function test_school_update_allows_svg_logo_upload_under_laravel_12(): void
    {
        Storage::fake('public');

        Role::firstOrCreate(
            ['name' => RoleEnum::SCHOOL->value],
            ['id' => (string) Str::uuid(), 'guard_name' => 'web']
        );

        $operator = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Operator L12',
            'slug' => 'operator-l12',
            'email' => 'operator.l12@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        $operator->assignRole(RoleEnum::SCHOOL->value);

        School::create([
            'name' => 'SMKN 3 Pamekasan',
            'principal_name' => 'Kepala Sekolah',
            'npsn' => '20527173',
            'school_type' => SchoolTypeEnum::SMK->value,
        ]);

        Sanctum::actingAs($operator);

        $svgContent = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10"/></svg>';
        $svgFile = UploadedFile::fake()->createWithContent('logo.svg', $svgContent);

        $response = $this->post('/api/school-information/update', [
            'logo' => $svgFile,
        ], ['Accept' => 'application/json']);

        $response->assertOk()
            ->assertJsonPath('status', true);
    }
}
