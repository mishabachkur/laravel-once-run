<?php

namespace MishaBachkur\OnceRun\Console;

use Illuminate\Console\Command;
use MishaBachkur\OnceRun\Console\Concerns\InteractsWithOnceRun;
use MishaBachkur\OnceRun\OnceRunCommand;

class MarkCommand extends Command
{
	use InteractsWithOnceRun;

	protected $signature = 'once:mark
		{class? : Fully qualified class name of one command}
		{--all : Mark every command that has not finished}
		{--force : Mark without confirmation}';

	protected $description = 'Mark deployment commands as finished without running them';

	public function handle(): int
	{
		$class = $this->argument('class');

		if (($class === null) !== (bool) $this->option('all')) {
			$this->error('Pass either a class name or --all.');

			return self::FAILURE;
		}

		if ($class !== null) {
			$class = ltrim($class, '\\');

			if (!$this->onceRunCommands()->contains(fn (OnceRunCommand $command) => $command::class === $class)) {
				$this->error('Not a registered once-run command: ' . $class);

				return self::FAILURE;
			}
		}

		$this->warnAboutLocalLockStore();
		$lock = $this->deploymentLock();

		if (!$lock->get()) {
			$this->reportHeldLock();

			return self::FAILURE;
		}

		return $this->whileHolding($lock, fn (): int => $this->mark($class));
	}

	private function mark(?string $class): int
	{
		$commands = $this->pendingCommands();

		if ($class !== null) {
			$commands = $commands->filter(fn (OnceRunCommand $command) => $command::class === $class)->values();
		}

		if ($commands->isEmpty()) {
			$this->info('Nothing to mark.');

			return self::SUCCESS;
		}

		$this->table(['Class', 'Command'], $commands->map(fn (OnceRunCommand $command) => [$command::class, $command->getName()])->all());

		if (!$this->option('force') && !$this->confirm('Mark these commands as finished without running them?')) {
			return self::FAILURE;
		}

		foreach ($commands as $command) {
			$this->markFinished($command);
			$this->info('Marked as finished: ' . $command->getName());
		}

		return self::SUCCESS;
	}

	/**
	 * An unfinished record keeps its original start time.
	 */
	private function markFinished(OnceRunCommand $command): void
	{
		$now = now();

		if ($this->records()->where('command', $command::class)->update(['finished_at' => $now]) === 0) {
			$this->records()->insert(['command' => $command::class, 'started_at' => $now, 'finished_at' => $now]);
		}
	}
}
