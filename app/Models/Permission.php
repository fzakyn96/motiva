<?php

namespace App\Models;

use App\Models\Concerns\UsesUuid;
use Spatie\Permission\Models\Permission as SpatiePermission;

class Permission extends SpatiePermission
{
    use UsesUuid;

    protected $keyType = 'string';

    public $incrementing = false;
}
