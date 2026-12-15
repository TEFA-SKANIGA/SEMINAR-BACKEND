<?php

namespace App\Services\Operator;

use App\Contracts\Repositories\AttendanceRepository;
use App\Contracts\Repositories\Operator\RfidRepository;
use App\Contracts\Repositories\Operator\AttendanceRuleRepository;
use App\Contracts\Repositories\Operator\LessonScheduleRepository;
use App\Enums\AttendanceProofEnum;
use App\Enums\AttendanceStatusEnum;
use App\Enums\StudentStatusEnum;
// use App\Enums\RfidStatusEnum;
// use App\Enums\TapStatusEnum;
// use App\Enums\TapTypeEnum;
use App\Helpers\TapHelper;
use Carbon\Carbon;
// use Illuminate\Http\Request;
// use Illuminate\Support\Facades\DB;

class RfidTapService
{
    private RfidRepository $rfidRepository;
    private AttendanceRepository $attendanceRepository;
    private AttendanceRuleRepository $attendanceRuleRepository;
    private LessonScheduleRepository $lessonScheduleRepository;

    public function __construct(RfidRepository $rfidRepository, AttendanceRepository $attendanceRepository, AttendanceRuleRepository $attendanceRuleRepository, LessonScheduleRepository $lessonScheduleRepository)
    {
        $this->rfidRepository = $rfidRepository;
        $this->attendanceRepository = $attendanceRepository;
        $this->attendanceRuleRepository = $attendanceRuleRepository;
        $this->lessonScheduleRepository = $lessonScheduleRepository;
    }

