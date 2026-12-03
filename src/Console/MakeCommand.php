<?php

namespace MishaBachkur\OnceRun\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

class MakeCommand extends Command
{
	protected $signature = 'make:once_run {name : Descriptive StudlyCase name, e.g. BackfillUserUuids}';

	protected $description = 'Create a timestamped command executed once during deployment';

	public function handle(Filesystem $files): int
	{
		$name = (string) $this->argument('name');

		if (!preg_match('/^[A-Za-z][A-Za-z0-9]*$/', $name)) {
			$this->error('Use letters and digits only (StudlyCase); start with a letter.');

			return self::FAILURE;
		}

		$name = ucfirst($name);
		$timestamp = now()->format('Y_m_d_His');
		$class = 'Run_' . $timestamp . '_' . $name;
		$signature = 'once_run:run_' . $timestamp . '_' . Str::snake($name);
		$path = rtrim(config('once-run.path'), '/') . '/' . $class . '.php';

		if ($files->exists($path)) {
			$this->error('Command already exists: ' . $path);

			return self::FAILURE;
		}

		$published = base_path('stubs/once_run.stub');
		$stub = $files->get($files->exists($published) ? $published : __DIR__ . '/../../stubs/once_run.stub');

		$files->ensureDirectoryExists(dirname($path));
		$files->put($path, str_replace(
			['{{namespace}}', '{{class}}', '{{signature}}'],
			[trim(config('once-run.namespace'), '\\'), $class, $signature],
			$stub,
		));
		$this->info('Created: ' . $path);

		return self::SUCCESS;
	}
}
