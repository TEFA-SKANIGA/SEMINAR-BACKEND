<?php

namespace App\Services\Counselor;

use App\Contracts\Repositories\AttendanceRepository;
use App\Contracts\Repositories\Operator\ClassroomStudentsRepository;
use App\Contracts\Repositories\Operator\LessonScheduleRepository;
use App\Enums\AttendanceStatusEnum;
use App\Enums\PermissionTypeEnum;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CounselorService
{
    private AttendanceRepository $attendanceRepository;

    private LessonScheduleRepository $lessonScheduleRepository;

    private ClassroomStudentsRepository $classroomStudentsRepository;

    public function __construct(AttendanceRepository $attendanceRepository, LessonScheduleRepository $lessonScheduleRepository, ClassroomStudentsRepository $classroomStudentsRepository)
    {
        $this->attendanceRepository = $attendanceRepository;
        $this->lessonScheduleRepository = $lessonScheduleRepository;
        $this->classroomStudentsRepository = $classroomStudentsRepository;
    }

    public function verifyPermission(string $permissionId, string $status, string $studentId, string $startDate, string $endDate, string $permissionType): void
    {

        $attendanceStatus = match ($permissionType) {
            PermissionTypeEnum::SICK->value => AttendanceStatusEnum::SICK->value,
            PermissionTypeEnum::PERMISSION->value => AttendanceStatusEnum::LEAVE->value,
            PermissionTypeEnum::DISPENSATION->value => AttendanceStatusEnum::LEAVE->value,
            default => AttendanceStatusEnum::ALPHA->value,
        };

        $classroomStudent = $this->classroomStudentsRepository->getActiveStudentClassroom($studentId);
        if (! $classroomStudent) {
            throw ValidationException::withMessages([
                'student' => 'Siswa tidak memiliki kelas aktif, izin tidak dapat disetujui',
            ]);
        }

        $classroomId = $classroomStudent->classroom_id;
        $classroomStudentId = $classroomStudent->id;

        $start = Carbon::parse($startDate);
        $end = Carbon::parse($endDate);
        $schedulesByDay = [];

        while ($start->lte($end)) {
            $date = $start->format('Y-m-d');
            $dayEnglish = strtolower($start->locale('en')->dayName);
            $schedulesByDay[$dayEnglish] ??= $this->lessonScheduleRepository
                ->getLessonScheduleClassroomAndDay($classroomId, $dayEnglish);

            foreach ($schedulesByDay[$dayEnglish] as $schedule) {
                $this->attendanceRepository->lockAttendance(
                    studentId: $studentId,
                    date: $date,
                    lessonOrder: $schedule->lessonHour->order,
                    status: $attendanceStatus,
                    permissionId: $permissionId,
                    lessonScheduleId: $schedule->id,
                    subjectId: $schedule->subject_id,
                    teacherId: $schedule->teacher_id,
                    classroomStudentId: $classroomStudentId
                );
            }

            $start->addDay();
        }
    }

    public function getGlobalAttendanceStats(): array
    {
        $data = $this->attendanceRepository->countTotalStatusGlobal();

        $total = $data['total'] ?: 1;

        return [
            'counts' => [
                'hadir' => (int) $data['hadir'],
                'terlambat' => (int) $data['terlambat'],
                'izin' => (int) $data['izin'],
                'alpha' => (int) $data['alpha'],
                'total' => (int) $data['total'],
            ],
            'percentages' => [
                'hadir' => round(($data['hadir'] / $total) * 100, 2),
                'terlambat' => round(($data['terlambat'] / $total) * 100, 2),
                'izin' => round(($data['izin'] / $total) * 100, 2),
                'alpha' => round(($data['alpha'] / $total) * 100, 2),
            ],
        ];
    }

    public function getMonthlyAttendanceStats(Request $request): array
    {
        $year = $request->input('year', Carbon::now()->year);

        return $this->attendanceRepository->countTotalStatusMonthly((int) $year);
    }

    public function getGlobalDailyAttendance(Request $request): array
    {
        $date = $request->input('date', now()->format('Y-m-d'));
        $search = $request->input('search');
        $status = $request->input('status');
        $perPage = $request->input('per_page', 10);

        $carbonDate = Carbon::parse($date);
        $month = $carbonDate->month;
        $year = $carbonDate->year;

        $studentsPaginated = $this->classroomStudentsRepository
            ->getGlobalDailyAttendance($date, $search, $status, $perPage);

        $studentIds = $studentsPaginated->getCollection()
            ->pluck('student_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $monthlySummaries = $studentIds === []
            ? collect()
            : $this->attendanceRepository
                ->getMonthlyAttendanceSummaryPerStudent($month, $year, $studentIds)
                ->keyBy('student_id');

        $students = $studentsPaginated->map(function ($cs) use ($monthlySummaries) {
            $studentId = $cs->student_id;
            $summary = $monthlySummaries->get($studentId);

            return [
                'student_name' => $cs->student->user->name,
                'classroom' => $cs->classroom->name,
                'hadir' => (int) (($summary?->hadir ?? 0) + ($summary?->telat ?? 0)),
                'izin' => (int) ($summary?->izin ?? 0),
                'sakit' => (int) ($summary?->sakit ?? 0),
                'alpha' => (int) ($summary?->alpha ?? 0),
            ];
        });

        return [
            'students' => $students,
            'pagination' => [
                'current_page' => $studentsPaginated->currentPage(),
                'per_page' => $studentsPaginated->perPage(),
                'total' => $studentsPaginated->total(),
                'last_page' => $studentsPaginated->lastPage(),
            ],
        ];
    }
}
