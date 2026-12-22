<?php

namespace App\Services\Operator;

use App\Contracts\Repositories\Operator\EmployeeRepository;
use App\Contracts\Repositories\UserRepository;
use App\Enums\GenderEnum;
use App\Enums\UploadDiskEnum;
use App\Http\Requests\Operator\StoreEmployeeRequest;
use App\Http\Requests\Operator\UpdateEmployeeRequest;
use App\Imports\EmployeeImport;
use App\Traits\UploadTrait;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

class EmployeeService
{
    use UploadTrait;

    private UserRepository $userRepository;

    private EmployeeRepository $employeeRepository;

    public function __construct(UserRepository $userRepository, EmployeeRepository $employeeRepository)
    {
        $this->userRepository = $userRepository;
        $this->employeeRepository = $employeeRepository;
    }

    public function store(StoreEmployeeRequest $request)
    {
        $data = $request->validated();
        $roles = $data['roles'];
        $uploadedPath = null;

        if ($request->hasFile('image')) {
            $uploadedPath = $this->upload(
                UploadDiskEnum::TEACHER->value,
                $request->file('image')
            );
            $data['image'] = $uploadedPath;
        } else {
            $data['image'] = ($data['gender'] === GenderEnum::MALE->value) ? 'default_image/teacher-boy.png' : 'default_image/teacher-girl.png';
        }

        try {
            return DB::transaction(function () use ($data, $roles) {
                $user = $this->userRepository->store([
                    'id' => (string) Str::uuid(),
                    'name' => $data['name'],
                    'slug' => Str::slug($data['name']),
                    'email' => $data['email'],
                    'password' => Hash::make($data['nip']),
                ]);

                $user->syncRoles($roles);

                $employee = $this->employeeRepository->store([
                    'id' => (string) Str::uuid(),
                    'user_id' => $user->id,
                    ...collect($data)->except(['roles', 'name', 'email'])->toArray(),
                ]);

                return $this->employeeRepository->show($employee->id);
            });
        } catch (\Throwable $e) {
            if ($uploadedPath) {
                $this->remove($uploadedPath);
            }

            throw $e;
        }
    }

    public function update(string $id, UpdateEmployeeRequest $request)
    {
        $employee = $this->employeeRepository->show($id);
        $data = $request->validated();
        $roles = $data['roles'];
        $oldImage = null;
        $uploadedPath = null;

        if ($request->hasFile('image')) {
            $uploadedPath = $this->upload(UploadDiskEnum::TEACHER->value, $request->file('image'));
            $data['image'] = $uploadedPath;
            $oldImage = $employee->image;
        }

        try {
            $updated = DB::transaction(function () use ($id, $employee, $data, $roles) {
                $updateData = [
                    'name' => $data['name'],
                    'slug' => Str::slug($data['name']),
                    'email' => $data['email'],
                ];

                $this->userRepository->update($employee->user_id, $updateData);

                $user = $this->userRepository->show($employee->user_id);
                $user->syncRoles($roles);

                $this->employeeRepository->update($id, collect($data)->except(['roles', 'name', 'email'])->toArray());

                return $this->employeeRepository->show($id);
            });
        } catch (\Throwable $e) {
            if ($uploadedPath) {
                $this->remove($uploadedPath);
            }

            throw $e;
        }

        if ($oldImage && $oldImage !== $uploadedPath) {
            $this->remove($oldImage);
        }

        return $updated;
    }

    public function delete(string $id): bool
    {
        $imageToDelete = DB::transaction(function () use ($id) {
            $employee = $this->employeeRepository->show($id);
            $image = $employee->image;

            $this->employeeRepository->delete($employee->id);
            $this->userRepository->delete($employee->user_id);

            return $image;
        });

        if ($imageToDelete) {
            $this->remove($imageToDelete);
        }

        return true;
    }

    public function show(string $id)
    {
        return $this->employeeRepository->show($id);
    }

    public function getWithFilter($request)
    {
        return $this->employeeRepository->search($request);
    }

    public function importEmployees(mixed $file): array
    {

        $storedPath = $file->store('imports/tmp', 'local');
        $fullPath = storage_path('app/'.$storedPath);

        try {
            $import = new EmployeeImport;
            Excel::import($import, $fullPath);

            return [
                'imported_count' => $import->importedCount,
                'errors' => $import->getErrors(),
            ];
        } finally {
            if (file_exists($fullPath)) {
                unlink($fullPath);
            }
        }
    }
}
