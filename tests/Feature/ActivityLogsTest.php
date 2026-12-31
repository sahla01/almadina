<?php

use App\Models\Branch;
use App\Models\Country;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UserActivityLog;
use App\Services\ActivityLogger;
use App\Support\RolesBootstrap;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    RolesBootstrap::ensureSeeded();
    $this->withoutVite();
});

test('guests are redirected from activity logs index', function () {
    $this->get(route('activity-logs.index'))
        ->assertRedirect(route('login'));
});

test('user without activity logs permission is forbidden', function () {
    $role = Role::factory()->create([
        'name' => 'No Logs',
        'slug' => 'no-logs',
        'dashboard_widgets' => ['visits_trend'],
    ]);
    $dashboardView = Permission::query()->where('slug', 'dashboard.view')->firstOrFail();
    $role->permissions()->sync([$dashboardView->id]);
    $role->clearPermissionCache();

    $user = User::factory()->create([
        'role' => $role->name,
        'role_id' => $role->id,
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('activity-logs.index'))
        ->assertForbidden();
});

test('super admin can view activity logs index and data', function () {
    $admin = User::factory()->superAdmin()->create(['is_active' => true]);

    UserActivityLog::factory()->count(3)->create([
        'user_id' => $admin->id,
        'source' => 'web',
        'status' => 'success',
    ]);

    $this->actingAs($admin)
        ->get(route('activity-logs.index'))
        ->assertSuccessful()
        ->assertSee('activity-logs-app', false);

    $response = $this->actingAs($admin)
        ->getJson(route('activity-logs.data'))
        ->assertSuccessful()
        ->assertJsonStructure([
            'data',
            'stats' => ['total', 'today', 'web', 'api', 'failed', 'success'],
            'filter_options',
        ]);

    expect($response->json('stats.total'))->toBeGreaterThanOrEqual(3)
        ->and($response->json('data'))->toBeArray();
});

test('activity logs can be filtered by source and event', function () {
    $admin = User::factory()->superAdmin()->create(['is_active' => true]);

    UserActivityLog::factory()->create([
        'user_id' => $admin->id,
        'source' => 'web',
        'event' => 'login',
        'log_name' => 'auth',
        'description' => 'Web login',
    ]);

    UserActivityLog::factory()->create([
        'user_id' => $admin->id,
        'source' => 'api',
        'event' => 'created',
        'log_name' => 'customer',
        'description' => 'API customer create',
    ]);

    $webOnly = $this->actingAs($admin)
        ->getJson(route('activity-logs.data', ['source' => 'web']))
        ->assertSuccessful();

    expect(collect($webOnly->json('data'))->pluck('source')->unique()->values()->all())
        ->toBe(['web']);

    $apiOnly = $this->actingAs($admin)
        ->getJson(route('activity-logs.data', ['source' => 'api', 'event' => 'created']))
        ->assertSuccessful();

    expect(collect($apiOnly->json('data')))->toHaveCount(1)
        ->and($apiOnly->json('data.0.event'))->toBe('created')
        ->and($apiOnly->json('data.0.source'))->toBe('api');
});

test('activity log detail endpoint returns properties', function () {
    $admin = User::factory()->superAdmin()->create(['is_active' => true]);

    $log = UserActivityLog::factory()->create([
        'user_id' => $admin->id,
        'properties' => ['action' => 'test', 'password' => 'should-be-stored-as-is-if-pre-scrubbed'],
        'description' => 'Detail test log',
    ]);

    $this->actingAs($admin)
        ->getJson(route('activity-logs.show', $log->id))
        ->assertSuccessful()
        ->assertJsonPath('data.id', $log->id)
        ->assertJsonPath('data.description', 'Detail test log')
        ->assertJsonPath('data.properties.action', 'test');
});

test('activity logger redacts sensitive properties', function () {
    $user = User::factory()->superAdmin()->create(['is_active' => true]);

    $this->actingAs($user);

    $log = app(ActivityLogger::class)->log(
        event: 'updated',
        description: 'Password change attempt payload',
        logName: 'user',
        user: $user,
        properties: [
            'email' => 'admin@example.com',
            'password' => 'secret-value',
            'token' => 'abc123',
        ],
        source: 'web',
    );

    expect($log)->not->toBeNull()
        ->and($log->properties['password'])->toBe('[redacted]')
        ->and($log->properties['token'])->toBe('[redacted]')
        ->and($log->properties['email'])->toBe('admin@example.com')
        ->and($log->source)->toBe('web');
});

test('web login success creates an auth activity log', function () {
    $user = User::factory()->superAdmin()->create([
        'email' => 'logger@example.com',
        'password' => 'password',
        'is_active' => true,
    ]);

    $this->post(route('login.store'), [
        'email' => 'logger@example.com',
        'password' => 'password',
    ])->assertRedirect(route('dashboard'));

    $this->assertDatabaseHas('user_activity_logs', [
        'user_id' => $user->id,
        'log_name' => 'auth',
        'event' => 'login',
        'source' => 'web',
        'status' => 'success',
    ]);
});

test('failed web login creates a failed auth activity log', function () {
    User::factory()->superAdmin()->create([
        'email' => 'fail@example.com',
        'password' => 'password',
        'is_active' => true,
    ]);

    $this->from(route('login'))
        ->post(route('login.store'), [
            'email' => 'fail@example.com',
            'password' => 'wrong-password',
        ])
        ->assertSessionHasErrors('email');

    $this->assertDatabaseHas('user_activity_logs', [
        'log_name' => 'auth',
        'event' => 'login_failed',
        'source' => 'web',
        'status' => 'failed',
    ]);
});

test('mutating web requests are auto-logged', function () {
    $admin = User::factory()->superAdmin()->create(['is_active' => true]);

    $this->actingAs($admin)
        ->postJson(route('countries.store'), [
            'name' => 'Activity Land',
            'code' => 'ACT',
            'is_active' => true,
        ])
        ->assertSuccessful();

    $this->assertDatabaseHas('user_activity_logs', [
        'user_id' => $admin->id,
        'log_name' => 'countries',
        'event' => 'created',
        'source' => 'web',
        'status' => 'success',
    ]);
});

test('api activity logs index returns current user logs for salesman', function () {
    $salesmanUser = User::factory()->create([
        'role' => 'SalesMen',
        'is_active' => true,
    ]);
    $other = User::factory()->create([
        'role' => 'SalesMen',
        'is_active' => true,
    ]);

    UserActivityLog::factory()->create([
        'user_id' => $salesmanUser->id,
        'source' => 'api',
        'event' => 'login',
        'description' => 'Mine',
    ]);
    UserActivityLog::factory()->create([
        'user_id' => $other->id,
        'source' => 'api',
        'event' => 'login',
        'description' => 'Theirs',
    ]);

    $response = $this->actingAs($salesmanUser, 'api')
        ->getJson('/api/activity-logs')
        ->assertSuccessful()
        ->assertJsonPath('status', true);

    $descriptions = collect($response->json('result.data'))->pluck('description')->all();

    expect($descriptions)->toContain('Mine')
        ->and($descriptions)->not->toContain('Theirs');
});

test('api activity log show forbids other users logs for salesman', function () {
    $salesmanUser = User::factory()->create([
        'role' => 'SalesMen',
        'is_active' => true,
    ]);
    $other = User::factory()->create([
        'role' => 'SalesMen',
        'is_active' => true,
    ]);

    $log = UserActivityLog::factory()->create([
        'user_id' => $other->id,
        'source' => 'api',
    ]);

    $this->actingAs($salesmanUser, 'api')
        ->getJson('/api/activity-logs/'.$log->id)
        ->assertForbidden();
});

test('branch-restricted users only see logs for their branches', function () {
    $country = Country::factory()->create();
    $branchA = Branch::factory()->create(['country_id' => $country->id]);
    $branchB = Branch::factory()->create(['country_id' => $country->id]);

    $managerRole = Role::query()->where('slug', 'manager')->first()
        ?? Role::factory()->create(['slug' => 'manager', 'name' => 'Manager']);

    $activityPerm = Permission::query()->where('slug', 'activity_logs.view')->first();
    if ($activityPerm && ! $managerRole->permissions()->where('permissions.id', $activityPerm->id)->exists()) {
        $managerRole->permissions()->attach($activityPerm->id);
        $managerRole->clearPermissionCache();
    }

    $manager = User::factory()->create([
        'role' => 'Manager',
        'role_id' => $managerRole->id,
        'is_active' => true,
        'branch_id' => $branchA->id,
        'country_id' => $country->id,
    ]);
    $manager->branches()->sync([$branchA->id]);

    UserActivityLog::factory()->create([
        'branch_id' => $branchA->id,
        'country_id' => $country->id,
        'description' => 'Branch A log',
    ]);
    UserActivityLog::factory()->create([
        'branch_id' => $branchB->id,
        'country_id' => $country->id,
        'description' => 'Branch B log',
    ]);

    $response = $this->actingAs($manager)
        ->getJson(route('activity-logs.data'))
        ->assertSuccessful();

    $descriptions = collect($response->json('data'))->pluck('description')->all();

    expect($descriptions)->toContain('Branch A log')
        ->and($descriptions)->not->toContain('Branch B log');
});

test('super admin can permanently delete a single activity log', function () {
    $admin = User::factory()->superAdmin()->create(['is_active' => true]);
    $log = UserActivityLog::factory()->create([
        'user_id' => $admin->id,
        'description' => 'To be removed',
    ]);

    $this->actingAs($admin)
        ->deleteJson(route('activity-logs.destroy', $log->id))
        ->assertSuccessful()
        ->assertJsonPath('message', 'Activity log permanently removed.');

    $this->assertDatabaseMissing('user_activity_logs', ['id' => $log->id]);
});

test('user without delete permission cannot remove activity logs', function () {
    $role = Role::factory()->create([
        'name' => 'Viewer Only',
        'slug' => 'viewer-only-logs',
    ]);
    $view = Permission::query()->where('slug', 'activity_logs.view')->firstOrFail();
    $role->permissions()->sync([$view->id]);
    $role->clearPermissionCache();

    $user = User::factory()->create([
        'role' => $role->name,
        'role_id' => $role->id,
        'is_active' => true,
    ]);

    $log = UserActivityLog::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)
        ->deleteJson(route('activity-logs.destroy', $log->id))
        ->assertForbidden();

    $this->assertDatabaseHas('user_activity_logs', ['id' => $log->id]);
});

