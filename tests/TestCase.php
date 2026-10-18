<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        if ($app->environment() !== 'testing'
            || $app['config']->get('database.default') !== 'pgsql'
            || $app['config']->get('database.connections.pgsql.database') !== 'rentacar_testing'
            || $app['config']->get('database.connections.pgsql.username') !== 'rentacar_testing') {
            throw new RuntimeException('Tests require the isolated rentacar_testing PostgreSQL database and role.');
        }

        if (DB::selectOne("select count(*) as matches from pg_database where datname = 'rentacar' and has_database_privilege(current_user, oid, 'CONNECT')")->matches > 0) {
            throw new RuntimeException('The test role must not have access to the rentacar database.');
        }

        RefreshDatabaseState::$migrated = false;

        return $app;
    }

    protected function resetTestSchema(): void
    {
        Schema::dropAllTables();
        Schema::dropAllViews();

        // migrate:fresh only wipes tables when its migration repository exists.
        app('migration.repository')->createRepository();
    }
}
