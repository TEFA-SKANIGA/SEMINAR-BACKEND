<?php

namespace App\Models;

use App\Enums\DayEnum;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class LessonHour extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $primaryKey = 'id';

    protected $table = 'lesson_hours';

    protected $fillable = [
        'day',
        'name',
        'start',
        'end',
        'is_lesson',
        'order',
    ];

    protected $casts = [
        'day' => DayEnum::class,
        'is_lesson' => 'boolean',
        'order' => 'integer',
    ];
}
