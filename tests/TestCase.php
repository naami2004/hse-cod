<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Seed the reference data (sites, departments, locations, types, statuses).
     */
    protected bool $seed = true;

    /**
     * Refuse to boot against anything but a dedicated test database: the
     * feature tests wipe the schema, so a cached production configuration
     * must never be reachable from here.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $database = (string) config('database.connections.'.config('database.default').'.database');

        if (! str_ends_with($database, '_test')) {
            throw new RuntimeException("Tests must run on a *_test database, got [{$database}].");
        }
    }
}
