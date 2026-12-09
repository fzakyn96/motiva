<?php

namespace App\Models;

use App\Models\Concerns\UsesUuid;
use Spatie\Permission\Models\Role as SpatieRole;

class Role extends SpatieRole
{
    use UsesUuid;

    protected $keyType = 'string';

    public $incrementing = false;
}
