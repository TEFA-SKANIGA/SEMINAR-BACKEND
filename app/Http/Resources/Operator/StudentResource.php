<?php

namespace App\Http\Resources\Operator;

use App\Enums\StudentStatusEnum;
use App\Traits\Resources\HasEnumLabelsTrait;
use App\Traits\Resources\ResolvesImageUrlTrait;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StudentResource extends JsonResource
{
    use HasEnumLabelsTrait, ResolvesImageUrlTrait;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->user?->name,
            'email' => $this->user?->email,
            'image' => $this->resolveImageUrl($this->image),
            'nisn' => $this->nisn,
            'gender' => [
                'value' => $this->getEnumValue($this->gender),
                'label' => $this->getEnumLabel($this->gender),
            ],
            'religion' => [
                'id' => $this->religion?->id,
                'name' => $this->religion?->name,
            ],
            'birth_date' => $this->birth_date,
            'birth_place' => $this->birth_place,
            'number_kk' => $this->number_kk,
            'number_akta' => $this->number_akta,
            'order_child' => $this->order_child,
            'count_siblings' => $this->count_siblings,
            'address' => $this->address,
            'classroom' => $this->getActiveClassroomData(),
            'rfid' => $this->getRfidData(),
        ];
    }

    private function getActiveClassroomData()
    {
        $activeClassroomStudent = $this->classroomStudents
            ->where('status', StudentStatusEnum::ACTIVE->value)
            ->first();

        if (! $activeClassroomStudent) {
            return ['message' => 'Siswa belum memiliki kelas aktif'];
        }

        $activeClassroom = $activeClassroomStudent->classroom;

        return [
            'id' => $activeClassroom->id,
            'name' => $activeClassroom->name,
            'schoolYear' => $activeClassroom->schoolYear?->name,
        ];
    }

    private function getRfidData()
    {
        if ($this->relationLoaded('rfid') && $this->rfid) {
            return [
                'id' => $this->rfid->id,
                'rfid' => $this->rfid->rfid,
            ];
        }

        return ['message' => 'Siswa belum memiliki kartu RFID'];
    }
}
