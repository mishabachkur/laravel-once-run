<?php

namespace MishaBachkur\OnceRun\Tests;

use MishaBachkur\OnceRun\OnceRunServiceProvider;
use Orchestra\Testbench\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
	protected function getPackageProviders($app): array
	{
		return [OnceRunServiceProvider::class];
	}

	protected function defineEnvironment($app): void
	{
		$app['config']->set('database.default', 'testing');
		$app['config']->set('cache.default', 'array');
	}

	protected function defineDatabaseMigrations(): void
	{
		$this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
	}
}
