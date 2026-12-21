<?php

declare(strict_types=1);

namespace AIArmada\Customers\Features\Identity\EntryPoints\Policies;

use AIArmada\CommerceSupport\Policies\AuthorizesModelPermissions;
use AIArmada\CommerceSupport\Policies\EnforcesOwnerScope;
use AIArmada\Customers\Features\Identity\Models\CustomerNote;
use Illuminate\Auth\Access\HandlesAuthorization;

final class CustomerNotePolicy
{
    use AuthorizesModelPermissions;
    use EnforcesOwnerScope;
    use HandlesAuthorization;

    public function viewAny(mixed $user): bool
    {
        return $this->hasModelPermission($user, CustomerNote::class, 'viewAny')
            && $this->ownerContextAllowsAccess(CustomerNote::class);
    }

    public function view(mixed $user, CustomerNote $note): bool
    {
        return $this->hasModelPermission($user, CustomerNote::class, 'view')
            && $this->isViewableInOwnerScope($note);
    }

    public function create(mixed $user): bool
    {
        return $this->hasModelPermission($user, CustomerNote::class, 'create')
            && $this->ownerContextAllowsAccess(CustomerNote::class);
    }

    public function update(mixed $user, CustomerNote $note): bool
    {
        return $this->hasModelPermission($user, CustomerNote::class, 'update')
            && $this->isMutableInOwnerScope($note);
    }

    public function delete(mixed $user, CustomerNote $note): bool
    {
        return $this->hasModelPermission($user, CustomerNote::class, 'delete')
            && $this->isMutableInOwnerScope($note);
    }
}
