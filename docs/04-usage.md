---
title: Usage Guide
---

# Usage Guide

## Authorization

Policies check canonical permission keys built with `PermissionKey::forModel(<Model>::class, '<action>')`:

- `Customer`: `customer.viewAny`, `customer.view`, `customer.create`, `customer.update`, `customer.delete`, `customer.addCredit`, `customer.deductCredit`
- `CustomerGroup`: `customer-group.viewAny`, `customer-group.view`, `customer-group.create`, `customer-group.update`, `customer-group.delete`, `customer-group.manageMembers`
- `CustomerNote`: `customer-note.viewAny`, `customer-note.view`, `customer-note.create`, `customer-note.update`, `customer-note.delete`
- `Segment`: `segment.viewAny`, `segment.view`, `segment.create`, `segment.update`, `segment.delete`, `segment.rebuild`
- `Address`: `address.viewAny`, `address.view`, `address.create`, `address.update`, `address.delete`

The extra actions (`customer.addCredit`, `customer.deductCredit`, `customer-group.manageMembers`, `segment.rebuild`) are registered on `PermissionCatalog` by `CustomersServiceProvider::packageBooted()`.

## Actions

The package provides action classes for common customer workflows:

```php
use AIArmada\Customers\Features\Identity\Actions\CreateCustomer;
use AIArmada\Customers\Features\Identity\Actions\UpdateCustomerProfile;
use AIArmada\Customers\Features\Segmentation\Actions\AssignCustomerToSegment;
use AIArmada\Customers\Features\Segmentation\Actions\RemoveCustomerFromSegment;
use AIArmada\Customers\Features\Segmentation\Actions\RebuildAllSegments;
use AIArmada\Customers\Features\Identity\Actions\LinkCustomerToPerson;
use AIArmada\Customers\Features\Identity\Actions\MergeCustomers;

// Create a new customer
$customer = app(CreateCustomer::class)->execute(
    email: 'john@example.com',
    billingData: ['first_name' => 'John', 'last_name' => 'Doe'],
    shippingData: [],
    user: auth()->user(),
    isGuest: true,
);

// Update an existing customer's profile from checkout payloads
app(UpdateCustomerProfile::class)->execute(
    customer: $customer,
    billingData: ['phone' => '+60123456789'],
    shippingData: [],
    user: auth()->user(),
);

// Assign a customer to a segment (validates owner context)
app(AssignCustomerToSegment::class)->execute(customer: $customer, segment: $segment);

// Remove a customer from a segment (validates owner context)
app(RemoveCustomerFromSegment::class)->execute(customer: $customer, segment: $segment);

// Rebuild automatic segments for a specific owner
app(RebuildAllSegments::class)->forOwner($owner);

// Rebuild automatic segments across all owners
app(RebuildAllSegments::class)->forAllOwners();

// Link an existing owner-scoped customer profile to a shared person.
$customer = app(LinkCustomerToPerson::class)->executeByKey($customer, $personId);

// Merge the source customer into the target customer.
$customer = app(MergeCustomers::class)->execute($target, $source);
```

### MergeCustomers behavior

`MergeCustomers::execute($target, $source)` requires both customers to share one owner tuple, then moves addresses, contact methods, social profiles, segments, groups, and notes inside a single `DB::transaction()`, deletes the source, and dispatches `CustomerUpdated` for the refreshed target.

```php
use AIArmada\Customers\Features\Identity\Actions\MergeCustomers;
use AIArmada\Customers\Events\CustomerUpdated;

$customer = app(MergeCustomers::class)->execute($target, $source);
// Source is deleted; $customer is the refreshed target. Listen on
// CustomerUpdated::class to react after the transaction commits.
```

## Creating Customers

### Basic Customer Creation

```php
use AIArmada\Contacting\Data\ContactMethodData;
use AIArmada\Customers\Models\Customer;
use AIArmada\Customers\Enums\CustomerStatus;

$customer = Customer::create([
    'first_name' => 'John',
    'last_name' => 'Doe',
    'company' => 'Acme Corp',
]);

// `Customer::$fillable` is limited to first_name/last_name/company, so
// lifecycle and preference columns must be assigned directly.
$customer->status = CustomerStatus::Active;
$customer->accepts_marketing = true;
$customer->save();

$customer->addContactMethod(ContactMethodData::email('john@example.com'));
$customer->addContactMethod(ContactMethodData::phone('+60123456789', 'MY'));

echo "Created: {$customer->full_name}"; // "John Doe"
```

