<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $connection = $app->make('config')->get('database.default');
        $database = $app->make('config')->get('database.connections.sqlite.database');

        if (! $app->environment('testing') || $connection !== 'sqlite' || $database !== ':memory:') {
            throw new RuntimeException(
                sprintf(
                    'Tests refuse unsafe environment: app=%s, connection=%s, sqlite_database=%s.',
                    $app->environment(),
                    (string) $connection,
                    (string) $database,
                ),
            );
        }

        return $app;
    }
}
