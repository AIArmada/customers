<?php

declare(strict_types=1);

namespace AIArmada\Customers;

use AIArmada\Addressing\Features\AddressLifecycle\Models\Address;
use AIArmada\CommerceSupport\Authorization\PermissionCatalog;
use AIArmada\CommerceSupport\Contracts\Payment\PaymentSubjectResolverInterface;
use AIArmada\Customers\Features\Identity\EntryPoints\Policies\CustomerNotePolicy;
use AIArmada\Customers\Features\Identity\Models\CustomerNote;
use AIArmada\Customers\Features\Identity\Services\CustomersPaymentSubjectDriver;
use AIArmada\Customers\Features\Segmentation\EntryPoints\Commands\RebuildSegmentsCommand;
use AIArmada\Customers\Features\Segmentation\EntryPoints\Policies\CustomerGroupPolicy;
use AIArmada\Customers\Features\Segmentation\EntryPoints\Policies\SegmentPolicy;
use AIArmada\Customers\Features\Segmentation\Models\CustomerGroup;
use AIArmada\Customers\Features\Segmentation\Models\Segment;
use AIArmada\Customers\Models\Customer;
use AIArmada\Customers\Policies\AddressPolicy;
use AIArmada\Customers\Policies\CustomerPolicy;
use Illuminate\Support\Facades\Gate;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class CustomersServiceProvider extends PackageServiceProvider
{
    public function packageRegistered(): void
    {
        $this->app->register(Features\Identity\FeatureServiceProvider::class);
        $this->app->register(Features\Segmentation\FeatureServiceProvider::class);

        $this->app->booted(function (): void {
            $this->app->make(PaymentSubjectResolverInterface::class)
                ->register($this->app->make(CustomersPaymentSubjectDriver::class));
        });
    }

    public function configurePackage(Package $package): void
    {
        $package
            ->name('customers')
            ->hasConfigFile('customers')
            ->runsMigrations()
            ->discoversMigrations()
            ->hasTranslations()
            ->hasCommand(RebuildSegmentsCommand::class);
    }

    public function packageBooted(): void
    {
        if ($this->app->bound(PermissionCatalog::class)) {
            $catalog = $this->app->make(PermissionCatalog::class);
            $catalog->registerModelActions(Customer::class, ['addCredit', 'deductCredit']);
            $catalog->registerModelActions(CustomerGroup::class, ['manageMembers']);
            $catalog->registerModelActions(Segment::class, ['rebuild']);
        }

        Gate::policy(Customer::class, CustomerPolicy::class);
        Gate::policy(Segment::class, SegmentPolicy::class);
        Gate::policy(Address::class, AddressPolicy::class);
        Gate::policy(CustomerNote::class, CustomerNotePolicy::class);
        Gate::policy(CustomerGroup::class, CustomerGroupPolicy::class);
    }
}
