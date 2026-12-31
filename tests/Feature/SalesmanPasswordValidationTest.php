<?php

use App\Http\Requests\StoreSalesmanRequest;
use Illuminate\Support\Facades\Validator;

test('salesman creation requires a confirmed password', function () {
    $request = StoreSalesmanRequest::create('/', 'POST', [
        'password' => 'Password1!',
        'password_confirmation' => 'Different1!',
    ]);

    $validator = Validator::make(
        $request->all(),
        $request->rules(),
        $request->messages(),
    );

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->get('password_confirmation'))
        ->toContain('Passwords do not match.');
});
