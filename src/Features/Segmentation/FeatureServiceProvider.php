<?php

declare(strict_types=1);

namespace AIArmada\Customers\Features\Segmentation;

use AIArmada\Customers\Features\Segmentation\Actions\AssignCustomerToSegment;
use AIArmada\Customers\Features\Segmentation\Actions\CleanupCustomerMemberships;
use AIArmada\Customers\Features\Segmentation\Actions\DetachDeletedSegmentMemberships;
use AIArmada\Customers\Features\Segmentation\Actions\EvaluateCustomerSegments;
use AIArmada\Customers\Features\Segmentation\Actions\RebuildAllSegments;
use AIArmada\Customers\Features\Segmentation\Actions\RemoveCustomerFromSegment;
use AIArmada\Customers\Features\Segmentation\Actions\SyncManualSegmentMemberships;
use AIArmada\Customers\Features\Segmentation\Actions\TransferCustomerMemberships;
use AIArmada\Customers\Features\Segmentation\Actions\TransferSegmentMemberships;
use AIArmada\Customers\Features\Segmentation\Api\CustomerMembershipCleaner;
use AIArmada\Customers\Features\Segmentation\Api\CustomerMembershipTransfer;
use AIArmada\Customers\Features\Segmentation\Queries\SegmentationRelationModelsResolver;
use AIArmada\Customers\Runtime\SegmentationRelationModels;
use Illuminate\Support\ServiceProvider;

final class FeatureServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $app = $this->app;

        $app->bind(SegmentationRelationModels::class, SegmentationRelationModelsResolver::class);
        $app->bind(CustomerMembershipCleaner::class, CleanupCustomerMemberships::class);
        $app->bind(CustomerMembershipTransfer::class, TransferCustomerMemberships::class);
        $app->bind(AssignCustomerToSegment::class);
        $app->bind(RemoveCustomerFromSegment::class);
        $app->bind(RebuildAllSegments::class);
        $app->bind(EvaluateCustomerSegments::class);
        $app->bind(SyncManualSegmentMemberships::class);
        $app->bind(TransferSegmentMemberships::class);
        $app->bind(DetachDeletedSegmentMemberships::class);
    }
}
