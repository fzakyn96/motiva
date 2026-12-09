<?php

namespace App\Models;

use App\Models\Concerns\UsesUuid;

use Illuminate\Database\Eloquent\Model;

class SppdSetting extends Model
{
    use UsesUuid;

    protected $fillable = [
        'form_filler_role',
        'allowed_memo_creator_roles',
    ];

    protected function casts(): array
    {
        return [
            'allowed_memo_creator_roles' => 'array',
        ];
    }

    public static function current(): self
    {
        return static::firstOrCreate([], [
            'form_filler_role' => 'HR',
            'allowed_memo_creator_roles' => ['HR'],
        ]);
    }

    public function isStaffFiller(): bool
    {
        return $this->form_filler_role === 'Staff';
    }

    public function isHrFiller(): bool
    {
        return $this->form_filler_role !== 'Staff';
    }

    /**
     * @return array<int, string>
     */
    public function getAllowedMemoCreatorRoles(): array
    {
        return ['HR'];
    }

    public function canUserCreateMemo(User $user): bool
    {
        return $user->hasAnyRole(['Superadmin', 'Admin', 'HR']);
    }
}
