<?php

namespace Database\Seeders;

use App\Models\Mastercard;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class MastercardSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $mastercards = [
            [
                'rfid' => '0000123456',
            ],
            [
                'rfid' => '0000654321',
            ],
            [
                'rfid' => '0000987654',
            ],
        ];

        foreach ($mastercards as $card) {
            Mastercard::firstOrCreate(
                ['rfid' => $card['rfid']],
                ['id' => (string) Str::uuid()]
            );
        }
    }
}
