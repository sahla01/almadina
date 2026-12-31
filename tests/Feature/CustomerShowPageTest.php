<?php

use App\Models\Catalog;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\OpeningStock;
use App\Models\Salesman;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected from the customer show page', function () {
    $customer = Customer::factory()->create([
        'customer_group_id' => CustomerGroup::factory(),
    ]);

    $this->get(route('customers.show', $customer))
        ->assertRedirect(route('login'));
});

test('authenticated users can view the redesigned customer show page', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $salesman = Salesman::factory()->create();
    $group = CustomerGroup::factory()->create(['name' => 'Premium Retail']);

    $customer = Customer::factory()->create([
        'name' => 'Al Noor Window Gallery',
        'shop_name' => 'Al Noor Shop',
        'code' => 'CX99901',
        'status' => 'active',
        'customer_group_id' => $group->id,
        'salesman_id' => $salesman->id,
        'latitude' => 25.20480000,
        'longitude' => 55.27080000,
        'phone' => '+971500000001',
        'email' => 'alnoor@example.com',
        'notes' => 'Prefers morning visits',
    ]);

    Visit::factory()->create([
        'customer_id' => $customer->id,
        'salesman_id' => $salesman->id,
        'visit_type' => 'distribution',
        'visit_date' => now()->subDays(3),
    ]);

    $this->actingAs($user)
        ->get(route('customers.show', $customer))
        ->assertSuccessful()
        ->assertSee('customer-show-app', false)
        ->assertSee('Al Noor Window Gallery', false)
        ->assertSee('CX99901', false)
        ->assertSee('Al Noor Shop', false)
        ->assertSee('Premium Retail', false)
        ->assertSee('Geo tagged', false)
        ->assertSee('Visit History', false)
        ->assertSee('Profile', false)
        ->assertDontSee('Visit mix', false)
        ->assertSee('Prefers morning visits', false)
        ->assertSee('data-visits-url', false)
        ->assertSee(route('customers.visits.data', $customer), false)
        ->assertSee('id="customer-map"', false)
        ->assertDontSee('<?php', false);
});

test('customer show page renders empty location state without coordinates', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $customer = Customer::factory()->create([
        'customer_group_id' => CustomerGroup::factory(),
        'latitude' => null,
        'longitude' => null,
    ]);

    $this->actingAs($user)
        ->get(route('customers.show', $customer))
        ->assertSuccessful()
        ->assertSee('No GPS', false)
        ->assertSee('No location pinned', false)
        ->assertSee('Set location', false)
        ->assertDontSee('id="customer-map"', false);
});

test('customer show page displays customer image when present', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $customer = Customer::factory()->create([
        'customer_group_id' => CustomerGroup::factory(),
        'image' => 'customers/sample_photo.jpg',
        'shop_name' => 'Sample Supermarket',
    ]);

    $this->actingAs($user)
        ->get(route('customers.show', $customer))
        ->assertSuccessful()
        ->assertSee($customer->image_url, false)
        ->assertSee('alt="Sample Supermarket"', false);
});

test('customer show page renders customer catalog summary with search and pagination data', function () {
    $user = User::factory()->create(['is_active' => true]);
    $salesman = Salesman::factory()->create();
    $customer = Customer::factory()->create([
        'customer_group_id' => CustomerGroup::factory(),
        'salesman_id' => $salesman->id,
    ]);

    for ($i = 1; $i <= 6; $i++) {
        $catalog = Catalog::factory()->create([
            'name' => "Catalog Item {$i}",
            'code' => "CAT-ITEM-{$i}",
        ]);

        OpeningStock::query()->create([
            'code' => "OS-CUST-{$i}",
            'catalog_id' => $catalog->id,
            'customer_id' => $customer->id,
            'quantity' => $i * 3,
            'added_by' => $user->id,
            'added_at' => now(),
        ]);
    }

    $this->actingAs($user)
        ->get(route('customers.show', $customer))
        ->assertSuccessful()
        ->assertSee('Customer Catalog Summary', false)
        ->assertSee('data-customer-catalog-summary', false)
        ->assertSee('Search catalog name or code…', false)
        ->assertSee('Catalog Item 1', false)
        ->assertSee('CAT-ITEM-6', false);
});
