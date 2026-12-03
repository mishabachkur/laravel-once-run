<?php

return [
	/*
	 * Cache store holding the runner lock. It must be shared by every server and
	 * container that can run deployments (redis, database, memcached, dynamodb).
	 * A "file" or "array" store does not protect parallel deployments.
	 * null uses the application's default store.
	 */
	'cache_store' => env('ONCE_RUN_CACHE_STORE'),

	'lock' => [
		'name' => 'once-run:deployment',
		'seconds' => 86400,
	],

	// Table with the execution records.
	'table' => 'once_run_commands',

	/*
	 * Where make:once_run puts new classes. Keep both values in sync. Laravel
	 * discovers app/Console/Commands by itself; register any other directory.
	 */
	'path' => app_path('Console/Commands/OnceRun'),
	'namespace' => 'App\\Console\\Commands\\OnceRun',
];
