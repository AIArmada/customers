<?php

declare(strict_types=1);

namespace AIArmada\Customers\Features\Identity\Actions;

use AIArmada\Addressing\Features\AddressLifecycle\Models\Address;
use AIArmada\Addressing\Features\AddressLifecycle\Models\Addressable;
use AIArmada\CommerceSupport\Support\OwnerContext;
use AIArmada\CommerceSupport\Support\OwnerWriteGuard;
use AIArmada\Contacting\Features\ContactMethods\Actions\MoveContactMethodAction;
use AIArmada\Contacting\Features\SocialProfiles\Actions\MoveSocialProfileAction;
use AIArmada\Customers\Events\CustomerUpdated;
use AIArmada\Customers\Features\Identity\Models\CustomerNote;
use AIArmada\Customers\Features\Segmentation\Api\CustomerMembershipTransfer;
use AIArmada\Customers\Models\Customer;
use InvalidArgumentException;
use RuntimeException;

final class MergeCustomers
{
    public function __construct(
        private readonly MoveContactMethodAction $moveContactMethod,
        private readonly MoveSocialProfileAction $moveSocialProfile,
        private readonly CustomerMembershipTransfer $membershipTransfer,
    ) {}

    public function execute(Customer $target, Customer $source): Customer
    {
        if (! $target->exists || ! $source->exists || $target->is($source) || $target->getConnection() !== $source->getConnection()) {
            throw new InvalidArgumentException('Customers must be distinct persisted records.');
        }

        if (! $this->customersShareOwnerContext($source, $target)) {
            throw new InvalidArgumentException('Cannot merge customers across different owner contexts.');
        }

        if (Customer::ownerScopeConfig()->enabled) {
            OwnerWriteGuard::findOrFailForOwner(Customer::class, $source->getKey());
            OwnerWriteGuard::findOrFailForOwner(Customer::class, $target->getKey());
        }

        $owner = OwnerContext::fromTypeAndIdOrFail($source->owner_type, $source->owner_id);

        return OwnerContext::withOwner($owner, function () use ($source, $target): Customer {
            $source->getConnection()->transaction(function () use ($source, $target): void {
                $locked = $source->newQuery()
                    ->whereKey([$source->getKey(), $target->getKey()])
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $source = $locked->find($source->getKey());
                $target = $locked->find($target->getKey());

                if (! $source instanceof Customer || ! $target instanceof Customer
                    || ! $this->customersShareOwnerContext($source, $target)) {
                    throw new InvalidArgumentException('Both customers must remain accessible in the same owner context.');
                }

                if (Customer::ownerScopeConfig()->enabled) {
                    OwnerWriteGuard::findOrFailForOwner(Customer::class, $source->getKey());
                    OwnerWriteGuard::findOrFailForOwner(Customer::class, $target->getKey());
                }

                $this->assertNotesShareOwner($source, $target);

                $this->moveAddresses($source, $target);
                $this->moveContactMethods($source, $target);
                $this->moveSocialProfiles($source, $target);
                $this->membershipTransfer->transfer((string) $source->getKey(), (string) $target->getKey());
                $this->moveNotes($source, $target);

                if (! empty($source->metadata) && empty($target->metadata)) {
                    $target->metadata = $source->metadata;
                    if (! $target->save()) {
                        throw new RuntimeException('Customer merge metadata persistence was cancelled.');
                    }
                }

                if (! $source->delete()) {
                    throw new RuntimeException('Customer deletion was cancelled.');
                }
            });

            $mergedCustomer = $target->refresh();
            event(new CustomerUpdated($mergedCustomer));

            return $mergedCustomer;
        });
    }

    private function moveAddresses(Customer $source, Customer $target): void
    {
        $targetHasPrimary = [
            'billing' => $target->primaryAddress('billing') !== null,
            'shipping' => $target->primaryAddress('shipping') !== null,
        ];

        $source->loadMissing('addresses');

        foreach ($source->addresses as $address) {
            $pivot = $address->pivot;

            if (! $pivot instanceof Addressable) {
                continue;
            }

            $type = (string) $pivot->type;
            $targetHasPrimary[$type] ??= $target->primaryAddress($type) !== null;

            $duplicate = $this->findDuplicateAddress($target, $address, $type);

            if ($duplicate instanceof Address) {
                if ((bool) $pivot->is_primary && ! $targetHasPrimary[$type]) {
                    $target->setPrimaryAddress($duplicate, type: $type);
                    $targetHasPrimary[$type] = true;
                }

                continue;
            }

            $isPrimary = (bool) $pivot->is_primary && ! $targetHasPrimary[$type];

            $target->attachAddress(
                address: $address,
                type: $type,
                isPrimary: $isPrimary,
                label: $pivot->label ?? $address->label,
            );

            if ($isPrimary) {
                $targetHasPrimary[$type] = true;
            }
        }
    }

    private function findDuplicateAddress(Customer $customer, Address $address, string $type): ?Address
    {
        $countryCode = $this->resolveAddressCountryCode($address);

        $query = $customer->addresses()
            ->wherePivot('type', $type)
            ->where('line1', $address->line1)
            ->where('city', $address->city)
            ->where('postcode', $address->postcode);

        if ($countryCode === null) {
            $query->whereNull('country_code');
        } else {
            $query->where('country_code', $countryCode);
        }

        if ($address->line2 === null) {
            $query->whereNull('line2');
        } else {
            $query->where('line2', $address->line2);
        }

        if ($address->state === null) {
            $query->whereNull('state');
        } else {
            $query->where('state', $address->state);
        }

        return $query->first();
    }

    private function moveContactMethods(Customer $source, Customer $target): void
    {
        $source->loadMissing('contactMethods');

        foreach ($source->contactMethods as $contactMethod) {
            $this->moveContactMethod->execute($contactMethod, $target);
        }
    }

    private function moveSocialProfiles(Customer $source, Customer $target): void
    {
        $source->loadMissing('socialProfiles');

        foreach ($source->socialProfiles as $socialProfile) {
            $this->moveSocialProfile->execute($socialProfile, $target);
        }
    }

    private function assertNotesShareOwner(Customer $source, Customer $target): void
    {
        $notes = $source->notes()->withoutOwnerScope()->cursor();

        foreach ($notes as $note) {
            if (! $this->noteSharesOwnerWithTarget($note, $target)) {
                throw new InvalidArgumentException('Cannot merge customers with notes outside the target owner context.');
            }
        }
    }

    private function moveNotes(Customer $source, Customer $target): void
    {
        $source->notes()->update(['customer_id' => $target->id]);
    }

    private function noteSharesOwnerWithTarget(CustomerNote $note, Customer $target): bool
    {
        if ($target->owner_type === null && $target->owner_id === null) {
            return $note->owner_type === null && $note->owner_id === null;
        }

        return $note->owner_type === $target->owner_type
            && (string) $note->owner_id === (string) $target->owner_id;
    }

    private function resolveAddressCountryCode(Address $address): ?string
    {
        $countryCode = $this->cleanString($address->country_code ?? null)
            ?? $this->cleanString($address->country ?? null);

        return $countryCode === null ? null : mb_strtoupper($countryCode);
    }

    private function cleanString(mixed $value): ?string
    {
        if ($value === null || ! is_scalar($value)) {
            return null;
        }

        $value = mb_trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function customersShareOwnerContext(Customer $source, Customer $target): bool
    {
        if ($source->owner_type === null && $source->owner_id === null) {
            return $target->owner_type === null && $target->owner_id === null;
        }

        return $source->owner_type === $target->owner_type
            && (string) $source->owner_id === (string) $target->owner_id;
    }
}
