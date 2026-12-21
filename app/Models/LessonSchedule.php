<?php

namespace App\Models;

use App\Enums\DayEnum;
use App\Traits\Models\BelongsToClassroom;
use App\Traits\Models\BelongsToLessonHour;
use App\Traits\Models\BelongsToSubject;
use App\Traits\Models\BelongsToTeacher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class LessonSchedule extends Model
{
    use BelongsToClassroom, BelongsToLessonHour, BelongsToSubject,
        BelongsToTeacher, HasFactory,
        HasUuids, SoftDeletes;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $primaryKey = 'id';

    protected $table = 'lesson_schedules';

    protected $fillable = [
        'day',
        'classroom_id',
        'lesson_hour_id',
        'teacher_id',
        'subject_id',
    ];

    protected $casts = [
        'day' => DayEnum::class,
    ];
}
