<?php

namespace App\Services\Profile;

use App\Contracts\Repositories\Operator\EmployeeRepository;
use App\Contracts\Repositories\Operator\StudentRepository;
use App\Http\Requests\Profile\UpdatePhotoRequest;
use App\Traits\UploadTrait;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class UpdatePhotoService
{
    use UploadTrait;

    private StudentRepository $studentRepository;

    private EmployeeRepository $employeeRepository;

    public function __construct(
        StudentRepository $studentRepository,
        EmployeeRepository $employeeRepository,
    ) {
        $this->studentRepository = $studentRepository;
        $this->employeeRepository = $employeeRepository;
    }

    public function execute(UpdatePhotoRequest $request): void
    {
        $user = Auth::user();

        if (! $user) {
            throw new \Exception('User tidak terautentikasi', 401);
        }

        $student = $user->student;
        $employee = $user->employee;

        if (! $student && ! $employee) {
            throw new \Exception('Profil tidak ditemukan', 404);
        }

        $photo = $request->file('photo');
        $photoPath = $photo->store('photos', 'public');

        $oldImages = array_unique(
            array_filter([$student?->image, $employee?->image]),
        );

        try {
            DB::transaction(function () use ($student, $employee, $photoPath) {
                if ($student) {
                    $this->studentRepository->updateImage($student->id, $photoPath);
                }
                if ($employee) {
                    $this->employeeRepository->updateImage($employee->id, $photoPath);
                }
            });
        } catch (\Throwable $e) {
            $this->remove($photoPath);

            throw $e;
        }

        foreach ($oldImages as $oldImage) {
            if ($oldImage !== $photoPath) {
                $this->remove($oldImage);
            }
        }
    }
}
