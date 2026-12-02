<?php

declare(strict_types=1);

namespace AIArmada\Customers\Features\Segmentation\Queries;

use AIArmada\CommerceSupport\Support\OwnerContext;
use AIArmada\CommerceSupport\Support\OwnerQuery;
use AIArmada\CommerceSupport\Support\OwnerScope;
use AIArmada\CommerceSupport\Support\OwnerScopeConfigFactory;
use AIArmada\CommerceSupport\Support\OwnerTuple\OwnerTupleColumns;
use AIArmada\CommerceSupport\Support\OwnerTuple\OwnerTupleParser;
use AIArmada\Customers\Features\Segmentation\Models\Segment;
use AIArmada\Customers\Models\Customer;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class LockSegmentMembership
{
    public static function assertPersistedPair(Customer $customer, Segment $segment): void
    {
        if (! $customer->exists || ! $segment->exists || $customer->getConnection() !== $segment->getConnection()) {
            throw new InvalidArgumentException('Customer and segment must be persisted on the same database connection.');
        }
    }

    /** @return array{Customer, Segment} */
    public static function execute(Customer $customer, Segment $segment): array
    {
        self::assertPersistedPair($customer, $segment);

        $customer = self::lock($customer);
        $segment = self::lock($segment);
        $customerOwner = OwnerTupleParser::fromRow($customer, OwnerTupleColumns::forModelClass($customer::class));
        $segmentOwner = OwnerTupleParser::fromRow($segment, OwnerTupleColumns::forModelClass($segment::class));

        if ($customerOwner->owner_type !== $segmentOwner->owner_type
            || (string) $customerOwner->owner_id !== (string) $segmentOwner->owner_id) {
            throw new InvalidArgumentException('Customer and segment must share the same owner context.');
        }

        return [$customer, $segment];
    }

    /**
     * @template TModel of Model
     *
     * @param  TModel  $record
     * @return TModel
     */
    private static function lock(Model $record): Model
    {
        $key = $record->getKey();

        if (! is_string($key) || ! Str::isUuid($key)) {
            throw new InvalidArgumentException('Customer and segment identifiers must be UUIDs.');
        }

        $config = OwnerScopeConfigFactory::forModelClass($record::class);
        $query = $record->newQuery();

        if ($config->enabled) {
            $owner = OwnerContext::resolveConfigured($config);
            OwnerContext::assertResolvedOrExplicitGlobal($owner);

            $query = OwnerQuery::applyToEloquentBuilder(
                $query->withoutGlobalScope(OwnerScope::class),
                $owner,
                includeGlobal: false,
                ownerTypeColumn: $config->ownerTypeColumn,
                ownerIdColumn: $config->ownerIdColumn,
            );
        }

        if (! $config->enabled) {
            return $query->whereKey($key)->lockForUpdate()->firstOrFail();
        }

        $locked = $query->whereKey($key)->lockForUpdate()->first();

        if ($locked === null) {
            throw new AuthorizationException('Customer or segment is not accessible in the current owner scope.');
        }

        return $locked;
    }
}