### Contact storage (Contacting-only)

The `customers` table has no `email` or `phone` columns. All owned contact paths are `Contacting` rows (`addContactMethod()`); `$customer->email` reads resolve to `null`.

### Link to User

```php
use AIArmada\Contacting\Data\ContactMethodData;
use AIArmada\Customers\Models\Customer;

$customer = Customer::create([
    'first_name' => $user->name,
    'last_name' => '',
]);

// `user_id` is not mass-assignable.
$customer->user_id = $user->id;
$customer->save();

$customer->addContactMethod(ContactMethodData::email($user->email));
```

Or use the trait on your User model:

```php
$customer = $user->getOrCreateCustomerProfile();
```

`user_id` is unique per owner scope: a user has at most one customer profile
within an owner context. Concurrent `getOrCreateCustomerProfile()` calls are
safe; the loser receives the winner's profile instead of creating a
duplicate.

### Customer with a reusable address (forward path)

```php
use AIArmada\Addressing\Features\AddressLifecycle\Models\Address;
use AIArmada\Contacting\Data\ContactMethodData;
use AIArmada\Customers\Models\Customer;

$customer = Customer::create([
    'first_name' => 'Jane',
    'last_name' => 'Smith',
]);

$customer->addContactMethod(ContactMethodData::email('jane@example.com'));

$address = Address::create([
    'line1' => '123 Main Street',
    'city' => 'Kuala Lumpur',
    'postcode' => '50000',
    'country_code' => 'MY',
]);

$customer->attachAddress($address, type: 'shipping', isPrimary: true);
```

## Checkout and Payment Subject Resolution

When `aiarmada/checkout` and `aiarmada/commerce-support` are installed, this package helps resolve the customer and payment subject before payment is created and materialize the customer after payment when checkout asks for persistence.

### Resolving a Customer from Checkout Payloads

Use `CustomerResolver` when you need to turn an authenticated user, an existing session customer, and billing/shipping payloads into the best available `Customer` record.

```php
use AIArmada\Customers\Features\Identity\Services\CustomerResolver;

$customer = app(CustomerResolver::class)->resolve(
    user: auth()->user(),
    sessionCustomer: $checkoutSession->customer,
    billingData: $checkoutSession->billing_data ?? [],
    shippingData: $checkoutSession->shipping_data ?? [],
);
```

`CustomerResolver` handles the cases that matter during checkout:

- authenticated users reuse their existing customer profile when possible
- guest checkout sessions can be promoted to a linked customer once a user is present
- guest customers can be merged into the authenticated user's customer when both records share the same owner context
- billing and shipping payloads are used to keep customer profile fields and default addresses fresh

For direct-capable checkout flows, the package also exposes a read-only lookup path so checkout can reuse existing customers before payment without creating new guest records prematurely. Checkout then calls back into the full resolver after payment succeeds to create or sync the customer record.

If owner-scoping is enabled, pass the checkout session owner into the resolver so both customer creation and guest-customer reuse happen within the correct tenant boundary instead of relying purely on ambient context.

`resolve()` wraps profile updates, contact rows, address hydration, and any
guest merge in one transaction. `resolveExisting()` remains a read-oriented
lookup path.

A session customer from a different owner context is ignored: both methods
revalidate `$sessionCustomer` against the resolved owner and treat a
mismatched or unpersisted record as absent, so foreign-owner profiles are
never claimed, updated, or merged. Repeat checkouts do not duplicate contact
rows: `addContactMethod()` returns the existing email or phone row when the
same normalized value already exists for the customer.

### Payment Subject Driver Integration

`CustomersServiceProvider` automatically registers `CustomersPaymentSubjectDriver` with Commerce Support's `PaymentSubjectResolverInterface` after the container boots.

That driver runs before the guest fallback driver and returns a `ResolvedPaymentSubject` with:

