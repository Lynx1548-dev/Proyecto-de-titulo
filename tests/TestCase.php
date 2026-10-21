<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $databaseName = $app['config']->get('database.connections.pgsql.database');
        $expectedDatabaseName = getenv('RENTACAR_TEST_DATABASE');

        if ($app->environment() !== 'testing'
            || $app['config']->get('database.default') !== 'pgsql'
            || $app['config']->get('database.connections.pgsql.username') !== 'rentacar_testing'
            || ! is_string($databaseName)
            || ! is_string($expectedDatabaseName)
            || ! preg_match('/\\Arentacar_testing_[a-f0-9]{32}\\z/', $expectedDatabaseName)
            || $databaseName !== $expectedDatabaseName) {
            throw new RuntimeException('Tests require the unique PostgreSQL database created by the isolated launcher.');
        }

        $identity = DB::selectOne('SELECT current_database() AS database, current_user AS role, host(inet_server_addr()) AS address, inet_server_port() AS port');
        if ($identity->database !== $expectedDatabaseName
            || $identity->role !== 'rentacar_testing'
            || $identity->address !== '127.0.0.1'
            || (int) $identity->port !== 5432) {
            throw new RuntimeException('The test database identity does not match the isolated launcher.');
        }

        if (DB::selectOne("select count(*) as matches from pg_database where datname = 'rentacar' and has_database_privilege(current_user, oid, 'CONNECT')")->matches > 0) {
            throw new RuntimeException('The test role must not have access to the rentacar database.');
        }

        return $app;
    }
}
