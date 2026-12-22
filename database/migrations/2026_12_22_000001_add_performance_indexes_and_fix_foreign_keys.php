<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->index(['date', 'attendance_type', 'is_final', 'status'], 'attendances_date_type_final_status_idx');
            $table->index(['student_id', 'attendance_type', 'date'], 'attendances_student_type_date_idx');
            $table->index(['lesson_schedule_id', 'date', 'lesson_order', 'attendance_type'], 'attendances_schedule_date_order_type_idx');
        });

        Schema::table('classroom_students', function (Blueprint $table) {
            $table->index(['classroom_id', 'status'], 'classroom_students_classroom_status_idx');
            $table->index(['student_id', 'status'], 'classroom_students_student_status_idx');
        });

        Schema::table('lesson_schedules', function (Blueprint $table) {
            $table->index(['classroom_id', 'day', 'lesson_hour_id'], 'lesson_schedules_classroom_day_hour_idx');
            $table->index(['teacher_id', 'day', 'lesson_hour_id'], 'lesson_schedules_teacher_day_hour_idx');
        });

        Schema::table('attendance_rules', function (Blueprint $table) {
            $table->index('day', 'attendance_rules_day_idx');
        });

        Schema::table('classrooms', function (Blueprint $table) {
            $table->index(['school_year_id', 'homeroom_teacher_id'], 'classrooms_year_homeroom_idx');
        });

        Schema::table('students', function (Blueprint $table) {
            $table->dropForeign(['religion_id']);
            $table->foreign('religion_id')
                ->references('id')
                ->on('religions')
                ->restrictOnDelete();
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->dropForeign(['religion_id']);
            $table->foreign('religion_id')
                ->references('id')
                ->on('religions')
                ->restrictOnDelete();
        });

        Schema::table('sessions', function (Blueprint $table) {
            $table->uuid('user_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('sessions', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->dropForeign(['religion_id']);
            $table->foreign('religion_id')
                ->references('id')
                ->on('religions')
                ->onDelete('cascade');
        });

        Schema::table('students', function (Blueprint $table) {
            $table->dropForeign(['religion_id']);
            $table->foreign('religion_id')
                ->references('id')
                ->on('religions')
                ->onDelete('cascade');
        });

        Schema::table('classrooms', function (Blueprint $table) {
            $table->dropIndex('classrooms_year_homeroom_idx');
        });

        Schema::table('attendance_rules', function (Blueprint $table) {
            $table->dropIndex('attendance_rules_day_idx');
        });

        Schema::table('lesson_schedules', function (Blueprint $table) {
            $table->dropIndex('lesson_schedules_classroom_day_hour_idx');
            $table->dropIndex('lesson_schedules_teacher_day_hour_idx');
        });

        Schema::table('classroom_students', function (Blueprint $table) {
            $table->dropIndex('classroom_students_classroom_status_idx');
            $table->dropIndex('classroom_students_student_status_idx');
        });

        Schema::table('attendances', function (Blueprint $table) {
            $table->dropIndex('attendances_date_type_final_status_idx');
            $table->dropIndex('attendances_student_type_date_idx');
            $table->dropIndex('attendances_schedule_date_order_type_idx');
        });
    }
};
