<?php

namespace Tests\Feature;

use App\Enums\GenderEnum;
use App\Enums\RoleEnum;
use App\Models\Mastercard;
use App\Models\Religion;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RfidExternalValidationTest extends TestCase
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

    private function actingAsOperator(): User
    {
        foreach (RoleEnum::cases() as $role) {
            Role::firstOrCreate(
                ['name' => $role->value],
                ['id' => (string) Str::uuid(), 'guard_name' => 'web']
            );
        }

        $operator = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Operator Uji',
            'slug' => 'operator-uji-' . Str::random(6),
            'email' => 'operator.' . Str::random(6) . '@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        $operator->assignRole(RoleEnum::SCHOOL->value);

        Sanctum::actingAs($operator);

        return $operator;
    }

    private function createStudent(): Student
    {
        $religion = Religion::create([
            'id' => (string) Str::uuid(),
            'name' => 'Islam',
        ]);

        $studentUser = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Siswa Uji',
            'slug' => 'siswa-uji-' . Str::random(6),
            'email' => 'siswa.' . Str::random(6) . '@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        $studentUser->assignRole(RoleEnum::STUDENT->value);

        return Student::create([
            'id' => (string) Str::uuid(),
            'user_id' => $studentUser->id,
            'nisn' => '0012345678',
            'religion_id' => $religion->id,
            'gender' => GenderEnum::MALE->value,
            'birth_date' => '2008-05-10',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Pendidikan No. 1',
        ]);
    }

    public function test_rfid_and_mastercard_endpoints_allow_standalone_cards_when_external_validation_is_disabled(): void
    {
        config(['services.rfid.external_validation' => false]);
        Http::fake();

        $this->actingAsOperator();
        $student = $this->createStudent();

        $storeRfidResponse = $this->postJson('/api/rfids', [
            'rfid' => '0099887766',
            'student_id' => $student->id,
        ]);
        $storeRfidResponse->assertStatus(201)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.rfid', '0099887766');

        $storeMastercardResponse = $this->postJson('/api/attendance/mastercards', [
            'rfid' => '1122334455',
        ]);
        $storeMastercardResponse->assertStatus(201)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.rfid', '1122334455');

        $mastercardId = $storeMastercardResponse->json('data.id');

        $updateMastercardResponse = $this->putJson("/api/attendance/mastercards/{$mastercardId}", [
            'rfid' => '5544332211',
        ]);
        $updateMastercardResponse->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.rfid', '5544332211');

        Http::assertNothingSent();
    }

    public function test_mastercard_store_enforces_external_validation_when_enabled(): void
    {
        config([
            'services.rfid.external_validation' => true,
            'services.rfid.validation_url' => 'https://example-rfid.test/api/rfid-check',
        ]);

        Http::fake([
            'https://example-rfid.test/api/rfid-check?rfid=1111111111' => Http::response(['success' => false], 200),
            'https://example-rfid.test/api/rfid-check?rfid=2222222222' => Http::response(['success' => true], 200),
        ]);

        $this->actingAsOperator();

        $invalidResponse = $this->postJson('/api/attendance/mastercards', [
            'rfid' => '1111111111',
        ]);
        $invalidResponse->assertStatus(422)
            ->assertJsonValidationErrors(['rfid']);

        $validResponse = $this->postJson('/api/attendance/mastercards', [
            'rfid' => '2222222222',
        ]);
        $validResponse->assertStatus(201)
            ->assertJsonPath('data.rfid', '2222222222');

        $this->assertDatabaseHas('mastercards', [
            'rfid' => '2222222222',
        ]);
        $this->assertNull(Mastercard::where('rfid', '1111111111')->first());
    }
}
