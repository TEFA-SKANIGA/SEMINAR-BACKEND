<?php

namespace App\Contracts\Interfaces\Operator;

use App\Contracts\Interfaces\Eloquent\DeleteInterface;
use App\Contracts\Interfaces\Eloquent\GetInterface;
use App\Contracts\Interfaces\Eloquent\PaginateInterface;
use App\Contracts\Interfaces\Eloquent\SearchInterface;
use App\Contracts\Interfaces\Eloquent\ShowInterface;
use App\Contracts\Interfaces\Eloquent\StoreInterface;
use App\Contracts\Interfaces\Eloquent\UpdateInterface;
use App\Models\Classroom;

interface ClassroomInterface extends DeleteInterface, GetInterface, PaginateInterface, SearchInterface, ShowInterface, StoreInterface, UpdateInterface
{
    // Define your methods here

    public function findForPromotion(string $id): Classroom;

    public function findByAttributes(array $attributes): ?Classroom;

    public function hasHomeroomConflict(string $teacherId, string $schoolYearId, ?string $exceptId = null): bool;

    public function findActiveByHomeroomTeacher(string $teacherId): ?Classroom;
}
