<?php

namespace App\Http\Resources\Operator\Dashboard;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DashboardMonthlyAttendanceChartResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'month' => Carbon::createFromDate(null, (int) $this['month'], 1)->format('F'),
            'attendance_percentage' => $this['percentage'],
        ];
    }
}
