<?php

namespace Tests;

use App\Services\Payments\StripeGateway;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Livewire\Livewire;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(StripeGateway::class, new FakeStripeGateway);

        Livewire::withoutLazyLoading();
    }
}
