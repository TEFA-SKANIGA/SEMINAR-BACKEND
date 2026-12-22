<?php

namespace Database\Seeders;

use App\Models\Classroom;
use App\Models\ClassroomStudents;
use App\Models\LevelClass;
use App\Models\SchoolYear;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PromotionLogSeeder extends Seeder
{
    public function run(): void
    {
        if (DB::table('promotion_logs')->exists()) {
            return;
        }

        $activeYear = SchoolYear::where('active', true)->first();
        if (! $activeYear) {
            return;
        }

        $previousYear = SchoolYear::where('name', '<', $activeYear->name)
            ->orderByDesc('name')
            ->first();

        $levelX = LevelClass::where('name', 'X')->first();
        $levelXI = LevelClass::where('name', 'XI')->first();

        if (! $previousYear || ! $levelX || ! $levelXI) {
            return;
        }

        $targetClassroom = Classroom::where('level_class_id', $levelXI->id)
            ->where('school_year_id', $activeYear->id)
            ->first();

        if (! $targetClassroom) {
            return;
        }

        $sourceClassroom = Classroom::firstOrCreate(
            [
                'slug' => 'X-' . strtoupper($targetClassroom->major->code ?? 'PPLG') . '-HIST-' . substr($previousYear->name, 0, 4),
            ],
            [
                'id' => (string) Str::uuid(),
                'name' => 'X ' . ($targetClassroom->major->code ?? 'PPLG') . ' 1',
                'major_id' => $targetClassroom->major_id,
                'level_class_id' => $levelX->id,
                'school_year_id' => $previousYear->id,
                'homeroom_teacher_id' => null,
            ]
        );

        $activeMemberships = ClassroomStudents::where('classroom_id', $targetClassroom->id)
            ->where('status', 'active')
            ->limit(10)
            ->get();

        if ($activeMemberships->isEmpty()) {
            return;
        }

        $now = now()->toDateTimeString();
        $rows = $activeMemberships->map(fn ($membership) => [
            'id' => (string) Str::uuid(),
            'student_id' => $membership->student_id,
            'from_classroom_id' => $sourceClassroom->id,
            'to_classroom_id' => $targetClassroom->id,
            'from_school_year_id' => $previousYear->id,
            'to_school_year_id' => $activeYear->id,
            'from_level_name' => $levelX->name,
            'to_level_name' => $levelXI->name,
            'promoted_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all();

        DB::table('promotion_logs')->upsert(
            $rows,
            ['student_id', 'from_classroom_id', 'to_school_year_id'],
            ['to_classroom_id', 'to_level_name', 'promoted_at', 'updated_at']
        );
    }
}
