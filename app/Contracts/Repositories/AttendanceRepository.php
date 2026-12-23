<?php

namespace App\Contracts\Repositories;

use App\Contracts\Interfaces\AttendanceInterface;
use App\Enums\AttendanceProofEnum;
use App\Enums\AttendanceStatusEnum;
use App\Enums\AttendanceTypeEnum;
use App\Enums\StudentStatusEnum;
use App\Models\Attendance;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;

class AttendanceRepository extends BaseRepository implements AttendanceInterface
{
    public function __construct(Attendance $attendance)
    {
        $this->model = $attendance;
    }

    public function get(): Collection
    {
        return $this->model->query()->latest()->get();
    }

    public function store(array $data): Attendance
    {
        return $this->model->query()->create($data);
    }

    public function storeBulk(array $data): bool
    {
        return $this->model->query()->insert($data);
    }

    public function show($id): Attendance
    {
        return $this->model->findOrFail($id);
    }

    public function update($id, array $data): bool
    {
        return $this->model->findOrFail($id)->update($data);
    }

    public function updateOrCreate(array $attributes, array $values): Attendance
    {
        return $this->model->query()->updateOrCreate($attributes, $values);
    }

    public function updateOrInsert(array $attributes, array $data): mixed
    {
        $query = $this->model->query();

        foreach ($attributes as $key => $value) {
            if ($key === 'created_at' || $key === 'updated_at') {
                $query->whereDate($key, $value);
            } else {
                $query->where($key, $value);
            }
        }

        $record = $query->first();

        if ($record) {
            $record->update($data);

            return $record;
        }

        unset($attributes['created_at'], $attributes['updated_at']);

        return $this->model->query()
            ->create($data);
    }

    public function delete($id): bool
    {
        return $this->model->findOrFail($id)->delete();
    }

    public function paginate($perPage = 15): LengthAwarePaginator
    {
        return $this->model->latest()->paginate($perPage);
    }

    public function search($request): Collection
    {
        return $this->model->where('name', 'LIKE', '%'.$request->search.'%')->get();
    }

    public function getByDate(string $date): Collection
    {
        return $this->applyDateFilter($this->model->query(), 'date', $date)
            ->latest()
            ->get();
    }

    // Student
    public function getStudentHistory(string $studentId, int $perPage = 10): LengthAwarePaginator
    {
        $priority = [
            AttendanceStatusEnum::SICK->value,
            AttendanceStatusEnum::LEAVE->value,
            AttendanceStatusEnum::LATE->value,
            AttendanceStatusEnum::PRESENT->value,
            AttendanceStatusEnum::ALPHA->value,
        ];

        $rank = '';
        $label = '';
        foreach (array_keys($priority) as $i) {
            $rank .= " WHEN ? THEN {$i}";
            $label .= " WHEN {$i} THEN ?";
        }

        return $this->model
            ->where('student_id', $studentId)
            ->where('attendance_type', 'rfid')
            ->final()
            ->selectRaw(
                "date,
                MIN(checkin_time) as checkin_time,
                MAX(checkout_time) as checkout_time,
                CASE MIN(CASE status{$rank} END){$label} END as status",
                [...$priority, ...$priority]
            )
            ->groupBy('date')
            ->orderByDesc('date')
            ->paginate($perPage);
    }

