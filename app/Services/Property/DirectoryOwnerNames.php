<?php

declare(strict_types=1);

namespace App\Services\Property;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

interface DirectoryOwnerNames
{
    /** @return Builder<User> */
    public function firstNameForDirectory(): Builder;
}
