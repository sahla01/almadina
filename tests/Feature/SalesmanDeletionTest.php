<?php

use App\Models\CustomerGroup;
use App\Models\Salesman;
use App\Models\User;
use App\Models\Visit;
use App\Services\SalesmanService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('salesmen with historical visits cannot be deleted', function () {
    $salesman = Salesman::factory()->create();
    CustomerGroup::factory()->create();
    Visit::factory()->create(['salesman_id' => $salesman->id]);

    expect(fn () => app(SalesmanService::class)->delete($salesman))
        ->toThrow(RuntimeException::class, 'historical records exist');

    expect($salesman->fresh()->trashed())->toBeFalse();
});

test('deleting a salesman removes the user so the email and phone can be reused', function () {
    $salesman = Salesman::factory()->create();
    $email = $salesman->user->email;
    $phone = $salesman->user->phone;

    app(SalesmanService::class)->delete($salesman);

    expect(User::where('email', $email)->exists())->toBeFalse();
    expect(User::where('phone', $phone)->exists())->toBeFalse();
});