    public function processBulkUpload(array $attendances, string $date): array
    {
        $saved = 0;
        $skipped = 0;
        $details = [];
    
        $day = strtolower(Carbon::parse($date, 'Asia/Jakarta')->englishDayOfWeek);
        $rule = $this->attendanceRuleRepository->getByDay($day);
    
        if (!$rule || $rule->is_holiday) {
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
    
        $checkinEnd    = TapHelper::parseRuleTimeToCarbon($rule->checkin_end, $date);
        $checkoutStart = TapHelper::parseRuleTimeToCarbon($rule->checkout_start, $date);
    
        foreach ($attendances as $item) {
            $rfidNumber = $item['rfid'] ?? null;
            $timeRaw    = $item['time'] ?? null;
    
            if (!$rfidNumber || !$timeRaw) {
                $skipped++;
                $details[] = [
                    'rfid' => $rfidNumber,
                    'status' => 'skipped',
                    'reason' => 'Data tidak lengkap',
                    'result' => 'invalid_payload',
                ];
                continue;
            }
    
            $rfid = $this->rfidRepository->getActiveByRfidNumber($rfidNumber);
            if (!$rfid) {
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
            if (!$student) {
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
                $tapTime = Carbon::createFromFormat('Y-m-d H:i:s', $date . ' ' . $timeRaw, 'Asia/Jakarta');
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
                $record = $this->attendanceRepository->getRFIDAttendanceByStudentAndDate($student->id, $date);
    
                $isSaved    = true;
                $skipReason = null;
                $result     = null;
                $status     = null;
    
                if ($isCheckout) {
                    if ($record) {
                        if ($record->is_locked) {
                            $isSaved    = false;
                            $skipReason = 'Absensi terkunci, checkout tidak dapat diubah';
                            $result     = 'checkout_skipped_locked';
                        } else {
                            $this->attendanceRepository->update($record->id, [
                                'checkout_time' => $tapTime->toTimeString(),
                            ]);
                            $result = 'checkout_updated';
                            $status = $record->status ?? null;
                        }
                    } else {
                        $status = AttendanceStatusEnum::ALPHA->value;
                        $this->attendanceRepository->store([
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
                        $result = 'checkout_created_alpha_no_checkin';
                    }
                } else {
                    if ($record) {
                        $isSaved    = false;
                        $skipReason = 'Check-in sudah tercatat';
                        $result     = 'checkin_skipped_already_exists';
                    } else {
                        $status = $checkinEnd
                            ? TapHelper::calculateAttendanceStatus($tapTime, $checkinEnd)
                            : AttendanceStatusEnum::PRESENT->value;
    
                        $this->attendanceRepository->store([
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
                        $result = 'upload_created';
                    }
                }
    
                if (!$isSaved) {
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

    // public function processTap(Request $request): array
    // {
    //     return DB::transaction(function () use ($request) {
    //         $rfidValue = $request->input('rfid');
    //         if (!$rfidValue) {
    //             return $this->errorResponse(TapStatusEnum::INVALID, 'RFID is required');
    //         }

    //         $rfid = $this->rfidRepository->getByRfidNumber($rfidValue);
    //         if (!$rfid) {
    //             return $this->errorResponse(TapStatusEnum::INVALID, 'Kartu RFID tidak valid');
    //         }

    //         if (TapHelper::getSafeEnumValue($rfid->status, RfidStatusEnum::class) !== RfidStatusEnum::ACTIVE->value) {
    //             return $this->errorResponse(TapStatusEnum::INVALID, 'Kartu RFID tidak aktif', null, $rfid);
    //         }

    //         $student = $rfid->student;
    //         if (!$student) {
    //             return $this->errorResponse(TapStatusEnum::INVALID, 'Kartu RFID belum terhubung ke siswa', null, $rfid);
    //         }

    //         $student->load(['user', 'classroomStudents.classroom.major', 'classroomStudents.classroom.levelClass']);

    //         if (TapHelper::getSafeEnumValue($student->status, StudentStatusEnum::class) !== StudentStatusEnum::ACTIVE->value) {
    //             return $this->errorResponse(TapStatusEnum::INVALID, 'Siswa tidak aktif', $student, $rfid);
    //         }

    //         $activeClassroom = $student->classroomStudents->where('status', StudentStatusEnum::ACTIVE->value)->first();
    //         if (!$activeClassroom) {
    //             return $this->errorResponse(TapStatusEnum::INVALID, 'Siswa tidak terdaftar di kelas aktif', $student, $rfid);
    //         }

    //         $now  = TapHelper::nowWib();
    //         $day  = strtolower($now->englishDayOfWeek);
    //         $rule = $this->attendanceRuleRepository->getByDay($day);

    //         if (!$rule) {
    //             return $this->errorResponse(TapStatusEnum::INVALID, 'Tidak ada aturan absensi untuk hari ini', $student, $rfid);
    //         }

    //         if ($rule->is_holiday) {
    //             return $this->errorResponse(TapStatusEnum::INVALID, 'Hari ini libur', $student, $rfid);
    //         }

    //         $checkinStartCarbon = TapHelper::parseRuleTimeToCarbon($rule->checkin_start);
    //         $checkinEndCarbon = TapHelper::parseRuleTimeToCarbon($rule->checkin_end);
    //         $checkoutStartCarbon = TapHelper::parseRuleTimeToCarbon($rule->checkout_start);
    //         $checkoutEndCarbon = TapHelper::parseRuleTimeToCarbon($rule->checkout_end);

    //         $isCheckinTime = $checkinStartCarbon && $checkoutStartCarbon && $now->between($checkinStartCarbon, $checkoutStartCarbon->copy()->subSecond());
    //         $isCheckoutTime = $checkoutStartCarbon && $checkoutEndCarbon && $now->between($checkoutStartCarbon, $checkoutEndCarbon);

    //         if (!$isCheckinTime && !$isCheckoutTime) {
    //             $startDisplay = $checkinStartCarbon?->format('H:i') ?? '-';
    //             $status = $now->lessThan($checkinStartCarbon ?? $now) ? TapStatusEnum::BEFORE_TIME : TapStatusEnum::AFTER_TIME;
    //             $message = $status === TapStatusEnum::BEFORE_TIME ? 'Belum waktu absen. Jam absen masuk: ' . $startDisplay : 'Sudah lewat batas waktu absen';
    //             return $this->errorResponse($status, $message, $student, $rfid);
    //         }

    //         $todayAttendance = $this->attendanceRepository->getRFIDAttendanceByStudentAndDate($student->id, $now->toDateString());

    //         if ($isCheckinTime) {
    //             return $this->handleCheckin($student, $rfid, $rule, $now, $todayAttendance, $activeClassroom);
    //         }

    //         return $this->handleCheckout($student, $rfid, $rule, $now, $todayAttendance, $activeClassroom);
    //     });
    // }

    // private function handleCheckin($student, $rfid, $rule, Carbon $now, $todayAttendance, $activeClassroom): array
    // {
    //     if ($todayAttendance && TapHelper::isDuplicateTap($todayAttendance, $now, TapTypeEnum::CHECKIN->value)) {
    //         return $this->duplicateResponse($student, $todayAttendance, TapTypeEnum::CHECKIN, 'Absen masuk sudah tercatat sebelumnya', $rfid);
    //     }

    //     $firstLesson = $this->lessonScheduleRepository
    //         ->getLessonScheduleClassroomAndDay($activeClassroom->classroom_id ?? $activeClassroom->id, strtolower($now->englishDayOfWeek))
    //         ->first();

    //     $isFirstLesson = false;
    //     if ($firstLesson && $firstLesson->lessonHour) {
    //         $start = TapHelper::parseRuleTimeToCarbon($firstLesson->lessonHour->start);
    //         $end = TapHelper::parseRuleTimeToCarbon($firstLesson->lessonHour->end);
    //         $isFirstLesson = $start && $end && $now->between($start, $end);
    //     }

    //     if (!$isFirstLesson) {
    //         return $this->tapRecordResponse($student, $rfid, $now, 'Tap berhasil. Absensi akan dilakukan guru pada jam pelajaran pertama');
    //     }

    //     $expected = TapHelper::parseRuleTimeToCarbon($rule->checkin_end) ?? $now;
    //     $status = TapHelper::calculateAttendanceStatus($now, $expected);
    //     $minutesLate = TapHelper::calculateMinutesLate($now, $expected);

    //     $data = [
    //         'student_id' => $student->id,
    //         'classroom_student_id' => $activeClassroom->id,
    //         'rfid_id' => $rfid->id,
    //         'date' => $now->toDateString(),
    //         'checkin_time' => $now->toTimeString(),
    //         'lesson_order' => 1,
    //         'attendance_type' => 'rfid',
    //         'status' => $status,
    //         'proof' => AttendanceProofEnum::RFID->value,
    //         'is_final' => true,
    //         'is_locked' => false,
    //     ];

    //     if ($todayAttendance) {
    //         $this->attendanceRepository->update($todayAttendance->id, $data);
    //         $attendance = $this->attendanceRepository->show($todayAttendance->id);
    //     } else {
    //         $new = $this->attendanceRepository->store($data);
    //         $attendance = $this->attendanceRepository->show($new->id);
    //     }

    //     if ($status === AttendanceStatusEnum::PRESENT->value) {
    //         $message = 'Hadir tepat waktu';
    //     } elseif ($status === AttendanceStatusEnum::LATE->value) {
    //         $message = "Terlambat {$minutesLate} menit (masih dalam batas toleransi)";
    //     } else {
    //         $message = "Anda telat absen {$minutesLate} menit (melebihi toleransi) dan mendapatkan status Alpha";
    //     }

    //     return $this->successResponse(TapStatusEnum::VALID, $message, $student, $rfid, $attendance, TapTypeEnum::CHECKIN);
    // }

    // private function handleCheckout($student, $rfid, $rule, Carbon $now, $todayAttendance, $activeClassroom): array
    // {
    //     if (!$todayAttendance) {
    //         $data = [
    //             'student_id' => $student->id,
    //             'classroom_student_id' => $activeClassroom->id,
    //             'rfid_id' => $rfid->id,
    //             'date' => $now->toDateString(),
    //             'checkin_time' => null,
    //             'checkout_time' => $now->toTimeString(),
    //             'lesson_order' => 1,
    //             'attendance_type' => 'rfid',
    //             'status' => AttendanceStatusEnum::ALPHA->value,
    //             'proof' => AttendanceProofEnum::RFID->value,
    //             'is_final' => true,
    //             'is_locked' => false,
    //         ];
            
    //         $new = $this->attendanceRepository->store($data);
    //         $attendance = $this->attendanceRepository->show($new->id);
    //         return $this->successResponse(TapStatusEnum::VALID, 'Tap pulang dicatat, tapi status Alpha karena tidak absen masuk', $student, $rfid, $attendance, TapTypeEnum::CHECKOUT);
    //     }

    //     if ($todayAttendance->checkout_time && TapHelper::isDuplicateTap($todayAttendance, $now, TapTypeEnum::CHECKOUT->value)) {
    //         return $this->duplicateResponse($student, $todayAttendance, TapTypeEnum::CHECKOUT, 'Absen pulang sudah tercatat sebelumnya', $rfid);
    //     }

    //     $this->attendanceRepository->update($todayAttendance->id, [
    //         'checkout_time' => $now->toTimeString(),
    //     ]);

    //     $updated = $this->attendanceRepository->show($todayAttendance->id);

    //     return $this->successResponse(TapStatusEnum::VALID, 'Absen pulang berhasil', $student, $rfid, $updated, TapTypeEnum::CHECKOUT);
    // }

    // private function successResponse($statusEnum, string $message, $student, $rfid, $attendance, $type): array
    // {
    //     return [
    //         'status' => $statusEnum->value,
    //         'message' => $message,
    //         'type' => $type->value,
    //         'attendance_status' => $attendance ? TapHelper::getSafeEnumValue($attendance->status, \App\Enums\AttendanceStatusEnum::class) : null,
    //         'attendance_status_label' => $attendance ? TapHelper::getSafeEnumLabel($attendance->status, \App\Enums\AttendanceStatusEnum::class) : null,
    //         'requires_manual_attendance' => false,
    //         'student' => $this->formatStudent($student),
    //         'rfid' => $this->formatRfid($rfid),
    //         'attendance' => $this->formatAttendance($attendance),
    //         'timestamp' => TapHelper::nowWib()->toISOString(),
    //         'indonesian_time' => TapHelper::getIndonesianTime(),
    //     ];
    // }

    // private function errorResponse($statusEnum, string $message, $student = null, $rfid = null): array
    // {
    //     return [
    //         'status' => $statusEnum->value,
    //         'message' => $message,
    //         'type' => null,
    //         'attendance_status' => null,
    //         'attendance_status_label' => null,
    //         'requires_manual_attendance' => false,
    //         'student' => $student ? $this->formatStudent($student) : null,
    //         'rfid' => $rfid ? $this->formatRfid($rfid) : null,
    //         'attendance' => null,
    //         'timestamp' => TapHelper::nowWib()->toISOString(),
    //         'indonesian_time' => TapHelper::getIndonesianTime(),
    //     ];
    // }

    // private function duplicateResponse($student, $attendance, $type, string $message, $rfid = null): array
    // {
    //     return [
    //         'status' => TapStatusEnum::DUPLICATE->value,
    //         'message' => $message,
    //         'type' => $type->value,
    //         'attendance_status' => TapHelper::getSafeEnumValue($attendance->status, \App\Enums\AttendanceStatusEnum::class),
    //         'attendance_status_label' => TapHelper::getSafeEnumLabel($attendance->status, \App\Enums\AttendanceStatusEnum::class),
    //         'requires_manual_attendance' => false,
    //         'student' => $this->formatStudent($student),
    //         'rfid' => $rfid ? $this->formatRfid($rfid) : null,
    //         'attendance' => $this->formatAttendance($attendance),
    //         'timestamp' => TapHelper::nowWib()->toISOString(),
    //         'indonesian_time' => TapHelper::getIndonesianTime(),
    //     ];
    // }

    // private function tapRecordResponse($student, $rfid, Carbon $now, string $message): array
    // {
    //     return [
    //         'status' => TapStatusEnum::VALID->value,
    //         'message' => $message,
    //         'type' => TapTypeEnum::CHECKIN->value,
    //         'attendance_status' => null,
    //         'attendance_status_label' => null,
    //         'requires_manual_attendance' => true,
    //         'student' => $this->formatStudent($student),
    //         'rfid' => $this->formatRfid($rfid),
    //         'attendance' => null,
    //         'timestamp' => $now->toISOString(),
    //         'indonesian_time' => TapHelper::getIndonesianTime(),
    //     ];
    // }

    // private function formatStudent($student): array
    // {
    //     $classroom = $student->classroomStudents
    //         ->where('status', StudentStatusEnum::ACTIVE->value)
    //         ->first()?->classroom ?? null;

    //     return [
    //         'id' => $student->id,
    //         'name' => $student->user->name ?? null,
    //         'nisn' => $student->nisn ?? null,
    //         'status' => TapHelper::getSafeEnumValue($student->status, StudentStatusEnum::class),
    //         'status_label' => TapHelper::getSafeEnumLabel($student->status, StudentStatusEnum::class),
    //         'classroom' => $classroom ? [
    //             'id' => $classroom->id,
    //             'name' => $classroom->name,
    //             'major' => $classroom->major->code ?? null,
    //             'level_class' => $classroom->levelClass->name ?? null,
    //         ] : null,
    //     ];
    // }

    // private function formatRfid($rfid): array
    // {
    //     return [
    //         'id' => $rfid->id,
    //         'rfid' => $rfid->rfid,
    //         'status' => TapHelper::getSafeEnumValue($rfid->status, RfidStatusEnum::class),
    //         'status_label' => TapHelper::getSafeEnumLabel($rfid->status, RfidStatusEnum::class),
    //     ];
    // }

    // private function formatAttendance($attendance): ?array
    // {
    //     if (!$attendance) return null;
    //     return [
    //         'id' => $attendance->id,
    //         'date' => $attendance->date,
    //         'checkin_time' => TapHelper::formatDateTimeForDisplay($attendance->checkin_time),
    //         'checkout_time' => TapHelper::formatDateTimeForDisplay($attendance->checkout_time),
    //         'status' => TapHelper::getSafeEnumValue($attendance->status, AttendanceStatusEnum::class),
    //         'status_label' => TapHelper::getSafeEnumLabel($attendance->status, AttendanceStatusEnum::class),
    //         'minutes_late' => $attendance->minutes_late ?? 0,
    //     ];
    // }

}
