<?php

namespace App\Services\Operator;

use App\Contracts\Repositories\AttendanceRepository;
use App\Contracts\Repositories\Operator\AttendanceRuleRepository;
use App\Contracts\Repositories\Operator\RfidRepository;
use App\Enums\AttendanceProofEnum;
use App\Enums\AttendanceStatusEnum;
use App\Enums\StudentStatusEnum;
use App\Helpers\TapHelper;
use Carbon\Carbon;

class RfidTapService
{
    private RfidRepository $rfidRepository;

    private AttendanceRepository $attendanceRepository;

    private AttendanceRuleRepository $attendanceRuleRepository;

    public function __construct(
        RfidRepository $rfidRepository,
        AttendanceRepository $attendanceRepository,
        AttendanceRuleRepository $attendanceRuleRepository
    ) {
        $this->rfidRepository = $rfidRepository;
        $this->attendanceRepository = $attendanceRepository;
        $this->attendanceRuleRepository = $attendanceRuleRepository;
    }

    public function processBulkUpload(array $attendances, string $date): array
    {
        $saved = 0;
        $skipped = 0;
        $details = [];

        $day = strtolower(Carbon::parse($date, 'Asia/Jakarta')->englishDayOfWeek);
        $rule = $this->attendanceRuleRepository->getByDay($day);

        if (! $rule || $rule->is_holiday) {
            foreach ($attendances as $item) {
                $skipped++;
                $details[] = [
                    'rfid' => $item['rfid'] ?? null,
                    'status' => 'skipped',
                    'reason' => 'Tidak ada aturan absensi atau hari libur',
                    'result' => 'rule_holiday_or_missing',
                ];
            }

            return [
                'total' => count($attendances),
                'saved' => $saved,
                'skipped' => $skipped,
                'details' => $details,
            ];
        }

        $checkinEnd = TapHelper::parseRuleTimeToCarbon($rule->checkin_end, $date);
        $checkoutStart = TapHelper::parseRuleTimeToCarbon($rule->checkout_start, $date);

        $rfidNumbers = collect($attendances)
            ->pluck('rfid')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $activeRfids = $this->rfidRepository->getActiveByRfidNumbers($rfidNumbers);

        $studentIds = $activeRfids
            ->map(fn ($rfid) => $rfid->student?->id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $existingAttendances = $this->attendanceRepository->getRFIDAttendancesByStudentsAndDate($studentIds, $date);

        foreach ($attendances as $item) {
            $rfidNumber = $item['rfid'] ?? null;
            $timeRaw = $item['time'] ?? null;

            if (! $rfidNumber || ! $timeRaw) {
                $skipped++;
                $details[] = [
                    'rfid' => $rfidNumber,
                    'status' => 'skipped',
                    'reason' => 'Data tidak lengkap',
                    'result' => 'invalid_payload',
                ];

                continue;
            }

            $rfid = $activeRfids->get($rfidNumber);
            if (! $rfid) {
                $skipped++;
                $details[] = [
                    'rfid' => $rfidNumber,
                    'status' => 'skipped',
                    'reason' => 'RFID tidak ditemukan atau tidak aktif',
                    'result' => 'rfid_not_found',
                ];

                continue;
            }

            $student = $rfid->student;
            if (! $student) {
                $skipped++;
                $details[] = [
                    'rfid' => $rfidNumber,
                    'status' => 'skipped',
                    'reason' => 'RFID belum terhubung ke siswa',
                    'result' => 'student_not_linked',
                ];

                continue;
            }

            try {
                $tapTime = Carbon::createFromFormat('Y-m-d H:i:s', $date.' '.$timeRaw, 'Asia/Jakarta');
            } catch (\Throwable) {
                $skipped++;
                $details[] = [
                    'rfid' => $rfidNumber,
                    'status' => 'skipped',
                    'reason' => 'Format tanggal/waktu tidak valid',
                    'result' => 'invalid_datetime',
                ];

                continue;
            }

            $isCheckout = $checkoutStart && $tapTime->greaterThanOrEqualTo($checkoutStart);

            $student->loadMissing(['user', 'classroomStudents']);
            $activeClassroom = $student->classroomStudents
                ->where('status', StudentStatusEnum::ACTIVE->value)
                ->first();

            try {
                $record = $existingAttendances->get($student->id);

                $isSaved = true;
                $skipReason = null;
                $result = null;
                $status = null;

                if ($isCheckout) {
                    if ($record) {
                        if ($record->is_locked) {
                            $isSaved = false;
                            $skipReason = 'Absensi terkunci, checkout tidak dapat diubah';
                            $result = 'checkout_skipped_locked';
                        } else {
                            $checkoutTime = $tapTime->toTimeString();
                            $this->attendanceRepository->update($record->id, [
                                'checkout_time' => $checkoutTime,
                            ]);
                            $record->checkout_time = $checkoutTime;
                            $result = 'checkout_updated';
                            $status = $record->status ?? null;
                        }
                    } else {
                        $status = AttendanceStatusEnum::ALPHA->value;
                        $created = $this->attendanceRepository->store([
                            'student_id' => $student->id,
                            'rfid_id' => $rfid->id,
                            'classroom_student_id' => $activeClassroom?->id,
                            'date' => $date,
                            'checkin_time' => null,
                            'checkout_time' => $tapTime->toTimeString(),
                            'lesson_order' => 1,
                            'attendance_type' => 'rfid',
                            'status' => $status,
                            'proof' => AttendanceProofEnum::RFID->value,
                            'is_final' => true,
                            'is_locked' => false,
                        ]);
                        $existingAttendances->put($student->id, $created);
                        $result = 'checkout_created_alpha_no_checkin';
                    }
                } else {
                    if ($record) {
                        $isSaved = false;
                        $skipReason = 'Check-in sudah tercatat';
                        $result = 'checkin_skipped_already_exists';
                    } else {
                        $status = $checkinEnd
                            ? TapHelper::calculateAttendanceStatus($tapTime, $checkinEnd)
                            : AttendanceStatusEnum::PRESENT->value;

                        $created = $this->attendanceRepository->store([
                            'student_id' => $student->id,
                            'rfid_id' => $rfid->id,
                            'classroom_student_id' => $activeClassroom?->id,
                            'date' => $date,
                            'checkin_time' => $tapTime->toTimeString(),
                            'lesson_order' => 1,
                            'attendance_type' => 'rfid',
                            'status' => $status,
                            'proof' => AttendanceProofEnum::RFID->value,
                            'is_final' => true,
                            'is_locked' => false,
                        ]);
                        $existingAttendances->put($student->id, $created);
                        $result = 'upload_created';
                    }
                }

                if (! $isSaved) {
                    $skipped++;
                    $details[] = [
                        'rfid' => $rfidNumber,
                        'status' => 'skipped',
                        'reason' => $skipReason,
                        'result' => $result,
                    ];

                    continue;
                }

                $saved++;
                $details[] = [
                    'rfid' => $rfidNumber,
                    'student_name' => $student->user?->name,
                    'date' => $date,
                    'time' => $tapTime->format('H:i:s'),
                    'type' => $isCheckout ? 'checkout' : 'checkin',
                    'status' => $status,
                    'status_label' => $status ? TapHelper::getSafeEnumLabel($status, AttendanceStatusEnum::class) : null,
                    'result' => $result,
                ];
            } catch (\Throwable $e) {
                $skipped++;
                $details[] = [
                    'rfid' => $rfidNumber,
                    'status' => 'skipped',
                    'reason' => $e->getMessage(),
                    'result' => 'exception',
                ];
            }
        }

        return [
            'total' => count($attendances),
            'saved' => $saved,
            'skipped' => $skipped,
            'details' => $details,
        ];
    }

    public function getHistory(int $perPage = 10, ?string $search = null, ?string $status = null)
    {
        return $this->attendanceRepository->getPaginatedRfidHistory($perPage, $search, $status);
    }
}
