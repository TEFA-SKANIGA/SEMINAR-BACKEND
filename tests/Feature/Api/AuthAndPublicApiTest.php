<?php

namespace Tests\Feature\Api;

use App\Enums\DayEnum;
use App\Enums\RfidStatusEnum;
use App\Enums\RoleEnum;
use App\Models\AttendanceRule;
use App\Models\Mastercard;
use App\Models\Rfid;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthAndPublicApiTest extends TestCase
{
    use InteractsWithSchoolApi, RefreshDatabase;

    protected function setUpTraits()
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'services.rfid.external_validation' => false,
        ]);
        DB::purge('sqlite');

        return parent::setUpTraits();
    }

    public function test_public_endpoints_and_mastercard_crud(): void
    {
        $ctx = $this->seedSchoolContext();
        $operator = $this->createEmployeeWithRole($ctx['religion'], RoleEnum::SCHOOL);
        $homeroom = $this->createEmployeeWithRole($ctx['religion'], RoleEnum::HOMEROOM_TEACHER);
        $classroom = $this->createClassroom($ctx, $homeroom);
        $student = $this->createStudentAccount($ctx['religion'], 'Ahmad Fauzi', '0081234567');
        $this->assignStudentToClassroom($student, $classroom);

        Rfid::create([
            'id' => (string) Str::uuid(),
            'rfid' => '0012345678',
            'student_id' => $student->id,
            'status' => RfidStatusEnum::ACTIVE->value,
        ]);

        AttendanceRule::create([
            'id' => (string) Str::uuid(),
            'day' => DayEnum::THURSDAY->value,
            'checkin_start' => '06:00:00',
            'checkin_end' => '07:15:00',
            'checkout_start' => '15:00:00',
            'checkout_end' => '17:00:00',
            'is_holiday' => false,
        ]);

        $this->getJson('/api/school-logo')
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.0.name', 'SMKN 3 Pamekasan');

        $this->getJson('/api/attendance/rfids')
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonFragment(['rfid' => '0012345678', 'type' => 'student']);

        $this->getJson('/api/attendance/hours')
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonFragment(['day' => 'thursday']);

        $this->postJson('/api/attendance/add', [
            'date' => '2026-01-15',
            'attendances' => [
                ['rfid' => '0012345678', 'type' => 'student', 'time' => '06:55:10'],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'success')
            ->assertJsonPath('data.summary.total', 1);

        // Mastercard CRUD requires school_operator role; check endpoint is public
        $this->postJson('/api/attendance/mastercards', ['rfid' => '0099887766'])->assertStatus(401);
        Sanctum::actingAs($student->user, ['*']);
        $this->postJson('/api/attendance/mastercards', ['rfid' => '0099887766'])->assertStatus(403);

        Sanctum::actingAs($operator->user, ['*']);
        $created = $this->postJson('/api/attendance/mastercards', ['rfid' => '0099887766'])
            ->assertCreated()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.rfid', '0099887766');

        $mastercardId = $created->json('data.id');

        $this->getJson('/api/attendance/mastercards?search=0099')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 10)
            ->assertJsonPath('data.0.rfid', '0099887766');

        $this->getJson("/api/attendance/mastercards/{$mastercardId}")
            ->assertOk()
            ->assertJsonPath('data.id', $mastercardId);

        $this->postJson('/api/attendance/mastercards-check', ['rfid' => '0099887766'])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->putJson("/api/attendance/mastercards/{$mastercardId}", ['rfid' => '0099887755'])
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.id', $mastercardId)
            ->assertJsonPath('data.rfid', '0099887755');

        $this->postJson('/api/attendance/mastercards-check', ['rfid' => '0099887766'])
            ->assertStatus(400)
            ->assertJsonPath('status', false);

        $this->deleteJson("/api/attendance/mastercards/{$mastercardId}")
            ->assertOk()
            ->assertJsonPath('status', true);

        $this->assertSoftDeleted(Mastercard::class, ['id' => $mastercardId]);
    }

    public function test_unauthenticated_requests_return_401(): void
    {
        $this->getJson('/api/auth/profile')->assertStatus(401);
        $this->getJson('/api/dashboard/counters')->assertStatus(401);
        $this->getJson('/api/student/classroom-info')->assertStatus(401);
        $this->getJson('/api/teacher/dashboard/schedule-today')->assertStatus(401);
        $this->getJson('/api/counselor/dashboard/attendance-counts')->assertStatus(401);
        $this->getJson('/api/homeroom-teacher/summary-class/header')->assertStatus(401);
    }

    public function test_auth_login_profile_throttle_password_email_photo_logout_and_reset(): void
    {
        Storage::fake('public');
        Cache::flush();

        $ctx = $this->seedSchoolContext();
        $operator = $this->createEmployeeWithRole($ctx['religion'], RoleEnum::SCHOOL, 'Operator Test', 'operator@skaniga.com');
        $student = $this->createStudentAccount($ctx['religion'], 'Siswa Auth', '0089999999');
        $studentEmail = $student->user->email;

        // Invalid credentials -> 422, then throttle on 6th attempt -> 429
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', [
                'email' => 'throttle@skaniga.com',
                'password' => 'wrongpass',
            ])->assertStatus(422);
        }

        $this->postJson('/api/auth/login', [
            'email' => 'throttle@skaniga.com',
            'password' => 'wrongpass',
        ])
            ->assertStatus(429)
            ->assertJsonPath('status', false);

        // User without roles -> 403
        User::create([
            'id' => (string) Str::uuid(),
            'name' => 'No Role User',
            'slug' => 'no-role-user',
            'email' => 'norole@skaniga.com',
            'password' => Hash::make('password123'),
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'norole@skaniga.com',
            'password' => 'password123',
        ])->assertStatus(403);

        // Valid login -> 200
        $login = $this->postJson('/api/auth/login', [
            'email' => $studentEmail,
            'password' => 'password123',
        ])
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.role', RoleEnum::STUDENT->value);

        $token = $login->json('data.token');

        $this->withToken($token)
            ->getJson('/api/auth/profile')
            ->assertOk()
            ->assertJsonPath('data.email', $studentEmail);

        // Change password (wrong current -> 422, valid -> 200)
        $this->withToken($token)
            ->postJson('/api/auth/change-password', [
                'current_password' => 'wrongpassword',
                'new_password' => 'newpassword123',
                'new_password_confirmation' => 'newpassword123',
            ])->assertStatus(422);

        $this->withToken($token)
            ->postJson('/api/auth/change-password', [
                'current_password' => 'password123',
                'new_password' => 'newpassword123',
                'new_password_confirmation' => 'newpassword123',
            ])->assertOk();

        // Change email
        $this->withToken($token)
            ->postJson('/api/auth/change-email', [
                'email' => 'siswa.baru@skaniga.com',
            ])
            ->assertOk()
            ->assertJsonPath('data.email', 'siswa.baru@skaniga.com');

        // Change photo
        $this->withToken($token)
            ->post('/api/auth/change-photo', [
                'photo' => UploadedFile::fake()->image('avatar.png', 200, 200),
            ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('status', true);

        // Student forbidden from reset-password
        $this->withToken($token)
            ->postJson('/api/auth/reset-password', [
                'email' => 'siswa.baru@skaniga.com',
                'new_password' => 'resetpass123',
                'new_password_confirmation' => 'resetpass123',
            ])->assertStatus(403);

        // Logout
        $this->withToken($token)
            ->postJson('/api/auth/logout')
            ->assertOk()
            ->assertJsonPath('status', true);

        // Operator can reset password
        Sanctum::actingAs($operator->user, ['*']);
        $this->postJson('/api/auth/reset-password', [
            'email' => 'siswa.baru@skaniga.com',
            'new_password' => 'resetpass123',
            'new_password_confirmation' => 'resetpass123',
        ])
            ->assertOk()
            ->assertJsonPath('status', true);
    }
}
