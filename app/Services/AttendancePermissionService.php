<?php

namespace App\Services;

use App\Contracts\Repositories\AttendancePermissionRepository;
use App\Enums\AttendanceStatusEnum;
use App\Enums\PermissionStatusEnum;
use App\Enums\UploadDiskEnum;
use App\Models\AttendancePermission;
use Illuminate\Http\Request;
use App\Models\User;
use App\Traits\UploadTrait;
use App\Services\Counselor\CounselorService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AttendancePermissionService
{
    use UploadTrait;

    private AttendancePermissionRepository $attendancePermissionRepository;
    private CounselorService $counselorService;

    public function __construct(AttendancePermissionRepository $attendancePermissionRepository, CounselorService $counselorService)
    {
        $this->attendancePermissionRepository = $attendancePermissionRepository;
        $this->counselorService = $counselorService;
    }

    public function studentIndex(User $user, Request $request)
    {
        $studentId = $user->student->id;
        $status = match ((string) $request->query('status')) {
            AttendanceStatusEnum::ALPHA => AttendanceStatusEnum::ALPHA->value,
            AttendanceStatusEnum::LATE => AttendanceStatusEnum::LATE->value,
            AttendanceStatusEnum::LEAVE => AttendanceStatusEnum::LEAVE->value,
            AttendanceStatusEnum::PRESENT => AttendanceStatusEnum::PRESENT->value,
            AttendanceStatusEnum::SICK => AttendanceStatusEnum::SICK->value,
            default => null
        };

        if ($status) {
            return $this->attendancePermissionRepository->getByStatus(
                $studentId,
                $status,
                $request
            );
        }

        return $this->attendancePermissionRepository->getWithConditionalPagination($studentId, $request);
    }

    public function store(User $user, Request $request)
    {
        $data = $request->validated();
        $data['student_id'] = $user->student->id;
        $data['status'] = PermissionStatusEnum::PENDING->value;

        if ($request->hasFile('proof')) {
            $data['proof'] = $this->upload(
                UploadDiskEnum::PROOF->value,
                $request->file('proof')
            );
        }

        return $this->attendancePermissionRepository->store($data);
    }

    public function delete(string $id, User $user): bool
    {
        return DB::transaction(function () use ($id, $user) {
            $permission = $this->attendancePermissionRepository->findForUpdate($id);
    
            if ($permission->student_id !== $user->student->id) {
                throw new \Exception('Data izin tidak ditemukan');
            }
    
            $this->ensurePending($permission, 'Izin yang sudah diproses tidak dapat dihapus');
    
            return $permission->delete();
        });
    }

    public function showForStudent(User $user, string $id) {
        $studentId = $user->student->id;
        return $this->attendancePermissionRepository->findByIdAndStudent($id, $studentId);
    }

    public function show(string $id)
    {
        return $this->attendancePermissionRepository->show($id);
    }

    public function counselorIndex(User $user, Request $request)
    {
        return $this->attendancePermissionRepository->getAllForCounselor($request);
    }

    public function getPending(User $user, Request $request)
    {
        return $this->attendancePermissionRepository->getPending();
    }

    public function approve(string $id, User $user)
    {
        $counselorId = $user->employee->id;
        
        return DB::transaction(function () use ($id, $counselorId) {
            $permission = $this->attendancePermissionRepository->findForUpdate($id);
            $this->ensurePending($permission);

            $permission = $this->attendancePermissionRepository->markAsVerified(
                $permission,
                PermissionStatusEnum::APPROVED,
                $counselorId
            );

            $this->counselorService->verifyPermission(
                $permission->id,
                $permission->status->value,
                $permission->student_id,
                $permission->start_date,
                $permission->end_date,
                $permission->type->value
            );

            return $permission;
        });
    }

    public function reject(string $id, User $user)
    {
        $counselorId = $user->employee->id;

        return DB::transaction(function () use ($id, $counselorId) {
            $permission = $this->attendancePermissionRepository->findForUpdate($id);
            $this->ensurePending($permission);

            return $this->attendancePermissionRepository->markAsVerified(
                $permission, 
                PermissionStatusEnum::REJECTED, 
                $counselorId
            );
        });
    }

    // Private Helper
    private function ensurePending(
        AttendancePermission $permission, 
        string $message = 'Izin ini sudah sdiproses sebelumnya'
    ) {
        if ($permission->status !== PermissionStatusEnum::PENDING) {
            throw ValidationException::withMessages(['student' => $message]);
        }
    }
}
