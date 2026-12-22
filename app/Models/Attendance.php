<?php

namespace App\Models;

use App\Enums\AttendanceProofEnum;
use App\Enums\AttendanceStatusEnum;
use App\Traits\Models\BelongsToAttendancePermission;
use App\Traits\Models\BelongsToClassroomStudents;
use App\Traits\Models\BelongsToLessonSchedule;
use App\Traits\Models\BelongsToRfid;
use App\Traits\Models\BelongsToStudent;
use App\Traits\Models\BelongsToSubject;
use App\Traits\Models\BelongsToTeacher;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Attendance extends Model
{
    use BelongsToAttendancePermission, BelongsToClassroomStudents, BelongsToLessonSchedule,
        BelongsToRfid, BelongsToStudent,
        BelongsToSubject, BelongsToTeacher,
        HasFactory, HasUuids, SoftDeletes;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $primaryKey = 'id';

    protected $table = 'attendances';

    protected $fillable = [
        'classroom_student_id',
        'student_id',
        'lesson_schedule_id',
        'teacher_id',
        'subject_id',
        'rfid_id',
        'date',
        'checkin_time',
        'checkout_time',
        'lesson_order',
        'attendance_type',
        'status',
        'proof',
        'is_final',
        'is_locked',
        'overridden_by_permission_id',
    ];

    protected $casts = [
        'date' => 'date:Y-m-d',
        'checkin_time' => 'string',
        'checkout_time' => 'string',
        'status' => AttendanceStatusEnum::class,
        'proof' => AttendanceProofEnum::class,
        'is_final' => 'boolean',
        'is_locked' => 'boolean',
    ];

    public function scopeToday($query)
    {
        return $this->scopeByDate($query, today());
    }

    public function scopeFinal($query)
    {
        return $query->where('is_final', true);
    }

    public function scopeByStudent($query, $studentId)
    {
        return $query->where('student_id', $studentId);
    }

    public function scopeByDate($query, $date)
    {
        $dateString = Carbon::parse($date)->toDateString();

        if ($this->getConnection()->getDriverName() === 'sqlite') {
            return $query->whereDate('date', $dateString);
        }

        return $query->where('date', $dateString);
    }

    public function scopeByClassroom($query, $classroomId)
    {
        return $query->whereHas('classroomStudent', function ($q) use ($classroomId) {
            $q->where('classroom_id', $classroomId);
        });
    }

    public function scopePresent($query)
    {
        return $query->whereIn('status', [
            AttendanceStatusEnum::PRESENT->value,
            AttendanceStatusEnum::LATE->value,
        ]);
    }

    public function scopeAbsent($query)
    {
        return $query->where('status', AttendanceStatusEnum::ALPHA->value);
    }
}
