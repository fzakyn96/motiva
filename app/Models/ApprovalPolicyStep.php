<?php

namespace App\Models;

use App\Models\Concerns\UsesUuid;

use Illuminate\Database\Eloquent\Model;

class ApprovalPolicyStep extends Model
{
    use UsesUuid;

    protected $fillable = ['approval_policy_id', 'step_order', 'resolver_class'];

    protected function casts(): array
    {
        return [
            'step_order' => 'integer',
        ];
    }

    public function policy()
    {
        return $this->belongsTo(ApprovalPolicy::class, 'approval_policy_id');
    }
}
