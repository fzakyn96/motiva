<?php

namespace App\Models;

use App\Models\Concerns\UsesUuid;

use Illuminate\Database\Eloquent\Model;

class ApprovalPolicy extends Model
{
    use UsesUuid;

    protected $fillable = ['name', 'model_type'];

    public function steps()
    {
        return $this->hasMany(ApprovalPolicyStep::class)->orderBy('step_order');
    }
}
