<?php

namespace App\Enums;

enum AttendanceTypeEnum: string
{
    case RFID = 'rfid';
    case CROSS_CHECK = 'cross_check';

    public function label(): string
    {
        return match ($this) {
            self::RFID => 'Tap RFID',
            self::CROSS_CHECK => 'Cross-Check Guru',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function toArray(): array
    {
        $data = [];
        foreach (self::cases() as $case) {
            $data[$case->value] = $case->label();
        }

        return $data;
    }
}
