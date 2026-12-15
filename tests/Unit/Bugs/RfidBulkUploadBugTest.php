<?php

namespace Tests\Unit\Bugs;

use App\Contracts\Repositories\AttendanceRepository;
use App\Contracts\Repositories\Operator\AttendanceRuleRepository;
use App\Contracts\Repositories\Operator\LessonScheduleRepository;
use App\Contracts\Repositories\Operator\RfidRepository;
use App\Enums\AttendanceStatusEnum;
use App\Enums\StudentStatusEnum;
use App\Helpers\TapHelper;
use App\Models\Attendance;
use App\Models\AttendanceRule;
use App\Models\ClassroomStudents;
use App\Models\Rfid;
use App\Models\Student;
use App\Models\User;
use App\Services\Operator\RfidTapService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Mockery;
use Tests\TestCase;

class RfidBulkUploadBugTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Mockery::close();
        parent::tearDown();
    }

    private function makeActiveRfid(string $rfidNumber, string $studentId = 'stu-1', string $rfidId = 'rfid-1'): Rfid
    {
        $user = new User(['name' => 'Ahmad Fauzi']);
        $user->id = 'user-' . $studentId;

        $cs = new ClassroomStudents([
            'classroom_id' => 'cls-1',
            'student_id' => $studentId,
            'status' => StudentStatusEnum::ACTIVE,
        ]);
        $cs->id = 'cs-' . $studentId;

        $student = new Student();
        $student->id = $studentId;
        $student->setRelation('user', $user);
        $student->setRelation('classroomStudents', new EloquentCollection([$cs]));

        $rfid = new Rfid(['rfid' => $rfidNumber, 'student_id' => $studentId]);
        $rfid->id = $rfidId;
        $rfid->setRelation('student', $student);

        return $rfid;
    }

    public function test_b06_parse_rule_time_to_carbon_uses_payload_date_instead_of_today(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 10, 0, 0, 'Asia/Jakarta'));

        $parsed = TapHelper::parseRuleTimeToCarbon('07:15', '2025-02-10');
        $this->assertNotNull($parsed);
        $this->assertSame('2025-02-10 07:15:00', $parsed->format('Y-m-d H:i:s'));
        $this->assertSame('Asia/Jakarta', $parsed->timezoneName);

        $parsedWithSeconds = TapHelper::parseRuleTimeToCarbon('15:30:45', '2025-02-10');
        $this->assertSame('2025-02-10 15:30:45', $parsedWithSeconds->format('Y-m-d H:i:s'));

        $fallbackToday = TapHelper::parseRuleTimeToCarbon('07:00');
        $this->assertSame('2026-12-15 07:00:00', $fallbackToday->format('Y-m-d H:i:s'));

        $this->assertNull(TapHelper::parseRuleTimeToCarbon(null, '2025-02-10'));
    }

    public function test_b06_bulk_upload_uses_payload_date_for_late_alpha_and_checkout_detection(): void
    {
        // Simulasikan hari ini jauh di masa depan dari tanggal payload
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 10, 0, 0, 'Asia/Jakarta'));
        $payloadDate = '2025-02-10'; // Monday

        $rule = new AttendanceRule([
            'day' => 'monday',
            'checkin_end' => '07:15:00',
            'checkout_start' => '15:00:00',
            'is_holiday' => false,
        ]);

        $rfid1 = $this->makeActiveRfid('0000000001', 'stu-1', 'rfid-1');
        $rfid2 = $this->makeActiveRfid('0000000002', 'stu-2', 'rfid-2');

        $ruleRepo = Mockery::mock(AttendanceRuleRepository::class);
        $ruleRepo->shouldReceive('getByDay')->once()->with('monday')->andReturn($rule);

        $rfidRepo = Mockery::mock(RfidRepository::class);
        $rfidRepo->shouldReceive('getActiveByRfidNumber')->once()->with('0000000001')->andReturn($rfid1);
        $rfidRepo->shouldReceive('getActiveByRfidNumber')->once()->with('0000000002')->andReturn($rfid2);

        $attendanceRepo = Mockery::mock(AttendanceRepository::class);
        $attendanceRepo->shouldReceive('getRFIDAttendanceByStudentAndDate')
            ->once()
            ->with('stu-1', $payloadDate)
            ->andReturn(null);
        $attendanceRepo->shouldReceive('getRFIDAttendanceByStudentAndDate')
            ->once()
            ->with('stu-2', $payloadDate)
            ->andReturn(null);

        // stu-1 tap 07:30:00 (> 07:15 + 10 menit pada 2025-02-10) -> harus alpha (bukan hadir!)
        $attendanceRepo->shouldReceive('store')
            ->once()
            ->withArgs(fn (array $data) => $data['student_id'] === 'stu-1'
                && $data['date'] === $payloadDate
                && $data['checkin_time'] === '07:30:00'
                && $data['status'] === AttendanceStatusEnum::ALPHA->value)
            ->andReturn(new Attendance());

        // stu-2 tap 15:30:00 (>= checkout_start 15:00:00 pada 2025-02-10) -> harus terdeteksi checkout
        $attendanceRepo->shouldReceive('store')
            ->once()
            ->withArgs(fn (array $data) => $data['student_id'] === 'stu-2'
                && $data['date'] === $payloadDate
                && $data['checkin_time'] === null
                && $data['checkout_time'] === '15:30:00'
                && $data['status'] === AttendanceStatusEnum::ALPHA->value)
            ->andReturn(new Attendance());

        $lessonScheduleRepo = Mockery::mock(LessonScheduleRepository::class);

        $service = new RfidTapService($rfidRepo, $attendanceRepo, $ruleRepo, $lessonScheduleRepo);
        $result = $service->processBulkUpload([
            ['rfid' => '0000000001', 'time' => '07:30:00'],
            ['rfid' => '0000000002', 'time' => '15:30:00'],
        ], $payloadDate);

        $this->assertSame(2, $result['total']);
        $this->assertSame(2, $result['saved']);
        $this->assertSame(0, $result['skipped']);
        $this->assertSame('checkin', $result['details'][0]['type']);
        $this->assertSame(AttendanceStatusEnum::ALPHA->value, $result['details'][0]['status']);
        $this->assertSame('checkout', $result['details'][1]['type']);
        $this->assertSame('checkout_created_alpha_no_checkin', $result['details'][1]['result']);
    }

    public function test_b06_skipped_items_are_not_counted_as_saved(): void
    {
        $payloadDate = '2025-02-10';
        $rule = new AttendanceRule([
            'day' => 'monday',
            'checkin_end' => '07:15:00',
            'checkout_start' => '15:00:00',
            'is_holiday' => false,
        ]);

        $rfidExisting = $this->makeActiveRfid('0000000001', 'stu-1', 'rfid-1');
        $rfidNew = $this->makeActiveRfid('0000000002', 'stu-2', 'rfid-2');

        $existingAttendance = new Attendance(['status' => AttendanceStatusEnum::PRESENT]);
        $existingAttendance->id = 'att-1';

        $ruleRepo = Mockery::mock(AttendanceRuleRepository::class);
        $ruleRepo->shouldReceive('getByDay')->once()->with('monday')->andReturn($rule);

        $rfidRepo = Mockery::mock(RfidRepository::class);
        $rfidRepo->shouldReceive('getActiveByRfidNumber')->once()->with('0000000001')->andReturn($rfidExisting);
        $rfidRepo->shouldReceive('getActiveByRfidNumber')->once()->with('9999999999')->andReturn(null);
        $rfidRepo->shouldReceive('getActiveByRfidNumber')->once()->with('0000000002')->andReturn($rfidNew);

        $attendanceRepo = Mockery::mock(AttendanceRepository::class);
        $attendanceRepo->shouldReceive('getRFIDAttendanceByStudentAndDate')
            ->once()
            ->with('stu-1', $payloadDate)
            ->andReturn($existingAttendance);
        $attendanceRepo->shouldReceive('getRFIDAttendanceByStudentAndDate')
            ->once()
            ->with('stu-2', $payloadDate)
            ->andReturn(null);
        $attendanceRepo->shouldReceive('store')->once()->andReturn(new Attendance());

        $lessonScheduleRepo = Mockery::mock(LessonScheduleRepository::class);

        $service = new RfidTapService($rfidRepo, $attendanceRepo, $ruleRepo, $lessonScheduleRepo);
        $result = $service->processBulkUpload([
            ['rfid' => '0000000001', 'time' => '07:05:00'], // skipped: duplicate check-in
            ['rfid' => '9999999999', 'time' => '07:05:00'], // skipped: rfid not found
            ['rfid' => '0000000002', 'time' => '07:05:00'], // saved
        ], $payloadDate);

        $this->assertSame(3, $result['total']);
        $this->assertSame(1, $result['saved']);
        $this->assertSame(2, $result['skipped']);
        $this->assertSame('skipped', $result['details'][0]['status']);
        $this->assertSame('checkin_skipped_already_exists', $result['details'][0]['result']);
        $this->assertSame('skipped', $result['details'][1]['status']);
        $this->assertSame('rfid_not_found', $result['details'][1]['result']);
        $this->assertSame('upload_created', $result['details'][2]['result']);
    }

    public function test_b06_checkout_respects_is_locked_flag(): void
    {
        $payloadDate = '2025-02-10';
        $rule = new AttendanceRule([
            'day' => 'monday',
            'checkin_end' => '07:15:00',
            'checkout_start' => '15:00:00',
            'is_holiday' => false,
        ]);

        $rfidLocked = $this->makeActiveRfid('0000000001', 'stu-locked', 'rfid-1');
        $rfidUnlocked = $this->makeActiveRfid('0000000002', 'stu-unlocked', 'rfid-2');

        $lockedRecord = new Attendance([
            'student_id' => 'stu-locked',
            'status' => AttendanceStatusEnum::SICK,
            'is_locked' => true,
        ]);
        $lockedRecord->id = 'att-locked';

        $unlockedRecord = new Attendance([
            'student_id' => 'stu-unlocked',
            'status' => AttendanceStatusEnum::PRESENT,
            'is_locked' => false,
        ]);
        $unlockedRecord->id = 'att-unlocked';

        $ruleRepo = Mockery::mock(AttendanceRuleRepository::class);
        $ruleRepo->shouldReceive('getByDay')->once()->with('monday')->andReturn($rule);

        $rfidRepo = Mockery::mock(RfidRepository::class);
        $rfidRepo->shouldReceive('getActiveByRfidNumber')->once()->with('0000000001')->andReturn($rfidLocked);
        $rfidRepo->shouldReceive('getActiveByRfidNumber')->once()->with('0000000002')->andReturn($rfidUnlocked);

        $attendanceRepo = Mockery::mock(AttendanceRepository::class);
        $attendanceRepo->shouldReceive('getRFIDAttendanceByStudentAndDate')
            ->once()
            ->with('stu-locked', $payloadDate)
            ->andReturn($lockedRecord);
        $attendanceRepo->shouldReceive('getRFIDAttendanceByStudentAndDate')
            ->once()
            ->with('stu-unlocked', $payloadDate)
            ->andReturn($unlockedRecord);

        // Hanya record unlocked yang boleh di-update; locked record dilarang di-update!
        $attendanceRepo->shouldReceive('update')
            ->once()
            ->with('att-unlocked', ['checkout_time' => '15:10:00'])
            ->andReturn(true);

        $lessonScheduleRepo = Mockery::mock(LessonScheduleRepository::class);

        $service = new RfidTapService($rfidRepo, $attendanceRepo, $ruleRepo, $lessonScheduleRepo);
        $result = $service->processBulkUpload([
            ['rfid' => '0000000001', 'time' => '15:10:00'],
            ['rfid' => '0000000002', 'time' => '15:10:00'],
        ], $payloadDate);

        $this->assertSame(2, $result['total']);
        $this->assertSame(1, $result['saved']);
        $this->assertSame(1, $result['skipped']);
        $this->assertSame('skipped', $result['details'][0]['status']);
        $this->assertSame('checkout_skipped_locked', $result['details'][0]['result']);
        $this->assertSame('checkout_updated', $result['details'][1]['result']);
        $this->assertSame(AttendanceStatusEnum::PRESENT, $result['details'][1]['status']);
    }
}