- the resolved `Customer` model as the payment subject
- a normalized `PaymentCustomerData` object for the gateway payload
- guest-vs-authenticated context via `isGuest`

When checkout calls the driver from `checkout.resolve_customer`, the driver stays read-only for direct-capable guest flows and falls through to the guest payment-subject driver if no persisted customer already exists. When checkout calls it from its post-payment persistence phase, the driver uses the full `CustomerResolver` workflow and can create, promote, or merge the `Customer`.

```php
use AIArmada\CommerceSupport\Contracts\Payment\PaymentSubjectContext;
use AIArmada\CommerceSupport\Support\EloquentRecordReference;
use AIArmada\CommerceSupport\Contracts\Payment\PaymentSubjectResolverInterface;

$resolved = app(PaymentSubjectResolverInterface::class)->resolve(
    new PaymentSubjectContext(
        gateway: 'cashier-chip',
        actor: EloquentRecordReference::actor(auth()->user()),
        sessionCustomer: EloquentRecordReference::fromModel($checkoutSession->customer),
        sessionBillable: EloquentRecordReference::fromModel($checkoutSession->billable),
        billingData: $checkoutSession->billing_data ?? [],
        shippingData: $checkoutSession->shipping_data ?? [],
        metadata: ['checkout_session_id' => $checkoutSession->id],
        owner: $checkoutSession->hasOwner() ? $checkoutSession->owner : null,
        source: 'checkout.resolve_customer',
    )
);

$subject = $resolved?->subject;
$paymentCustomer = $resolved?->paymentCustomer;
```

The driver prefers customer defaults when the payload is incomplete. For example, it falls back to default billing and shipping addresses when the checkout payload does not supply `line1`, `city`, `postcode`, or `country`.

### Customer/person linkage

`CreateCustomer::execute()` and `UpdateCustomerProfile::execute()` accept an
optional trailing `$personId`. When supplied, they call
`LinkCustomerToPerson::executeByKey()` and revalidate the persisted configured
person. Passing `null` leaves an existing link unchanged; there is no unlink
operation. The lookup is owner-safe for the customer and never creates or
backfills a person.

### Segment slug scope

Segment slugs are checked by the persisted `(owner_type, owner_id, slug)` tuple
in application code. The historical `owner_scope` unique index remains as a
legacy guard and is not the source of tenant identity.

## Managing Customer Status

### Update Status

```php
use AIArmada\Customers\Enums\CustomerStatus;

$customer->status = CustomerStatus::Suspended;
$customer->save();
```

### Status Checks

```php
if ($customer->isActive()) {
    // Customer can place orders
}

if ($customer->isSuspended()) {
    // Customer is suspended
}

if ($customer->canPlaceOrders()) {
    // Status allows orders
}
```

### Query by Status

```php
// Get all active customers
$activeCustomers = Customer::active()->get();

// Get customers accepting marketing
$marketingList = Customer::acceptsMarketing()->get();
```

## Customer address management

Customer addresses are canonical `addressing.Address` records attached
through the `HasAddresses` relation. The pivot `type` identifies billing or
shipping, and `is_primary` guarantees one current default per customer and
type.

### Add and attach an address

```php
use AIArmada\Addressing\Features\AddressLifecycle\Models\Address;

$address = Address::create([
    'label' => 'Home',
    'line1' => '456 Oak Avenue',
    'line2' => 'Apt 3B',
    'city' => 'Petaling Jaya',
    'state' => 'Selangor',
    'postcode' => '46000',
    'country_code' => 'MY',
]);

$customer->attachAddress(
    address: $address,
    type: 'shipping',
    isPrimary: true,
);
```

### Set and read defaults

```php
use AIArmada\Customers\Features\Identity\Actions\SetDefaultCustomerAddress;

app(SetDefaultCustomerAddress::class)->execute($customer, $address, 'shipping');

$billingAddress = $customer->primaryAddress('billing');
$shippingAddress = $customer->primaryAddress('shipping');
```

`SetDefaultCustomerAddress` validates that the address belongs to the
customer's owner context and attachment type before changing the primary
pivot. Deleting a customer removes its addressable links; shared address rows
remain reusable by other addressables. Attach addresses through `HasAddresses`; `SetDefaultCustomerAddress` works against these canonical primaries.

