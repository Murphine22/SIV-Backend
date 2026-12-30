<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
	public function up(): void
	{
		Schema::table('users', function (Blueprint $table): void {
			$table->foreignUuid('participant_id')->nullable()->unique()->constrained('participants')->nullOnDelete();
		});
		Schema::create('user_location_scopes', function (Blueprint $table): void {
			$table->id();
			$table->foreignId('user_id')->constrained()->cascadeOnDelete();
			$table->foreignId('location_id')->constrained()->cascadeOnDelete();
			$table->timestampsTz();
			$table->unique(['user_id', 'location_id']);
		});
		Schema::create('registration_otps', function (Blueprint $table): void {
			$table->id();
			$table->foreignUuid('participant_id')->constrained()->cascadeOnDelete();
			$table->char('code_hash', 64);
			$table->unsignedSmallInteger('attempts')->default(0);
			$table->timestampTz('expires_at')->index();
			$table->timestampTz('verified_at')->nullable();
			$table->timestampsTz();
			$table->index(['participant_id', 'verified_at']);
		});
	}

	public function down(): void
	{
		Schema::dropIfExists('registration_otps');
		Schema::dropIfExists('user_location_scopes');
		Schema::table('users', function (Blueprint $table): void {
			$table->dropConstrainedForeignId('participant_id');
		});
	}
};
