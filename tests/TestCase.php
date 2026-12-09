<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    /**
     * Tests never reach a real store or service. CI runs the whole suite
     * on every push, migrations included, and a vendor revoked our key
     * over request volume in Nov 2026. A request no test faked now fails
     * that test (StrayRequestException) instead of leaving the machine.
     * Set here, before RefreshDatabase migrates, so migrations are covered.
     */
    protected function refreshApplication(): void
    {
        parent::refreshApplication();

        Http::preventStrayRequests();
    }
}