`AddressPolicy` fails closed when no owner context is resolved. Global address
reads require explicit global context or `addressing.owner.include_global`,
and global updates/deletes always require explicit global context.

## Marketing Preferences

New customers default to `accepts_marketing = false`. Marketing consent is
opt-in: call `SaveCustomerDetails::update()` with `accepts_marketing: true` (which also stamps `marketing_consented_at`)
only after the customer consents.

### Opt In/Out

```php
// Opt in to marketing
$customer = app(\AIArmada\Customers\Features\Identity\Actions\SaveCustomerDetails::class)->update($customer, ['accepts_marketing' => true]);

// Opt out of marketing
$customer = app(\AIArmada\Customers\Features\Identity\Actions\SaveCustomerDetails::class)->update($customer, ['accepts_marketing' => false]);

// Check preference
if ($customer->acceptsMarketing()) {
    // Send marketing email
}
```

### Query Marketing List

```php
// Get all customers who accept marketing
$subscribers = Customer::acceptsMarketing()->get();

// Active customers who accept marketing
$activeSubscribers = Customer::active()
    ->acceptsMarketing()
    ->get();
```

## Customer Notes

### Add Note

```php
use AIArmada\Customers\Features\Identity\Actions\ManageCustomerNote;

$note = app(ManageCustomerNote::class)->create($customer, [
    'content' => 'Customer called about delivery',
    'is_internal' => true, // Staff only
    'is_pinned' => false,
], auth()->id());
```

### Pin Important Notes

```php
app(ManageCustomerNote::class)->update($customer, $note, ['is_pinned' => true]);
app(ManageCustomerNote::class)->update($customer, $note, ['is_pinned' => false]);
```

### Query Notes

```php
// Get all notes
$allNotes = $customer->notes; // Already ordered by latest

// Internal notes only
$internalNotes = $customer->notes()->internal()->get();

// Customer-visible notes
$publicNotes = $customer->notes()->visibleToCustomer()->get();

// Pinned notes
$pinnedNotes = $customer->notes()->pinned()->get();
```

## Customer Segments

### Manual Segment Assignment

```php
use AIArmada\Customers\Features\Segmentation\Models\Segment;

$segment = Segment::where('slug', 'vip')->first();
app(\AIArmada\Customers\Features\Segmentation\Actions\AssignCustomerToSegment::class)->execute($customer, $segment);

// Replace manual memberships without changing automatic memberships.
app(\AIArmada\Customers\Features\Segmentation\Actions\SyncManualSegmentMemberships::class)->forCustomer($customer, [
    $vipSegment->id,
    $loyaltySegment->id,
]);
```

### Query by Segment

```php
// Get all VIP customers
$vipCustomers = Customer::inSegment('vip-segment-id')->get();

// Or by segment model
$vipCustomers = Customer::inSegment($vipSegment->id)->get();
```

### Using Segmentation Service

```php
use AIArmada\Customers\Features\Segmentation\Services\SegmentationService;

$service = app(SegmentationService::class);

// Evaluate a single customer
$matchingSegments = $service->evaluateCustomer($customer);

// Add to manual segment
$service->addToSegment($customer, $segment);

// Remove from segment
$service->removeFromSegment($customer, $segment);

// Get segment statistics
$stats = $service->getSegmentStats($segment);
// Returns: ['customer_count' => 150]
```

### Available Segment Conditions

Automatic segments can use these conditions:

| Field | Operators | Description |
|-------|-----------|-------------|
| `accepts_marketing` | `=` | Boolean: customer accepts marketing |
| `status` | `=`, `!=` | Customer status enum value |
| `created_days_ago` | `>=`, `<=`, `>`, `<` | Days since customer creation |

Automatic segments only ever match active customers, through both the query
path (`Segment::getMatchingCustomers()` returns a lazy keyset-paginated collection; rebuilds use chunked queries) and the in-memory path
(`SegmentationService::customerMatchesSegment()`, `evaluateCustomer()`).
Conditions with a missing field, a missing value, or an unknown field match
nothing in both paths, and an automatic segment with no conditions matches
nobody. Segment lifecycle now uses `deactivated_at` for form state, queries,
counts, and rebuilds. Replace segment `is_active` filters with `Segment::active()`.
To deactivate a segment, save a `deactivated_at` timestamp. To reactivate it,
clear the timestamp. Segment slugs are unique per owner scope; concurrent
duplicate creates fail with a `ValidationException`, not a database error.

