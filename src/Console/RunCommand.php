<?php

namespace MishaBachkur\OnceRun\Console;

use Carbon\CarbonInterface;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\FileStore;
use Illuminate\Cache\NullStore;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use MishaBachkur\OnceRun\OnceRunCommand;
use Throwable;

class RunCommand extends Command
{
	protected $signature = 'once:run
		{--force : Run without confirmation}
		{--pretend : List pending commands only}
		{--release-lock : Release a deployment lock left by an interrupted run}';

	protected $description = 'Run pending deployment commands in timestamp order';

	public function handle(): int
	{
		$lock = Cache::store(config('once-run.cache_store'))
			->lock(config('once-run.lock.name'), config('once-run.lock.seconds'));

		if ($this->option('release-lock')) {
			$lock->forceRelease();
			$this->info('Deployment lock released.');

			return self::SUCCESS;
		}

		$this->warnAboutLocalLockStore();

		if (!$lock->get()) {
			$this->error('Another once:run process holds the deployment lock. If no run is active, release it with: php artisan once:run --release-lock');

			return self::FAILURE;
		}

		$this->trap(fn () => [SIGINT, SIGTERM], function (int $signal) use ($lock): void {
			$lock->release();

			exit(128 + $signal);
		});

		try {
			return $this->runPending();
		} finally {
			$lock->release();
		}
	}

	private function warnAboutLocalLockStore(): void
	{
		$store = Cache::store(config('once-run.cache_store'))->getStore();

		if ($store instanceof FileStore || $store instanceof ArrayStore || $store instanceof NullStore) {
			$this->warn('The lock store is local to this process or server, so parallel deployments are not blocked. Set ONCE_RUN_CACHE_STORE to a shared store.');
		}
	}

	private function runPending(): int
	{
		$commands = $this->pendingCommands();

		if ($commands->isEmpty()) {
			$this->info('No pending once-run commands.');

			return self::SUCCESS;
		}

		$this->table(['Class', 'Command'], $commands->map(fn (OnceRunCommand $command) => [$command::class, $command->getName()])->values()->all());

		if ($this->option('pretend')) {
			return self::SUCCESS;
		}

		if (!$this->option('force') && !$this->confirm('Run pending once-run commands?')) {
			return self::FAILURE;
		}

		$interrupted = $this->records()->whereNull('finished_at')->pluck('command')->all();

		foreach ($commands as $command) {
			if (in_array($command::class, $interrupted, true)) {
				$this->warn('Previous run did not finish, retrying: ' . $command->getName());
			}

			$this->info('Running: ' . $command->getName());

			if (!$this->runOnceCommand($command)) {
				$this->error('Command failed: ' . $command->getName());

				return self::FAILURE;
			}
		}

		return self::SUCCESS;
	}

	/**
	 * @return Collection<int, OnceRunCommand>
	 */
	private function pendingCommands(): Collection
	{
		$completed = $this->records()->whereNotNull('finished_at')->pluck('command')->all();

		return collect($this->getApplication()->all())
			->filter(fn ($command) => $command instanceof OnceRunCommand)
			->unique(fn (OnceRunCommand $command) => $command::class)
			->reject(fn (OnceRunCommand $command) => in_array($command::class, $completed, true))
			->sortBy(fn (OnceRunCommand $command) => class_basename($command))
			->values();
	}

	/**
	 * Transactional commands are committed together with their completion record.
	 * Others get a "started" record first, so an interrupted run is visible on retry.
	 */
	private function runOnceCommand(OnceRunCommand $command): bool
	{
		$startedAt = now();
		$transactional = $command->runsInTransaction();

		if ($transactional) {
			DB::beginTransaction();
		} else {
			$this->saveRecord($command, $startedAt, null);
		}

		try {
			$exitCode = $this->call($command::class, ['--no-interaction' => true]);

			if ($exitCode !== self::SUCCESS) {
				if ($transactional) {
					DB::rollBack();
				}

				return false;
			}

			$this->saveRecord($command, $startedAt, now());

			if ($transactional) {
				DB::commit();
			}

			return true;
		} catch (Throwable $exception) {
			if ($transactional) {
				DB::rollBack();
			}

			throw $exception;
		}
	}

	private function saveRecord(OnceRunCommand $command, CarbonInterface $startedAt, ?CarbonInterface $finishedAt): void
	{
		$this->records()->updateOrInsert(
			['command' => $command::class],
			['started_at' => $startedAt, 'finished_at' => $finishedAt],
		);
	}

	private function records(): Builder
	{
		return DB::table(config('once-run.table'));
	}
}
