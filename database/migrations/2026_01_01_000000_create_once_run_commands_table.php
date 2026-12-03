<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
	public function up(): void
	{
		Schema::create(config('once-run.table'), function (Blueprint $table) {
			$table->id();
			$table->string('command')->unique();
			$table->timestamp('started_at');
			$table->timestamp('finished_at')->nullable();
		});
	}

	public function down(): void
	{
		Schema::dropIfExists(config('once-run.table'));
	}
};
