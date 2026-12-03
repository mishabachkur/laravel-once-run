<?php

namespace MishaBachkur\OnceRun\Tests;

use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;
use MishaBachkur\OnceRun\Console\Concerns\InteractsWithOnceRun;
use MishaBachkur\OnceRun\Console\RunCommand;
use MishaBachkur\OnceRun\OnceRunCommand;
use RuntimeException;

/**
 * @see RunCommand
 * @see OnceRunCommand
 */
class RunCommandTest extends TestCase
{
	protected function setUp(): void
	{
		parent::setUp();
		TestLog::$executed = [];
		FailingCommand::$fail = true;
	}

	public function testRunsPendingCommandsInTimestampOrderAndSkipsCompletedOnes(): void
	{
		$this->register(new SecondCommand(), new FirstCommand());

		$this->artisan(RunCommand::class, ['--force' => true])->assertExitCode(0);
		$this->assertSame([FirstCommand::class, SecondCommand::class], TestLog::$executed);
		$this->assertSame(2, DB::table('once_run_commands')->whereNotNull('finished_at')->count());

		TestLog::$executed = [];
		$this->artisan(RunCommand::class, ['--force' => true])->assertExitCode(0);
		$this->assertSame([], TestLog::$executed);
	}

	public function testPretendListsWithoutRunning(): void
	{
		$this->register(new FirstCommand());

		$this->artisan(RunCommand::class, ['--pretend' => true])->assertExitCode(0);
		$this->assertSame([], TestLog::$executed);
		$this->assertSame(0, DB::table('once_run_commands')->count());
	}

	public function testFailureStopsRunnerAndKeepsCommandPending(): void
	{
		$this->register(new FailingCommand(), new SecondCommand());

		$this->artisan(RunCommand::class, ['--force' => true])->assertExitCode(1);
		$this->assertSame([FailingCommand::class], TestLog::$executed);
		$this->assertNull(DB::table('once_run_commands')->where('command', FailingCommand::class)->value('finished_at'));

		FailingCommand::$fail = false;
		TestLog::$executed = [];
		$this->artisan(RunCommand::class, ['--force' => true])
			->expectsOutputToContain('Previous run did not finish, retrying')
			->assertExitCode(0);
		$this->assertSame([FailingCommand::class, SecondCommand::class], TestLog::$executed);
		$this->assertNotNull(DB::table('once_run_commands')->where('command', FailingCommand::class)->value('finished_at'));
	}

	public function testTransactionalCommandRollsBackWorkAndRecordOnException(): void
	{
		$this->register(new TransactionalCommand());

		$this->expectException(RuntimeException::class);

		try {
			$this->artisan(RunCommand::class, ['--force' => true])->run();
		} finally {
			$this->assertSame(0, DB::table('once_run_commands')->count());
			$this->assertTrue(Cache::lock(config('once-run.lock.name'))->get());
		}
	}

	public function testHeldLockFailsAndCanBeReleased(): void
	{
		$this->register(new FirstCommand());
		Cache::lock(config('once-run.lock.name'), 60)->get();

		$this->artisan(RunCommand::class, ['--force' => true])->assertExitCode(1);
		$this->assertSame([], TestLog::$executed);

		$this->artisan(RunCommand::class, ['--release-lock' => true, '--force' => true])->assertExitCode(0);
		$this->artisan(RunCommand::class, ['--force' => true])->assertExitCode(0);
		$this->assertSame([FirstCommand::class], TestLog::$executed);
	}

	public function testReleaseLockAsksForConfirmation(): void
	{
		Cache::lock(config('once-run.lock.name'), 60)->get();

		$this->artisan(RunCommand::class, ['--release-lock' => true])
			->expectsOutputToContain('may still be working')
			->expectsConfirmation('Release the deployment lock?', 'no')
			->assertExitCode(1);
		$this->assertFalse(Cache::lock(config('once-run.lock.name'), 60)->get());

		$this->artisan(RunCommand::class, ['--release-lock' => true])
			->expectsConfirmation('Release the deployment lock?', 'yes')
			->assertExitCode(0);
		$this->assertTrue(Cache::lock(config('once-run.lock.name'), 60)->get());
	}

