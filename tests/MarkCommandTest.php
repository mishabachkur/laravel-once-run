<?php

namespace MishaBachkur\OnceRun\Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use MishaBachkur\OnceRun\Console\MarkCommand;

/**
 * @see MarkCommand
 */
class MarkCommandTest extends TestCase
{
	private const QUESTION = 'Mark these commands as finished without running them?';

	protected function setUp(): void
	{
		parent::setUp();
		TestLog::$executed = [];
		$this->app->make(Kernel::class)->registerCommand(new FirstCommand());
		$this->app->make(Kernel::class)->registerCommand(new SecondCommand());
	}

	public function testMarksAllWithoutRunningAfterConfirmation(): void
	{
		$this->artisan(MarkCommand::class, ['--all' => true])
			->expectsConfirmation(self::QUESTION, 'no')
			->assertExitCode(1);
		$this->assertSame(0, DB::table('once_run_commands')->count());

		$this->artisan(MarkCommand::class, ['--all' => true])
			->expectsConfirmation(self::QUESTION, 'yes')
			->assertExitCode(0);
		$this->assertSame(2, DB::table('once_run_commands')->whereNotNull('finished_at')->count());
		$this->assertSame([], TestLog::$executed);
		$this->assertTrue(Cache::lock(config('once-run.lock.name'), 60)->get());
	}

	public function testMarksOneClassAndKeepsStartTimeOfUnfinishedRecord(): void
	{
		DB::table('once_run_commands')->insert(['command' => FirstCommand::class, 'started_at' => '2026-01-01 10:00:00']);

		$this->artisan(MarkCommand::class, ['class' => '\\' . FirstCommand::class, '--force' => true])->assertExitCode(0);

		$record = DB::table('once_run_commands')->sole();
		$this->assertSame('2026-01-01 10:00:00', $record->started_at);
		$this->assertNotNull($record->finished_at);
	}

	public function testLeavesFinishedRecordUntouched(): void
	{
		DB::table('once_run_commands')->insert(['command' => FirstCommand::class, 'started_at' => '2026-01-01 10:00:00', 'finished_at' => '2026-01-01 10:05:00']);

		$this->artisan(MarkCommand::class, ['class' => FirstCommand::class, '--force' => true])
			->expectsOutputToContain('Nothing to mark')
			->assertExitCode(0);
		$this->assertSame('2026-01-01 10:05:00', DB::table('once_run_commands')->sole()->finished_at);
	}

	public function testRejectsBadArguments(): void
	{
		foreach ([[], ['class' => FirstCommand::class, '--all' => true], ['class' => 'App\\Missing']] as $arguments) {
			$this->artisan(MarkCommand::class, $arguments + ['--force' => true])->assertExitCode(1);
		}

		$this->assertSame(0, DB::table('once_run_commands')->count());
	}

	public function testFailsWhileLockIsHeld(): void
	{
		Cache::lock(config('once-run.lock.name'), 60)->get();

		$this->artisan(MarkCommand::class, ['--all' => true, '--force' => true])->assertExitCode(1);
		$this->assertSame(0, DB::table('once_run_commands')->count());
	}
}