test('can permanently purge selected activity logs', function () {
    $admin = User::factory()->superAdmin()->create(['is_active' => true]);
    $keep = UserActivityLog::factory()->create(['description' => 'Keep me']);
    $removeA = UserActivityLog::factory()->create(['description' => 'Remove A']);
    $removeB = UserActivityLog::factory()->create(['description' => 'Remove B']);

    $this->actingAs($admin)
        ->deleteJson(route('activity-logs.purge'), [
            'mode' => 'selected',
            'ids' => [$removeA->id, $removeB->id],
        ])
        ->assertSuccessful()
        ->assertJsonPath('deleted', 2);

    $this->assertDatabaseMissing('user_activity_logs', ['id' => $removeA->id]);
    $this->assertDatabaseMissing('user_activity_logs', ['id' => $removeB->id]);
    $this->assertDatabaseHas('user_activity_logs', ['id' => $keep->id]);
});

test('can permanently purge logs older than given days', function () {
    $admin = User::factory()->superAdmin()->create(['is_active' => true]);

    $old = UserActivityLog::factory()->create([
        'description' => 'Old log',
        'created_at' => now()->subDays(40),
    ]);
    $recent = UserActivityLog::factory()->create([
        'description' => 'Recent log',
        'created_at' => now()->subDays(5),
    ]);

    $this->actingAs($admin)
        ->deleteJson(route('activity-logs.purge'), [
            'mode' => 'older_than',
            'older_than_days' => 30,
        ])
        ->assertSuccessful()
        ->assertJsonPath('deleted', 1);

    $this->assertDatabaseMissing('user_activity_logs', ['id' => $old->id]);
    $this->assertDatabaseHas('user_activity_logs', ['id' => $recent->id]);
});

test('purging all logs requires DELETE confirmation', function () {
    $admin = User::factory()->superAdmin()->create(['is_active' => true]);
    UserActivityLog::factory()->count(2)->create();

    $this->actingAs($admin)
        ->deleteJson(route('activity-logs.purge'), [
            'mode' => 'all',
        ])
        ->assertUnprocessable();

    $this->actingAs($admin)
        ->deleteJson(route('activity-logs.purge'), [
            'mode' => 'all',
            'confirm' => 'DELETE',
        ])
        ->assertSuccessful()
        ->assertJsonPath('deleted', 2);

    expect(UserActivityLog::query()->count())->toBe(0);
});
