<?php

declare(strict_types=1);

namespace AIArmada\Customers\Features\Segmentation\Actions;

use AIArmada\Customers\Features\Segmentation\Models\Segment;
use AIArmada\Customers\Features\Segmentation\Queries\LockSegmentMembership;
use AIArmada\Customers\Features\Segmentation\Support\DeferredSegmentEvents;
use AIArmada\Customers\Models\Customer;

final class AssignCustomerToSegment
{
    public function execute(Customer $customer, Segment $segment): void
    {
        LockSegmentMembership::assertPersistedPair($customer, $segment);

        $customer->getConnection()->transaction(function () use ($customer, $segment): void {
            [$customer, $segment] = LockSegmentMembership::execute($customer, $segment);

            if ($customer->segments()->whereKey($segment->id)->exists()) {
                return;
            }

            $customer->segments()->attach($segment->id);

            DeferredSegmentEvents::dispatch($customer, $segment, 'added');
        });
    }
}
