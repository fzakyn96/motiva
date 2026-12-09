<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Concerns\HasUuids;

trait UsesUuid
{
    use HasUuids;

    /**
     * Normalize SQL Server uppercase uniqueidentifier values to lowercase on hydration.
     */
    public function setRawAttributes(array $attributes, $sync = false)
    {
        foreach ($attributes as $key => $value) {
            if (is_string($value) && strlen($value) === 36 && preg_match('/^[0-9A-Fa-f]{8}-[0-9A-Fa-f]{4}-[0-9A-Fa-f]{4}-[0-9A-Fa-f]{4}-[0-9A-Fa-f]{12}$/', $value)) {
                $attributes[$key] = strtolower($value);
            }
        }

        return parent::setRawAttributes($attributes, $sync);
    }
}
