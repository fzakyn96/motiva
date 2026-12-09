<?php

namespace App\Models;

use App\Models\Concerns\UsesUuid;

use Illuminate\Database\Eloquent\Model;

class Position extends Model
{
    use UsesUuid;

    protected $fillable = ['name', 'code', 'level'];

    public function employees()
    {
        return $this->hasMany(Employee::class);
    }
}
