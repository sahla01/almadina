<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (file_exists(storage_path('oauth-private.key'))) {
            config([
                'passport.private_key' => file_get_contents(storage_path('oauth-private.key')),
                'passport.public_key' => file_get_contents(storage_path('oauth-public.key')),
            ]);
        }
    }
}
