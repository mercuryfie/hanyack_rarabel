<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Safety net (phpunit.xml already blocks the host): refuse to run if any MySQL
        // connection still points at a real server. Tests use in-memory SQLite only.
        foreach (['mysql', 'djmedi4'] as $name) {
            $host = (string) config("database.connections.{$name}.host");
            if (! str_ends_with($host, '.invalid')) {
                throw new RuntimeException("Test DB connection [{$name}] points at a real host ({$host}). Tests must not touch the shared database.");
            }
        }
        if (config('database.default') !== 'sqlite') {
            throw new RuntimeException('Tests must run on the sqlite default connection.');
        }
    }
}
