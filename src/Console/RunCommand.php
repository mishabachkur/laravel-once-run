<?php

namespace MishaBachkur\OnceRun\Console;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use MishaBachkur\OnceRun\Console\Concerns\InteractsWithOnceRun;
use MishaBachkur\OnceRun\OnceRunCommand;
use Throwable;

class RunCommand extends Command
{
	use InteractsWithOnceRun;

	protected $signature = 'once:run
		{--force : Run, or release the lock, without confirmation}
		{--pretend : List pending commands only}
		{--wait=0 : Wait for a held lock, up to the given seconds (without a value: lock.seconds)}
		{--release-lock : Release a deployment lock left by an interrupted run}';

	protected $description = 'Run pending deployment commands in timestamp order';

	public function handle(): int
	{
		$lock = $this->deploymentLock();

		if ($this->option('release-lock')) {
			return $this->releaseLock($lock);
		}

		$wait = $this->waitSeconds();

		if ($wait === null) {
			$this->error('The --wait value must be a whole number of seconds.');

			return self::FAILURE;
		}

		$this->warnAboutLocalLockStore();

		if (!$this->acquire($lock, $wait)) {
			return self::FAILURE;
		}

		return $this->whileHolding($lock, fn (): int => $this->runPending());
	}

	private function releaseLock(Lock $lock): int
	{
		if (!$this->option('force') && $this->canAsk()) {
			$this->warn('Another once:run process may still be working. Releasing its lock allows the same commands to run twice in parallel.');

			if (!$this->confirm('Release the deployment lock?')) {
				return self::FAILURE;
			}
		}

		$lock->forceRelease();
		$this->info('Deployment lock released.');

		return self::SUCCESS;
	}

	/**
	 * Whether a person can answer: scripts and CI without a terminal are never asked.
	 */
	private function canAsk(): bool
	{
		return $this->input->isInteractive()
			&& ((defined('STDIN') && stream_isatty(STDIN)) || $this->laravel->runningUnitTests());
	}

	/**
	 * 0 means do not wait, null means the value is invalid.
	 */
	private function waitSeconds(): ?int
	{
		$value = $this->option('wait');

		// --wait without a value
		if ($value === null) {
			return (int) config('once-run.lock.seconds') ?: 86400;
		}

		return ctype_digit((string) $value) ? (int) $value : null;
	}

	private function acquire(Lock $lock, int $wait): bool
	{
		if ($lock->get()) {
			return true;
		}

		if ($wait === 0) {
			$this->reportHeldLock();

			return false;
		}

		$this->info("Waiting up to {$wait} seconds for the deployment lock.");

		try {
			$lock->block($wait);

			return true;
		} catch (LockTimeoutException) {
			$this->error('Timed out waiting for the deployment lock.');

			return false;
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
}
