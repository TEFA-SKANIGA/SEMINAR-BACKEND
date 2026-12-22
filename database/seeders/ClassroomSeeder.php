<?php

namespace Database\Seeders;

use App\Models\Classroom;
use App\Models\Employee;
use App\Models\LevelClass;
use App\Models\Major;
use App\Models\SchoolYear;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class ClassroomSeeder extends Seeder
{
    private const CLASSES_PER_LEVEL = 3;

    private const TOTAL_CLASSES = 9;

    public function run(): void
    {
        $major = Major::where('code', 'PPLG')->first() ?? Major::first();
        $schoolYear = SchoolYear::where('active', true)->first() ?? SchoolYear::latest()->first();
        $levels = LevelClass::orderBy('level_order')->get();

        if (! $major || ! $schoolYear || $levels->isEmpty()) {
            $this->command?->warn('ClassroomSeeder dilewati: Major, SchoolYear, atau LevelClass belum tersedia.');

            return;
        }

        $homeroomTeachers = Employee::whereHas('user.roles', function ($q) {
            $q->where('name', 'homeroom_teacher');
        })->get();

        $availableTeachers = [];
        foreach ($homeroomTeachers as $teacher) {
            $isAlreadyHomeroom = Classroom::where('homeroom_teacher_id', $teacher->id)
                ->where('school_year_id', $schoolYear->id)
                ->exists();
            if (! $isAlreadyHomeroom) {
                $availableTeachers[] = $teacher;
            }
        }

        if (count($availableTeachers) < self::TOTAL_CLASSES) {
            $regularTeachers = Employee::whereHas('user.roles', function ($q) {
                $q->where('name', 'teacher');
            })->whereDoesntHave('classrooms', function ($q) use ($schoolYear) {
                $q->where('school_year_id', $schoolYear->id);
            })->get();

            $availableTeachers = array_merge(
                $availableTeachers,
                $regularTeachers->slice(0, self::TOTAL_CLASSES - count($availableTeachers))->all()
            );
        }

        $teacherIndex = 0;

        foreach ($levels as $level) {
            for ($i = 1; $i <= self::CLASSES_PER_LEVEL; $i++) {
                $className = "{$level->name} {$major->code} {$i}";
                $slug = strtoupper(Str::slug($className));

                $existing = Classroom::where(function ($q) use ($level, $major, $schoolYear, $className, $slug) {
                    $q->where('slug', $slug)
                        ->orWhere(function ($sub) use ($level, $major, $schoolYear, $className) {
                            $sub->where('level_class_id', $level->id)
                                ->where('major_id', $major->id)
                                ->where('school_year_id', $schoolYear->id)
                                ->where('name', $className);
                        });
                })->first();

                if ($existing) {
                    continue;
                }

                if ($teacherIndex >= count($availableTeachers)) {
                    $homeroomTeacherId = null;
                } else {
                    $teacher = $availableTeachers[$teacherIndex];
                    $teacherIndex++;

                    if ($teacher->user && ! $teacher->user->hasRole('homeroom_teacher')) {
                        $teacher->user->assignRole('homeroom_teacher');
                    }

                    $homeroomTeacherId = $teacher->id;
                }

                Classroom::create([
                    'id' => (string) Str::uuid(),
                    'name' => $className,
                    'slug' => $slug,
                    'major_id' => $major->id,
                    'level_class_id' => $level->id,
                    'school_year_id' => $schoolYear->id,
                    'homeroom_teacher_id' => $homeroomTeacherId,
                ]);
            }
        }
    }
}
