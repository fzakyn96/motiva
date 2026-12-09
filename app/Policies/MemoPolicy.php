<?php

namespace App\Policies;

use App\Models\Memo;
use App\Models\SppdSetting;
use App\Models\User;

class MemoPolicy
{
    public function viewAny(User $user): bool
    {
        return SppdSetting::current()->canUserCreateMemo($user);
    }

    public function view(User $user, Memo $memo): bool
    {
        if (SppdSetting::current()->canUserCreateMemo($user)) {
            return true;
        }

        // Manager dapat melihat memo untuk keperluan review/approval
        if ($user->hasRole('Manager') || $user->can('approve_memo')) {
            return true;
        }

        return false;
    }

    public function create(User $user): bool
    {
        return SppdSetting::current()->canUserCreateMemo($user);
    }

    public function update(User $user, Memo $memo): bool
    {
        if ($user->hasAnyRole(['Admin', 'Superadmin'])) {
            return true;
        }

        if ($user->hasRole('HR')) {
            return in_array($memo->status, ['draft', 'rejected'], true);
        }

        if (SppdSetting::current()->canUserCreateMemo($user)) {
            return in_array($memo->status, ['draft', 'rejected'], true);
        }

        return false;
    }

    /**
     * Determine whether the user can delete the model.
     * Superadmin/Admin boleh menghapus Memo apa pun; HR hanya boleh menghapus Memo berstatus draft atau rejected.
     * Staff tidak diizinkan menghapus Memo.
     */
    public function delete(User $user, Memo $memo): bool
    {
        if ($user->hasAnyRole(['Admin', 'Superadmin'])) {
            return true;
        }

        if ($user->hasRole('HR')) {
            return in_array($memo->status, ['draft', 'rejected'], true);
        }

        return false;
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Memo $memo): bool
    {
        return $user->hasAnyRole(['Admin', 'Superadmin']);
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Memo $memo): bool
    {
        return $user->hasAnyRole(['Admin', 'Superadmin']);
    }
}
