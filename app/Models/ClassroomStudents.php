<?php

namespace App\Models;

use App\Traits\Models\BelongsToStudent;
use App\Traits\Models\BelongsToClassroom;
use App\Traits\Models\HasManyAttendances;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class ClassroomStudents extends Model
{
    use HasFactory, HasUuids, BelongsToClassroom,
    BelongsToStudent, HasManyAttendances, SoftDeletes;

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
        'status' => \App\Enums\StudentStatusEnum::class,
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