### Rebuild Segments Command

```bash
# Rebuild all automatic segments
php artisan customers:rebuild-segments

# Rebuild a specific segment
php artisan customers:rebuild-segments --segment=vip-customers

# Scope the rebuild to one owner
php artisan customers:rebuild-segments --owner-type=App\\Models\\Team --owner-id=01J...

# Rebuild every owner (and global)
php artisan customers:rebuild-segments --all-owners

# Report without writing
php artisan customers:rebuild-segments --dry-run
```

## Customer Groups

### Create Group

```php
use AIArmada\Customers\Features\Segmentation\Actions\ManageCustomerGroupMembership;
use AIArmada\Customers\Features\Segmentation\Models\CustomerGroup;

$group = CustomerGroup::create([
    'name' => 'Corporate Buyers',
    'description' => 'B2B corporate purchasing group',
    'spending_limit' => 500000_00, // RM 5,000 monthly limit
    'is_active' => true,
    'requires_approval' => true,
]);
```

### Manage Members

```php
// Add member
app(ManageCustomerGroupMembership::class)->add($group, $customer, 'member');

// Add admin
app(ManageCustomerGroupMembership::class)->add($group, $customer, 'admin');

// Promote to admin
app(ManageCustomerGroupMembership::class)->promote($group, $customer);

// Demote to member
app(ManageCustomerGroupMembership::class)->demote($group, $customer);

// Remove member
app(ManageCustomerGroupMembership::class)->remove($group, $customer);
```

### Check Membership

```php
if ($group->hasMember($customer)) {
    echo "Customer is a member";
}

if ($group->isAdmin($customer)) {
    echo "Customer is an admin";
}
```

## Tags

### Add Tags

```php
// Add single tag
$customer->attachTag('premium');

// Add multiple tags
$customer->attachTags(['premium', 'early-adopter', 'referrer']);

// Add tags for segmentation
$customer->tagForSegment(['high-value', 'frequent-buyer']);
```

### Query by Tag

```php
// Get customers with tag
$premiumCustomers = Customer::withSegmentTag('premium')->get();

// Get tags for customer
$tags = $customer->tags;
```

## Media & Files

### Upload Avatar

```php
$customer->addMedia($request->file('avatar'))
    ->toMediaCollection('avatar');

// Get avatar URL
$avatarUrl = $customer->getAvatarUrl();

// The shipped `avatar` collection registers no conversions, so a conversion
// name only resolves once you register one on the collection.
$thumbUrl = $customer->getAvatarUrl('thumb');
```

### Upload Documents

```php
$customer->addMedia($request->file('document'))
    ->toMediaCollection('documents');

// Get all documents
$documents = $customer->getMedia('documents');
```

The `documents` collection only accepts PDF, Office documents (doc, docx,
xls, xlsx), CSV, plain text, and common web images (jpeg, png, webp), with a
10 MB per-file limit. Uploads outside the whitelist (including SVG/HTML) are
rejected with `FileUnacceptableForCollection`.

## Activity Logging

The package automatically logs customer activities:

```php
// Get activity logs
$activities = $customer->activities;

// Get specific activity
$latestActivity = $customer->activities()->latest()->first();

echo $latestActivity->description; // "updated"
echo $latestActivity->causer->name; // Who made the change
```

## Multi-Tenancy

### Owner Scoping

All models use the `HasOwner` trait for automatic owner scoping:

```php
// Customers are automatically scoped to current owner
$customers = Customer::all(); // Only current owner's customers

// Query specific owner
$customers = Customer::forOwner($owner)->get();

// Include global records
$customers = Customer::forOwner($owner, includeGlobal: true)->get();

// Global records only
$customers = Customer::globalOnly()->get();

// Bypass owner scoping (use with caution)
$allCustomers = Customer::withoutOwnerScope()->get();
```
