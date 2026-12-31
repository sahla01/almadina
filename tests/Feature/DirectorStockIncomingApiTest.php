<?php

use App\Models\Branch;
use App\Models\Container;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('stock incoming response includes the container branch name', function () {
    $branch = Branch::factory()->create([
        'name' => 'Incoming Branch',
    ]);
    $director = User::factory()->director()->create([
        'country_id' => $branch->country_id,
    ]);

    Container::create([
        'container_no' => 'CONT-BRANCH-001',
        'status' => 'ordered',
        'ETC_date' => '2026-11-10',
        'branch' => $branch->id,
    ]);

    $this->actingAs($director, 'api')
        ->getJson('/api/director/stock-incoming')
        ->assertOk()
        ->assertJsonPath('data.0.branch_name', 'Incoming Branch');
});
