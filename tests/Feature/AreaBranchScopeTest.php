<?php

use App\Models\Area;
use App\Models\Branch;
use App\Models\Country;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('branch restricted user only sees areas in their assigned branch', function () {
    $country = Country::factory()->create();
    $branch1 = Branch::factory()->create(['country_id' => $country->id]);
    $branch2 = Branch::factory()->create(['country_id' => $country->id]);

    $area1 = Area::factory()->create(['branch_id' => $branch1->id, 'country_id' => $country->id, 'name' => 'Branch 1 Area']);
    $area2 = Area::factory()->create(['branch_id' => $branch2->id, 'country_id' => $country->id, 'name' => 'Branch 2 Area']);

    $permission = Permission::query()->firstOrCreate(
        ['slug' => 'areas.view'],
        [
            'name' => 'View Areas',
            'module' => 'Areas',
            'action' => 'view',
            'is_active' => true,
        ]
    );
    $role = Role::factory()->create();
    $role->permissions()->attach($permission->id);

    $user = User::factory()->create([
        'role' => 'Manager',
        'role_id' => $role->id,
        'branch_id' => $branch1->id,
    ]);

    $response = $this->actingAs($user)->getJson(route('areas.data'));

    $response->assertStatus(200);

    $areaIds = collect($response->json('data'))->pluck('id')->all();
    expect($areaIds)->toContain($area1->id)
        ->and($areaIds)->not->toContain($area2->id);
});

test('super admin user sees all areas', function () {
    $country = Country::factory()->create();
    $branch1 = Branch::factory()->create(['country_id' => $country->id]);
    $branch2 = Branch::factory()->create(['country_id' => $country->id]);

    $area1 = Area::factory()->create(['branch_id' => $branch1->id, 'country_id' => $country->id]);
    $area2 = Area::factory()->create(['branch_id' => $branch2->id, 'country_id' => $country->id]);

    $superAdmin = User::factory()->create([
        'role' => 'Super Admin',
    ]);

    $response = $this->actingAs($superAdmin)->getJson(route('areas.data'));

    $response->assertStatus(200);

    $areaIds = collect($response->json('data'))->pluck('id')->all();
    expect($areaIds)->toContain($area1->id)
        ->and($areaIds)->toContain($area2->id);
});
