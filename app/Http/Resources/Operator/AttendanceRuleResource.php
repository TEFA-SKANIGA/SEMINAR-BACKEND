<?php

namespace App\Http\Resources\Operator;

use App\Helpers\TapHelper;
use App\Traits\Resources\HasEnumLabelsTrait;
use Illuminate\Http\Resources\Json\JsonResource;

class AttendanceRuleResource extends JsonResource
{
    use HasEnumLabelsTrait;

    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'day' => [
                'value' => $this->getEnumValue($this->day),
                'label' => $this->getEnumLabel($this->day),
            ],
            'checkin_start' => TapHelper::parseRuleTimeToCarbon($this->checkin_start)?->format('H:i:s'),
            'checkin_end' => TapHelper::parseRuleTimeToCarbon($this->checkin_end)?->format('H:i:s'),
            'checkout_start' => TapHelper::parseRuleTimeToCarbon($this->checkout_start)?->format('H:i:s'),
            'checkout_end' => TapHelper::parseRuleTimeToCarbon($this->checkout_end)?->format('H:i:s'),
            'is_holiday' => (bool) $this->is_holiday,
        ];
    }
}
