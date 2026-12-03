<?php

namespace MishaBachkur\OnceRun\Console;

use Illuminate\Console\Command;
use MishaBachkur\OnceRun\Console\Concerns\InteractsWithOnceRun;
use MishaBachkur\OnceRun\OnceRunCommand;

class StatusCommand extends Command
{
	use InteractsWithOnceRun;

	protected $signature = 'once:status';

	protected $description = 'Show the state of every deployment command';

	public function handle(): int
	{
		$commands = $this->onceRunCommands();

		if ($commands->isEmpty()) {
			$this->info('No once-run commands.');

			return self::SUCCESS;
		}

		$records = $this->records()->get()->keyBy('command');

		$this->table(['Class', 'Command', 'State', 'started_at', 'finished_at'], $commands->map(function (OnceRunCommand $command) use ($records): array {
			$record = $records->get($command::class);

			$state = match (true) {
				$record === null => 'pending',
				$record->finished_at === null => 'unfinished',
				default => 'finished',
			};

			return [$command::class, $command->getName(), $state, $record?->started_at, $record?->finished_at];
		})->all());

		return self::SUCCESS;
	}
}
