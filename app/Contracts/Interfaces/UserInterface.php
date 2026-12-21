<?php

namespace App\Contracts\Interfaces;

use App\Contracts\Interfaces\Eloquent\DeleteInterface;
use App\Contracts\Interfaces\Eloquent\GetInterface;
use App\Contracts\Interfaces\Eloquent\ShowInterface;
use App\Contracts\Interfaces\Eloquent\StoreInterface;
use App\Contracts\Interfaces\Eloquent\UpdateInterface;
use App\Models\User;

interface UserInterface extends DeleteInterface, GetInterface, ShowInterface, StoreInterface, UpdateInterface
{
    // Define your methods here

    public function findByEmail(string $email): ?User;
}
