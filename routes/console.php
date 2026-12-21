<?php

use App\Helpers\SemesterHelper;
use Illuminate\Support\Facades\Schedule;

Schedule::command('auto:create-schoolyear')
    ->dailyAt('00:00')
    ->timezone('Asia/Jakarta');

Schedule::call(function () {
    SemesterHelper::commitSemester();
})
    ->dailyAt('00:00')
    ->timezone('Asia/Jakarta');