    public function getStudentSummary(string $studentId): array
    {
        return $this->model
            ->where('student_id', $studentId)
            ->where('attendance_type', 'rfid')
            ->final()
            ->selectRaw('
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as hadir,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as telat,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as alpha
            ', [
                AttendanceStatusEnum::PRESENT->value,
                AttendanceStatusEnum::LATE->value,
                AttendanceStatusEnum::ALPHA->value,
            ])
            ->first()
            ->toArray();
    }

    public function getStudentMonthlyStatistic(string $studentId, int $year): array
    {
        $month = $this->monthExpr();

        $data = $this->model
            ->where('student_id', $studentId)
            ->where('attendance_type', 'rfid')
            ->whereYear('date', $year)
            ->final()
            ->selectRaw("
                {$month} as month,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as hadir,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as telat,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as alpha
            ", [
                AttendanceStatusEnum::PRESENT->value,
                AttendanceStatusEnum::LATE->value,
                AttendanceStatusEnum::ALPHA->value,
            ])
            ->groupByRaw($month)
            ->get()
            ->keyBy('month');

        return collect(range(1, 12))->map(function ($month) use ($data) {
            return [
                'month' => $month,
                'hadir' => $data[$month]->hadir ?? 0,
                'telat' => $data[$month]->telat ?? 0,
                'alpha' => $data[$month]->alpha ?? 0,
            ];
        })->values()->toArray();
    }

    // Student close

    // Teacher
    public function getByScheduleAndDate(string $lessonScheduleId, string $date): Collection
    {
        return $this->applyDateFilter(
            $this->model->where('lesson_schedule_id', $lessonScheduleId),
            'date',
            $date
        )->get();
    }

    /**
     * Get schedule IDs that already have cross-check attendance on the given date.
     *
     * @param  array<int, string>  $scheduleIds
     * @return array<int, string>
     */
    public function getCrossCheckedScheduleIdsByDate(array $scheduleIds, string $date): array
    {
        if ($scheduleIds === []) {
            return [];
        }

        return $this->applyDateFilter(
            $this->model->whereIn('lesson_schedule_id', $scheduleIds),
            'date',
            $date
        )
            ->where('attendance_type', AttendanceTypeEnum::CROSS_CHECK->value)
            ->distinct()
            ->pluck('lesson_schedule_id')
            ->all();
    }

    public function getByStudentLesson(string $studentId, string $date, int $lessonOrder): ?Attendance
    {
        return $this->applyDateFilter(
            $this->model->where('student_id', $studentId),
            'date',
            $date
        )->where('lesson_order', $lessonOrder)->first();
    }

    /**
     * Batch-load the first matching attendance per student for a date and lesson order.
     *
     * @param  array<int, string>  $studentIds
     */
    public function getByStudentsLesson(array $studentIds, string $date, int $lessonOrder): SupportCollection
    {
        if ($studentIds === []) {
            return collect();
        }

        return $this->applyDateFilter(
            $this->model->whereIn('student_id', $studentIds),
            'date',
            $date
        )
            ->where('lesson_order', $lessonOrder)
            ->get()
            ->groupBy('student_id')
            ->map(fn ($items) => $items->first());
    }

    public function getByClassroomAndDate(string $classroomId, string $date): Collection
    {
        return $this->applyDateFilter(
            $this->inClassroom($this->model->query(), $classroomId),
            'date',
            $date
        )->final()->get();
    }

    public function getRFIDAttendanceByStudentAndDate(string $studentId, string $date): ?Attendance
    {
        return $this->applyDateFilter(
            $this->model->where('student_id', $studentId),
            'date',
            $date
        )->where('attendance_type', AttendanceTypeEnum::RFID->value)->first();
    }

    /**
     * Batch-load RFID attendance records keyed by student_id for a date.
     *
     * @param  array<int, string>  $studentIds
     */
    public function getRFIDAttendancesByStudentsAndDate(array $studentIds, string $date): SupportCollection
    {
        if ($studentIds === []) {
            return collect();
        }

        return $this->applyDateFilter(
            $this->model->whereIn('student_id', $studentIds),
            'date',
            $date
        )
            ->where('attendance_type', AttendanceTypeEnum::RFID->value)
            ->get()
            ->keyBy('student_id');
    }

    public function getFinalAttendancesForStudent(string $studentId, string $date): Collection
    {
        return $this->applyDateFilter(
            $this->model->where('student_id', $studentId),
            'date',
            $date
        )->orderBy('lesson_order')->get();
    }

    public function lockAttendance(string $studentId, string $date, int $lessonOrder, string $status, string $permissionId, ?string $lessonScheduleId = null, ?string $subjectId = null, ?string $teacherId = null, ?string $classroomStudentId = null): Attendance
    {
        $data = [
            'status' => $status,
            'is_locked' => true,
            'overridden_by_permission_id' => $permissionId,
            'is_final' => true,
            'proof' => AttendanceProofEnum::PERMISSION->value,
        ];

        if ($lessonScheduleId) {
            $data['lesson_schedule_id'] = $lessonScheduleId;
        }
        if ($subjectId) {
            $data['subject_id'] = $subjectId;
        }
        if ($teacherId) {
            $data['teacher_id'] = $teacherId;
        }
        if ($classroomStudentId) {
            $data['classroom_student_id'] = $classroomStudentId;
        }

        return $this->model->updateOrCreate(
            [
                'student_id' => $studentId,
                'date' => $date,
                'lesson_order' => $lessonOrder,
            ],
            $data
        );
    }

    public function isAttendanceLocked(string $studentId, string $date, int $lessonOrder): bool
    {
        return $this->applyDateFilter(
            $this->model->where('student_id', $studentId),
            'date',
            $date
        )
            ->where('lesson_order', $lessonOrder)
            ->where('is_locked', true)
            ->exists();
    }

    /**
     * Batch-load locked (student_id|lesson_order) keys for a date.
     *
     * @param  array<int, string>  $studentIds
     * @param  array<int, int>  $lessonOrders
     * @return array<string, true>
     */
    public function getLockedLessonOrdersByStudentsAndDate(array $studentIds, string $date, array $lessonOrders): array
    {
        if ($studentIds === [] || $lessonOrders === []) {
            return [];
        }

        return $this->applyDateFilter(
            $this->model->whereIn('student_id', $studentIds),
            'date',
            $date
        )
            ->whereIn('lesson_order', $lessonOrders)
            ->where('is_locked', true)
            ->get(['student_id', 'lesson_order'])
            ->mapWithKeys(fn ($row) => [$row->student_id.'|'.$row->lesson_order => true])
            ->all();
    }

    public function getSubmissionInfo(string $lessonScheduleId, string $date, int $lessonOrder): ?Attendance
    {
        return $this->applyDateFilter(
            $this->model->where('lesson_schedule_id', $lessonScheduleId),
            'date',
            $date
        )
            ->where('lesson_order', $lessonOrder)
            ->where('attendance_type', AttendanceTypeEnum::CROSS_CHECK->value)
            ->orderByDesc('updated_at')
            ->first();
    }

    // Teacher Close

    // Counselor
    public function countTotalStatusToday(string $date): array
    {
        return $this->applyDateFilter($this->model->query(), 'date', $date)
            ->where('attendance_type', AttendanceTypeEnum::RFID->value)
            ->final()
            ->selectRaw('
                COUNT(DISTINCT CASE WHEN status = ? THEN student_id END) as hadir,
                COUNT(DISTINCT CASE WHEN status = ? THEN student_id END) as telat,
                COUNT(DISTINCT CASE WHEN status = ? THEN student_id END) as izin, 
                COUNT(DISTINCT CASE WHEN status = ? THEN student_id END) as sakit,
                COUNT(DISTINCT CASE WHEN status = ? THEN student_id END) as alpha
            ', [
                AttendanceStatusEnum::PRESENT->value,
                AttendanceStatusEnum::LATE->value,
                AttendanceStatusEnum::LEAVE->value,
                AttendanceStatusEnum::SICK->value,
                AttendanceStatusEnum::ALPHA->value,
            ])
            ->first()
            ->toArray();
    }

    public function getStudentsWithHighAlpha(int $threshold, int $limit = 10): Collection
    {
        return $this->model
            ->where('attendance_type', 'rfid')
            ->where('status', AttendanceStatusEnum::ALPHA->value)
            ->final()
            ->selectRaw('student_id, COUNT(DISTINCT date) as total_alpha')
            ->groupBy('student_id')
            ->having('total_alpha', '>=', $threshold)
            ->orderByDesc('total_alpha')
            ->limit($limit)
            ->with(['student.classroomStudents' => function ($q) {
                $q->where('status', StudentStatusEnum::ACTIVE->value)->with('classroom');
            }])
            ->get();
    }

    public function countTotalStatusGlobal(): array
    {
        $data = $this->model->query()
            ->where('attendance_type', 'rfid')
            ->final()
            ->selectRaw('
                COUNT(CASE WHEN status = ? THEN 1 END) as hadir,
                COUNT(CASE WHEN status = ? THEN 1 END) as terlambat,
                COUNT(CASE WHEN status IN (?, ?) THEN 1 END) as izin,
                COUNT(CASE WHEN status = ? THEN 1 END) as alpha,
                COUNT(*) as total
            ', [
                AttendanceStatusEnum::PRESENT->value,
                AttendanceStatusEnum::LATE->value,
                AttendanceStatusEnum::LEAVE->value,
                AttendanceStatusEnum::SICK->value,
                AttendanceStatusEnum::ALPHA->value,
            ])
            ->first();

        return $data ? $data->toArray() : [
            'hadir' => 0,
            'terlambat' => 0,
            'izin' => 0,
            'alpha' => 0,
            'total' => 0,
        ];
    }

    /**
     * @param  array<int, string>  $studentIds
     */
    public function getMonthlyAttendanceSummaryPerStudent(int $month, int $year, array $studentIds = []): Collection
    {
        return $this->model->query()
            ->when($studentIds !== [], fn ($q) => $q->whereIn('student_id', $studentIds))
            ->whereMonth('date', $month)
            ->whereYear('date', $year)
            ->where('attendance_type', 'rfid')
            ->final()
            ->select('student_id')
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as hadir', [AttendanceStatusEnum::PRESENT->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as telat', [AttendanceStatusEnum::LATE->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as izin', [AttendanceStatusEnum::LEAVE->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as sakit', [AttendanceStatusEnum::SICK->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as alpha', [AttendanceStatusEnum::ALPHA->value])
            ->groupBy('student_id')
            ->get();
    }

    public function countTotalStatusMonthly(int $year): array
    {
        $month = $this->monthExpr();

        $data = $this->model->query()
            ->whereYear('date', $year)
            ->where('attendance_type', 'rfid')
            ->final()
            ->selectRaw("
                {$month} as month,
                COUNT(CASE WHEN status = ? THEN 1 END) as hadir,
                COUNT(CASE WHEN status = ? THEN 1 END) as terlambat,
                COUNT(CASE WHEN status IN (?, ?) THEN 1 END) as izin,
                COUNT(CASE WHEN status = ? THEN 1 END) as alpha
            ", [
                AttendanceStatusEnum::PRESENT->value,
                AttendanceStatusEnum::LATE->value,
                AttendanceStatusEnum::LEAVE->value,
                AttendanceStatusEnum::SICK->value,
                AttendanceStatusEnum::ALPHA->value,
            ])
            ->groupByRaw($month)
            ->get()
            ->keyBy('month');

        return collect(range(1, 12))->map(function ($month) use ($data) {
            return [
                'month' => $month,
                'hadir' => $data[$month]->hadir ?? 0,
                'terlambat' => $data[$month]->terlambat ?? 0,
                'izin' => $data[$month]->izin ?? 0,
                'alpha' => $data[$month]->alpha ?? 0,
            ];
        })->values()->toArray();
    }
    // Counselor Close

    // Homeroom Teacher
    public function getRFIDLogByClassroom(string $classroomId, string $date): Collection
    {
        return $this->applyDateFilter(
            $this->inClassroom($this->model->query(), $classroomId),
            'date',
            $date
        )
            ->where('attendance_type', AttendanceTypeEnum::RFID->value)
            ->final()
            ->with(['student.user'])
            ->orderByDesc('checkin_time')
            ->get();
    }
    // Homeroom Teacher Close

    // Operator
    public function getRecentRfidActivities(int $limit = 10)
    {
        return $this->applyDateFilter(
            DB::table('attendances')
                ->join('students', 'attendances.student_id', '=', 'students.id')
                ->join('users', 'students.user_id', '=', 'users.id')
                ->leftJoin('classroom_students', function ($join) {
                    $join->on('students.id', '=', 'classroom_students.student_id')
                        ->where('classroom_students.status', '=', StudentStatusEnum::ACTIVE->value);
                })
                ->leftJoin('classrooms', 'classroom_students.classroom_id', '=', 'classrooms.id'),
            'attendances.date',
            now()
        )
            ->where('attendances.attendance_type', AttendanceTypeEnum::RFID->value)
            ->where('attendances.is_final', true)
            ->whereNull('attendances.deleted_at')
            ->groupBy('attendances.student_id', 'users.name', 'classrooms.name', 'attendances.status', 'attendances.checkin_time')
            ->orderByDesc('attendances.checkin_time')
            ->limit($limit)
            ->get([
                DB::raw('MAX(attendances.id) as id'),
                'users.name',
                'classrooms.name as classroom',
                'attendances.status',
                'attendances.checkin_time',
            ]);
    }

    public function getPaginatedRfidHistory(int $perPage = 10, ?string $search = null, ?string $status = null)
    {
        $query = DB::table('attendances')
            ->join('students', 'attendances.student_id', '=', 'students.id')
            ->join('users', 'students.user_id', '=', 'users.id')
            ->leftJoin('classroom_students', 'attendances.classroom_student_id', '=', 'classroom_students.id')
            ->leftJoin('classrooms', 'classroom_students.classroom_id', '=', 'classrooms.id')
            ->where('attendances.attendance_type', AttendanceTypeEnum::RFID->value)
            ->where('attendances.is_final', true)
            ->whereNull('attendances.deleted_at');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('users.name', 'like', '%'.$search.'%')
                    ->orWhere('classrooms.name', 'like', '%'.$search.'%');
            });
        }

        if ($status) {
            $query->where('attendances.status', $status);
        }

        return $query->groupBy('attendances.student_id', 'users.name', 'classrooms.name', 'attendances.status', 'attendances.date', 'attendances.checkin_time')
            ->orderByDesc('attendances.date')
            ->orderByDesc('attendances.checkin_time')
            ->select([
                DB::raw('MAX(attendances.id) as id'),
                'users.name',
                'classrooms.name as classroom',
                'attendances.status',
                'attendances.date',
                'attendances.checkin_time',
            ])
            ->paginate($perPage);
    }

    public function getTodayAttendanceSummary()
    {
        return $this->applyDateFilter(DB::table('attendances'), 'date', now())
            ->where('attendance_type', AttendanceTypeEnum::RFID->value)
            ->where('is_final', true)
            ->whereNull('deleted_at')
            ->selectRaw('
                 COUNT(DISTINCT CASE WHEN status = ? THEN student_id END) as present,
                 COUNT(DISTINCT CASE WHEN status = ? THEN student_id END) as late,
                 COUNT(DISTINCT CASE WHEN status IN (?, ?) THEN student_id END) as permission,
                 COUNT(DISTINCT CASE WHEN status = ? THEN student_id END) as alpha
             ', [
                AttendanceStatusEnum::PRESENT->value,
                AttendanceStatusEnum::LATE->value,
                AttendanceStatusEnum::SICK->value,
                AttendanceStatusEnum::LEAVE->value,
                AttendanceStatusEnum::ALPHA->value,
            ])
            ->first();
    }

    public function getMonthlyAttendanceChart(int $year)
    {
        $month = $this->monthExpr();
        $key = $this->isSqlite()
            ? "student_id || '-' || DATE(date)"
            : "CONCAT(student_id, '-', DATE(date))";

        return DB::table('attendances')
            ->selectRaw("
                 {$month} as month,
                 COUNT(DISTINCT CASE WHEN status IN (?, ?) THEN DATE(date) END) as total_days_with_attendance,
                 COUNT(DISTINCT CASE WHEN status IN (?, ?) THEN {$key} END) as total_present
             ", [
                AttendanceStatusEnum::PRESENT->value,
                AttendanceStatusEnum::LATE->value,
                AttendanceStatusEnum::PRESENT->value,
                AttendanceStatusEnum::LATE->value,
            ])
            ->whereYear('date', $year)
            ->where('attendance_type', AttendanceTypeEnum::RFID->value)
            ->where('is_final', true)
            ->whereNull('deleted_at')
            ->groupByRaw($month)
            ->orderBy('month')
            ->get();
    }

    // Operator Close

    // Helper
    private function inClassroom($query, string $classroomId)
    {
        return $query->where(function ($q) use ($classroomId) {
            // Keanggotaan kelas saat absensi dicatat
            $q->whereHas('classroomStudent', fn ($c) => $c->where('classroom_id', $classroomId))
                // Fallback untuk data lama tanpa classroom_student_id
                ->orWhere(fn ($old) => $old
                    ->whereNull('classroom_student_id')
                    ->whereHas('student.classroomStudents', fn ($c) => $c
                        ->where('classroom_id', $classroomId)
                        ->where('status', StudentStatusEnum::ACTIVE->value)));
        });
    }

    private function isSqlite(): bool
    {
        return DB::connection()->getDriverName() === 'sqlite';
    }

    private function applyDateFilter($query, string $column, mixed $date)
    {
        $dateString = Carbon::parse($date)->toDateString();

        if ($this->isSqlite()) {
            return $query->whereDate($column, $dateString);
        }

        return $query->where($column, $dateString);
    }

    private function monthExpr(): string
    {
        return $this->isSqlite() ? "CAST(strftime('%m', date) AS INTEGER)" : 'MONTH(date)';
    }
    // Helper Close
}
