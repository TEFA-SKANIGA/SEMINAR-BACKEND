<?php

namespace App\Models;

use App\Enums\GenderEnum;
use App\Enums\StudentStatusEnum;
use App\Traits\Models\BelongsToReligion;
use App\Traits\Models\BelongsToUser;
use App\Traits\Models\HasOneRfid;
use App\Traits\Models\StudentHasManyAttendances;
use App\Traits\Models\StudentHasManyClassroomStudents;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Student extends Model
{
    use BelongsToReligion, BelongsToUser, HasFactory,
        HasOneRfid, HasUuids,
        SoftDeletes, StudentHasManyAttendances, StudentHasManyClassroomStudents;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $primaryKey = 'id';

    protected $table = 'students';

    protected $fillable = [
        'user_id',
        'image',
        'nisn',
        'religion_id',
        'gender',
        'birth_date',
        'birth_place',
        'address',
        'number_kk',
        'number_akta',
        'order_child',
        'count_siblings',
        'status',
        'point',
    ];

    protected $casts = [
        'gender' => GenderEnum::class,
        'status' => StudentStatusEnum::class,
        'point' => 'integer',
    ];
}
