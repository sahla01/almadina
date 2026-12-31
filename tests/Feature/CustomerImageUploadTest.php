<?php

use App\Models\Area;
use App\Models\Country;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Salesman;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('an authorized user can add a customer image when creating a customer', function () {
    Storage::fake('public');

    $user = User::factory()->superAdmin()->create();
    $country = Country::factory()->create();
    $salesman = Salesman::factory()->create();
    $customerGroup = CustomerGroup::factory()->create();
    $image = UploadedFile::fake()->image('store-front.jpg', 800, 600);

    $response = $this->actingAs($user)->post(route('customers.store'), [
        'customer_type' => 'individual',
        'name' => 'Al Madina Store',
        'shop_name' => 'Al Madina Store',
        'phone' => '971501234567',
        'vat_number' => 'VATIMAGE001',
        'address' => 'Main Street',
        'latitude' => 10.0,
        'longitude' => 76.0,
        'country_id' => $country->id,
        'salesman_id' => $salesman->id,
        'customer_group_id' => $customerGroup->id,
        'status' => 'active',
        'image' => $image,
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.customer_type', 'individual');

    $customer = Customer::query()->firstOrFail();

    $response->assertJsonPath('data.image_url', Storage::disk('public')->url($customer->image));

    expect($customer->image)->toStartWith("customers/{$customer->id}/")
        ->and($customer->image)->toEndWith('.jpg')
        ->and($customer->customer_type)->toBe('individual')
        ->and($customer->latitude)->toBeNull()
        ->and($customer->longitude)->toBeNull();

    Storage::disk('public')->assertExists($customer->image);
});

test('salesmen can create and update a customer image through the API', function () {
    Storage::fake('public');

    $salesmanUser = User::factory()->create([
        'is_active' => true,
        'role' => 'Salesman',
    ]);
    $salesman = Salesman::factory()->create(['user_id' => $salesmanUser->id]);
    $customerGroup = CustomerGroup::factory()->create();
    $initialImage = UploadedFile::fake()->image('initial-shop.jpg', 800, 600);

    $createResponse = $this->actingAs($salesmanUser, 'api')->post('/api/salesman/customers/store', [
        'country_id' => $salesman->country_id,
        'branch_id' => $salesman->branch_id,
        'area_id' => Area::factory()->create([
            'country_id' => $salesman->country_id,
            'branch_id' => $salesman->branch_id,
        ])->id,
        'salesman_id' => $salesman->id,
        'name' => 'Mobile App Store',
        'shop_name' => 'Mobile App Store',
        'phone' => '971501234568',
        'vat_number' => 'VAT-IMAGE-002',
        'address' => 'Kochi',
        'customer_group_id' => $customerGroup->id,
        'image' => $initialImage,
    ]);

    $createResponse->assertSuccessful()
        ->assertJsonPath('status', true);

    $customer = Customer::query()->firstOrFail();
    $initialImagePath = $customer->image;

    expect($initialImagePath)->toStartWith("customers/{$customer->id}/");
    Storage::disk('public')->assertExists($initialImagePath);

    $replacementImage = UploadedFile::fake()->image('updated-shop.png', 800, 600);

    $updateResponse = $this->actingAs($salesmanUser, 'api')->put("/api/customers/{$customer->id}", [
        'image' => $replacementImage,
    ]);

    $customer->refresh();

    $updateResponse->assertSuccessful()
        ->assertJsonPath('status', true)
        ->assertJsonPath('data.image_url', Storage::disk('public')->url($customer->image));

    expect($customer->image)->toStartWith("customers/{$customer->id}/")
        ->and($customer->image)->toEndWith('.png');
    Storage::disk('public')->assertMissing($initialImagePath);
    Storage::disk('public')->assertExists($customer->image);

    $this->actingAs($salesmanUser, 'api')
        ->get("/api/salesman/customers/{$customer->id}")
        ->assertSuccessful()
        ->assertJsonPath('result.image_url', Storage::disk('public')->url($customer->image));
});
