<?php

namespace App\Services\Auth;

use App\Contracts\Repositories\UserRepository;
use App\Http\Requests\Auth\ResetPasswordRequest;
use Illuminate\Support\Facades\Hash;

class ResetPasswordService
{
    public function __construct(
        private readonly UserRepository $userRepository,
    ) {}

    public function execute(ResetPasswordRequest $request): void
    {
        $user = $this->userRepository->findByEmail($request->email);

        if (! $user) {
            throw new \Exception('User tidak ditemukan', 404);
        }

        $user->update([
            'password' => Hash::make($request->new_password),
        ]);
    }
}
