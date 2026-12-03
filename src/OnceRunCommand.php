<?php

namespace MishaBachkur\OnceRun;

use Illuminate\Console\Command;

/**
 * Opt-in for automatic deployment execution. Implementations must be safe to retry.
 * Keep the timestamped class name unchanged after deployment.
 */
abstract class OnceRunCommand extends Command
{
	/**
	 * Run the command and its completion record in one DB transaction.
	 * Enable only for DB-only work that fits a single transaction.
	 */
	public function runsInTransaction(): bool
	{
		return false;
	}
}
