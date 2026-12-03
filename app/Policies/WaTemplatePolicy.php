<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WaTemplate;

class WaTemplatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isPetugas();
    }

    public function view(User $user, WaTemplate $waTemplate): bool
    {
        return $user->isPetugas();
    }

    public function create(User $user): bool
    {
        return $user->isPetugas();
    }

    public function update(User $user, WaTemplate $waTemplate): bool
    {
        return $user->isPetugas();
    }

    public function delete(User $user, WaTemplate $waTemplate): bool
    {
        return $user->isPetugas() && ! $waTemplate->is_system;
    }
}
