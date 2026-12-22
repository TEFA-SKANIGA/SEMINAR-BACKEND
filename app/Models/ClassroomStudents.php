<?php

namespace App\Models;

use App\Enums\StudentStatusEnum;
use App\Traits\Models\BelongsToClassroom;
use App\Traits\Models\BelongsToStudent;
use App\Traits\Models\HasManyAttendances;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClassroomStudents extends Model
{
    use BelongsToClassroom, BelongsToStudent, HasFactory,
        HasManyAttendances, HasUuids, SoftDeletes;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $primaryKey = 'id';

    protected $table = 'classroom_students';

    protected $fillable = [
        'classroom_id',
        'student_id',
        'status',
        'active_unique_guard',
    ];

    protected $casts = [
        'status' => StudentStatusEnum::class,
    ];

    protected static function booted(): void
    {
        static::deleting(function (self $membership): void {
            if (! $membership->isForceDeleting()) {
                $membership->forceFill([
                    'status' => \App\Enums\StudentStatusEnum::INACTIVE->value,
                    'active_unique_guard' => null,
                ])->saveQuietly();
            }
        });
    }
}
