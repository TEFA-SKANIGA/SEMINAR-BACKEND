<?php

namespace App\Helpers;

use App\Enums\AttendanceStatusEnum;
use Carbon\Carbon;

class TapHelper
{
    public static function parseRuleTimeToCarbon(?string $time, $date = null): ?Carbon
    {
        if (! $time) {
            return null;
        }
        $time = strlen($time) === 5 ? $time.':00' : $time;
        try {
            $date = $date ?: Carbon::now('Asia/Jakarta')->toDateString();

            return Carbon::createFromFormat('Y-m-d H:i:s', $date.' '.$time, 'Asia/Jakarta');
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function calculateAttendanceStatus(Carbon $tapTime, Carbon $expected): string
    {
        $lateLimit = $expected->copy()->addMinutes(10);

        if ($tapTime->lte($expected)) {
            return AttendanceStatusEnum::PRESENT->value;
        } elseif ($tapTime->lte($lateLimit)) {
            return AttendanceStatusEnum::LATE->value;
        } else {
            return AttendanceStatusEnum::ALPHA->value;
        }
    }

    public static function getSafeEnumLabel($value, string $enumClass): string
    {
        if ($value instanceof $enumClass) {
            return $value->label();
        }
        try {
            return $enumClass::from($value)->label();
        } catch (\Throwable $e) {
            return 'Tidak Diketahui';
        }
    }
}
