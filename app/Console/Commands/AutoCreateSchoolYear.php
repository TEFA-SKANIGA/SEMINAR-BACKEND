<?php

namespace App\Console\Commands;

use App\Helpers\SemesterHelper;
use App\Models\SchoolYear;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AutoCreateSchoolYear extends Command
{
    protected $signature = 'auto:create-schoolyear';

    protected $description = 'Membuat tahun ajaran baru otomatis setiap menit (untuk testing)';

    public function handle()
    {
        $schoolYearName = SemesterHelper::getSchoolYear();

        $existing = SchoolYear::withTrashed()
            ->where('name', $schoolYearName)
            ->first();

        if ($existing) {
            if ($existing->trashed()) {
                $existing->restore();
            }
            if (! $existing->active) {
                DB::transaction(function () use (
                    $existing,
                ) {
                    SchoolYear::where('active', true)->update([
                        'active' => false,
                    ]);
                    $existing->update(['active' => true]);
                });
            }
            $this->info("ℹ️ Tahun ajaran {$schoolYearName} sudah ada.");

            return;
        }

        DB::transaction(function () use (
            $schoolYearName,
        ) {
            SchoolYear::where('active', true)->update(['active' => false]);
            SchoolYear::create([
                'name' => $schoolYearName,
                'active' => true,
            ]);
        });

        Log::info("Tahun ajaran baru dibuat otomatis: {$schoolYearName}");
        $this->info(
            "✅ Tahun ajaran {$schoolYearName} berhasil dibuat otomatis.",
        );
    }
}
