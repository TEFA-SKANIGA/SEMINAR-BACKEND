<?php

namespace App\Services\Operator;

use App\Contracts\Repositories\Operator\MastercardRepository;
use App\Contracts\Repositories\Operator\RfidRepository;
use App\Enums\RfidStatusEnum;
use App\Enums\StudentStatusEnum;
use App\Http\Requests\Operator\StoreRfidRequest;
use App\Http\Requests\Operator\UpdateRfidRequest;
use App\Models\Rfid;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RfidService
{
    private RfidRepository $rfidRepository;

    public function __construct(
        private readonly MastercardRepository $mastercardRepository,
        RfidRepository $rfidRepository,
    ) {
        $this->rfidRepository = $rfidRepository;
    }

    public function index(Request $request): LengthAwarePaginator
    {
        return $this->rfidRepository->search($request);
    }

    public function allCard(Request $request): Collection
    {
        $students = $this->rfidRepository->getAssignedToStudents()->map(function ($rfid) {
            $student = $rfid->student;
            $activeClassroom = $student?->classroomStudents->where('status', StudentStatusEnum::ACTIVE->value)->first()?->classroom;

            return (object) [
                'id' => optional($student)->id,
                'rfid' => $rfid->rfid,
                'classroom' => $activeClassroom?->name ?? null,
                'name' => optional(optional($student)->user)->name,
                'type' => 'student',
            ];
        });

        $mastercards = $this->mastercardRepository->getAll()->map(function ($card) {
            return (object) [
                'id' => $card->id,
                'rfid' => $card->rfid,
                'classroom' => null,
                'name' => null,
                'type' => 'mastercard',
            ];
        });

        $all = $students->concat($mastercards);

        return $all->values();
    }

    public function store(StoreRfidRequest $request): Rfid
    {
        return DB::transaction(function () use ($request) {
            $data = $request->validated();

            if ($this->rfidRepository->getByRfidNumber($data['rfid'])) {
                throw new \Exception('Nomor RFID sudah terdaftar', 422);
            }

            if ($this->rfidRepository->getByStudentId($data['student_id'])) {
                throw new \Exception('Siswa sudah memiliki kartu RFID', 422);
            }

            $data['id'] = (string) Str::uuid();
            $data['status'] = $data['status'] ?? RfidStatusEnum::ACTIVE->value;

            $rfid = $this->rfidRepository->store($data);

            return $this->rfidRepository->show($rfid->id);
        });
    }

    public function update(string $id, UpdateRfidRequest $request): Rfid
    {
        return DB::transaction(function () use ($id, $request) {
            $rfid = $this->rfidRepository->show($id);
            $data = $request->validated();

            if (! is_null($rfid->student_id)) {
                throw new \Exception('RFID ini sudah memiliki pengguna', 422);
            }
            if ($this->rfidRepository->getByStudentId($data['student_id'])) {
                throw new \Exception('Siswa sudah memiliki kartu RFID', 422);
            }

            return $this->rfidRepository->assignStudent($rfid->id, $data['student_id']);
        });
    }

    public function delete(string $id): Rfid
    {
        return DB::transaction(function () use ($id) {
            $rfid = $this->rfidRepository->show($id);

            return $this->rfidRepository->unassignStudent($rfid->id);
        });
    }

    public function getAvailableStudents(Request $request)
    {
        return $this->rfidRepository->getAvailableStudents(
            $request->search,
            $request->limit ?? 10
        );
    }
}
