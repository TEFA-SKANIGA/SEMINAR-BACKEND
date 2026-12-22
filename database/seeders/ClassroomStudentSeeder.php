<?php

namespace Database\Seeders;

use App\Enums\StudentStatusEnum;
use App\Models\Classroom;
use App\Models\ClassroomStudents;
use App\Models\Student;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class ClassroomStudentSeeder extends Seeder
{
    public function run(): void
    {
        $classrooms = Classroom::whereHas('schoolYear', fn ($q) => $q->where('active', true))->get();
        if ($classrooms->isEmpty()) {
            $classrooms = Classroom::all();
        }

        $students = Student::whereDoesntHave('classroomStudents', function ($q) {
            $q->where('status', StudentStatusEnum::ACTIVE->value);
        })->get();

        if ($classrooms->isEmpty()) {
            $this->command?->warn('ClassroomStudentSeeder dilewati: Classrooms tidak ditemukan');

            return;
        }

        if ($students->isEmpty()) {
            return;
        }

        $now = now()->toDateTimeString();
        $classroomStudentData = [];
        $studentIndex = 0;
        $studentsPerClass = (int) ceil($students->count() / $classrooms->count());

        foreach ($classrooms as $classroom) {
            for ($i = 0; $i < $studentsPerClass; $i++) {
                if ($studentIndex >= $students->count()) {
                    break;
                }

                $student = $students[$studentIndex];

                $classroomStudentData[] = [
                    'id' => (string) Str::uuid(),
                    'classroom_id' => $classroom->id,
                    'student_id' => $student->id,
                    'status' => StudentStatusEnum::ACTIVE->value,
                    'active_unique_guard' => $student->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $studentIndex++;
            }
        }

        foreach (array_chunk($classroomStudentData, 100) as $chunk) {
            ClassroomStudents::insert($chunk);
        }
    }
}
