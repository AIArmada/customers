<?php

declare(strict_types=1);

namespace AIArmada\Customers\Policies;

use AIArmada\Addressing\Features\AddressLifecycle\Models\Address;
use AIArmada\CommerceSupport\Policies\AuthorizesModelPermissions;
use AIArmada\CommerceSupport\Policies\EnforcesOwnerScope;
use Illuminate\Auth\Access\HandlesAuthorization;

final class AddressPolicy
{
    use AuthorizesModelPermissions;
    use EnforcesOwnerScope;
    use HandlesAuthorization;

    public function viewAny(mixed $user): bool
    {
        return $this->hasModelPermission($user, Address::class, 'viewAny')
            && $this->ownerContextAllowsAccess(Address::class);
    }

    public function view(mixed $user, Address $address): bool
    {
        return $this->hasModelPermission($user, Address::class, 'view')
            && $this->isViewableInOwnerScope($address);
    }

    public function create(mixed $user): bool
    {
        return $this->hasModelPermission($user, Address::class, 'create')
            && $this->ownerContextAllowsAccess(Address::class);
    }

    public function update(mixed $user, Address $address): bool
    {
        return $this->hasModelPermission($user, Address::class, 'update')
            && $this->isMutableInOwnerScope($address);
    }

    public function delete(mixed $user, Address $address): bool
    {
        return $this->hasModelPermission($user, Address::class, 'delete')
            && $this->isMutableInOwnerScope($address);
    }
}
