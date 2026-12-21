<?php

declare(strict_types=1);

namespace AIArmada\Customers\Features\Segmentation\EntryPoints\Policies;

use AIArmada\CommerceSupport\Policies\AuthorizesModelPermissions;
use AIArmada\CommerceSupport\Policies\EnforcesOwnerScope;
use AIArmada\Customers\Features\Segmentation\Models\Segment;
use Illuminate\Auth\Access\HandlesAuthorization;

final class SegmentPolicy
{
    use AuthorizesModelPermissions;
    use EnforcesOwnerScope;
    use HandlesAuthorization;

    public function viewAny(mixed $user): bool
    {
        return $this->hasModelPermission($user, Segment::class, 'viewAny')
            && $this->ownerContextAllowsAccess(Segment::class);
    }

    public function view(mixed $user, Segment $segment): bool
    {
        return $this->hasModelPermission($user, Segment::class, 'view')
            && $this->isViewableInOwnerScope($segment);
    }

    public function create(mixed $user): bool
    {
        return $this->hasModelPermission($user, Segment::class, 'create')
            && $this->ownerContextAllowsAccess(Segment::class);
    }

    public function update(mixed $user, Segment $segment): bool
    {
        return $this->hasModelPermission($user, Segment::class, 'update')
            && $this->isMutableInOwnerScope($segment);
    }

    public function delete(mixed $user, Segment $segment): bool
    {
        return $this->hasModelPermission($user, Segment::class, 'delete')
            && $this->isMutableInOwnerScope($segment);
    }

    public function rebuild(mixed $user, Segment $segment): bool
    {
        return $this->hasModelPermission($user, Segment::class, 'rebuild')
            && $this->isMutableInOwnerScope($segment)
            && $segment->is_automatic
            && $segment->isActive();
    }
}
