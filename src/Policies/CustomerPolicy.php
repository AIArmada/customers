<?php

declare(strict_types=1);

namespace AIArmada\Customers\Policies;

use AIArmada\CommerceSupport\Policies\AuthorizesModelPermissions;
use AIArmada\CommerceSupport\Policies\EnforcesOwnerScope;
use AIArmada\Customers\Models\Customer;
use Illuminate\Auth\Access\HandlesAuthorization;

final class CustomerPolicy
{
    use AuthorizesModelPermissions;
    use EnforcesOwnerScope;
    use HandlesAuthorization;

    public function viewAny(mixed $user): bool
    {
        return $this->hasModelPermission($user, Customer::class, 'viewAny')
            && $this->ownerContextAllowsAccess(Customer::class);
    }

    public function view(mixed $user, Customer $customer): bool
    {
        return $this->hasModelPermission($user, Customer::class, 'view')
            && $this->isViewableInOwnerScope($customer);
    }

    public function create(mixed $user): bool
    {
        return $this->hasModelPermission($user, Customer::class, 'create')
            && $this->ownerContextAllowsAccess(Customer::class);
    }

    public function update(mixed $user, Customer $customer): bool
    {
        return $this->hasModelPermission($user, Customer::class, 'update')
            && $this->isMutableInOwnerScope($customer);
    }

    public function delete(mixed $user, Customer $customer): bool
    {
        return $this->hasModelPermission($user, Customer::class, 'delete')
            && $this->isMutableInOwnerScope($customer);
    }

    public function addCredit(mixed $user, Customer $customer): bool
    {
        return $this->hasModelPermission($user, Customer::class, 'addCredit')
            && $this->isMutableInOwnerScope($customer);
    }

    public function deductCredit(mixed $user, Customer $customer): bool
    {
        return $this->hasModelPermission($user, Customer::class, 'deductCredit')
            && $this->isMutableInOwnerScope($customer);
    }
}
