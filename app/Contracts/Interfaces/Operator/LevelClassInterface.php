<?php

namespace App\Contracts\Interfaces\Operator;

use App\Contracts\Interfaces\Eloquent\DeleteInterface;
use App\Contracts\Interfaces\Eloquent\GetInterface;
use App\Contracts\Interfaces\Eloquent\ShowInterface;
use App\Contracts\Interfaces\Eloquent\StoreInterface;
use App\Contracts\Interfaces\Eloquent\UpdateInterface;
use App\Models\LevelClass;

interface LevelClassInterface extends DeleteInterface, GetInterface, ShowInterface, StoreInterface, UpdateInterface
{
    // Define your methods here

    public function findNextLevel(int $levelOrder): ?LevelClass;
}
