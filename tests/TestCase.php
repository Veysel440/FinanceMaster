<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Testler dış servislere (ör. parola sızıntı denetimi) gerçek istek
        // atmaz; gereken yanıtlar Http::fake() ile verilir.
        Http::preventStrayRequests();
    }
}
