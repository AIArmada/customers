<?php

declare(strict_types=1);

namespace AIArmada\Customers\Features\Segmentation\EntryPoints\Policies;

use AIArmada\CommerceSupport\Policies\AuthorizesModelPermissions;
use AIArmada\CommerceSupport\Policies\EnforcesOwnerScope;
use AIArmada\Customers\Features\Segmentation\Models\CustomerGroup;
use Illuminate\Auth\Access\HandlesAuthorization;

final class CustomerGroupPolicy
{
    use AuthorizesModelPermissions;
    use EnforcesOwnerScope;
    use HandlesAuthorization;

    public function viewAny(mixed $user): bool
    {
        return $this->hasModelPermission($user, CustomerGroup::class, 'viewAny')
            && $this->ownerContextAllowsAccess(CustomerGroup::class);
    }

    public function view(mixed $user, CustomerGroup $group): bool
    {
        return $this->hasModelPermission($user, CustomerGroup::class, 'view')
            && $this->isViewableInOwnerScope($group);
    }

    public function create(mixed $user): bool
    {
        return $this->hasModelPermission($user, CustomerGroup::class, 'create')
            && $this->ownerContextAllowsAccess(CustomerGroup::class);
    }

    public function update(mixed $user, CustomerGroup $group): bool
    {
        return $this->hasModelPermission($user, CustomerGroup::class, 'update')
            && $this->isMutableInOwnerScope($group);
    }

    public function delete(mixed $user, CustomerGroup $group): bool
    {
        return $this->hasModelPermission($user, CustomerGroup::class, 'delete')
            && $this->isMutableInOwnerScope($group);
    }

    public function manageMembers(mixed $user, CustomerGroup $group): bool
    {
        return $this->hasModelPermission($user, CustomerGroup::class, 'manageMembers')
            && $this->update($user, $group);
    }
}
