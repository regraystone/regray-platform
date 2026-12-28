<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        // While `npm run dev` runs, every page would ask it to draw the page first.
        config(['inertia.ssr.enabled' => false]);
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        // The audit export sets a time limit, which would stop the rest of the suite.
        set_time_limit(0);
    }
}
