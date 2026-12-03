<?php

namespace MishaBachkur\OnceRun\Tests;

use Illuminate\Support\Facades\File;
use MishaBachkur\OnceRun\Console\MakeCommand;

/**
 * @see MakeCommand
 */
class MakeCommandTest extends TestCase
{
	protected function setUp(): void
	{
		parent::setUp();
		config(['once-run.path' => sys_get_temp_dir() . '/once-run-' . uniqid()]);
		$this->travelTo('2026-11-20 17:00:00');
	}

	protected function tearDown(): void
	{
		File::deleteDirectory(config('once-run.path'));
		parent::tearDown();
	}

	public function testCreatesTimestampedCommandWithMatchingSignature(): void
	{
		$this->artisan(MakeCommand::class, ['name' => 'backfillUsers'])->assertExitCode(0);

		$content = File::get(config('once-run.path') . '/Run_2026_11_20_170000_BackfillUsers.php');
		$this->assertStringContainsString('namespace App\Console\Commands\OnceRun;', $content);
		$this->assertStringContainsString('class Run_2026_11_20_170000_BackfillUsers extends OnceRunCommand', $content);
		$this->assertStringContainsString("'once_run:run_2026_11_20_170000_backfill_users'", $content);

		$this->artisan(MakeCommand::class, ['name' => 'BackfillUsers'])->assertExitCode(1);
	}

	public function testRejectsNamesWithUnderscoresOrInvalidCharacters(): void
	{
		foreach (['backfill_users', '1Backfill', 'Backfill-Users'] as $name) {
			$this->artisan(MakeCommand::class, ['name' => $name])->assertExitCode(1);
		}

		$this->assertDirectoryDoesNotExist(config('once-run.path'));
	}
}
