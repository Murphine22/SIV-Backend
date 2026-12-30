<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
	public function up(): void
	{
		Schema::create('location_proposals', function (Blueprint $table): void {
			$table->id();
			$table->foreignId('parent_id')->constrained('locations')->restrictOnDelete();
			$table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();
			$table->string('level', 20);
			$table->string('name', 160);
			$table->text('proposer_name')->nullable();
			$table->text('proposer_contact')->nullable();
			$table->string('status', 30)->default('pending')->index();
			$table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
			$table->text('review_reason')->nullable();
			$table->timestampsTz();
			$table->index(['parent_id', 'level', 'status']);
		});
	}

	public function down(): void
	{
		Schema::dropIfExists('location_proposals');
	}
};
