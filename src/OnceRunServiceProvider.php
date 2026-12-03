<?php

namespace MishaBachkur\OnceRun;

use Illuminate\Support\ServiceProvider;
use MishaBachkur\OnceRun\Console\MakeCommand;
use MishaBachkur\OnceRun\Console\MarkCommand;
use MishaBachkur\OnceRun\Console\RunCommand;
use MishaBachkur\OnceRun\Console\StatusCommand;

class OnceRunServiceProvider extends ServiceProvider
{
	public function register(): void
	{
		$this->mergeConfigFrom(__DIR__ . '/../config/once-run.php', 'once-run');
	}

	public function boot(): void
	{
		if (!$this->app->runningInConsole()) {
			return;
		}

		$this->commands([RunCommand::class, MakeCommand::class, MarkCommand::class, StatusCommand::class]);

		$this->publishes([__DIR__ . '/../config/once-run.php' => config_path('once-run.php')], 'once-run-config');
		$this->publishesMigrations([__DIR__ . '/../database/migrations' => database_path('migrations')], 'once-run-migrations');
		$this->publishes([__DIR__ . '/../stubs/once_run.stub' => base_path('stubs/once_run.stub')], 'once-run-stubs');
	}
}
