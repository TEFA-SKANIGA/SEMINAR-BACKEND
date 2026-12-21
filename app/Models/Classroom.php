<?php

namespace App\Models;

use App\Traits\Models\BelongsToHomeroomTeacher;
use App\Traits\Models\BelongsToLevelClass;
use App\Traits\Models\BelongsToMajor;
use App\Traits\Models\BelongsToSchoolYear;
use App\Traits\Models\HasManyClassroomStudents;
use App\Traits\Models\HasManyLessonSchedule;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Classroom extends Model
{
    use BelongsToHomeroomTeacher, BelongsToLevelClass, BelongsToMajor,
        BelongsToSchoolYear, HasFactory,
        HasManyClassroomStudents, HasManyLessonSchedule,
        HasUuids, SoftDeletes;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $primaryKey = 'id';

    protected $table = 'classrooms';

    protected $fillable = [
        'name',
        'major_id',
        'slug',
        'level_class_id',
        'school_year_id',
        'homeroom_teacher_id',
    ];
}
