<?php

namespace App\Http\Resources\Operator;

use App\Enums\AttendanceStatusEnum;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RfidTapHistoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'student_name' => $this->name,
            'classroom' => $this->classroom,
            'date' => $this->date,
            'status' => $this->status,
            'status_label' => AttendanceStatusEnum::from($this->status)->label(),
            'checkin_time' => $this->checkin_time
                ? Carbon::parse($this->checkin_time)->format('H:i')
                : null,
        ];
    }
}
