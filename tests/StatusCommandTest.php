<?php

namespace MishaBachkur\OnceRun\Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use MishaBachkur\OnceRun\Console\StatusCommand;

/**
 * @see StatusCommand
 */
class StatusCommandTest extends TestCase
{
	public function testShowsStateAndTimestampsOfEveryCommand(): void
	{
		foreach ([new FirstCommand(), new SecondCommand(), new FailingCommand()] as $command) {
			$this->app->make(Kernel::class)->registerCommand($command);
		}

		DB::table('once_run_commands')->insert([
			['command' => FirstCommand::class, 'started_at' => '2026-01-01 10:00:00', 'finished_at' => '2026-01-01 10:05:00'],
			['command' => SecondCommand::class, 'started_at' => '2026-01-02 10:00:00', 'finished_at' => null],
		]);

		$this->artisan(StatusCommand::class)
			->expectsTable(['Class', 'Command', 'State', 'started_at', 'finished_at'], [
				[FailingCommand::class, 'once_run:test_failing', 'pending', null, null],
				[FirstCommand::class, 'once_run:test_first', 'finished', '2026-01-01 10:00:00', '2026-01-01 10:05:00'],
				[SecondCommand::class, 'once_run:test_second', 'unfinished', '2026-01-02 10:00:00', null],
			])
			->assertExitCode(0);
	}

	public function testReportsWhenThereAreNoCommands(): void
	{
		$this->artisan(StatusCommand::class)
			->expectsOutputToContain('No once-run commands')
			->assertExitCode(0);
	}
}
