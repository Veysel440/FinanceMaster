<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /** RefreshDatabase bütün tabloları siler: ortam değişkeni ya da önbellekteki ayar gerçek veritabanını gösteriyorsa hiçbir test başlamaz. */
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $database = (string) $app->make('config')->get('database.connections.'.$app->make('config')->get('database.default').'.database');
        if ($database !== ':memory:' && preg_match('/(^|_)test(_|$)/', basename($database, '.sqlite')) !== 1) {
            throw new RuntimeException("Testler yalnızca adında \"test\" geçen bir veritabanında çalışır; ayarlı olan: {$database}");
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Testler dış servislere (ör. parola sızıntı denetimi) gerçek istek
        // atmaz; gereken yanıtlar Http::fake() ile verilir.
        Http::preventStrayRequests();
    }
}