	public function testInterruptInsideTransactionReleasesDatabaseLock(): void
	{
		config(['cache.stores.shared' => ['driver' => 'database', 'table' => 'cache', 'lock_table' => 'cache_locks']]);
		Schema::create('cache_locks', function (Blueprint $table) {
			$table->string('key')->primary();
			$table->string('owner');
			$table->integer('expiration');
		});

		$lock = Cache::store('shared')->lock(config('once-run.lock.name'), 60);
		$lock->get();
		DB::beginTransaction();
		DB::beginTransaction();

		$command = new class () extends Command {
			use InteractsWithOnceRun;

			public function interrupt(Lock $lock): void
			{
				$this->releaseAfterInterrupt($lock);
			}
		};
		$command->interrupt($lock);

		$this->assertSame(0, DB::transactionLevel());
		$this->assertSame(0, DB::table('cache_locks')->count());
	}

	public function testWaitRunsOnlyWhatIsStillPendingAfterTheLockIsFree(): void
	{
		$this->register(new FirstCommand(), new SecondCommand());
		$other = Cache::lock(config('once-run.lock.name'), 60);
		$other->get();

		Sleep::fake();
		Sleep::whenFakingSleep(function () use ($other): void {
			DB::table('once_run_commands')->insert(['command' => FirstCommand::class, 'started_at' => now(), 'finished_at' => now()]);
			$other->release();
		});

		$this->artisan('once:run --force --wait')->assertExitCode(0);
		$this->assertSame([SecondCommand::class], TestLog::$executed);
	}

	public function testWaitTimeoutFails(): void
	{
		$this->register(new FirstCommand());
		Cache::lock(config('once-run.lock.name'), 60)->get();

		$this->artisan('once:run --force --wait=1')
			->expectsOutputToContain('Timed out waiting')
			->assertExitCode(1);
		$this->assertSame([], TestLog::$executed);
		$this->assertFalse(Cache::lock(config('once-run.lock.name'), 60)->get());
	}

	public function testRejectsInvalidWaitValue(): void
	{
		$this->register(new FirstCommand());

		foreach (['abc', '-1', '1.5', ''] as $value) {
			$this->artisan(RunCommand::class, ['--force' => true, '--wait' => $value])->assertExitCode(1);
		}

		$this->assertSame([], TestLog::$executed);
	}

	public function testWarnsWhenLockStoreIsNotShared(): void
	{
		$this->artisan(RunCommand::class, ['--force' => true])
			->expectsOutputToContain('parallel deployments are not blocked')
			->assertExitCode(0);

		config(['cache.stores.shared' => ['driver' => 'database', 'table' => 'cache', 'lock_table' => 'cache_locks'], 'once-run.cache_store' => 'shared']);
		Schema::create('cache_locks', function (Blueprint $table) {
			$table->string('key')->primary();
			$table->string('owner');
			$table->integer('expiration');
		});

		$this->artisan(RunCommand::class, ['--force' => true])
			->doesntExpectOutputToContain('parallel deployments are not blocked')
			->assertExitCode(0);
	}

	private function register(OnceRunCommand ...$commands): void
	{
		$kernel = $this->app->make(Kernel::class);

		foreach ($commands as $command) {
			$kernel->registerCommand($command);
		}
	}
}

class TestLog
{
	/** @var list<class-string> */
	public static array $executed = [];
}

class FirstCommand extends OnceRunCommand
{
	protected $signature = 'once_run:test_first';

	public function handle(): int
	{
		TestLog::$executed[] = static::class;

		return self::SUCCESS;
	}
}

class SecondCommand extends FirstCommand
{
	protected $signature = 'once_run:test_second';
}

class FailingCommand extends FirstCommand
{
	public static bool $fail = true;

	protected $signature = 'once_run:test_failing';

	public function handle(): int
	{
		TestLog::$executed[] = static::class;

		return self::$fail ? self::FAILURE : self::SUCCESS;
	}
}

class TransactionalCommand extends FirstCommand
{
	protected $signature = 'once_run:test_transactional';

	public function runsInTransaction(): bool
	{
		return true;
	}

	public function handle(): int
	{
		throw new RuntimeException('Backfill failed');
	}
}
