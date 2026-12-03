<?php

namespace MishaBachkur\OnceRun\Console\Concerns;

use Closure;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\FileStore;
use Illuminate\Cache\NullStore;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use MishaBachkur\OnceRun\OnceRunCommand;

trait InteractsWithOnceRun
{
	private function deploymentLock(): Lock
	{
		return Cache::store(config('once-run.cache_store'))
			->lock(config('once-run.lock.name'), config('once-run.lock.seconds'));
	}

	/**
	 * Run the callback with an already acquired lock and release it afterwards,
	 * including on SIGINT and SIGTERM.
	 *
	 * @param  Closure(): int  $callback
	 */
	private function whileHolding(Lock $lock, Closure $callback): int
	{
		$this->trap(fn () => [SIGINT, SIGTERM], function (int $signal) use ($lock): void {
			$this->releaseAfterInterrupt($lock);

			exit(128 + $signal);
		});

		try {
			return $callback();
		} finally {
			$lock->release();
		}
	}

	/**
	 * Roll back first: with a database lock store, a release made inside an open
	 * transaction is undone when the process exits, and the lock stays held.
	 */
	private function releaseAfterInterrupt(Lock $lock): void
	{
		try {
			foreach (DB::getConnections() as $connection) {
				if ($connection->transactionLevel() > 0) {
					$connection->rollBack(0);
				}
			}
		} finally {
			$lock->release();
		}
	}

	private function reportHeldLock(): void
	{
		$this->error('Another once:run process holds the deployment lock. If no run is active, release it with: php artisan once:run --release-lock');
	}

	private function warnAboutLocalLockStore(): void
	{
		$store = Cache::store(config('once-run.cache_store'))->getStore();

		if ($store instanceof FileStore || $store instanceof ArrayStore || $store instanceof NullStore) {
			$this->warn('The lock store is local to this process or server, so parallel deployments are not blocked. Set ONCE_RUN_CACHE_STORE to a shared store.');
		}
	}

	/**
	 * @return Collection<int, OnceRunCommand>
	 */
	private function onceRunCommands(): Collection
	{
		return collect($this->getApplication()->all())
			->filter(fn ($command) => $command instanceof OnceRunCommand)
			->unique(fn (OnceRunCommand $command) => $command::class)
			->sortBy(fn (OnceRunCommand $command) => class_basename($command))
			->values();
	}

	/**
	 * @return Collection<int, OnceRunCommand>
	 */
	private function pendingCommands(): Collection
	{
		$completed = $this->records()->whereNotNull('finished_at')->pluck('command')->all();

		return $this->onceRunCommands()
			->reject(fn (OnceRunCommand $command) => in_array($command::class, $completed, true))
			->values();
	}

	private function records(): Builder
	{
		return DB::table(config('once-run.table'));
	}
}
